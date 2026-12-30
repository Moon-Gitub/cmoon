<?php

namespace Tests\Feature;

use App\Models\CommerceEvent;
use App\Models\Empresa;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Stock;
use App\Models\Sucursal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommerceApiTest extends TestCase
{
    private const TOKEN = 'test-commerce-secret-token-jamrod-123456';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSchema();

        config()->set('commerce.api_token', self::TOKEN);
        config()->set('commerce.empresa_id', null);
        config()->set('commerce.sucursal_id', null);
        config()->set('commerce.apply_stock_updates', true);
    }

    private function prepareSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social');
            $table->string('cuit')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('nombre');
            $table->string('codigo')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->string('codigo');
            $table->string('nombre');
            $table->string('unidad')->default('UN');
            $table->decimal('precio_compra', 12, 2)->default(0);
            $table->decimal('precio_venta', 12, 2)->default(0);
            $table->decimal('alicuota_iva', 5, 2)->default(21);
            $table->boolean('activo')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('sucursal_id');
            $table->decimal('cantidad', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('movimientos_stock', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('sucursal_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('tipo', 30);
            $table->decimal('cantidad', 12, 3);
            $table->decimal('stock_resultante', 12, 3);
            $table->text('observacion')->nullable();
            $table->string('referencia_type')->nullable();
            $table->unsignedBigInteger('referencia_id')->nullable();
            $table->timestamps();
        });

        Schema::create('shopify_integraciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id');
            $table->boolean('activo')->default(false);
            $table->timestamps();
        });

        Schema::create('shopify_product_maps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('integracion_id');
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('shopify_product_id');
            $table->unsignedBigInteger('shopify_variant_id')->nullable();
            $table->string('shopify_sku')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        // Ejecuta la migración real de commerce_events
        $migration = require base_path('database/migrations/2026_12_30_120000_create_commerce_events_table.php');
        $migration->up();
    }

    private function createTenant(): array
    {
        $empresa = Empresa::query()->create([
            'razon_social' => 'Jamrod SA',
            'cuit' => '30712345678',
            'activa' => true,
        ]);

        $sucursal = Sucursal::withoutGlobalScopes()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Casa Central',
            'codigo' => 'CC',
            'activa' => true,
        ]);

        $producto = Producto::withoutGlobalScopes()->create([
            'empresa_id' => $empresa->id,
            'codigo' => '4272520001006',
            'nombre' => 'Scott Spark RC SL',
            'precio_compra' => 5000,
            'precio_venta' => 9000,
            'unidad' => 'UN',
            'activo' => true,
        ]);

        return [$empresa, $sucursal, $producto];
    }

    public function test_rechaza_sin_token_o_token_invalido(): void
    {
        $this->getJson('/api/commerce/v1/capabilities')->assertUnauthorized();

        $this->withToken('wrong-token')
            ->postJson('/api/commerce/v1/shopify/events', ['id' => '1'])
            ->assertUnauthorized();

        config()->set('commerce.api_token', '');
        $this->withToken(self::TOKEN)
            ->getJson('/api/commerce/v1/capabilities')
            ->assertUnauthorized();
    }

    public function test_capabilities_con_token_valido(): void
    {
        [$empresa, $sucursal] = $this->createTenant();

        $this->withToken(self::TOKEN)
            ->getJson('/api/commerce/v1/capabilities')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('contractVersion', '1')
            ->assertJsonPath('empresaId', $empresa->id)
            ->assertJsonPath('sucursalId', $sucursal->id);
    }

    public function test_rechaza_payload_invalido(): void
    {
        $this->withToken(self::TOKEN)
            ->postJson('/api/commerce/v1/shopify/events', [])
            ->assertStatus(422);
    }

    public function test_recibe_order_raw_y_es_idempotente(): void
    {
        $this->createTenant();

        $payload = [
            'id' => '820982911946154508',
            'name' => '#9999',
            'order_number' => 1234,
            'total_price' => '9000.00',
            'currency' => 'ARS',
            'financial_status' => 'paid',
            'email' => 'cliente@jamrod.ar',
            'line_items' => [
                ['sku' => '4272520001006', 'title' => 'Scott Spark RC SL', 'quantity' => 1, 'price' => '9000.00'],
                ['sku' => 'SKU-INEXISTENTE', 'title' => 'Casco', 'quantity' => 2, 'price' => '100.00'],
            ],
        ];

        $headers = [
            'Idempotency-Key' => '7bb557f8-ce05-4e53-8719-30f2834c1e13',
            'X-Correlation-Id' => '7bb557f8-ce05-4e53-8719-30f2834c1e13',
        ];

        $first = $this->withToken(self::TOKEN)
            ->withHeaders($headers)
            ->postJson('/api/commerce/v1/shopify/events', $payload)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('topic', 'orders/create')
            ->assertJsonPath('status', 'pending');

        $eventId = $first->json('id');
        $this->assertIsString($eventId);

        $event = CommerceEvent::findOrFail((int) $eventId);
        $this->assertSame('820982911946154508', $event->external_id);
        $this->assertCount(1, $event->result['matched_items']);
        $this->assertCount(1, $event->result['unmatched_items']);

        // Reintento con misma Idempotency-Key
        $this->withToken(self::TOKEN)
            ->withHeaders($headers)
            ->postJson('/api/commerce/v1/shopify/events', $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('id', $eventId);

        $this->assertSame(1, CommerceEvent::count());
    }

    public function test_product_update_mapea_sku_y_habilita_inventory_por_inventory_item_id(): void
    {
        [, $sucursal, $producto] = $this->createTenant();

        $this->withToken(self::TOKEN)
            ->withHeaders(['Idempotency-Key' => 'prod-evt-1'])
            ->postJson('/api/commerce/v1/shopify/events', [
                'id' => '788032119674292922',
                'title' => 'Scott Spark RC SL',
                'handle' => 'scott-spark-rc-sl',
                'status' => 'active',
                'variants' => [
                    [
                        'id' => '444111222333444',
                        'sku' => '4272520001006',
                        'inventory_item_id' => '271878346596884015',
                        'price' => '9000.00',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('topic', 'products/update')
            ->assertJsonPath('status', 'processed');

        $this->withToken(self::TOKEN)
            ->withHeaders(['Idempotency-Key' => 'inv-evt-1'])
            ->postJson('/api/commerce/v1/shopify/events', [
                'inventory_item_id' => '271878346596884015',
                'location_id' => 85721645247,
                'available' => 10,
                'updated_at' => '2026-12-29T16:12:12Z',
            ])
            ->assertOk()
            ->assertJsonPath('topic', 'inventory_levels/update')
            ->assertJsonPath('status', 'processed');

        $stock = Stock::where('producto_id', $producto->id)
            ->where('sucursal_id', $sucursal->id)
            ->firstOrFail();

        $this->assertEquals(10.0, (float) $stock->cantidad);
        $this->assertSame(1, MovimientoStock::where('producto_id', $producto->id)->count());
    }

    public function test_inventory_sin_mapeo_queda_pendiente_sin_tocar_stock(): void
    {
        [, , $producto] = $this->createTenant();

        $this->withToken(self::TOKEN)
            ->withHeaders(['Idempotency-Key' => 'inv-unmapped-1'])
            ->postJson('/api/commerce/v1/shopify/inventory', [
                'inventory_item_id' => '999999999999999999',
                'location_id' => 85721645247,
                'available' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('topic', 'inventory_levels/update')
            ->assertJsonPath('status', 'pending');

        $this->assertSame(0, Stock::where('producto_id', $producto->id)->count());
    }

    public function test_sucursal_ambigua_no_modifica_stock(): void
    {
        [$empresa, , $producto] = $this->createTenant();

        Sucursal::withoutGlobalScopes()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Sucursal 2',
            'codigo' => 'S2',
            'activa' => true,
        ]);

        $this->withToken(self::TOKEN)
            ->withHeaders(['Idempotency-Key' => 'inv-ambiguous-1'])
            ->postJson('/api/commerce/v1/shopify/inventory', [
                'sku' => '4272520001006',
                'available' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'pending');

        $this->assertSame(0, Stock::where('producto_id', $producto->id)->count());
    }

    public function test_endpoints_especificos_por_topic(): void
    {
        [, $sucursal, $producto] = $this->createTenant();

        $this->withToken(self::TOKEN)
            ->withHeaders(['Idempotency-Key' => 'inv-sku-direct-1'])
            ->postJson('/api/commerce/v1/shopify/inventory', [
                'sku' => '4272520001006',
                'available' => 7,
            ])
            ->assertOk()
            ->assertJsonPath('topic', 'inventory_levels/update')
            ->assertJsonPath('status', 'processed');

        $this->assertEquals(
            7.0,
            (float) Stock::where('producto_id', $producto->id)->where('sucursal_id', $sucursal->id)->value('cantidad'),
        );
    }
}
