# Biblioteca de imágenes de hostelería

Fotos de platos y bebidas que vienen **dentro del programa**: el cliente las asigna a sus
productos sin buscarlas en internet. Se instalan y se actualizan con la TPV y funcionan sin
conexión.

## Dónde está

| Qué | Dónde |
|---|---|
| Lista de productos y prompts para generar las fotos | `docs/image-library-prompts.csv` |
| Catálogo (id, archivo, nombre, categoría, palabras clave) | `resources/image-library/catalog.json` |
| Fotos (WebP cuadrado de 400 px, ≤ 40 KB) | `resources/image-library/images/<id>.webp` |
| Búsqueda y sugerencias | `App\Services\Catalog\ImageLibrary` |

El catálogo solo lleva las imágenes que existen. Mientras esté vacío, en /admin no salen ni
«Seleccionar imagen» ni «Asignar imágenes sugeridas».

## Cómo se usa en /admin

- **Ficha del producto → Foto → «Seleccionar imagen»**: arriba, «Sugeridas para «Calamares»»
  (hasta 6, la primera destacada); debajo, toda la biblioteca con buscador y filtro por categoría.
  Al lado sigue «Subir mi propia foto».
- **Producto nuevo**: al escribir el nombre, si hay una coincidencia muy clara, se propone sola.
  No se guarda hasta pulsar «Crear»; con «Quitar» se descarta.
- **Productos → «Asignar imágenes sugeridas»**: lista producto → imagen para los productos sin foto.
  Se desmarcan las que no convencen y se asignan las demás de golpe.
- La imagen elegida **se copia** a las fotos del producto (`storage/app/public/productos`), no se
  enlaza: si una actualización cambia o quita una imagen de la biblioteca, la carta del cliente no
  cambia. El producto guarda de qué imagen salió (`products.image_library_id`).

## Cómo se ordenan las sugerencias

El nombre del producto se normaliza: minúsculas, sin acentos ni signos, sin palabras vacías («de»,
«a la», «con», «amb»…), sin cifras ni unidades («33 cl») y en singular simple (calamares → calamar).
Después se puntúa cada imagen:

1. Nombre o palabra clave exacta (100 / 96).
2. Todas las palabras del producto en una palabra clave (60-90), o una palabra clave entera dentro del
   nombre del producto (55-85).
3. Todas las palabras del producto en la imagen, repartidas (50-60).
4. Parecida con faltas de ortografía («calamres», 45-47) o coincidencia parcial (15-45).
5. Si la categoría del producto en la carta coincide con la de la imagen («Pizzas», «Bebidas»…), suma 6.

Se propone sola a partir de 80 y entra en la asignación masiva a partir de 55.

## Añadir o cambiar imágenes

1. Añade o edita la fila en `docs/image-library-prompts.csv`:
   - `id` en minúsculas con guiones, que será el nombre del archivo;
   - `categoria`: una de `ImageLibrary::CATEGORIES`;
   - `keywords` separadas por `|`, en castellano y catalán, y en inglés o italiano si es el nombre
     habitual del plato.
2. Genera la foto con el `prompt_generacion` de esa fila (el estilo es común a todas para que la
   biblioteca se vea homogénea: plato blanco, 45°, luz natural, fondo neutro, sin texto ni marcas).
   Con `tpv:image-library:generate` (abajo) quedan en `storage/image-library-raw/<id>.png`; también
   valen fotos hechas a mano con ese nombre (`.png`, `.jpg` o `.webp`) en cualquier carpeta.
3. Construye y valida:

```bash
./vendor/bin/sail artisan tpv:image-library:build --source=storage/image-library-raw
```

   Encaja cada original entero (sin recortar) y centrado en un cuadrado blanco de 400 px con un
   margen de 16 px, lo pasa a WebP (≤ 40 KB), escribe `catalog.json` y al final pasa la validación.
   Las fotos más pequeñas se amplían con Lanczos (Imagick). El lado mayor del original queda en el
   catálogo (`source_px`): por debajo de 150 px la foto no se usa, y por debajo de 400 px es de
   baja resolución (aviso en check y en «Mejorar calidad» de la lista de pendientes). Sin `--source`, rehace solo el catálogo con las fotos
   que ya hay (por ejemplo, tras cambiar palabras clave).

