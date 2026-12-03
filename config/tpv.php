<?php

return [
    // Modo solo consulta (licencia caducada…). Ver App\Support\ReadOnlyMode.
    'read_only' => env('TPV_READ_ONLY', false),

    // Zona horaria del año de numeración de tickets, facturas y cierres Z
    // (App\Support\DocumentNumber). Hora peninsular; en Canarias sería
    // Atlantic/Canary.
    'fiscal_timezone' => env('TPV_FISCAL_TIMEZONE', 'Europe/Madrid'),

    // Últimos números emitidos en este equipo, fuera de la base de datos y de las copias
    // (App\Support\NumberingMarks). Vacío fuera de producción: migrate:fresh empieza de cero.
    'numbering_marks' => env('TPV_NUMBERING_MARKS', env('APP_ENV') === 'production' ? storage_path('app/private/numeracion') : null),

    // Tipo de instalación (lo pone install.sh): «cliente» (por defecto) emite
    // documentos reales y aplica los bloqueos (datos fiscales, VERI*FACTU);
    // «demo» vende con datos de ejemplo, con VERI*FACTU apagado y sin avisos.
    // Carpeta compartida con el equipo para unirlo a Tailscale (App\Support\TailscaleBridge).
    'tailscale_bridge' => env('TPV_TAILSCALE_BRIDGE', '/var/tpv/host/tailscale'),

    // Actualizaciones (docs/actualizar-a-mano.md): el equipo deja aquí la pendiente y el
    // progreso (solo lectura para la app) y recoge las peticiones de la caja («Instalar
    // ahora», «Posponer») de la otra carpeta (la vigila tpv-vigilante cada minuto).
    'updates' => [
        'state_dir' => env('TPV_UPDATE_STATE_DIR', '/var/tpv/estado'),
        'requests_dir' => env('TPV_UPDATE_REQUESTS_DIR', '/var/tpv/host/actualizacion'),
        // Tras el cierre Z, segundos antes de instalarse sola.
        'countdown' => 60,
    ],

    // IP del anfitrión vista desde el contenedor (vacío = la puerta de enlace por defecto):
    // «Apagar TPV» solo se acepta desde la caja del propio equipo (App\Support\LocalRequest).
    'host_gateway' => env('TPV_HOST_GATEWAY'),

    'install_mode' => in_array(env('TPV_INSTALL_MODE'), ['demo', 'pruebas'], true) ? env('TPV_INSTALL_MODE') : 'cliente',

    // Soporte técnico (iCOREBYTE): sale abajo en la entrada de la TPV y de /admin, y en «Acerca de».
    'support' => [
        'name' => 'iCOREBYTE',
        'phone' => env('TPV_SUPPORT_PHONE', '678 758 210'),       // también WhatsApp
        'email' => env('TPV_SUPPORT_EMAIL', 'info@icorebyte.com'),
        'web' => env('TPV_SUPPORT_WEB', 'icorebyte.com'),
    ],
];
