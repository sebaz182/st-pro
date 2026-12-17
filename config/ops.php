<?php

/*
|--------------------------------------------------------------------------
| Operation
|--------------------------------------------------------------------------
|
| Infrastructure only. The monitoring and alert settings are added with the
| production step (docs/proyecto.md section 18).
*/

$proxies = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('TRUSTED_PROXIES', '')),
), fn (string $proxy) => $proxy !== ''));

return [

    // IPs of the proxies in front of the server (empty = none is trusted).
    'trusted_proxies' => $proxies,

];
