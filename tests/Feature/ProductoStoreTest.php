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
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductoStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_permite_codigo_de_producto_eliminado_soft_delete(): void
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

        Permission::findOrCreate('productos.crear');
        $role = Role::findOrCreate('Administrador');
        $role->givePermissionTo(['productos.crear']);

        $admin = User::factory()->create([
            'empresa_id' => $empresa->id,
            'usuario' => 'admin-prod',
            'activo' => true,
        ]);
        $admin->assignRole($role);
        $this->actingAs($admin);

        $viejo = Producto::query()->create([
            'empresa_id' => $empresa->id,
            'codigo' => 'DUPLICADO-001',
            'nombre' => 'Viejo',
            'precio_compra' => 0,
            'precio_venta' => 100,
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

        $this->expectException(ValidationException::class);
        app(ProductoController::class)->store($request, app(StockService::class));
    }
}