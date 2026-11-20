<?php

/*
|--------------------------------------------------------------------------
| 1C connection (DALION: Управление магазином.ПРО, standard OData)
|--------------------------------------------------------------------------
|
| Defaults for a fresh install. Settings > 1C connection stores the address, the service login and
| its password in the settings table under the same keys ("dalion.odata_url", ...); a saved value
| wins over these. Nobody can sign in before 1C is reachable, so the first address comes from .env.
| The app only reads from 1C and creates Счёт documents and customers; it never changes or deletes.
|
*/

return [

    /* Address of the 1C OData interface, e.g. http://127.0.0.1/base/odata/standard.odata */
    'odata_url' => env('DALION_ODATA_URL'),

    /* 1C user the app uses when it does not act for a signed-in person (settings lists, sync). */
    'service_login' => env('DALION_SERVICE_LOGIN'),
    'service_password' => env('DALION_SERVICE_PASSWORD'),

    /* Seconds: an ordinary request, the connectivity check, and opening the connection. */
    'timeout' => (int) env('DALION_TIMEOUT', 15),
    'check_timeout' => (int) env('DALION_CHECK_TIMEOUT', 8),
    'connect_timeout' => (int) env('DALION_CONNECT_TIMEOUT', 5),

];
