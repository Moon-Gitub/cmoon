<?php

namespace App\Http\Controllers\Api\Commerce;

use App\Http\Controllers\Controller;
use App\Services\CommerceShopifyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommerceShopifyController extends Controller
{
    public function __construct(
        private readonly CommerceShopifyService $service,
    ) {}

    public function capabilities(): JsonResponse
    {
        $empresaId = $this->service->resolveEmpresaId();

        return response()->json([
            'ok' => true,
            'contractVersion' => '1',
            'empresaId' => $empresaId,
            'sucursalId' => $this->service->resolveSucursalId($empresaId),
            'capabilities' => [
                'shopify.events',
                'shopify.orders',
                'shopify.products',
                'shopify.inventory',
            ],
        ]);
    }

    public function receiveEvent(Request $request): JsonResponse
    {
        return $this->ingest($request, null);
    }

    public function receiveOrder(Request $request): JsonResponse
    {
        return $this->ingest($request, 'orders/create');
    }

    public function receiveProduct(Request $request): JsonResponse
    {
        return $this->ingest($request, 'products/update');
    }

    public function receiveInventory(Request $request): JsonResponse
    {
        return $this->ingest($request, 'inventory_levels/update');
    }

    private function ingest(Request $request, ?string $forcedTopic): JsonResponse
    {
        $raw = (string) $request->getContent();
        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || $decoded === [] || array_is_list($decoded)) {
            return response()->json([
                'ok' => false,
                'error' => 'Invalid JSON object payload',
            ], 422);
        }

        ['topic' => $topic, 'payload' => $payload] = $this->service->detectTopicAndPayload(
            $request,
            $decoded,
            $forcedTopic,
        );

        $idempotencyKey = trim((string) (
            $request->header('Idempotency-Key')
            ?: $request->header('X-Correlation-Id')
            ?: $request->header('X-Shopify-Webhook-Id')
            ?: hash('sha256', $topic.':'.$raw)
        ));

        $correlationId = $request->header('X-Correlation-Id') ?: null;

        ['event' => $event, 'duplicate' => $duplicate] = $this->service->handleEvent(
            $topic,
            $payload,
            $idempotencyKey,
            is_string($correlationId) ? $correlationId : null,
        );

        return response()->json([
            'ok' => true,
            'id' => (string) $event->id,
            'duplicate' => $duplicate,
            'topic' => $event->topic,
            'status' => $event->status,
            'summary' => $event->summary,
        ], 200);
    }
}
