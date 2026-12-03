<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Declaración responsable de iCOREBYTE TPV | iCoreByte</title>
    <meta name="description" content="Declaración responsable del sistema informático de facturación iCOREBYTE TPV, de todas sus versiones.">
    <link rel="canonical" href="https://icorebyte.com/tpv/declaracion-responsable/">
    <link rel="icon" href="/favicon.png">
    <style>
        body { margin: 0; font: 16px/1.6 Figtree, system-ui, sans-serif; color: #111827; background: #fff; }
        main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
        h1 { font-size: 1.6rem; line-height: 1.25; } h2 { font-size: 1.2rem; margin-top: 2rem; }
        a { color: #1d4ed8; } li { margin: .35rem 0; }
        article { border-top: 1px solid #d1d5db; margin-top: 2rem; padding-top: 1rem; overflow-wrap: anywhere; } article h1 { font-size: 1.2rem; }
    </style>
</head>
<body>
<main>
    <p><a href="/">← iCoreByte</a></p>
    <h1>Declaración responsable de iCOREBYTE TPV</h1>
    <p>Cada versión del programa tiene su propia declaración, firmada electrónicamente por su productor
        (artículo 13 del Real Decreto 1007/2023 y artículo 15 de la Orden HAC/1177/2024). La versión instalada se ve en
        la propia TPV, en «Acerca de».</p>
    <h2>Versiones</h2>
    <ul>
        @foreach ($versions as $v)
            <li><a href="declaracion-responsable-icorebyte-tpv-{{ $v }}.pdf">Versión {{ $v }} (PDF firmado)</a></li>
        @endforeach
    </ul>
    <article aria-label="Texto de la versión {{ $versions[0] }}">{!! $html !!}</article>
</main>
</body>
</html>
