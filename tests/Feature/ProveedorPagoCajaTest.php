<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\CajaMovimiento;
use App\Models\CajaSesion;
use App\Models\Empresa;
use App\Models\MedioPago;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\ProveedorCuentaCorrienteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProveedorPagoCajaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Proveedor, 2: CajaSesion, 3: Empresa} */
    private function escenario(): array
    {
        $empresa = Empresa::query()->create([
            'razon_social' => 'Empresa Pagos',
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
        $user = User::factory()->create([
            'empresa_id' => $empresa->id,
            'sucursal_id' => $sucursal->id,
            'activo' => true,
        ]);
        $sesion = CajaSesion::query()->create([
            'caja_id' => $caja->id,
            'user_id' => $user->id,
            'monto_apertura' => 100000,
            'estado' => 'abierta',
            'abierta_at' => now(),
        ]);
        $proveedor = Proveedor::query()->create([
            'empresa_id' => $empresa->id,
            'razon_social' => 'Proveedor Test',
            'condicion_iva' => 'RESPONSABLE_INSCRIPTO',
            'activo' => true,
        ]);

        return [$user, $proveedor, $sesion, $empresa];
    }

    public function test_pago_en_efectivo_resta_del_cajon(): void
    {
        [$user, $proveedor, $sesion, $empresa] = $this->escenario();
        $efectivo = MedioPago::query()->create(['empresa_id' => $empresa->id, 'nombre' => 'Efectivo', 'tipo' => 'efectivo', 'activo' => true]);

        app(ProveedorCuentaCorrienteService::class)->registrarPago($proveedor, $user, [
            'importe' => 5000,
            'medio_pago_id' => $efectivo->id,
            'fecha' => now()->toDateString(),
        ]);

        $this->assertSame(1, CajaMovimiento::where('caja_sesion_id', $sesion->id)->where('tipo', 'egreso')->count());
        $this->assertSame(95000.0, $sesion->fresh()->efectivoEsperado());
    }

    public function test_pago_por_transferencia_no_resta_del_cajon(): void
    {
        [$user, $proveedor, $sesion, $empresa] = $this->escenario();
        MedioPago::query()->create(['empresa_id' => $empresa->id, 'nombre' => 'Efectivo', 'tipo' => 'efectivo', 'activo' => true]);
        $transferencia = MedioPago::query()->create(['empresa_id' => $empresa->id, 'nombre' => 'Transferencia', 'tipo' => 'transferencia', 'activo' => true]);

        $movimiento = app(ProveedorCuentaCorrienteService::class)->registrarPago($proveedor, $user, [
            'importe' => 556000,
            'medio_pago_id' => $transferencia->id,
            'fecha' => now()->toDateString(),
        ]);

        // El pago queda en la cuenta del proveedor y enlazado a la sesión...
        $this->assertSame($sesion->id, $movimiento->caja_sesion_id);
        // ...pero no genera egreso de caja ni altera el efectivo esperado.
        $this->assertSame(0, CajaMovimiento::where('caja_sesion_id', $sesion->id)->count());
        $this->assertSame(100000.0, $sesion->fresh()->efectivoEsperado());
    }
}
