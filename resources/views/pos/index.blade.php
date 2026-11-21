<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Punto de venta — POSMoon</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-x-hidden text-slate-900 lg:h-screen lg:overflow-hidden"
      :class="esDevolucion ? 'bg-amber-50' : 'bg-slate-100'"
      x-data="posApp()" x-init="init()" x-cloak>

    <div class="flex min-h-screen flex-col lg:h-full">

        {{-- Barra superior --}}
        <header class="flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2 text-white sm:px-4"
                :class="esDevolucion ? 'border-amber-800 bg-amber-950' : 'border-slate-200 bg-slate-900'">
            <div class="flex min-w-0 items-center gap-2 sm:gap-4">
                <a href="{{ route('dashboard') }}" class="flex shrink-0 items-center gap-2 text-sm text-slate-300 hover:text-white">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                    <span class="hidden sm:inline">Volver</span>
                </a>
                <h1 class="truncate text-sm font-bold tracking-tight sm:text-base"
                    x-text="esDevolucion ? 'Devolución X' : 'Punto de venta'"></h1>
                <span class="hidden rounded-full bg-slate-700 px-2.5 py-0.5 text-xs sm:inline">{{ $sucursal?->nombre ?? 'Sin sucursal' }}</span>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 text-xs">
                <span x-show="online" class="flex items-center gap-1.5 rounded-full bg-emerald-500/20 px-2.5 py-1 text-emerald-300">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> En línea
                </span>
                <span x-show="! online" class="flex items-center gap-1.5 rounded-full bg-red-500/20 px-2.5 py-1 text-red-300">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-red-400"></span> Sin conexión
                </span>
                <a x-show="! online" href="{{ route('descargas.index') }}"
                   class="hidden rounded-full bg-slate-700 px-2.5 py-1 text-slate-200 hover:bg-slate-600 sm:inline">
                    POSMoon Offline
                </a>
                <span x-show="pendientes.length" x-cloak
                      class="flex items-center gap-1.5 rounded-full bg-amber-500/20 px-2.5 py-1 text-amber-300"
                      x-text="pendientes.length + (pendientes.length === 1 ? ' venta por sincronizar' : ' ventas por sincronizar')"></span>
                @if ($sesionesAbiertas->count() > 1)
                    <select x-model.number="cajaSesionId" @change="cambiarCaja()"
                            class="rounded-full border-0 bg-emerald-500/20 px-2.5 py-1 text-xs text-emerald-300 focus:outline-none focus:ring-1 focus:ring-emerald-400">
                        @foreach ($sesionesAbiertas as $s)
                            <option value="{{ $s->id }}" class="text-slate-900">{{ $s->caja->nombre }}</option>
                        @endforeach
                    </select>
                @elseif ($sesionAbierta)
                    <span class="flex items-center gap-1.5 rounded-full bg-emerald-500/20 px-2.5 py-1 text-emerald-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                        {{ $sesionAbierta->caja->nombre }} abierta
                    </span>
                @else
                    <a href="{{ route('cajas.index') }}" class="flex items-center gap-1.5 rounded-full bg-amber-500/20 px-2.5 py-1 text-amber-300 hover:bg-amber-500/30">
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span>
                        Sin caja abierta
                    </a>
                @endif
                <span class="text-slate-400">{{ auth()->user()->name }}</span>
            </div>
        </header>

        <div x-show="! online" x-cloak
             class="border-b border-amber-300 bg-amber-50 px-4 py-2 text-center text-sm text-amber-900">
            No hay conexión. Para vender sin internet, usá
            <a href="{{ route('descargas.index') }}" class="font-semibold underline hover:text-amber-950">POSMoon Offline (escritorio)</a>.
        </div>

        <div class="flex min-h-0 flex-1 flex-col lg:flex-row">

            {{-- Columna izquierda: búsqueda + carrito --}}
            <main class="flex min-h-0 min-w-0 flex-1 flex-col p-3 sm:p-4">
                <div class="relative">
                    <input type="text" x-ref="buscador" x-model="busqueda"
                           @input="filtrar()" @keydown.enter.prevent="agregarPorEnter()"
                           @keydown.arrow-down.prevent="moverSeleccion(1)" @keydown.arrow-up.prevent="moverSeleccion(-1)"
                           @keydown.escape="sugerencias = []"
                           placeholder="Escaneá un código de barras o escribí el nombre del producto…"
                           autofocus autocomplete="off"
                           class="w-full rounded-xl border-2 border-slate-300 bg-white px-4 py-3 text-lg shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-100">

                    <div x-show="sugerencias.length" x-transition.opacity
                         class="absolute z-20 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl">
                        <template x-for="(prod, i) in sugerencias" :key="prod.id">
                            <button type="button" @click="agregar(prod)"
                                    :class="i === seleccion ? 'bg-indigo-50' : ''"
                                    class="flex w-full items-center justify-between px-4 py-2.5 text-left hover:bg-indigo-50">
                                <span>
                                    <span class="font-medium" x-text="prod.nombre"></span>
                                    <span class="ml-2 font-mono text-xs text-slate-400" x-text="prod.codigo"></span>
                                </span>
                                <span class="font-semibold text-indigo-600" x-text="fmt(precioDe(prod))"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <div class="mt-3 min-h-0 flex-1 overflow-x-auto overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-sm sm:mt-4">
                    <table class="min-w-[640px] w-full text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Producto</th>
                                <th class="w-32 px-2 py-3 text-center">Cantidad</th>
                                <th class="w-28 px-2 py-3 text-right">Precio</th>
                                <th class="w-28 px-2 py-3 text-right">Total</th>
                                <th class="w-12 px-2 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(item, idx) in carrito" :key="idx">
                                <tr>
                                    <td class="px-4 py-2">
                                        <template x-if="item.varios">
                                            <div>
                                                <input type="text" x-model="item.nombre"
                                                       class="w-full rounded-lg border border-slate-300 px-2 py-1 text-sm font-medium"
                                                       placeholder="Descripción (ej. pan, medialunas)">
                                                <p class="mt-0.5 font-mono text-[11px] text-slate-400" x-text="item.codigo"></p>
                                            </div>
                                        </template>
                                        <template x-if="! item.varios">
                                            <div>
                                                <p class="font-medium" x-text="item.nombre"></p>
                                                <p class="font-mono text-[11px] text-slate-400" x-text="item.codigo"></p>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="px-2 py-2">
                                        <div class="flex items-center justify-center gap-1">
                                            <button type="button" @click="cambiarCantidad(idx, -1)"
                                                    class="h-7 w-7 rounded-lg border border-slate-300 text-sm font-bold hover:bg-slate-100">−</button>
                                            {{-- text + borrador: permite tipar 0.080 / 0,080 sin que Alpine pise el campo --}}
                                            <input type="text" inputmode="decimal" autocomplete="off"
                                                   :value="item._cantEdit !== undefined ? item._cantEdit : item.cantidad"
                                                   @focus="item._cantEdit = String(item.cantidad); $event.target.select()"
                                                   @input="onCantidadInput(idx, $event.target.value)"
                                                   @blur="normalizarCantidad(idx, $event.target)"
                                                   class="w-20 rounded-lg border border-slate-300 px-1 py-1 text-center text-sm">
                                            <button type="button" @click="cambiarCantidad(idx, 1)"
                                                    class="h-7 w-7 rounded-lg border border-slate-300 text-sm font-bold hover:bg-slate-100">+</button>
                                        </div>
                                    </td>
                                    <td class="px-2 py-2 text-right">
                                        <input type="number" step="0.01" min="0" x-model.number="item.precio"
                                               class="w-24 rounded-lg border border-slate-300 px-2 py-1 text-right text-sm">
                                    </td>
                                    <td class="px-2 py-2 text-right font-semibold" x-text="fmt(item.cantidad * item.precio)"></td>
                                    <td class="px-2 py-2 text-center">
                                        <button type="button" @click="carrito.splice(idx, 1)"
                                                class="rounded-lg p-1 text-red-500 hover:bg-red-50">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="! carrito.length">
                                <td colspan="5" class="px-4 py-16 text-center text-slate-400">
                                    <p class="text-lg">El carrito está vacío</p>
                                    <p class="mt-1 text-sm">Escaneá un producto o buscalo por nombre</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </main>

            {{-- Columna derecha: cliente + totales + cobrar --}}
            <aside class="flex w-full shrink-0 flex-col gap-3 border-t border-slate-200 bg-white p-3 sm:p-4 lg:w-80 lg:border-l lg:border-t-0">
                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Comprobante</label>
                    <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1">
                        <button type="button" @click="esDevolucion = false"
                                class="rounded-md px-2 py-1.5 text-xs font-semibold"
                                :class="! esDevolucion ? 'bg-white text-slate-900 shadow' : 'text-slate-500 hover:text-slate-700'">
                            Venta
                        </button>
                        <button type="button" @click="esDevolucion = true"
                                class="rounded-md px-2 py-1.5 text-xs font-semibold"
                                :class="esDevolucion ? 'bg-amber-500 text-white shadow' : 'text-slate-500 hover:text-slate-700'">
                            Devolución X
                        </button>
                    </div>
                    <p class="mt-1 text-[11px] text-amber-700" x-show="esDevolucion" x-cloak>
                        Suma stock, egreso de caja, no va a AFIP.
                    </p>
                    <input type="number" min="1" x-show="esDevolucion" x-cloak x-model="ventaOrigenNumero"
                           placeholder="N° venta original (opcional)"
                           class="mt-2 w-full rounded-lg border border-amber-200 px-3 py-2 text-sm focus:border-amber-500 focus:outline-none">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Cliente</label>
                    <div class="relative" @click.outside="clienteMenu = false">
                        <div class="flex gap-1">
                            <input type="text" x-model="clienteBusqueda" @focus="clienteMenu = true" @input="clienteMenu = true"
                                   placeholder="Buscar cliente…"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                            @if ($puedeCrearCliente ?? false)
                                <button type="button" @click="modalCliente = true; errorCliente = ''"
                                        class="shrink-0 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 text-sm font-bold text-indigo-700 hover:bg-indigo-100"
                                        title="Nuevo cliente">+</button>
                            @endif
                        </div>
                        <div x-show="clienteMenu" x-cloak
                             class="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                            <button type="button" @click="elegirCliente('')"
                                    class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-50"
                                    :class="! clienteId && 'bg-indigo-50 font-medium'">Consumidor final</button>
                            <template x-for="c in clientesFiltrados()" :key="c.id">
                                <button type="button" @click="elegirCliente(c.id)"
                                        class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-50"
                                        :class="clienteId == c.id && 'bg-indigo-50 font-medium'">
                                    <span x-text="c.nombre + (c.documento ? ' (' + c.documento + ')' : '')"></span>
                                    <span class="ml-1 text-xs text-indigo-600"
                                          x-show="c.lista_precio_id"
                                          x-text="badgeLista(c.lista_precio_id)"></span>
                                </button>
                            </template>
                            <p class="px-3 py-2 text-xs text-slate-400" x-show="clientesFiltrados().length === 0">Sin resultados</p>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold uppercase tracking-wider text-slate-500">Lista de precios</label>
                    <select x-model="listaPrecioId" @change="recalcularPreciosCarrito()"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none">
                        <option value="">General (precio de venta del producto)</option>
                        <template x-for="l in listas" :key="l.id">
                            <option :value="String(l.id)" x-text="opcionLista(l)"></option>
                        </template>
                    </select>
                    <p class="mt-1 text-[11px] text-slate-500" x-text="ayudaLista()"></p>
                </div>

                <div class="mt-auto space-y-2 border-t border-slate-100 pt-3 text-sm">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal</span>
                        <span x-text="fmt(subtotal())"></span>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Descuento</span>
                            <button type="button" x-show="descuento > 0 || descuentoPorcentaje > 0" x-cloak
                                    @click="limpiarDescuento()"
                                    class="text-[11px] text-red-500 hover:underline">Quitar</button>
                        </div>
                        <div class="flex gap-2">
                            <label class="flex flex-1 items-center gap-1 rounded-lg border border-slate-300 px-2 py-1">
                                <span class="text-xs text-slate-500">%</span>
                                <input type="number" step="0.01" min="0" max="100" x-model.number="descuentoPorcentaje"
                                       @input="sincronizarDescuentoDesdePct()"
                                       class="w-full border-0 bg-transparent p-0 text-right text-sm focus:outline-none focus:ring-0">
                            </label>
                            <label class="flex flex-1 items-center gap-1 rounded-lg border border-slate-300 px-2 py-1">
                                <span class="text-xs text-slate-500">$</span>
                                <input type="number" step="0.01" min="0" x-model.number="descuento"
                                       @input="sincronizarDescuentoDesdeMonto()"
                                       class="w-full border-0 bg-transparent p-0 text-right text-sm focus:outline-none focus:ring-0">
                            </label>
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            <template x-for="pct in [5, 10, 15, 20]" :key="pct">
                                <button type="button" @click="aplicarDescuentoPct(pct)"
                                        class="rounded-md border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600 hover:border-indigo-300 hover:bg-indigo-50"
                                        :class="descuentoPorcentaje == pct && 'border-indigo-400 bg-indigo-50 text-indigo-700'"
                                        x-text="pct + '%'"></button>
                            </template>
                        </div>
                    </div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-2xl font-bold">
                        <span x-text="esDevolucion ? 'A DEVOLVER' : 'TOTAL'"></span>
                        <span :class="esDevolucion ? 'text-amber-600' : 'text-indigo-600'" x-text="fmt(total())"></span>
                    </div>
                </div>

                <p x-show="! cajaSesionId && carrito.length" x-cloak class="mb-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    Abrí tu caja en <a href="{{ route('cajas.index') }}" class="font-semibold underline">Comercial → Cajas</a> antes de cobrar.
                </p>
                <button type="button" @click="abrirPago()" :disabled="! carrito.length || ! cajaSesionId"
                        class="w-full rounded-xl py-4 text-lg font-bold text-white shadow-lg transition disabled:cursor-not-allowed disabled:bg-slate-300 disabled:shadow-none"
                        :class="esDevolucion ? 'bg-amber-600 shadow-amber-200 hover:bg-amber-700' : 'bg-indigo-600 shadow-indigo-200 hover:bg-indigo-700'"
                        x-text="esDevolucion ? 'DEVOLVER (F12)' : 'COBRAR (F12)'">
                </button>
                <button type="button" @click="vaciar()" x-show="carrito.length"
                        class="w-full rounded-xl border border-red-200 py-2 text-sm font-medium text-red-600 hover:bg-red-50">
                    Vaciar carrito
                </button>
            </aside>
        </div>
    </div>

    {{-- Modal de cobro --}}
    <div x-show="modalPago" x-transition.opacity
         class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/60 p-4"
         @keydown.escape.window="modalPago = false">
        <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl" @click.outside="modalPago = false">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-bold" x-text="esDevolucion ? 'Devolver' : 'Cobrar venta'"></h2>
                <div class="text-right">
                    <p class="text-xs text-slate-500" x-show="descuento > 0" x-cloak>
                        Subtotal <span x-text="fmt(subtotal())"></span>
                        − desc. <span x-text="fmt(descuento)"></span>
                        <span x-show="descuentoPorcentaje > 0" x-text="'(' + descuentoPorcentaje + '%)'"></span>
                    </p>
                    <p class="text-2xl font-bold" :class="esDevolucion ? 'text-amber-600' : 'text-indigo-600'" x-text="fmt(total())"></p>
                </div>
            </div>

            <div class="space-y-2">
                <template x-for="(pago, idx) in pagos" :key="idx">
                    <div class="flex items-center gap-2">
                        <select x-model.number="pago.medio_pago_id" @change="onCambioMedio(idx)"
                                class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <template x-for="m in mediosDisponibles()" :key="m.id">
                                <option :value="m.id" x-text="m.nombre + (m.recargo ? ' (' + (m.recargo > 0 ? '+' : '') + m.recargo + '%)' : '')"></option>
                            </template>
                        </select>
                        <input type="number" step="0.01" min="0" x-model.number="pago.importe"
                               class="w-32 rounded-lg border border-slate-300 px-3 py-2 text-right text-sm">
                        <button type="button" @click="pagos.splice(idx, 1)" x-show="pagos.length > 1"
                                class="rounded-lg p-1.5 text-red-500 hover:bg-red-50">✕</button>
                    </div>
                </template>
            </div>

            <button type="button" @click="agregarMedioPago()"
                    class="mt-2 text-sm text-indigo-600 hover:text-indigo-800">
                + Agregar otro medio de pago
            </button>

            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" x-show="requiereCliente()" x-cloak>
                Seleccioná un cliente en el panel lateral para vender en cuenta corriente.
            </p>

            <div class="mt-4 space-y-1 rounded-xl bg-slate-50 p-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">Pagos cargados</span>
                    <span class="font-semibold" x-text="fmt(sumaPagos())"></span>
                </div>
                <div class="flex justify-between" x-show="redondear(sumaPagos() - total()) !== 0">
                    <span class="text-slate-500" x-text="sumaPagos() < total() ? 'Falta' : 'Sobra'"></span>
                    <span class="font-semibold text-red-600" x-text="fmt(Math.abs(redondear(sumaPagos() - total())))"></span>
                </div>
                <div class="flex items-center justify-between border-t border-slate-200 pt-2">
                    <span class="text-slate-500" x-text="esDevolucion ? 'Devuelve con (efectivo)' : 'Paga con (efectivo)'"></span>
                    <input type="number" step="0.01" min="0" x-model.number="recibido"
                           class="w-28 rounded-lg border border-slate-300 px-2 py-1 text-right text-sm">
                </div>
                <div class="flex justify-between" x-show="recibido > 0">
                    <span class="font-semibold text-slate-700">Vuelto</span>
                    <span class="text-lg font-bold text-emerald-600" x-text="fmt(Math.max(0, redondear(recibido - total())))"></span>
                </div>
            </div>

            <p class="mt-2 text-sm text-red-600" x-show="errorPago" x-text="errorPago"></p>

            <div class="mt-4 flex gap-3">
                <button type="button" @click="modalPago = false"
                        class="flex-1 rounded-xl border border-slate-300 py-3 font-medium hover:bg-slate-50">
                    Cancelar
                </button>
                <button type="button" @click="confirmar()" :disabled="procesando"
                        class="flex-1 rounded-xl bg-emerald-600 py-3 font-bold text-white hover:bg-emerald-700 disabled:bg-slate-300">
                    <span x-show="! procesando">CONFIRMAR (Enter)</span>
                    <span x-show="procesando">Guardando…</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Aviso de venta confirmada --}}
    <div x-show="ventaOk" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white p-8 text-center shadow-2xl">
            <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full"
                 :class="ventaOk?.sin_conexion ? 'bg-amber-100' : 'bg-emerald-100'">
                <svg x-show="! ventaOk?.sin_conexion" class="h-9 w-9 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                <svg x-show="ventaOk?.sin_conexion" class="h-9 w-9 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21.75 12a9.75 9.75 0 11-19.5 0 9.75 9.75 0 0119.5 0z"/></svg>
            </div>
            <h2 class="text-xl font-bold" x-text="ventaOk?.sin_conexion
                ? 'Sin conexión'
                : (ventaOk?.es_devolucion ? 'Devolución registrada' : 'Venta registrada')"></h2>
            <p class="mt-1 text-slate-500" x-show="! ventaOk?.sin_conexion">Comprobante <span class="font-semibold" x-text="'#' + (ventaOk?.numero ?? '')"></span> · <span x-text="fmt(ventaOk?.total ?? 0)"></span></p>
            <p class="mt-3 text-sm text-amber-700" x-show="ventaOk?.sin_conexion">
                No hay conexión. Para vender sin internet, usá
                <a href="{{ route('descargas.index') }}" class="font-semibold underline">POSMoon Offline (escritorio)</a>.
            </p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                <button type="button" @click="imprimirTicket()" x-show="! ventaOk?.sin_conexion && ! ventaOk?.factura_url"
                        class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm font-medium hover:bg-slate-50">
                    Imprimir ticket
                </button>
                <button type="button" @click="facturarVenta()"
                        x-show="puedeFacturar && emisores.length && ! ventaOk?.sin_conexion && ! ventaOk?.facturada && ! ventaOk?.es_devolucion"
                        :disabled="facturando"
                        class="flex-1 rounded-xl border border-indigo-300 bg-indigo-50 py-2.5 text-sm font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-50">
                    <span x-show="! facturando">Facturar (AFIP)</span>
                    <span x-show="facturando">Autorizando…</span>
                </button>
                <a x-show="ventaOk?.factura_url" :href="ventaOk?.factura_url" target="_blank"
                   class="flex-1 rounded-xl border border-emerald-300 bg-emerald-50 py-2.5 text-center text-sm font-semibold text-emerald-700 hover:bg-emerald-100">
                    Ver factura
                </a>
                <a x-show="ventaOk?.ticket_fiscal_url" :href="(ventaOk?.ticket_fiscal_url ?? '') + '?print=1'" target="_blank"
                   class="flex-1 rounded-xl border border-slate-300 bg-white py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Ticket fiscal
                </a>
                    <button type="button" @click="ventaOk = null; $refs.buscador.focus()"
                        class="flex-1 rounded-xl bg-indigo-600 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">
                    <span x-text="ventaOk?.es_devolucion ? 'Nueva devolución (Esc)' : 'Nueva venta (Esc)'"></span>
                </button>
            </div>
            <p class="mt-3 text-xs text-red-600" x-show="errorFactura" x-text="errorFactura"></p>
            <ul class="mt-2 space-y-1 text-left text-xs text-red-600" x-show="observacionesAfip.length">
                <template x-for="(obs, i) in observacionesAfip" :key="i">
                    <li x-text="obs"></li>
                </template>
            </ul>
            <button type="button" x-show="observacionesAfip.length || errorFactura"
                    @click="explicarAfipIa()"
                    class="mt-2 text-xs font-medium text-indigo-600">
                Explicar con IA (1 uso)
            </button>
            <p class="mt-2 whitespace-pre-wrap text-left text-xs text-slate-600" x-show="explicacionAfip" x-text="explicacionAfip"></p>
            <p class="mt-2 text-xs text-emerald-700" x-show="ventaOk?.facturada" x-text="ventaOk?.factura_msg"></p>

            <div x-show="puedeFacturar && emisores.length && ! ventaOk?.sin_conexion && ! ventaOk?.facturada && ! ventaOk?.es_devolucion"
                 class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-left">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Facturar como</p>
                <label class="block text-xs text-slate-500">Razón social (emisor)</label>
                <select x-model.number="emisorId" @change="onEmisorChange()"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <template x-for="e in emisores" :key="e.id">
                        <option :value="e.id" x-text="e.nombre + ' · ' + e.cuit"></option>
                    </template>
                </select>
                <label class="block text-xs text-slate-500">Punto de venta</label>
                <select x-model.number="puntoVentaId"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <template x-for="pv in (emisorSeleccionado()?.puntos_venta ?? [])" :key="pv.id">
                        <option :value="pv.id"
                                x-text="'PV ' + String(pv.numero).padStart(4, '0') + (pv.descripcion ? ' — ' + pv.descripcion : '')"></option>
                    </template>
                </select>
                <label class="block text-xs text-slate-500">Tipo de factura</label>
                <select x-model.number="tipoComprobante" @change="onTipoFacturaChange()"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <template x-for="t in tiposFacturaDisponibles()" :key="t.codigo">
                        <option :value="t.codigo" x-text="t.label"></option>
                    </template>
                </select>

                <div x-show="tipoComprobante === 1" class="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                    <p class="text-xs font-semibold text-amber-800">Datos del receptor (Factura A)</p>
                    <label class="block text-xs text-slate-500">Razón social</label>
                    <input type="text" x-model="receptorNombre" placeholder="Razón social del cliente"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <label class="block text-xs text-slate-500">CUIT</label>
                    <input type="text" x-model="receptorCuit" placeholder="20123456789" maxlength="13"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <label class="block text-xs text-slate-500">Condición IVA</label>
                    <select x-model="receptorCondicion"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="RESPONSABLE_INSCRIPTO">Responsable Inscripto</option>
                        <option value="MONOTRIBUTO">Monotributo</option>
                        <option value="EXENTO">Exento</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal cobro QR Mercado Pago --}}
    <div x-show="modalQr" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/70 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 text-center shadow-2xl">
            <h2 class="text-lg font-bold">Pagá con Mercado Pago</h2>
            <p class="mt-1 text-sm text-slate-500">Escaneá el QR con la app de Mercado Pago</p>
            <p class="mt-2 text-2xl font-bold text-indigo-600" x-text="fmt(qrTotal)"></p>
            <div class="mx-auto mt-4 flex max-h-64 items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-white p-3"
                 x-html="qrSvg"></div>
            <p class="mt-3 text-sm text-slate-600" x-show="qrEsperando">Esperando confirmación del pago…</p>
            <p class="mt-3 text-sm text-red-600" x-show="errorQr" x-text="errorQr"></p>
            <div class="mt-4 flex gap-3">
                <button type="button" @click="cancelarQr()"
                        class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm font-medium hover:bg-slate-50">
                    Cancelar
                </button>
            </div>
        </div>
    </div>

    {{-- Producto a precio 0 (o códigos 1–10): pedir importe como demonew --}}
    <div x-show="modalVarios" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
         @keydown.escape.window="modalVarios && cerrarModalVarios()">
        <div class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl" @click.outside="cerrarModalVarios()">
            <h2 class="text-lg font-bold text-slate-800">Ingresá el importe</h2>
            <p class="mt-1 text-sm text-slate-500"
               x-text="(variosBorrador?.codigo ?? '') + ' — ' + (variosBorrador?.nombreCatalogo ?? '')"></p>
            <p class="mt-2 text-xs text-amber-700" x-show="! (variosBorrador?.precioCatalogo > 0)">
                Este producto no tiene precio de lista. Ingresá el importe para venderlo.
            </p>
            <label class="mt-4 block text-xs font-medium text-slate-600" x-show="variosBorrador?.editableNombre">
                Descripción
                <input type="text" x-model="variosBorrador.nombre" x-ref="variosNombre"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                       placeholder="Ej. pan, tortitas, medialunas">
            </label>
            <label class="mt-3 block text-xs font-medium text-slate-600">Importe unitario ($)
                <input type="number" step="0.01" min="0.01" x-model.number="variosBorrador.precio" x-ref="variosImporte"
                       @keydown.enter.prevent="confirmarVarios()"
                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-right">
            </label>
            <div class="mt-5 flex gap-2">
                <button type="button" @click="cerrarModalVarios()"
                        class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm font-medium text-slate-700">Cancelar</button>
                <button type="button" @click="confirmarVarios()"
                        class="flex-1 rounded-xl bg-indigo-600 py-2.5 text-sm font-bold text-white">Agregar</button>
            </div>
        </div>
    </div>

    {{-- Modal alta rápida de cliente --}}
    <div x-show="modalCliente" x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl" @click.outside="modalCliente = false">
            <h2 class="mb-4 text-lg font-bold">Nuevo cliente</h2>
            <div class="space-y-3 text-sm">
                <input type="text" x-model="nuevoCliente.nombre" placeholder="Nombre / razón social *"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2">
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="nuevoCliente.tipo_documento" class="rounded-lg border border-slate-300 px-3 py-2">
                        <option value="DNI">DNI</option>
                        <option value="CUIT">CUIT</option>
                        <option value="CUIL">CUIL</option>
                        <option value="OTRO">OTRO</option>
                    </select>
                    <input type="text" x-model="nuevoCliente.documento" placeholder="Documento"
                           class="rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <select x-model="nuevoCliente.condicion_iva" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    <option value="CONSUMIDOR_FINAL">Consumidor final</option>
                    <option value="RESPONSABLE_INSCRIPTO">Responsable Inscripto</option>
                    <option value="MONOTRIBUTO">Monotributo</option>
                    <option value="EXENTO">Exento</option>
                </select>
                <input type="text" x-model="nuevoCliente.telefono" placeholder="Teléfono"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2">
            </div>
            <p class="mt-2 text-xs text-red-600" x-show="errorCliente" x-text="errorCliente"></p>
            <div class="mt-4 flex gap-3">
                <button type="button" @click="modalCliente = false"
                        class="flex-1 rounded-xl border border-slate-300 py-2.5 text-sm">Cancelar</button>
                <button type="button" @click="guardarCliente()" :disabled="guardandoCliente"
                        class="flex-1 rounded-xl bg-indigo-600 py-2.5 text-sm font-bold text-white disabled:opacity-50">
                    Guardar
                </button>
            </div>
        </div>
    </div>

    <script>
        function posApp() {
            return {
                productos: [], clientes: [], listas: [], medios: [], emisores: [], balanzas_formatos: [],
                mercadopagoQr: false, puedeFacturar: @json($puedeFacturar ?? false),
                emisorId: null, puntoVentaId: null, tipoComprobante: 6,
                receptorNombre: '', receptorCuit: '', receptorCondicion: 'RESPONSABLE_INSCRIPTO',
                carrito: [], busqueda: '', sugerencias: [], seleccion: 0,
                clienteId: '', clienteBusqueda: '', clienteMenu: false,
                listaPrecioId: '',
                descuento: 0,
                descuentoPorcentaje: 0,
                esDevolucion: false,
                ventaOrigenNumero: '',
                modalPago: false, pagos: [], recibido: 0, errorPago: '',
                modalQr: false, qrSvg: '', qrReferencia: '', qrTotal: 0, qrEsperando: false,
                qrPollTimer: null, errorQr: '',
                modalCliente: false, guardandoCliente: false, errorCliente: '',
                nuevoCliente: { nombre: '', tipo_documento: 'DNI', documento: '', condicion_iva: 'CONSUMIDOR_FINAL', telefono: '' },
                modalVarios: false,
                variosBorrador: {
                    codigo: '', nombreCatalogo: '', nombre: '', precio: null,
                    producto: null, precioCatalogo: 0, editableNombre: false,
                },
                variosCantidadPendiente: 1,
                procesando: false, ventaOk: null, facturando: false, errorFactura: '', observacionesAfip: [], explicacionAfip: '',
                online: navigator.onLine, pendientes: [], sincronizando: false,
                sucursalId: {{ $sucursal?->id ?? 'null' }},
                cajaSesionId: {{ $sesionAbierta?->id ?? 'null' }},
                presupuestoId: {{ $presupuesto?->id ?? 'null' }},

                async init() {
                    window.addEventListener('keydown', (e) => {
                        if (e.key === 'F12') { e.preventDefault(); if (this.carrito.length && this.cajaSesionId) this.abrirPago(); }
                        if (e.key === 'Enter' && this.modalPago && ! this.procesando) { e.preventDefault(); this.confirmar(); }
                        if (e.key === 'Escape' && this.ventaOk) { this.ventaOk = null; this.$refs.buscador.focus(); }
                    });

                    this.$watch('carrito', () => {
                        if (Number(this.descuentoPorcentaje) > 0) this.sincronizarDescuentoDesdePct();
                    });

                    // Modo offline: service worker + cola de ventas pendientes
                    if ('serviceWorker' in navigator) {
                        navigator.serviceWorker.register('/sw.js').catch(() => {});
                    }
                    this.pendientes = JSON.parse(localStorage.getItem('pos_pendientes') ?? '[]');
                    window.addEventListener('online', () => { this.online = true; this.sincronizar(); });
                    window.addEventListener('offline', () => { this.online = false; });
                    setInterval(() => this.sincronizar(), 30000);
                    this.sincronizar();

                    try {
                        const res = await fetch('{{ route('pos.catalogo') }}', { headers: { 'Accept': 'application/json' } });
                        const data = await res.json();
                        Object.assign(this, data);
                        this.filtrarMediosQr();
                        if (this.emisores?.length) {
                            this.emisorId = this.emisores[0].id;
                            this.puntoVentaId = this.emisores[0].puntos_venta?.[0]?.id ?? null;
                            this.tipoComprobante = this.tiposFacturaDisponibles()[0]?.codigo ?? 6;
                        }
                        localStorage.setItem('pos_catalogo', JSON.stringify(data));
                    } catch {
                        // Sin conexión: usar el último catálogo conocido
                        const cache = localStorage.getItem('pos_catalogo');
                        if (cache) Object.assign(this, JSON.parse(cache));
                        this.filtrarMediosQr();
                    }

                    @if ($presupuesto)
                        // Carrito precargado desde el presupuesto #{{ $presupuesto->numero }}
                        this.carrito = @json($presupuestoItems);
                        this.clienteId = '{{ $presupuesto->cliente_id ?? '' }}';
                        this.syncClienteBusqueda();
                    @endif
                },

                filtrarMediosQr() {
                    if (this.mercadopagoQr || ! Array.isArray(this.medios)) {
                        return;
                    }
                    this.medios = this.medios.filter(m => m.tipo !== 'qr');
                },

                mediosDisponibles() {
                    if (! this.esDevolucion) {
                        return this.medios;
                    }
                    return this.medios.filter(m => m.tipo !== 'qr');
                },

                syncClienteBusqueda() {
                    if (! this.clienteId) {
                        this.clienteBusqueda = '';
                        return;
                    }
                    const c = this.clientes.find(c => c.id == this.clienteId);
                    this.clienteBusqueda = c ? (c.nombre + (c.documento ? ' (' + c.documento + ')' : '')) : '';
                },

                clientesFiltrados() {
                    const raw = (this.clienteBusqueda || '').trim().toLowerCase();
                    if (! raw || (this.clienteId && this.clienteBusqueda === this.etiquetaCliente(this.clienteId))) {
                        return this.clientes.slice(0, 40);
                    }
                    const tokens = raw.split(/\s+/).filter(Boolean);
                    return this.clientes
                        .filter(c => {
                            const hay = ((c.nombre || '') + ' ' + (c.documento || '')).toLowerCase();
                            return tokens.every(t => hay.includes(t));
                        })
                        .slice(0, 40);
                },

                etiquetaCliente(id) {
                    const c = this.clientes.find(c => c.id == id);
                    return c ? (c.nombre + (c.documento ? ' (' + c.documento + ')' : '')) : '';
                },

                badgeLista(listaId) {
                    const l = this.listas.find(x => Number(x.id) === Number(listaId));
                    if (! l) return '';
                    return '(' + l.nombre + ')';
                },

                opcionLista(l) {
                    if (l.base === 'compra') {
                        const pct = Number(l.porcentaje) || 0;
                        if (pct === 0) return l.nombre + ' — al costo';
                        return l.nombre + ' — costo ' + (pct > 0 ? '+' : '') + pct + '%';
                    }
                    const pct = Number(l.porcentaje) || 0;
                    return l.nombre + ' — venta ' + (pct > 0 ? '+' : '') + pct + '%';
                },

                ayudaLista() {
                    const lista = this.listaActiva();
                    if (! lista) {
                        return 'Sin lista: se usa el precio de venta cargado en el producto.';
                    }
                    if (lista.base === 'compra') {
                        const pct = Number(lista.porcentaje) || 0;
                        if (pct === 0) return 'Cada ítem se cobra al precio de costo del producto.';
                        return 'Cada ítem = costo del producto ' + (pct > 0 ? '+' : '') + pct + '%.';
                    }
                    const pct = Number(lista.porcentaje) || 0;
                    if (pct === 0) return 'Misma base que el precio de venta (sin ajuste).';
                    return 'Cada ítem = precio de venta ' + (pct > 0 ? '+' : '') + pct + '%.';
                },

                elegirCliente(id) {
                    this.clienteId = id ? String(id) : '';
                    this.syncClienteBusqueda();
                    this.clienteMenu = false;
                    this.errorPago = '';
                    const c = this.clientes.find(x => x.id == this.clienteId);
                    this.listaPrecioId = c?.lista_precio_id ? String(c.lista_precio_id) : '';
                    this.recalcularPreciosCarrito();
                },

                recalcularPreciosCarrito() {
                    if (! this.carrito.length) return;
                    for (const item of this.carrito) {
                        // Varios (códigos 1–10): el importe lo tipó el cajero; no pisar.
                        if (item.varios) continue;
                        const prod = this.productos.find(p => Number(p.id) === Number(item.producto_id));
                        if (prod) {
                            item.precio = this.precioDe(prod);
                        }
                    }
                    if (Number(this.descuentoPorcentaje) > 0) this.sincronizarDescuentoDesdePct();
                },

                aplicarDescuentoPct(pct) {
                    this.descuentoPorcentaje = pct;
                    this.sincronizarDescuentoDesdePct();
                },

                sincronizarDescuentoDesdePct() {
                    const pct = Math.max(0, Math.min(100, Number(this.descuentoPorcentaje) || 0));
                    this.descuentoPorcentaje = pct;
                    const sub = this.subtotal();
                    this.descuento = this.redondear(sub * pct / 100);
                },

                sincronizarDescuentoDesdeMonto() {
                    const sub = this.subtotal();
                    let monto = Math.max(0, Number(this.descuento) || 0);
                    if (sub > 0 && monto > sub) monto = sub;
                    this.descuento = this.redondear(monto);
                    this.descuentoPorcentaje = sub > 0 ? this.redondear(100 * monto / sub) : 0;
                },

                limpiarDescuento() {
                    this.descuento = 0;
                    this.descuentoPorcentaje = 0;
                },

                async cambiarCaja() {
                    try {
                        await fetch('{{ route('pos.caja') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({ caja_sesion_id: this.cajaSesionId }),
                        });
                    } catch { /* ignore */ }
                },

                async guardarCliente() {
                    if (! this.nuevoCliente.nombre?.trim()) {
                        this.errorCliente = 'El nombre es obligatorio.';
                        return;
                    }
                    this.guardandoCliente = true;
                    this.errorCliente = '';
                    try {
                        const res = await fetch('{{ route('pos.clientes.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify(this.nuevoCliente),
                        });
                        const data = await res.json();
                        if (! res.ok) {
                            this.errorCliente = data.message ?? (data.errors ? Object.values(data.errors).flat().join(' ') : 'No se pudo crear.');
                            return;
                        }
                        this.clientes.push(data);
                        this.clientes.sort((a, b) => a.nombre.localeCompare(b.nombre));
                        this.elegirCliente(data.id);
                        this.modalCliente = false;
                        this.nuevoCliente = { nombre: '', tipo_documento: 'DNI', documento: '', condicion_iva: 'CONSUMIDOR_FINAL', telefono: '' };
                    } catch {
                        this.errorCliente = 'Error de conexión.';
                    } finally {
                        this.guardandoCliente = false;
                    }
                },

                guardarPendientes() {
                    localStorage.setItem('pos_pendientes', JSON.stringify(this.pendientes));
                },

                async enviarVenta(payload) {
                    const res = await fetch('{{ route('pos.guardar') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify(payload),
                    });
                    return res;
                },

                async sincronizar() {
                    if (this.sincronizando || ! navigator.onLine || ! this.pendientes.length) return;
                    this.sincronizando = true;
                    try {
                        const restantes = [];
                        for (const payload of this.pendientes) {
                            try {
                                const res = await this.enviarVenta({ ...payload, origen: 'offline' });
                                // 422 = inválida (no se reintenta); otros errores se reintentan
                                if (! res.ok && res.status !== 422) restantes.push(payload);
                            } catch {
                                restantes.push(payload);
                            }
                        }
                        this.pendientes = restantes;
                        this.guardarPendientes();
                    } finally {
                        this.sincronizando = false;
                    }
                },

                listaActiva() {
                    if (! this.listaPrecioId) return null;
                    return this.listas.find(l => Number(l.id) === Number(this.listaPrecioId)) ?? null;
                },

                precioDe(prod) {
                    const lista = this.listaActiva();
                    const base = (lista && lista.base === 'compra')
                        ? (Number(prod.precio_compra) || 0)
                        : (Number(prod.precio) || 0);
                    const precio = lista ? base * (1 + (Number(lista.porcentaje) || 0) / 100) : base;
                    return Math.round(precio * 100) / 100;
                },

                filtrar() {
                    const raw = this.busqueda.trim().toLowerCase();
                    this.seleccion = 0;
                    if (raw.length < 2) { this.sugerencias = []; return; }
                    const tokens = raw.split(/\s+/).filter(Boolean);
                    const scored = [];
                    for (const p of this.productos) {
                        const codigo = (p.codigo || '').toLowerCase();
                        const nombre = (p.nombre || '').toLowerCase();
                        const haystack = codigo + ' ' + nombre;
                        if (! tokens.every(t => haystack.includes(t))) continue;
                        let score = 3;
                        if (codigo === raw) score = 0;
                        else if (codigo.startsWith(raw) || tokens.every(t => codigo.includes(t))) score = 1;
                        else if (nombre.startsWith(raw)) score = 2;
                        scored.push({ p, score });
                    }
                    scored.sort((a, b) => a.score - b.score || a.p.nombre.localeCompare(b.p.nombre));
                    this.sugerencias = scored.slice(0, 8).map(x => x.p);
                },

                moverSeleccion(dir) {
                    if (! this.sugerencias.length) return;
                    this.seleccion = (this.seleccion + dir + this.sugerencias.length) % this.sugerencias.length;
                },

                interpretarCodigoBalanza(codigo, cantidadManual) {
                    const formatos = this.balanzas_formatos || [];
                    if (! codigo || ! formatos.length) return null;
                    const codigoStr = String(codigo);
                    let mejor = null;
                    for (const cfg of formatos) {
                        if (! cfg?.prefijo) continue;
                        const pref = String(cfg.prefijo);
                        if (! codigoStr.startsWith(pref)) continue;
                        if (cfg.longitud_min && codigoStr.length < cfg.longitud_min) continue;
                        if (cfg.longitud_max && codigoStr.length > cfg.longitud_max) continue;
                        if (! mejor || String(mejor.prefijo).length < pref.length) mejor = cfg;
                    }
                    if (! mejor) return null;

                    const posProd = parseInt(mejor.pos_producto, 10) || 0;
                    const lenProd = parseInt(mejor.longitud_producto, 10) || 0;
                    if (lenProd <= 0) return null;
                    const idProducto = codigoStr.substr(posProd, lenProd);

                    const modo = mejor.modo_cantidad || 'ninguno';
                    let cantidad = 0;
                    if (modo === 'peso') {
                        const posCant = mejor.pos_cantidad;
                        const lenCant = mejor.longitud_cantidad;
                        if (posCant === null || posCant === undefined || ! lenCant) return null;
                        const bruto = codigoStr.substr(parseInt(posCant, 10), parseInt(lenCant, 10));
                        const num = parseFloat(bruto) || 0;
                        let divisor = parseFloat(mejor.factor_divisor) || 1;
                        if (! divisor) divisor = 1;
                        cantidad = num / divisor;
                    } else if (modo === 'unidad') {
                        const fija = parseFloat(mejor.cantidad_fija);
                        cantidad = (fija && fija > 0) ? fija : 1;
                    } else {
                        cantidad = parseFloat(cantidadManual) || 1;
                    }
                    if (! cantidad || cantidad <= 0) cantidad = 1;

                    return { idProducto, cantidad };
                },

                buscarPorCodigoProducto(codigoProd) {
                    // Igual demonew: match exacto de codigo (32 ≠ 0032 ≠ 00032)
                    const raw = String(codigoProd ?? '').trim();
                    if (! raw) return null;

                    let p = this.productos.find(x => String(x.codigo) === raw);
                    if (p) return p;

                    // Si el PLU vino con ceros a la izquierda, probar sin ellos (solo exacto)
                    const stripped = raw.replace(/^0+/, '') || '0';
                    if (stripped !== raw) {
                        p = this.productos.find(x => String(x.codigo) === stripped);
                        if (p) return p;
                    }

                    return this.productos.find(x => String(x.codigo).toLowerCase() === raw.toLowerCase()) || null;
                },

                agregarPorEnter() {
                    const q = this.busqueda.trim();
                    if (! q) return;

                    // cantidad*codigo (ej. 2*65 o 0.080*65)
                    const mult = q.match(/^(\d+(?:[.,]\d+)?)\s*[\*xX]\s*(.+)$/);
                    if (mult) {
                        const cant = this.parseCantidad?.(mult[1]) ?? Number(String(mult[1]).replace(',', '.'));
                        const prod = this.buscarPorCodigoProducto(mult[2].trim());
                        if (prod && cant > 0) {
                            this.agregar(prod, cant);
                            return;
                        }
                    }

                    // Formatos de balanza del cliente (igual demonew / balanzas_formatos)
                    const parsed = this.interpretarCodigoBalanza(q, 1);
                    if (parsed?.idProducto) {
                        const producto = this.buscarPorCodigoProducto(parsed.idProducto);
                        if (producto) {
                            const cant = Math.round(parsed.cantidad * 1000) / 1000;
                            if (! this.precioDe(producto) || this.precioDe(producto) <= 0) {
                                this.abrirModalVarios(producto, cant);
                                return;
                            }
                            this.pushItemCarrito(producto, cant, this.precioDe(producto), producto.nombre, false);
                            // conservar código escaneado en la línea
                            this.carrito[this.carrito.length - 1].codigo = q;
                            this.carrito[this.carrito.length - 1].pesable = true;
                            return;
                        }
                    }

                    // Fallback EAN-13 genérico: 2 + PLU(5) + gramos(5) + digito
                    if (/^2\d{12}$/.test(q)) {
                        const plu = q.slice(1, 6);
                        const gramos = parseInt(q.slice(6, 11), 10);
                        const producto = this.buscarPorCodigoProducto(plu)
                            || this.productos.find(p => p.pesable && (p.codigo === plu || p.codigo === String(parseInt(plu, 10))));
                        if (producto && gramos > 0) {
                            const cant = gramos / 1000;
                            if (! this.precioDe(producto) || this.precioDe(producto) <= 0) {
                                this.abrirModalVarios(producto, cant);
                                return;
                            }
                            this.pushItemCarrito(producto, cant, this.precioDe(producto), producto.nombre, false);
                            this.carrito[this.carrito.length - 1].codigo = q;
                            this.carrito[this.carrito.length - 1].pesable = true;
                            return;
                        }
                    }

                    const exacto = this.productos.find(p => p.codigo.toLowerCase() === q.toLowerCase());
                    if (exacto) { this.agregar(exacto); return; }
                    if (this.sugerencias.length) this.agregar(this.sugerencias[this.seleccion]);
                },

                parseCantidad(raw) {
                    if (raw === null || raw === undefined) return null;
                    let s = String(raw).trim().replace(/\s/g, '');
                    if (s === '' || s === '.' || s === ',' || s === '-') return null;
                    // es-AR: 0,080 o 1.234,5 → punto decimal
                    if (s.includes(',') && s.includes('.')) {
                        s = s.replace(/\./g, '').replace(',', '.');
                    } else if (s.includes(',')) {
                        s = s.replace(',', '.');
                    }
                    const n = Number(s);
                    return Number.isFinite(n) ? n : null;
                },

                onCantidadInput(idx, raw) {
                    this.carrito[idx]._cantEdit = raw;
                    const n = this.parseCantidad(raw);
                    if (n !== null && n >= 0) {
                        this.carrito[idx].cantidad = n;
                    }
                },

                normalizarCantidad(idx, el) {
                    const raw = el?.value ?? this.carrito[idx]._cantEdit ?? this.carrito[idx].cantidad;
                    const n = this.parseCantidad(raw);
                    const valor = (n !== null && n > 0) ? Math.round(n * 1000) / 1000 : 0.001;
                    this.carrito[idx].cantidad = valor;
                    delete this.carrito[idx]._cantEdit;
                    if (el) el.value = String(valor);
                },

                agregar(prod, cantidad = 1) {
                    const cant = Math.max(0.001, Math.round((Number(cantidad) || 1) * 1000) / 1000);
                    const precio = this.precioDe(prod);
                    const reservado = this.esCodigoReservado(prod);

                    // demonew: cualquier producto a precio 0 pide importe en modal (no se vende a $0)
                    if (! precio || precio <= 0) {
                        this.abrirModalVarios(prod, cant, { editableNombre: reservado });
                        return;
                    }

                    // Códigos 1–10: siempre línea nueva + descripción editable
                    if (reservado) {
                        this.pushItemCarrito(prod, cant, precio, prod.nombre, true);
                        return;
                    }

                    const existente = this.carrito.find(i => i.producto_id === prod.id && ! i.varios);
                    if (existente && ! prod.pesable) {
                        existente.cantidad = Math.round((Number(existente.cantidad) + cant) * 1000) / 1000;
                        existente.precio = precio;
                    } else {
                        this.pushItemCarrito(prod, cant, precio, prod.nombre, false);
                    }
                    this.busqueda = '';
                    this.sugerencias = [];
                    this.$refs.buscador.focus();
                },

                /** Códigos 1–10 reservados (igual demonew) para productos sin barra. */
                esCodigoReservado(prod) {
                    const c = String(prod?.codigo ?? '').trim();
                    return /^(?:[1-9]|10)$/.test(c);
                },

                pushItemCarrito(prod, cantidad, precio, nombre, varios) {
                    this.carrito.push({
                        producto_id: prod.id,
                        codigo: prod.codigo,
                        nombre: nombre || prod.nombre,
                        cantidad,
                        precio: Number(precio) || 0,
                        iva: prod.iva,
                        pesable: !! prod.pesable,
                        varios: !! varios,
                    });
                    this.busqueda = '';
                    this.sugerencias = [];
                    this.$nextTick(() => this.$refs.buscador?.focus());
                },

                abrirModalVarios(prod, cantidad = 1, opts = {}) {
                    const reservado = this.esCodigoReservado(prod);
                    this.variosCantidadPendiente = cantidad;
                    this.variosBorrador = {
                        producto: prod,
                        codigo: prod.codigo,
                        nombreCatalogo: prod.nombre,
                        nombre: prod.nombre,
                        precio: null,
                        precioCatalogo: this.precioDe(prod),
                        editableNombre: opts.editableNombre ?? reservado,
                    };
                    this.modalVarios = true;
                    this.busqueda = '';
                    this.sugerencias = [];
                    this.$nextTick(() => this.$refs.variosImporte?.focus());
                },

                cerrarModalVarios() {
                    this.modalVarios = false;
                    this.variosBorrador = {
                        codigo: '', nombreCatalogo: '', nombre: '', precio: null,
                        producto: null, precioCatalogo: 0, editableNombre: false,
                    };
                    this.$nextTick(() => this.$refs.buscador?.focus());
                },

                confirmarVarios() {
                    const b = this.variosBorrador;
                    if (! b?.producto) return;
                    const precio = Number(b.precio);
                    if (! Number.isFinite(precio) || precio <= 0) {
                        this.$refs.variosImporte?.focus();
                        return;
                    }
                    const nombre = String(b.nombre || b.nombreCatalogo || b.producto.nombre).trim()
                        || b.producto.nombre;
                    const varios = !! b.editableNombre;
                    this.pushItemCarrito(
                        b.producto,
                        this.variosCantidadPendiente || 1,
                        precio,
                        nombre,
                        varios,
                    );
                    this.cerrarModalVarios();
                },

                cambiarCantidad(idx, dir) {
                    const item = this.carrito[idx];
                    const paso = item.pesable ? 0.01 : 1;
                    item.cantidad = Math.max(0.001, Math.round((Number(item.cantidad) + dir * paso) * 1000) / 1000);
                },

                redondear(n) { return Math.round(n * 100) / 100; },
                subtotal() { return this.redondear(this.carrito.reduce((s, i) => s + i.cantidad * i.precio, 0)); },
                total() {
                    const desc = Math.min(this.subtotal(), Math.max(0, Number(this.descuento) || 0));
                    return Math.max(0, this.redondear(this.subtotal() - desc));
                },
                sumaPagos() { return this.redondear(this.pagos.reduce((s, p) => s + (p.importe || 0), 0)); },
                fmt(n) { return '$ ' + (n ?? 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },

                medioPorId(id) {
                    return this.medios.find(m => Number(m.id) === Number(id));
                },

                emisorSeleccionado() {
                    return this.emisores.find(e => Number(e.id) === Number(this.emisorId));
                },

                onEmisorChange() {
                    const e = this.emisorSeleccionado();
                    this.puntoVentaId = e?.puntos_venta?.[0]?.id ?? null;
                    const tipos = this.tiposFacturaDisponibles();
                    if (! tipos.some(t => t.codigo === this.tipoComprobante)) {
                        this.tipoComprobante = tipos[0]?.codigo ?? 6;
                    }
                    this.onTipoFacturaChange();
                },

                tiposFacturaDisponibles() {
                    const codigos = this.emisorSeleccionado()?.tipos_comprobante ?? [6, 1];
                    const labels = { 1: 'Factura A', 6: 'Factura B', 11: 'Factura C' };
                    return codigos.map(c => ({ codigo: c, label: labels[c] ?? `Tipo ${c}` }));
                },

                onTipoFacturaChange() {
                    if (Number(this.tipoComprobante) !== 1) return;
                    const c = this.clientes.find(c => c.id == this.ventaOk?.cliente_id)
                        || this.clientes.find(c => c.id == this.clienteId);
                    if (c) {
                        if (! this.receptorNombre) this.receptorNombre = c.nombre || '';
                        const doc = String(c.documento || '').replace(/\D/g, '');
                        if (! this.receptorCuit && doc.length === 11) this.receptorCuit = doc;
                        if (c.condicion_iva && c.condicion_iva !== 'CONSUMIDOR_FINAL') {
                            this.receptorCondicion = c.condicion_iva;
                        }
                    }
                },

                medioEfectivo() {
                    return this.medios.find(m => m.tipo === 'efectivo') ?? this.medios[0];
                },

                requiereCliente() {
                    return this.pagos.some(p => this.medioPorId(p.medio_pago_id)?.tipo === 'cuenta_corriente') && ! this.clienteId;
                },

                usaQrMercadoPago() {
                    // Solo el flujo de cobro MP: requiere medio tipo qr Y credenciales en el servidor.
                    return this.mercadopagoQr
                        && this.pagos.some(p => this.medioPorId(p.medio_pago_id)?.tipo === 'qr');
                },

                importeQr() {
                    return this.redondear(this.pagos
                        .filter(p => this.medioPorId(p.medio_pago_id)?.tipo === 'qr')
                        .reduce((s, p) => s + (p.importe || 0), 0));
                },

                onCambioMedio(idx) {
                    this.errorPago = '';
                    const medio = this.medioPorId(this.pagos[idx].medio_pago_id);
                    if (medio?.tipo === 'cuenta_corriente' && ! this.clienteId) {
                        this.errorPago = 'Seleccioná un cliente para vender en cuenta corriente.';
                    }
                },

                agregarMedioPago() {
                    const efectivo = this.medioEfectivo();
                    const medios = this.mediosDisponibles();
                    this.pagos.push({
                        medio_pago_id: efectivo?.id ?? medios[0]?.id,
                        importe: Math.max(0, this.redondear(this.total() - this.sumaPagos())),
                    });
                },

                parsearError(res, data) {
                    if (data?.errors) {
                        return Object.values(data.errors).flat().join(' ');
                    }
                    return data?.message ?? 'Error al guardar la venta.';
                },

                abrirPago() {
                    if (! this.cajaSesionId) {
                        alert('Abrí tu caja en Comercial → Cajas antes de cobrar.');
                        return;
                    }
                    const sinPrecio = this.carrito.findIndex(i => ! (Number(i.precio) > 0));
                    if (sinPrecio >= 0) {
                        alert('Hay productos sin precio. Ingresá un importe mayor a 0 en cada ítem.');
                        return;
                    }
                    const efectivo = this.medioEfectivo();
                    const medios = this.mediosDisponibles();
                    this.pagos = [{ medio_pago_id: efectivo?.id ?? medios[0]?.id, importe: this.total() }];
                    this.recibido = 0;
                    this.errorPago = '';
                    this.modalPago = true;
                },

                vaciar() {
                    if (confirm('¿Vaciar el carrito?')) {
                        this.carrito = [];
                        this.limpiarDescuento();
                        this.$refs.buscador.focus();
                    }
                },

                async confirmar() {
                    if (! this.cajaSesionId) {
                        this.errorPago = 'Abrí tu caja en Comercial → Cajas antes de cobrar.';
                        return;
                    }
                    if (this.requiereCliente()) {
                        this.errorPago = 'Para cuenta corriente tenés que seleccionar un cliente.';
                        return;
                    }
                    if (this.redondear(this.sumaPagos() - this.total()) !== 0) {
                        this.errorPago = 'La suma de los pagos tiene que coincidir con el total.';
                        return;
                    }
                    if (this.esDevolucion && this.usaQrMercadoPago()) {
                        this.errorPago = 'La Devolución X no admite cobro por QR.';
                        return;
                    }
                    if (this.usaQrMercadoPago()) {
                        await this.iniciarCobroQr();
                        return;
                    }
                    await this.registrarVenta();
                },

                armarPayload() {
                    return {
                        uuid: crypto.randomUUID(),
                        presupuesto_id: this.presupuestoId,
                        sucursal_id: this.sucursalId,
                        caja_sesion_id: this.cajaSesionId,
                        cliente_id: this.clienteId ? Number(this.clienteId) : null,
                        descuento: this.descuento || 0,
                        tipo: this.esDevolucion ? 'devolucion' : 'venta',
                        es_devolucion: this.esDevolucion,
                        venta_origen_numero: this.esDevolucion && this.ventaOrigenNumero
                            ? Number(this.ventaOrigenNumero) : null,
                        // Fecha: la define el servidor (APP_TIMEZONE). Evita UTC de toISOString().
                        origen: 'pos',
                        items: this.carrito.map(i => ({
                            producto_id: i.producto_id,
                            descripcion: i.nombre,
                            cantidad: i.cantidad,
                            precio_unitario: i.precio,
                            alicuota_iva: i.iva,
                        })),
                        pagos: this.pagos.filter(p => p.importe > 0),
                    };
                },

                async registrarVenta() {
                    this.procesando = true;
                    this.errorPago = '';
                    const payload = this.armarPayload();

                    try {
                        const res = await this.enviarVenta(payload);
                        const data = await res.json();
                        if (! res.ok) {
                            this.errorPago = this.parsearError(res, data);
                            return;
                        }
                        this.ventaOk = data;
                        this.receptorNombre = '';
                        this.receptorCuit = '';
                        this.receptorCondicion = 'RESPONSABLE_INSCRIPTO';
                        this.tipoComprobante = this.tiposFacturaDisponibles()[0]?.codigo ?? 6;
                        this.onTipoFacturaChange();
                        this.finalizarVenta();
                    } catch {
                        if (! navigator.onLine) {
                            this.errorPago = 'No hay conexión. Para vender sin internet, usá POSMoon Offline (escritorio).';
                            return;
                        }
                        this.errorPago = 'No se pudo registrar la venta. Reintentá en unos segundos.';
                    } finally {
                        this.procesando = false;
                    }
                },

                async iniciarCobroQr() {
                    if (! this.mercadopagoQr) {
                        // Sin MP configurado el medio QR no debería estar en la lista; registrar como venta normal.
                        await this.registrarVenta();
                        return;
                    }
                    this.procesando = true;
                    this.errorPago = '';
                    this.errorQr = '';
                    const referencia = crypto.randomUUID();
                    const totalQr = this.importeQr() || this.total();

                    try {
                        const res = await fetch('{{ route('pos.qr.crear') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({
                                total: totalQr,
                                titulo: 'Venta POSMoon',
                                referencia,
                            }),
                        });
                        const data = await res.json();
                        if (! res.ok) {
                            this.errorPago = data.message ?? 'No se pudo generar el QR.';
                            return;
                        }
                        this.qrReferencia = data.referencia;
                        this.qrTotal = totalQr;
                        this.qrSvg = data.qr_svg ?? '';
                        this.modalPago = false;
                        this.modalQr = true;
                        this.qrEsperando = true;
                        this.esperarPagoQr();
                    } catch {
                        this.errorPago = 'Error de conexión al generar el QR.';
                    } finally {
                        this.procesando = false;
                    }
                },

                esperarPagoQr() {
                    clearInterval(this.qrPollTimer);
                    let intentos = 0;
                    this.qrPollTimer = setInterval(async () => {
                        intentos++;
                        try {
                            const res = await fetch(`{{ route('pos.qr.estado') }}?referencia=${encodeURIComponent(this.qrReferencia)}`, {
                                headers: { 'Accept': 'application/json' },
                            });
                            const data = await res.json();
                            if (data.aprobado) {
                                clearInterval(this.qrPollTimer);
                                this.modalQr = false;
                                this.qrEsperando = false;
                                await this.registrarVenta();
                            } else if (intentos > 120) {
                                this.errorQr = 'Tiempo de espera agotado. Cancelá e intentá de nuevo.';
                                this.qrEsperando = false;
                                clearInterval(this.qrPollTimer);
                            }
                        } catch {
                            // reintenta en el próximo ciclo
                        }
                    }, 3000);
                },

                cancelarQr() {
                    clearInterval(this.qrPollTimer);
                    this.modalQr = false;
                    this.qrEsperando = false;
                    this.errorQr = '';
                    this.modalPago = true;
                },

                async explicarAfipIa() {
                    this.explicacionAfip = 'Consultando IA…';
                    try {
                        const res = await fetch(@json(route('ia.afip.explicar')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({
                                mensaje: this.errorFactura,
                                observaciones: this.observacionesAfip,
                            }),
                        });
                        const data = await res.json();
                        this.explicacionAfip = data.texto || 'Sin explicación.';
                    } catch {
                        this.explicacionAfip = 'No se pudo consultar la IA.';
                    }
                },

                async facturarVenta() {
                    if (! this.ventaOk?.id || ! this.emisorId || ! this.puntoVentaId) {
                        this.errorFactura = 'Elegí razón social y punto de venta.';
                        return;
                    }
                    if (! this.tipoComprobante) {
                        this.errorFactura = 'Elegí el tipo de factura (A o B).';
                        return;
                    }
                    if (Number(this.tipoComprobante) === 1) {
                        const cuit = String(this.receptorCuit || '').replace(/\D/g, '');
                        if (! (this.receptorNombre || '').trim()) {
                            this.errorFactura = 'Factura A: completá la razón social del receptor.';
                            return;
                        }
                        if (cuit.length !== 11) {
                            this.errorFactura = 'Factura A: el CUIT del receptor debe tener 11 dígitos.';
                            return;
                        }
                    }
                    this.facturando = true;
                    this.errorFactura = '';
                    this.observacionesAfip = [];
                    this.explicacionAfip = '';
                    try {
                        const payload = {
                            emisor_id: this.emisorId,
                            punto_venta_id: this.puntoVentaId,
                            tipo_comprobante: Number(this.tipoComprobante),
                        };
                        if (Number(this.tipoComprobante) === 1) {
                            payload.receptor_nombre = this.receptorNombre.trim();
                            payload.receptor_condicion_iva = this.receptorCondicion || 'RESPONSABLE_INSCRIPTO';
                            payload.doc_tipo = 80;
                            payload.doc_numero = String(this.receptorCuit || '').replace(/\D/g, '');
                        }
                        const res = await fetch(`{{ url('/pos/ventas') }}/${this.ventaOk.id}/facturar`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.status === 422 && data.errors) {
                            const first = Object.values(data.errors).flat()[0];
                            this.errorFactura = first || data.message || 'Datos inválidos para facturar.';
                            return;
                        }
                        if (data.estado === 'autorizado') {
                            this.ventaOk.facturada = true;
                            this.ventaOk.factura_url = data.factura_url;
                            this.ventaOk.ticket_fiscal_url = data.ticket_url;
                            this.ventaOk.factura_msg = `${data.tipo} ${data.numero} · CAE ${data.cae}`;
                        } else {
                            this.observacionesAfip = Array.isArray(data.observaciones) && data.observaciones.length
                                ? data.observaciones
                                : [];
                            this.errorFactura = data.mensaje ?? 'AFIP no autorizó el comprobante.';
                        }
                    } catch {
                        this.errorFactura = 'Error al conectar con el servidor de facturación.';
                    } finally {
                        this.facturando = false;
                    }
                },

                finalizarVenta() {
                    this.modalPago = false;
                    this.carrito = [];
                    this.limpiarDescuento();
                    this.clienteId = '';
                    this.clienteBusqueda = '';
                    this.listaPrecioId = '';
                    this.presupuestoId = null;
                    this.ventaOrigenNumero = '';
                    this.observacionesAfip = [];
                },

                imprimirTicket() {
                    if (this.ventaOk?.ticket_url) {
                        window.open(this.ventaOk.ticket_url + '?print=1', '_blank', 'width=400,height=600');
                    }
                },
            };
        }
    </script>
    <style>[x-cloak] { display: none !important; }</style>
</body>
</html>
