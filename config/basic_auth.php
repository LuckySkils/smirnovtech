<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HTTP Basic Auth
    |--------------------------------------------------------------------------
    |
    | Protects all web routes. When enabled and the user or the password is
    | empty, every request is rejected (fail-closed). Disable only locally.
    |
    */

    'enabled' => (bool) env('BASIC_AUTH_ENABLED', true),

    'user' => (string) env('BASIC_AUTH_USER', ''),

    'password' => (string) env('BASIC_AUTH_PASSWORD', ''),

    'realm' => 'Revenue decomposition',

];
