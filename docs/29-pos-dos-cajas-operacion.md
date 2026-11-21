# POS — Dos cajas, dos PCs (guía operativa)

**Audiencia:** dueño / administrador / cajeros  
**Aplica a:** POS web (`/pos`) y POSMoon Offline (desktop)

## Regla de oro

| Elemento | Regla |
|----------|--------|
| **PC** | Una computadora = un cajero logueado |
| **Usuario** | Un login por PC (no dos usuarios en el mismo Chrome) |
| **Caja lógica** | Una sesión abierta por caja (`Caja 1`, `Caja 2`, …) |
| **Antes de cobrar** | Siempre **abrir la caja** en **Comercial → Cajas** |

Desde noviembre 2026 el **POS web no permite cobrar** sin `caja_sesion_id` válida.  
Las ventas del **desktop offline**, al sincronizar, se enlazan a la **caja abierta del mismo usuario** (si el nombre de la terminal coincide con el nombre de la caja, mejor).

## Setup inicial (admin)

1. **Comercial → Cajas → Nueva**: crear **Caja 1** y **Caja 2** (misma sucursal).
2. Roles de cajero con **`pos.vender`** y **`cajas.operar`**.
3. **Offline (opcional):** en cada PC, activar con `device_name` igual o parecido al nombre de la caja (ej. `Caja 2`).

## Turno — Web + Web (recomendado)

1. **PC A — Usuario A:** login → **Cajas** → abrir **Caja 1** → **/pos** (badge verde).
2. **PC B — Usuario B:** login → abrir **Caja 2** → **/pos**.
3. Cierre: cada uno cierra **su** sesión en **Cajas**.

## Turno — Web + Offline

1. Quien usa **web**: abre **su** caja antes del turno.
2. Quien usa **offline**: mismo usuario que activó la PC; **debe tener caja abierta** en el servidor antes de **sincronizar** ventas.
3. Nombre de caja en activación ≈ nombre en panel (`Caja 1` / `Caja 2`).

## Qué no hacer

- Dos usuarios en la misma sesión de navegador.
- Los dos abriendo la **misma** caja.
- Cobrar en web con “Sin caja abierta” (ahora bloqueado).
- Sincronizar offline sin haber abierto caja ese día.

## Datos históricos

No se modifican ventas pasadas. Solo se exige caja en **ventas nuevas** y en **sync** futuro.