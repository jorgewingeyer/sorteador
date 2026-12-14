<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxies de confianza
    |--------------------------------------------------------------------------
    |
    | Direcciones IP o rangos (separados por coma) de los proxies o balanceadores
    | que están delante de la aplicación. Solo de ellos se aceptan los encabezados
    | X-Forwarded-*, que indican la IP del cliente y si el pedido llegó por HTTPS.
    | Vacío: no se confía en ninguno. El middleware TrustProxies lo lee en cada
    | pedido, por eso funciona también con la configuración en caché.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