```bash
./vendor/bin/sail artisan tpv:image-library:check
```

   Avisa de ids repetidos, categorías desconocidas, archivos que faltan, imágenes sin entrada y
   tamaños o pesos fuera de rango (400×400 y entre 1 y 60 KB; más de 40 KB es solo aviso). Un
   original de menos de 150 px es un error; de menos de 400 px, un aviso de baja resolución.
4. Haz commit de `catalog.json` y de `images/`. Los originales no van en el repositorio.

Para quitar una imagen, borra su fila del CSV y su `images/<id>.webp` y vuelve a construir. Los
productos que ya la usaban conservan su copia.

## Generar las fotos con una API

`tpv:image-library:generate` lee el CSV y pide cada foto a la API configurada. Solo se usa en el Mac
del taller (en un equipo se niega).

- **Proveedores:** `openai` (gpt-image), `replicate` (FLUX) y `fal` (FLUX).
- **Configuración en el `.env`** (las claves solo ahí, nunca en el repositorio):

```bash
IMAGE_GEN_PROVIDER=openai          # openai | replicate | fal
IMAGE_GEN_QUALITY=medium           # low | medium | high
IMAGE_GEN_MODEL=                   # vacío: el del proveedor según la calidad
IMAGE_GEN_SIZE=1024x1024
IMAGE_GEN_OPENAI_KEY=…
IMAGE_GEN_REPLICATE_TOKEN=…
IMAGE_GEN_FAL_KEY=…
```

  Modelos por calidad (low / medium / high): OpenAI `gpt-image-1` con esa calidad; Replicate
  `flux-schnell` / `flux-dev` / `flux-1.1-pro`; fal `flux/schnell` / `flux/dev` / `flux-pro/v1.1`.
- **Salida:** `storage/image-library-raw/<id>.png` (fuera del repositorio y de la imagen del equipo).
  Las que ya existen se saltan: si se corta, se relanza igual. Cada imagen se apunta en
  `storage/image-library-raw/generate.log` (id, proveedor, modelo, resultado y coste estimado).
- **Opciones:** `--only=<categoría>`, `--ids=a,b,c`, `--limit=N`, `--force` (regenerar),
  `--dry-run` (cuántas y cuánto costaría, sin llamar a nadie), `--provider`, `--model`, `--quality`
  y `--output=<carpeta>`.
- **Errores:** 429 y 5xx se reintentan hasta 5 veces con espera (la que diga `Retry-After`, o 2, 4,
  8, 16 y 32 s). Una clave mala (401/403) para la tanda. Los demás errores se apuntan y se sigue.
- **Coste:** la estimación usa precios públicos aproximados (`config/image_generation.php`); para
  usar el tuyo, `IMAGE_GEN_COST_PER_IMAGE=0.04`.

### Comparar proveedores con 5 fotos

```bash
./vendor/bin/sail artisan tpv:image-library:generate --dry-run --ids=patatas-bravas,cana,cafe-cortado,paella-valenciana,cerveza-tercio --provider=openai
```

```bash
./vendor/bin/sail artisan tpv:image-library:generate --ids=patatas-bravas,cana,cafe-cortado,paella-valenciana,cerveza-tercio --provider=openai --output=storage/image-library-raw/prueba-openai
```

Repite con `--provider=replicate` y `--provider=fal` (cada uno en su carpeta `prueba-…`) y compara.
Cuando elijas, pon ese proveedor en `IMAGE_GEN_PROVIDER` y genera el resto sin `--output`.

## Fotos subidas a mano y lo que falta

En `storage/image-library-raw/` solo cuentan los archivos de la raíz llamados `<id>.png` (o `.jpg`,
`.webp`). Las subcarpetas no se leen nunca, ni al construir ni al validar:

- `_descartes/`: fotos repetidas que no se usan.
- `_marcas/`: fotos con marca (Coca-Cola, Mahou…); no entran en la biblioteca.
- `_sin_id/`: fotos sin id en el CSV.

Para ver lo que falta:

```bash
./vendor/bin/sail artisan tpv:image-library:pendientes
```

Escribe `docs/image-library-pendientes.md`, con los ids sin foto por categoría (lo más pedido en un
bar primero; dentro de cada categoría manda el orden del CSV), el nombre exacto del archivo y el
prompt para copiar. Los que solo tienen una foto de marca en `_marcas/` salen marcados. Al final,
«Mejorar calidad» lista las fotos que ya están pero cuyo original mide menos de 400 px.
