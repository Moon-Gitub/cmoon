<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Commerce Hub API (service_shopify -> cmoon)
    |--------------------------------------------------------------------------
    | Token Bearer esperado por /api/commerce/v1/* y ámbito por defecto del
    | tenant (en instancias dedicadas como Jamrod se infiere automáticamente
    | si existe una única empresa / sucursal).
    */
    'api_token' => env('COMMERCE_API_TOKEN', ''),
    'empresa_id' => env('COMMERCE_EMPRESA_ID') !== null && env('COMMERCE_EMPRESA_ID') !== ''
        ? (int) env('COMMERCE_EMPRESA_ID')
        : null,
    'sucursal_id' => env('COMMERCE_SUCURSAL_ID') !== null && env('COMMERCE_SUCURSAL_ID') !== ''
        ? (int) env('COMMERCE_SUCURSAL_ID')
        : null,
    'apply_stock_updates' => filter_var(env('COMMERCE_APPLY_STOCK_UPDATES', true), FILTER_VALIDATE_BOOL),
];
