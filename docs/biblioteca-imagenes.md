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
   Guárdala como `<id>.png` (o `.jpg`/`.webp`) en una carpeta cualquiera, por ejemplo
   `~/biblioteca-originales`.
3. Construye y valida:

```bash
./vendor/bin/sail artisan tpv:image-library:build --source=/ruta/a/biblioteca-originales
```

   Convierte cada original a WebP de 400 px (recorte cuadrado centrado, ≤ 40 KB), escribe
   `catalog.json` y al final pasa la validación. Sin `--source`, rehace solo el catálogo con las fotos
   que ya hay (por ejemplo, tras cambiar palabras clave).

```bash
./vendor/bin/sail artisan tpv:image-library:check
```

   Avisa de ids repetidos, categorías desconocidas, archivos que faltan, imágenes sin entrada y
   tamaños o pesos fuera de rango (400×400 y entre 1 y 60 KB; más de 40 KB es solo aviso).
4. Haz commit de `catalog.json` y de `images/`. Los originales no van en el repositorio.

Para quitar una imagen, borra su fila del CSV y su `images/<id>.webp` y vuelve a construir. Los
productos que ya la usaban conservan su copia.
