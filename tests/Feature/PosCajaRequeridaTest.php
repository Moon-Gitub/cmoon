<?php

namespace Tests\Feature;

use App\Http\Controllers\PosController;
use App\Models\Caja;
use App\Models\CajaSesion;
use App\Models\Empresa;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\VentaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosCajaRequeridaTest extends TestCase
{
    use RefreshDatabase;

    public function test_guardar_venta_requiere_caja_abierta_del_usuario(): void
    {
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa POS',
            'cuit' => '30111111111',
            'activa' => true,
        ]);
        $sucursal = Sucursal::query()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Casa central',
            'activa' => true,
        ]);
        $caja = Caja::query()->create([
            'sucursal_id' => $sucursal->id,
            'nombre' => 'Caja 1',
            'activa' => true,
        ]);

        Permission::findOrCreate('pos.vender');
        $role = Role::findOrCreate('Cajero');
        $role->givePermissionTo(['pos.vender']);

        $vendedor = User::factory()->create([
            'empresa_id' => $empresa->id,
            'sucursal_id' => $sucursal->id,
            'activo' => true,
        ]);
        $vendedor->assignRole($role);

        $sesion = CajaSesion::query()->create([
            'caja_id' => $caja->id,
            'user_id' => $vendedor->id,
            'monto_apertura' => 0,
            'estado' => 'abierta',
            'abierta_at' => now(),
        ]);

        $producto = Producto::query()->create([
            'empresa_id' => $empresa->id,
            'codigo' => 'P001',
            'nombre' => 'Test',
            'precio_compra' => 1,
            'precio_venta' => 10,
        ]);

        $medio = MedioPago::query()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Efectivo',
            'tipo' => 'efectivo',
            'activo' => true,
        ]);

        $this->actingAs($vendedor);

        $request = Request::create('/pos/venta', 'POST', [
            'uuid' => '550e8400-e29b-41d4-a716-446655440000',
            'sucursal_id' => $sucursal->id,
            'caja_sesion_id' => $sesion->id,
            'items' => [[
                'producto_id' => $producto->id,
                'descripcion' => 'Test',
                'cantidad' => 1,
                'precio_unitario' => 10,
                'alicuota_iva' => 21,
            ]],
            'pagos' => [['medio_pago_id' => $medio->id, 'importe' => 10]],
        ]);
        $request->setUserResolver(fn () => $vendedor);

        $response = app(PosController::class)->guardar($request, app(VentaService::class));
        $this->assertSame(201, $response->getStatusCode());

        $requestSinCaja = Request::create('/pos/venta', 'POST', [
            'uuid' => '550e8400-e29b-41d4-a716-446655440001',
            'sucursal_id' => $sucursal->id,
            'items' => [[
                'producto_id' => $producto->id,
                'descripcion' => 'Test',
                'cantidad' => 1,
                'precio_unitario' => 10,
            ]],
            'pagos' => [['medio_pago_id' => $medio->id, 'importe' => 10]],
        ]);
        $requestSinCaja->setUserResolver(fn () => $vendedor);

        $response2 = app(PosController::class)->guardar($requestSinCaja, app(VentaService::class));
        $this->assertSame(422, $response2->getStatusCode());
    }
}