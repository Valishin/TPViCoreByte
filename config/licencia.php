<?php

/*
 * Licencias del TPV (docs/licencias.md y, para el servidor, docs/licencias-icorebyte.md).
 *
 * Fase L3: la TPV renueva y enseña el estado, pero NUNCA bloquea («observar»), diga lo que diga la licencia.
 */
return [
    // no: sin licencias (no conecta ni avisa). observar: renueva y avisa, nunca bloquea.
    'mode' => in_array(env('TPV_LICENCIA'), ['observar'], true) ? env('TPV_LICENCIA') : 'no',

    // Servidor de licencias. «simulada»: el servidor simulado de este mismo equipo (solo demo, pruebas y desarrollo).
    'url' => env('TPV_LICENCIA_URL', 'https://icorebyte.com/api/tpv/v1'),

    // Claves públicas Ed25519 (base64) con su «kid». La de icorebyte.com se añade al generarla
    // (licencias:clave-nueva en icorebyte.com); para rotar, aquí van la actual y la siguiente.
    'keys' => [
        // '2026-a' => 'base64…',
    ],

    'timeout' => 15,

    // Sin licencia: días provisionales desde la primera vez que se mira (decisión 4 de docs/licencias.md §11).
    'provisional_days' => 7,

    // Reintentos tras un fallo: el primero a los 15 minutos, después cada hora.
    'retry_first_minutes' => 15,
    'retry_minutes' => 60,

    // Salto del reloj hacia atrás que se avisa, y desfase con el servidor que se avisa.
    'clock_back_minutes' => 10,
    'clock_skew_seconds' => 120,
];
