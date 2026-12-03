<?php

/*
 * Fabricante y comercializador del software (productor del sistema informático de facturación).
 *
 * ÚNICO sitio con estos datos: los usan «Acerca de», la declaración responsable, los textos de
 * docs/legal ({{fabricante.…}}), los registros de VERI*FACTU, el contacto de soporte y la web.
 * Se leen con App\Support\Manufacturer. No se cambian desde /admin ni desde el .env del equipo
 * (salvo el contacto de soporte).
 */
return [
    'name' => 'Alex Valishin Abubekirov',   // NombreRazon del productor en los registros (máx. 120)
    'trade_name' => 'iCOREBYTE',
    'nif' => '49298273G',

    'street' => 'Carretera de Palamós, 57, bajos, local',
    'postal_code' => '17220',
    'city' => 'Sant Feliu de Guíxols',
    'province' => 'Girona',
    'country' => 'España',

    // Teléfono (también WhatsApp). La pantalla «El TPV no arranca» lo lee de docker-compose.prod.yml.
    'phone' => env('TPV_SUPPORT_PHONE', '678 758 210'),
    'email' => env('TPV_SUPPORT_EMAIL', 'info@icorebyte.com'),
    'web' => env('TPV_SUPPORT_WEB', 'icorebyte.com'),
];
