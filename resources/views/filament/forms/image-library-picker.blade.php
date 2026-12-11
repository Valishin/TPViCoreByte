{{--
    Selector de la biblioteca de imágenes (ficha del producto → Foto → «Seleccionar imagen»).
    Arriba, las sugeridas para el nombre del producto (la primera, destacada); debajo, toda la
    biblioteca con buscador y filtro por categoría. Se filtra en el navegador: es instantáneo.
    Variables: $query (nombre del producto), $suggested (ids con su puntuación), $items, $categories.
--}}
@php($statePath = $getStatePath())
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="c-library-picker"
        x-data="{
            state: $wire.$entangle(@js($statePath)),
            search: '',
            category: '',
            items: @js($items),
            norm(text) {
                return (text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, ' ').trim()
            },
            get filtered() {
                const words = this.norm(this.search).split(' ').filter((w) => w.length > 0)
                return this.items.filter((item) =>
                    (this.category === '' || item.category === this.category)
                    && words.every((w) => item.haystack.includes(w)))
            },
        }"
    >
        <style>
            .c-library-picker { display: grid; gap: 1.25rem; }
            .c-library-picker__title { font-size: .95rem; font-weight: 600; margin: 0 0 .5rem; }
            .c-library-picker__hint { font-size: .85rem; opacity: .7; margin: 0; }
            .c-library-picker__grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: .625rem; }
            .c-library-picker__grid--suggested { grid-template-columns: repeat(auto-fill, minmax(132px, 1fr)); }
            .c-library-picker__all { max-height: 46vh; overflow-y: auto; padding: 2px; }
            .c-library-picker__tile { position: relative; display: flex; flex-direction: column; gap: .35rem; min-height: 48px; padding: .4rem;
                border: 2px solid rgb(0 0 0 / .08); border-radius: .6rem; background: transparent; text-align: left; cursor: pointer; }
            .dark .c-library-picker__tile { border-color: rgb(255 255 255 / .12); }
            .c-library-picker__tile:hover { border-color: rgb(249 115 22 / .5); }
            .c-library-picker__tile--selected { border-color: rgb(249 115 22); box-shadow: 0 0 0 2px rgb(249 115 22 / .35); }
            .c-library-picker__tile--best { border-color: rgb(249 115 22 / .55); background: rgb(249 115 22 / .06); }
            .c-library-picker__img { width: 100%; height: auto; aspect-ratio: 1; border-radius: .4rem; object-fit: cover; background: rgb(0 0 0 / .05); }
            .c-library-picker__name { font-size: .8rem; line-height: 1.2; font-weight: 500; }
            .c-library-picker__badge { position: absolute; top: .65rem; left: .65rem; padding: .1rem .45rem; border-radius: 999px;
                background: rgb(249 115 22); color: #fff; font-size: .7rem; font-weight: 600; }
            .c-library-picker__filters { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .75rem; }
            .c-library-picker__search, .c-library-picker__select { min-height: 44px; padding: .4rem .7rem; border-radius: .5rem;
                border: 1px solid rgb(0 0 0 / .15); background: transparent; color: inherit; font-size: .9rem; }
            .c-library-picker__search { flex: 1 1 14rem; }
            .dark .c-library-picker__search, .dark .c-library-picker__select { border-color: rgb(255 255 255 / .2); }
            .dark .c-library-picker__select option { background: #18181b; }
        </style>

        <section>
            @if ($suggested !== [])
                <h3 class="c-library-picker__title">Sugeridas para «{{ $query }}»</h3>
                <div class="c-library-picker__grid c-library-picker__grid--suggested">
                    @foreach ($suggested as $i => $s)
                        <button type="button" wire:key="sug-{{ $s['id'] }}"
                            class="c-library-picker__tile @if ($i === 0) c-library-picker__tile--best @endif"
                            :class="{ 'c-library-picker__tile--selected': state === @js($s['id']) }"
                            x-on:click="state = @js($s['id'])">
                            @if ($i === 0)<span class="c-library-picker__badge">La más parecida</span>@endif
                            <img class="c-library-picker__img" src="{{ $s['url'] }}" width="400" height="400" loading="lazy" decoding="async" alt="">
                            <span class="c-library-picker__name">{{ $s['name'] }}</span>
                        </button>
                    @endforeach
                </div>
            @elseif (filled($query))
                <p class="c-library-picker__hint">No hay ninguna imagen parecida a «{{ $query }}». Búscala abajo o sube tu propia foto.</p>
            @else
                <p class="c-library-picker__hint">Escribe antes el nombre del producto y aquí saldrán las imágenes que mejor le van.</p>
            @endif
        </section>

        <section>
            <h3 class="c-library-picker__title">Toda la biblioteca</h3>
            <div class="c-library-picker__filters">
                <input type="search" class="c-library-picker__search" x-model="search" placeholder="Buscar: calamares, caña, tarta…" aria-label="Buscar en la biblioteca">
                <select class="c-library-picker__select" x-model="category" aria-label="Categoría">
                    <option value="">Todas las categorías</option>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="c-library-picker__all">
                <div class="c-library-picker__grid">
                    <template x-for="item in filtered" :key="item.id">
                        <button type="button" class="c-library-picker__tile"
                            :class="{ 'c-library-picker__tile--selected': state === item.id }"
                            x-on:click="state = item.id">
                            <img class="c-library-picker__img" :src="item.url" width="400" height="400" loading="lazy" decoding="async" alt="">
                            <span class="c-library-picker__name" x-text="item.name"></span>
                        </button>
                    </template>
                </div>
                <p class="c-library-picker__hint" x-show="filtered.length === 0">Ninguna imagen con esa búsqueda.</p>
            </div>
        </section>
    </div>
</x-dynamic-component>
