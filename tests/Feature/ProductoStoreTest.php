<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductoController;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductoStoreTest extends TestCase
{
    use RefreshDatabase;

    private function adminConPermiso(Empresa $empresa): User
    {
        Permission::findOrCreate('productos.crear');
        $role = Role::findOrCreate('Administrador');
        $role->givePermissionTo(['productos.crear']);

        $admin = User::factory()->create([
            'empresa_id' => $empresa->id,
            'usuario' => 'admin-prod-'.uniqid(),
            'activo' => true,
        ]);
        $admin->assignRole($role);

        return $admin;
    }

    public function test_reactiva_producto_soft_deleted_al_crear_con_mismo_codigo(): void
    {
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa Test',
            'cuit' => '30111111111',
            'activa' => true,
        ]);
        Sucursal::query()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Casa central',
            'activa' => true,
        ]);

        $admin = $this->adminConPermiso($empresa);
        $this->actingAs($admin);

        $viejo = Producto::query()->create([
            'empresa_id' => $empresa->id,
            'codigo' => 'DUPLICADO-001',
            'nombre' => 'Viejo',
            'precio_compra' => 0,
            'precio_venta' => 100,
            'activo' => true,
        ]);
        $viejo->delete();

        $request = Request::create('/productos', 'POST', [
            'codigo' => 'DUPLICADO-001',
            'nombre' => 'Nuevo',
            'unidad' => 'UN',
            'precio_compra' => '1',
            'precio_venta' => '10',
            'activo' => '1',
        ]);
        $request->setUserResolver(fn () => $admin);

        $response = app(ProductoController::class)->store($request, app(StockService::class));

        $this->assertTrue($response->isRedirect());
        $restaurado = Producto::query()->where('codigo', 'DUPLICADO-001')->first();
        $this->assertNotNull($restaurado);
        $this->assertSame($viejo->id, $restaurado->id);
        $this->assertTrue($restaurado->activo);
        $this->assertSame('Nuevo', $restaurado->nombre);
        $this->assertNull($restaurado->deleted_at);
    }

    public function test_reactiva_producto_inactivo_al_crear_con_mismo_codigo(): void
    {
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa Test 2',
            'cuit' => '30222222222',
            'activa' => true,
        ]);
        Sucursal::query()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Casa central',
            'activa' => true,
        ]);

        $admin = $this->adminConPermiso($empresa);
        $this->actingAs($admin);

        $viejo = Producto::query()->create([
            'empresa_id' => $empresa->id,
            'codigo' => 'INACTIVO-001',
            'nombre' => 'Apagado',
            'precio_compra' => 0,
            'precio_venta' => 100,
            'activo' => false,
        ]);

        $request = Request::create('/productos', 'POST', [
            'codigo' => 'INACTIVO-001',
            'nombre' => 'Reactivado',
            'unidad' => 'UN',
            'precio_compra' => '2',
            'precio_venta' => '20',
            'activo' => '1',
        ]);
        $request->setUserResolver(fn () => $admin);

        $response = app(ProductoController::class)->store($request, app(StockService::class));

        $this->assertTrue($response->isRedirect());
        $viejo->refresh();
        $this->assertTrue($viejo->activo);
        $this->assertSame('Reactivado', $viejo->nombre);
        $this->assertEquals(20, (float) $viejo->precio_venta);
    }
}
