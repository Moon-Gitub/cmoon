<?php

namespace App\Services;

use App\Models\CommerceEvent;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\ShopifyIntegracion;
use App\Models\ShopifyProductMap;
use App\Models\Stock;
use App\Models\Sucursal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CommerceShopifyService
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    public function resolveEmpresaId(): ?int
    {
        $configured = config('commerce.empresa_id');
        if (is_int($configured) && $configured > 0) {
            return $configured;
        }

        $empresas = Empresa::query()->where('activa', true)->limit(2)->pluck('id');
        if ($empresas->count() === 1) {
            return (int) $empresas->first();
        }

        return null;
    }

    public function resolveSucursalId(?int $empresaId): ?int
    {
        if (! $empresaId) {
            return null;
        }

        $configured = config('commerce.sucursal_id');
        if (is_int($configured) && $configured > 0) {
            $exists = Sucursal::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('id', $configured)
                ->exists();

            return $exists ? $configured : null;
        }

        $sucursales = Sucursal::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->limit(2)
            ->pluck('id');

        if ($sucursales->count() === 1) {
            return (int) $sucursales->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{topic: string, payload: array<string, mixed>}
     */
    public function detectTopicAndPayload(Request $request, array $body, ?string $forcedTopic = null): array
    {
        $payload = $body;
        $envelopeTopic = null;

        if (isset($body['topic'], $body['payload']) && is_string($body['topic']) && is_array($body['payload'])) {
            $envelopeTopic = trim($body['topic']);
            $payload = $body['payload'];
        }

        if ($forcedTopic !== null && $forcedTopic !== '') {
            return ['topic' => $forcedTopic, 'payload' => $payload];
        }

        $headerTopic = $request->header('X-Event-Topic') ?: $request->header('X-Shopify-Topic');
        if (is_string($headerTopic) && trim($headerTopic) !== '') {
            return ['topic' => trim($headerTopic), 'payload' => $payload];
        }

        if ($envelopeTopic !== null && $envelopeTopic !== '') {
            return ['topic' => $envelopeTopic, 'payload' => $payload];
        }

        // Auto-detección desde payload crudo de Shopify (template: "$")
        if (array_key_exists('inventory_item_id', $payload) && (array_key_exists('available', $payload) || array_key_exists('location_id', $payload))) {
            return ['topic' => 'inventory_levels/update', 'payload' => $payload];
        }

        if (array_key_exists('line_items', $payload) || array_key_exists('order_number', $payload)) {
            return ['topic' => 'orders/create', 'payload' => $payload];
        }

        if (array_key_exists('variants', $payload) && (array_key_exists('title', $payload) || array_key_exists('handle', $payload))) {
            return ['topic' => 'products/update', 'payload' => $payload];
        }

        return ['topic' => 'unknown', 'payload' => $payload];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{event: CommerceEvent, duplicate: bool}
     */
    public function handleEvent(
        string $topic,
        array $payload,
        string $idempotencyKey,
        ?string $correlationId = null,
    ): array {
        $existing = CommerceEvent::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return ['event' => $existing, 'duplicate' => true];
        }

        $empresaId = $this->resolveEmpresaId();
        $externalId = $this->extractExternalId($topic, $payload);

        try {
            $event = CommerceEvent::query()->create([
                'empresa_id' => $empresaId,
                'source' => 'shopify',
                'topic' => Str::limit($topic, 100, ''),
                'idempotency_key' => Str::limit($idempotencyKey, 255, ''),
                'correlation_id' => $correlationId ? Str::limit($correlationId, 255, '') : null,
                'external_id' => $externalId ? Str::limit($externalId, 100, '') : null,
                'status' => CommerceEvent::STATUS_PENDING,
                'payload' => $payload,
            ]);
        } catch (QueryException $e) {
            $duplicate = CommerceEvent::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($duplicate) {
                return ['event' => $duplicate, 'duplicate' => true];
            }
            throw $e;
        }

        $this->applyConservatively($event, $topic, $payload, $empresaId);

        return ['event' => $event->fresh(), 'duplicate' => false];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractExternalId(string $topic, array $payload): ?string
    {
        if (str_starts_with($topic, 'inventory_levels/') && isset($payload['inventory_item_id'])) {
            return (string) $payload['inventory_item_id'];
        }

        if (isset($payload['id']) && (is_string($payload['id']) || is_int($payload['id']))) {
            return (string) $payload['id'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyConservatively(CommerceEvent $event, string $topic, array $payload, ?int $empresaId): void
    {
        if (! $empresaId) {
            $event->update([
                'status' => CommerceEvent::STATUS_PENDING,
                'summary' => 'Empresa no resuelta (configurar COMMERCE_EMPRESA_ID); evento guardado pendiente.',
            ]);

            return;
        }

        if (str_starts_with($topic, 'orders/')) {
            $this->processOrder($event, $payload, $empresaId);

            return;
        }

        if (str_starts_with($topic, 'products/')) {
            $this->processProduct($event, $payload, $empresaId);

            return;
        }

        if (str_starts_with($topic, 'inventory_levels/')) {
            $this->processInventory($event, $payload, $empresaId);

            return;
        }

        $event->update([
            'status' => CommerceEvent::STATUS_PENDING,
            'summary' => "Topic '{$topic}' no reconocido; guardado pendiente para revisión.",
        ]);
    }

    /**
     * Registra el pedido como pendiente con mapeo de SKUs, sin crear una venta POS
     * automática hasta definir caja, medio de pago y comprobante fiscal.
     *
     * @param  array<string, mixed>  $payload
     */
    private function processOrder(CommerceEvent $event, array $payload, int $empresaId): void
    {
        $lineItems = is_array($payload['line_items'] ?? null) ? $payload['line_items'] : [];
        $matched = [];
        $unmatched = [];

        foreach ($lineItems as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = isset($item['sku']) ? trim((string) $item['sku']) : '';
            $qty = isset($item['quantity']) && is_numeric($item['quantity']) ? (float) $item['quantity'] : 1.0;

            if ($sku === '') {
                $unmatched[] = [
                    'sku' => null,
                    'title' => $item['title'] ?? null,
                    'quantity' => $qty,
                ];
                continue;
            }

            $producto = $this->findProductoBySku($empresaId, $sku);
            if ($producto) {
                $matched[] = [
                    'sku' => $sku,
                    'producto_id' => $producto->id,
                    'nombre' => $producto->nombre,
                    'quantity' => $qty,
                    'price' => $item['price'] ?? null,
                ];
            } else {
                $unmatched[] = [
                    'sku' => $sku,
                    'title' => $item['title'] ?? null,
                    'quantity' => $qty,
                ];
            }
        }

        $orderLabel = $payload['name'] ?? ($payload['order_number'] ?? ($event->external_id ?? 's/n'));
        $totalItems = count($lineItems);
        $matchedCount = count($matched);

        $event->update([
            'status' => CommerceEvent::STATUS_PENDING,
            'summary' => Str::limit(
                "Pedido Shopify {$orderLabel} recibido ({$totalItems} ítems, {$matchedCount} SKUs mapeados); pendiente de importación a POS.",
                255,
                '',
            ),
            'result' => [
                'order_id' => isset($payload['id']) ? (string) $payload['id'] : null,
                'order_name' => $payload['name'] ?? null,
                'order_number' => $payload['order_number'] ?? null,
                'financial_status' => $payload['financial_status'] ?? null,
                'total_price' => $payload['total_price'] ?? null,
                'currency' => $payload['currency'] ?? null,
                'customer_email' => $payload['email'] ?? ($payload['contact_email'] ?? null),
                'matched_items' => $matched,
                'unmatched_items' => $unmatched,
            ],
        ]);
    }

    /**
     * Mapea variantes de producto Shopify por SKU contra productos locales.
     *
     * @param  array<string, mixed>  $payload
     */
    private function processProduct(CommerceEvent $event, array $payload, int $empresaId): void
    {
        $variants = is_array($payload['variants'] ?? null) ? $payload['variants'] : [];
        $shopifyProductId = isset($payload['id']) ? (string) $payload['id'] : null;

        $integracion = ShopifyIntegracion::query()
            ->where('empresa_id', $empresaId)
            ->first();

        $matched = [];
        $unmatchedSkus = [];
        $variantMappings = [];

        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }
            $sku = isset($variant['sku']) ? trim((string) $variant['sku']) : '';
            $variantId = isset($variant['id']) ? (string) $variant['id'] : null;
            $inventoryItemId = isset($variant['inventory_item_id']) ? (string) $variant['inventory_item_id'] : null;

            if ($sku === '') {
                continue;
            }

            $producto = $this->findProductoBySku($empresaId, $sku);
            if (! $producto) {
                $unmatchedSkus[] = $sku;
                continue;
            }

            $mapping = [
                'sku' => $sku,
                'producto_id' => $producto->id,
                'shopify_product_id' => $shopifyProductId,
                'shopify_variant_id' => $variantId,
                'inventory_item_id' => $inventoryItemId,
            ];
            $matched[] = $mapping;

            if ($inventoryItemId !== null && $inventoryItemId !== '') {
                $variantMappings[$inventoryItemId] = [
                    'producto_id' => $producto->id,
                    'sku' => $sku,
                ];
            }

            if ($integracion && $shopifyProductId && is_numeric($shopifyProductId)) {
                ShopifyProductMap::query()->updateOrCreate(
                    [
                        'integracion_id' => $integracion->id,
                        'producto_id' => $producto->id,
                    ],
                    [
                        'shopify_product_id' => (int) $shopifyProductId,
                        'shopify_variant_id' => ($variantId && is_numeric($variantId)) ? (int) $variantId : null,
                        'shopify_sku' => $sku,
                        'last_synced_at' => now(),
                    ],
                );
            }
        }

        $title = is_string($payload['title'] ?? null) ? $payload['title'] : 'sin título';
        $allMapped = count($matched) > 0 && count($unmatchedSkus) === 0;

        $summary = $allMapped
            ? "Producto Shopify '{$title}' mapeado por SKU (".count($matched).' coincidencia/s).'
            : (count($matched) > 0
                ? "Producto Shopify '{$title}' mapeado parcialmente (".count($matched).' ok, '.count($unmatchedSkus).' SKU/s sin coincidencia).'
                : "Producto Shopify '{$title}' sin SKUs coincidentes en productos locales; guardado pendiente.");

        $event->update([
            'status' => $allMapped ? CommerceEvent::STATUS_PROCESSED : CommerceEvent::STATUS_PENDING,
            'processed_at' => $allMapped ? now() : null,
            'summary' => Str::limit($summary, 255, ''),
            'result' => [
                'shopify_product_id' => $shopifyProductId,
                'title' => $title,
                'shopify_status' => $payload['status'] ?? null,
                'matched_variants' => $matched,
                'unmatched_skus' => $unmatchedSkus,
                'variant_mappings' => $variantMappings,
            ],
        ]);
    }

    /**
     * Actualiza stock local solo si se resuelve inequívocamente Producto (por SKU o
     * inventory_item_id previamente mapeado) y Sucursal. Si no, queda pendiente.
     *
     * @param  array<string, mixed>  $payload
     */
    private function processInventory(CommerceEvent $event, array $payload, int $empresaId): void
    {
        $available = $payload['available'] ?? null;
        $sku = isset($payload['sku']) ? trim((string) $payload['sku']) : '';
        $inventoryItemId = isset($payload['inventory_item_id']) ? (string) $payload['inventory_item_id'] : null;
        $locationId = isset($payload['location_id']) ? (string) $payload['location_id'] : null;

        if (! is_numeric($available)) {
            $event->update([
                'status' => CommerceEvent::STATUS_PENDING,
                'summary' => 'Evento de inventario sin campo numérico available; guardado pendiente.',
                'result' => [
                    'inventory_item_id' => $inventoryItemId,
                    'location_id' => $locationId,
                    'sku' => $sku !== '' ? $sku : null,
                ],
            ]);

            return;
        }

        $producto = null;
        $resolvedVia = null;

        if ($sku !== '') {
            $producto = $this->findProductoBySku($empresaId, $sku);
            if ($producto) {
                $resolvedVia = 'sku';
            }
        }

        if (! $producto && $inventoryItemId !== null && $inventoryItemId !== '') {
            $producto = $this->findProductoByInventoryItemId($empresaId, $inventoryItemId);
            if ($producto) {
                $resolvedVia = 'inventory_item_id';
            }
        }

        if (! $producto) {
            $ref = $sku !== '' ? "SKU '{$sku}'" : "inventory_item_id '{$inventoryItemId}'";
            $event->update([
                'status' => CommerceEvent::STATUS_PENDING,
                'summary' => Str::limit("Stock Shopify ({$ref}) sin producto local mapeado; guardado pendiente.", 255, ''),
                'result' => [
                    'inventory_item_id' => $inventoryItemId,
                    'location_id' => $locationId,
                    'sku' => $sku !== '' ? $sku : null,
                    'available' => (float) $available,
                ],
            ]);

            return;
        }

        $sucursalId = $this->resolveSucursalId($empresaId);
        if (! $sucursalId) {
            $event->update([
                'status' => CommerceEvent::STATUS_PENDING,
                'summary' => 'Sucursal ambigua o no configurada (definir COMMERCE_SUCURSAL_ID); stock no modificado.',
                'result' => [
                    'producto_id' => $producto->id,
                    'sku' => $producto->codigo,
                    'inventory_item_id' => $inventoryItemId,
                    'available' => (float) $available,
                ],
            ]);

            return;
        }

        if (! config('commerce.apply_stock_updates', true)) {
            $event->update([
                'status' => CommerceEvent::STATUS_PENDING,
                'summary' => 'COMMERCE_APPLY_STOCK_UPDATES deshabilitado; evento guardado pendiente.',
                'result' => [
                    'producto_id' => $producto->id,
                    'sku' => $producto->codigo,
                    'sucursal_id' => $sucursalId,
                    'available' => (float) $available,
                ],
            ]);

            return;
        }

        $stockAnterior = (float) (Stock::query()
            ->where('producto_id', $producto->id)
            ->where('sucursal_id', $sucursalId)
            ->value('cantidad') ?? 0);

        $stock = $this->stockService->ajustarA(
            $producto,
            $sucursalId,
            (float) $available,
            "Sync Shopify hub (evento #{$event->id})",
        );

        $event->update([
            'status' => CommerceEvent::STATUS_PROCESSED,
            'processed_at' => now(),
            'summary' => Str::limit(
                "Stock actualizado para SKU {$producto->codigo}: {$stockAnterior} -> {$stock->cantidad} (sucursal #{$sucursalId}).",
                255,
                '',
            ),
            'result' => [
                'resolved_via' => $resolvedVia,
                'producto_id' => $producto->id,
                'sku' => $producto->codigo,
                'sucursal_id' => $sucursalId,
                'inventory_item_id' => $inventoryItemId,
                'location_id' => $locationId,
                'stock_anterior' => $stockAnterior,
                'stock_nuevo' => (float) $stock->cantidad,
            ],
        ]);
    }

    private function findProductoBySku(int $empresaId, string $sku): ?Producto
    {
        return Producto::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->where('codigo', $sku)
            ->first();
    }

    private function findProductoByInventoryItemId(int $empresaId, string $inventoryItemId): ?Producto
    {
        $recentProductEvents = CommerceEvent::query()
            ->where('empresa_id', $empresaId)
            ->where('topic', 'like', 'products/%')
            ->whereNotNull('result')
            ->orderByDesc('id')
            ->limit(200)
            ->get(['result']);

        foreach ($recentProductEvents as $row) {
            $mappings = $row->result['variant_mappings'] ?? null;
            if (is_array($mappings) && isset($mappings[$inventoryItemId]['producto_id'])) {
                return Producto::withoutGlobalScopes()
                    ->where('empresa_id', $empresaId)
                    ->where('id', (int) $mappings[$inventoryItemId]['producto_id'])
                    ->first();
            }
        }

        return null;
    }
}
