{{-- Imagen de la biblioteca elegida (o propuesta) y aún sin guardar: se copia al guardar el producto. --}}
@if ($entry)
    <div style="display:flex;align-items:center;gap:1rem;padding:.75rem;border:1px dashed rgb(249 115 22 / .6);border-radius:.75rem;background:rgb(249 115 22 / .05)">
        <img src="{{ $url }}" width="96" height="96" alt="" style="width:96px;height:96px;border-radius:.5rem;object-fit:cover">
        <div style="display:grid;gap:.2rem">
            <strong style="font-size:.95rem">{{ $entry['name'] }}</strong>
            <span style="font-size:.85rem;opacity:.75">
                {{ $auto ? 'Propuesta automática según el nombre del producto.' : 'Elegida de la biblioteca.' }}
                Se guarda como foto del producto al pulsar «{{ $saveLabel }}».
            </span>
        </div>
    </div>
@endif
