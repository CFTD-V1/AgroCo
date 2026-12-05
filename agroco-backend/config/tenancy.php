<?php

/*
| Multiempresa (ADR-002). Cada registro de negocio pertenece a una empresa (tenant).
| Los usuarios que se registran solos en la app quedan en la empresa por defecto.
*/
return [
    'default_tenant' => [
        'slug' => env('TENANCY_DEFAULT_SLUG', 'agroco-directo'),
        'name' => env('TENANCY_DEFAULT_NAME', 'AgroCo directo'),
    ],

    // Cabecera opcional para elegir empresa cuando un usuario pertenece a varias.
    'header' => 'X-Tenant',
];
