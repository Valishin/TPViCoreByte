<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Declaración responsable — iCOREBYTE TPV {{ $version }}</title>
    <style>
        @page { margin: 20mm 18mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; line-height: 1.45; color: #111; }
        h1 { font-size: 13pt; margin: 0 0 5mm; }
        h2 { font-size: 11pt; margin: 6mm 0 3mm; }
        p, li { margin: 0 0 2.6mm; }
        hr { border: 0; border-top: 1px solid #999; margin: 6mm 0; }
        .pie { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #555; }
        .borrador { position: fixed; top: 110mm; left: 12mm; font-size: 70pt; color: #eee; transform: rotate(-35deg); z-index: -1; }
    </style>
</head>
<body>
    <div class="pie">Declaración responsable · iCOREBYTE TPV · versión {{ $version }}</div>
    @if ($watermark)<div class="borrador">{{ $watermark }}</div>@endif
    {!! $html !!}
</body>
</html>
