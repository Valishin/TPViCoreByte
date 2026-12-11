{{--
    Vista previa de los estilos de tarjeta de producto (Ajustes del local → Pantalla de pedido).
    Es un dibujo aproximado de la tarjeta de la caja (ProductCard.vue): barra del color de la
    categoría, nombre, precio e indicador; el estilo elegido va resaltado.
--}}
@php
    use App\Enums\ProductCardStyle;

    $bar = '#e8590c';
    $card = 'position:relative;display:flex;overflow:hidden;border:2px solid #3f3f46;border-left:6px solid '.$bar.';border-radius:8px;background:#27272a;color:#fafafa;font-size:11px;line-height:1.15;width:112px;';
    $name = 'font-weight:700;';
    $price = 'color:#a1a1aa;font-size:10px;';
    $photo = 'background:linear-gradient(135deg,#c2410c 0%,#f59e0b 45%,#65a30d 100%);';
    $badge = 'position:absolute;top:4px;right:4px;padding:0 4px;border-radius:4px;background:rgba(24,24,27,.85);font-size:10px;';
@endphp
<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start" aria-label="Vista previa de los estilos">
    @foreach (ProductCardStyle::cases() as $style)
        @php($on = $style === $selected)
        <figure style="margin:0;display:flex;flex-direction:column;gap:4px;align-items:center;padding:6px;border-radius:10px;{{ $on ? 'outline:2px solid #f59e0b;background:rgba(245,158,11,.08);' : 'opacity:.75;' }}">
            @switch($style)
                @case(ProductCardStyle::Text)
                    <div style="{{ $card }}flex-direction:column;justify-content:space-between;height:58px;padding:5px 6px">
                        <div style="display:flex;justify-content:space-between;gap:4px"><span style="{{ $name }}">Prosciutto e funghi</span><span style="{{ $price }}">½</span></div>
                        <span style="{{ $price }}">desde 9,50 €</span>
                    </div>
                    @break
                @case(ProductCardStyle::ImageTop)
                    <div style="{{ $card }}flex-direction:column;height:104px">
                        <div style="{{ $photo }}height:56px"></div>
                        <span style="{{ $badge }}">½</span>
                        <div style="padding:4px 6px;display:flex;flex-direction:column;gap:2px"><span style="{{ $name }}">Prosciutto e funghi</span><span style="{{ $price }}">desde 9,50 €</span></div>
                    </div>
                    @break
                @case(ProductCardStyle::ImageLeft)
                    <div style="{{ $card }}align-items:center;gap:6px;height:58px;padding:5px 6px">
                        <div style="{{ $photo }}flex:none;width:38px;height:38px;border-radius:6px"></div>
                        <div style="display:flex;flex-direction:column;gap:2px;min-width:0"><span style="{{ $name }}">Prosciutto e funghi</span><span style="{{ $price }}">desde 9,50 € · ½</span></div>
                    </div>
                    @break
                @case(ProductCardStyle::ImageBackground)
                    <div style="{{ $card }}flex-direction:column;justify-content:flex-end;height:104px;{{ $photo }}">
                        <span style="{{ $badge }}">½</span>
                        <div style="padding:4px 6px;background:#18181b;display:flex;flex-direction:column;gap:2px"><span style="{{ $name }}">Prosciutto e funghi</span><span style="{{ $price }}">desde 9,50 €</span></div>
                    </div>
                    @break
            @endswitch
            <figcaption style="font-size:12px;{{ $on ? 'font-weight:700' : '' }}">{{ $style->label() }}</figcaption>
        </figure>
    @endforeach
    <p style="flex-basis:100%;margin:0;font-size:12px;color:#a1a1aa">Sin foto, el producto sale con sus iniciales («PF») sobre un fondo suave del color de su categoría.</p>
</div>
