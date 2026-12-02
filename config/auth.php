<?php

return [

    'defaults' => [
        'guard' => 'admin',
        'passwords' => 'users',
    ],

    'guards' => [
        // Guard الخاص بالويب ولوحة التحكم (Session Driver)
        'admin' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Guard الخاص بتطبيق الجوال (Sanctum Driver)
        'sanctum' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => App\Models\User::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

];