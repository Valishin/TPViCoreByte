{{-- Cambios de una versión agrupados por tipo (App\Support\Changelog::present) --}}
<div class="tpv-changelog">
    @php($icons = ['nuevo' => '✚', 'mejorado' => '▲', 'corregido' => '✔'])
    @forelse ($entry['groups'] as $group)
        <div>
            <span class="tpv-changelog__tag tpv-changelog__tag--{{ $group['type'] }}"><span aria-hidden="true">{{ $icons[$group['type']] }}</span> {{ $group['label'] }}</span>
            <ul>
                @foreach ($group['changes'] as $text)
                    <li>{{ $text }}</li>
                @endforeach
            </ul>
        </div>
    @empty
        <p>Esta versión no trae cambios a la vista.</p>
    @endforelse
</div>
