<x-filament-panels::page>
    <style>
        .tpv-about dl { display: grid; grid-template-columns: max-content 1fr; gap: .5rem 1.5rem; }
        .tpv-about dt { font-weight: 600; }
        .tpv-about__text { line-height: 1.6; max-width: 80ch; }
        .tpv-about__text :is(h1, h2, h3) { font-weight: 700; margin: 1.25rem 0 .5rem; }
        .tpv-about__text :is(p, ul, blockquote) { margin-bottom: .75rem; }
        .tpv-about__text ul { list-style: disc; padding-left: 1.5rem; }
        .tpv-about__text blockquote { border-left: 3px solid rgba(127, 127, 127, .5); padding-left: 1rem; }
        .tpv-about table { width: 100%; text-align: left; font-size: .875rem; }
        .tpv-about :is(th, td) { padding: .4rem .75rem .4rem 0; border-bottom: 1px solid rgba(127, 127, 127, .25); overflow-wrap: anywhere; }
        .tpv-about a { text-decoration: underline; }
        .tpv-changelog { display: grid; gap: 1rem; }
        .tpv-changelog ul { list-style: disc; padding-left: 1.5rem; display: grid; gap: .35rem; line-height: 1.5; }
        .tpv-changelog__tag { display: inline-block; margin-bottom: .4rem; padding: .1rem .7rem; border-radius: 999px; font-weight: 700; font-size: .875rem; }
        .tpv-changelog__tag--nuevo { background: rgb(22 163 74); color: #fff; }
        .tpv-changelog__tag--mejorado { background: rgb(37 99 235); color: #fff; }
        .tpv-changelog__tag--corregido { background: rgb(245 158 11); color: #000; }
        .tpv-about__version { border-top: 1px solid rgba(127, 127, 127, .25); padding: .6rem 0; }
        .tpv-about__version summary { cursor: pointer; font-weight: 600; min-height: 2.5rem; display: flex; align-items: center; }
        .tpv-about__version[open] summary { margin-bottom: .75rem; }
        @media (max-width: 640px) { .tpv-about dl { grid-template-columns: 1fr; gap: .15rem; } .tpv-about dd { margin-bottom: .6rem; } }
    </style>
    <div class="tpv-about" style="display:grid;gap:1.5rem">
        @if ($news)
            <x-filament::section heading="Novedades">
                <dl>
                    <dt>Versión instalada</dt><dd>{{ $news['installed']['version'] }}</dd>
                    @if ($news['installed']['date'])<dt>Fecha</dt><dd>{{ $news['installed']['date'] }}</dd>@endif
                    @if ($news['installed']['channel'])<dt>Canal</dt><dd>{{ ['estable' => 'Estable', 'beta' => 'Beta', 'desarrollo' => 'En desarrollo'][$news['installed']['channel']] ?? $news['installed']['channel'] }}</dd>@endif
                </dl>
                @if ($news['current'])
                    <h3 style="font-weight:700;margin:1.25rem 0 .75rem">{{ $news['installed']['development'] ? 'Lo último: versión '.$news['current']['version'] : 'Qué trae la versión '.$news['current']['version'] }}</h3>
                    @include('filament.pages.partials.changelog-entry', ['entry' => $news['current']])
                @else
                    <p style="margin-top:1rem">Esta versión no tiene notas de novedades.</p>
                @endif
                @if ($news['previous'])
                    <h3 style="font-weight:700;margin:1.5rem 0 .5rem">Versiones anteriores</h3>
                    @foreach ($news['previous'] as $old)
                        <details class="tpv-about__version">
                            <summary>Versión {{ $old['version'] }} · {{ $old['date'] }}{{ $old['channel'] === 'beta' ? ' · beta' : '' }}</summary>
                            @include('filament.pages.partials.changelog-entry', ['entry' => $old])
                        </details>
                    @endforeach
                @endif
            </x-filament::section>
        @endif

        <x-filament::section heading="Producto">
            <dl>
                <dt>Programa</dt><dd>{{ $product['name'] }} ({{ $product['id'] }})</dd>
                <dt>Versión</dt><dd>{{ $product['version'] }}@if ($product['version_date']) · del {{ $product['version_date'] }}@endif</dd>
                <dt>ID del equipo</dt><dd>{{ $product['equipment'] }}</dd>
                <dt>Número de instalación</dt><dd>{{ $product['installation'] }}</dd>
            </dl>
        </x-filament::section>

        <x-filament::section heading="Fabricante y comercializador">
            <dl>
                <dt>Titular</dt><dd>{{ $manufacturer['name'] }} ({{ $manufacturer['trade_name'] }})</dd>
                <dt>NIF</dt><dd>{{ $manufacturer['nif'] }}</dd>
                <dt>Domicilio fiscal</dt><dd>{{ $manufacturer['address'] }}</dd>
                <dt>Soporte técnico</dt><dd>@include('filament.support-contact', ['inline' => true])</dd>
            </dl>
            <div class="tpv-about__text" style="margin-top:1rem">{!! $manufacturer_html !!}</div>
        </x-filament::section>

        <x-filament::section heading="VERI*FACTU y declaración responsable">
            <dl>
                <dt>VERI*FACTU en este equipo</dt><dd>{{ $verifactu['status']['text'] }}</dd>
                <dt>Obligado tributario</dt><dd>{{ $verifactu['obliged']['name'] }} · NIF {{ $verifactu['obliged']['nif'] }}</dd>
                <dt>Declaración de esta versión</dt><dd>{{ $declaration['signed'] ? 'Firmada' : 'Pendiente de firma' }}</dd>
            </dl>
            @if ($declaration['history'])
                <h3 style="font-weight:600;margin:1rem 0 .5rem">Versiones anteriores de este equipo</h3>
                <table>
                    @foreach ($declaration['history'] as $old)
                        <tr>
                            <td>{{ $old['version'] }}</td><td>instalada el {{ \Illuminate\Support\Carbon::parse($old['installed_at'])->format('d/m/Y') }}</td>
                            <td>@if ($old['signed'])<x-filament::link tag="button" wire:click="downloadDeclaration('{{ $old['version'] }}')">Descargar declaración (PDF)</x-filament::link>@else Sin declaración firmada @endif</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>

        <x-filament::section heading="Texto de la declaración responsable" collapsible collapsed>
            <div class="tpv-about__text">{!! $declaration['html'] !!}</div>
        </x-filament::section>
        <x-filament::section heading="Aviso legal del software" collapsible collapsed>
            <div class="tpv-about__text">{!! $legal_html !!}</div>
        </x-filament::section>
        <x-filament::section heading="Protección de datos" collapsible collapsed>
            <div class="tpv-about__text">{!! $privacy_html !!}</div>
        </x-filament::section>
        <x-filament::section heading="Licencias de terceros" collapsible collapsed>
            <div class="tpv-about__text">{!! $licenses_html !!}</div>
            <x-filament::button wire:click="downloadLicenses" color="gray" style="margin:.5rem 0 1rem">Descargar todos los textos</x-filament::button>
            <table>
                <thead><tr><th>Librería</th><th>Versión</th><th>Licencia</th></tr></thead>
                @foreach ($licenses as $p)
                    <tr><td>{{ $p['name'] }}</td><td>{{ $p['version'] }}</td><td>{{ $p['license'] }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
