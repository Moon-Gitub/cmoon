<?php

namespace App\Services;

use App\Models\CajaSesion;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Resuelve la sesión de caja abierta del usuario (y opcionalmente por nombre de terminal).
 */
class CajaSesionResolver
{
    public function resolver(User $user, ?string $nombreTerminal = null, ?int $cajaSesionId = null): ?CajaSesion
    {
        if ($cajaSesionId) {
            $sesion = CajaSesion::query()
                ->where('id', $cajaSesionId)
                ->where('user_id', $user->id)
                ->where('estado', 'abierta')
                ->first();

            return $sesion;
        }

        $sesiones = CajaSesion::query()
            ->with('caja')
            ->where('user_id', $user->id)
            ->where('estado', 'abierta')
            ->orderByDesc('abierta_at')
            ->get();

        if ($sesiones->isEmpty()) {
            return null;
        }

        if ($nombreTerminal) {
            $fold = Str::lower(Str::ascii(trim($nombreTerminal)));
            $porNombre = $sesiones->filter(function (CajaSesion $s) use ($fold) {
                $nombre = Str::lower(Str::ascii(trim((string) $s->caja?->nombre)));

                return $nombre !== '' && ($nombre === $fold || str_contains($nombre, $fold) || str_contains($fold, $nombre));
            });
            if ($porNombre->count() === 1) {
                return $porNombre->first();
            }
            if ($porNombre->count() > 1) {
                return $porNombre->sortByDesc('abierta_at')->first();
            }
        }

        return $sesiones->count() === 1 ? $sesiones->first() : $sesiones->first();
    }

    public function resolverOExigir(User $user, ?string $nombreTerminal = null, ?int $cajaSesionId = null): CajaSesion
    {
        $sesion = $this->resolver($user, $nombreTerminal, $cajaSesionId);
        if (! $sesion) {
            throw new \RuntimeException(
                'No hay caja abierta para este usuario. Abrí tu caja en Comercial → Cajas antes de cobrar o sincronizar.'
            );
        }

        return $sesion;
    }
}