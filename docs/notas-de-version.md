# Notas de versión

Cambios de cada versión del TPV: para el cliente (lo que nota) y para el taller (lo que hay que saber al
desplegar). Las versiones publicadas llevan su etiqueta `vX.Y.Z` en git.

Desde la 1.1.6, **lo que ve el cliente** se escribe en `resources/changelog/changelog.json` (sale en
«Acerca de» y en el aviso tras actualizar; ver [CONTRIBUTING.md](../CONTRIBUTING.md)). Este documento
queda para el taller.

## Próxima versión

### Para el taller

- **Novedades en «Acerca de»** y aviso «Novedades de la versión X» una vez por dispositivo tras
  actualizar. `tpv-publicar` ya no publica una versión sin su entrada en
  `resources/changelog/changelog.json` (las etiquetas anteriores, sin registro, siguen pudiéndose
  publicar). Hay que actualizar los scripts del taller (`preparar-taller`) para que lo compruebe.
- **Cobro en pantallas 4:3 y 5:4:** la columna de pago cabe entera sin desplazar (teclado flexible,
  tamaños según el alto de la pantalla) y las pestañas «Todo junto / Por productos» ya no se recortan.
  En el cobro no sale la etiqueta «Móviles: …».
- **Teclado en pantalla:** más bajo (≤ 40 % de la pantalla), «Siguiente» entre campos, numérico
  compacto según el campo y vista previa solo si el campo queda tapado. Con el teclado abierto la app
  y las ventanas se encogen encima de él y llevan el campo activo a la vista; las barras de botones se
  compactan en una fila. «Guardar cliente», «Crear y añadir productos» y «Guardar y usar en la
  factura» ya no salen desactivados: al tocarlos dicen lo que falta.
- **Fotos de productos** (/admin → Carta → Productos → Foto): al subirla se recorta cuadrada y se guarda
  en WebP de 400 px (≤ 40 KB) en `storage/app/public/productos`; la original no se guarda. Entran en la
  copia de seguridad con el resto de `storage/app`. Ajuste nuevo en Ajustes del local → **Pantalla de
  pedido**: «Visualización de productos» (por defecto «Solo texto»: nada cambia para quien ya la usa) y
  «Mostrar imágenes en móviles» (por defecto no). La imagen del equipo lleva ahora la extensión `exif`
  (gira bien las fotos hechas con el móvil).
- **Biblioteca de imágenes** (docs/biblioteca-imagenes.md): /admin → Productos → Foto → «Seleccionar
  imagen» y «Asignar imágenes sugeridas». Mientras `resources/image-library/catalog.json` esté vacío no
  se ve nada; antes de publicarla, genera las fotos con `docs/image-library-prompts.csv` y pasa
  `tpv:image-library:build` y `tpv:image-library:check`. Migración nueva
  `2026_12_11_000002_add_product_image_library_id` (solo añade `products.image_library_id`).
- **Ajuste de la foto** (Ajustes del local → Pantalla de pedido): «Encajar (se ve entera)», por
  defecto, o «Rellenar (recorta)». Solo para las fotos subidas; las de la biblioteca se ven siempre
  enteras sobre blanco. En «Foto arriba» la foto va en 16:9 y en «Foto de fondo», con la foto entera o
  sin foto, la foto queda encima de la franja del nombre. Migración nueva
  `2026_12_11_000003_add_product_image_fit` (solo añade `settings.product_image_fit`).
- **Migración nueva** `2026_12_11_000001_add_product_images`: solo añade columnas
  (`products.image_path`, `settings.product_card_style`, `settings.product_images_mobile`). Si se
  vuelve a la versión anterior, la caja sale en «Solo texto» y las fotos siguen en el disco.

## 1.1.6 (10/12/2026)

### Para el cliente

- **Grupos de modificadores por categoría** (/admin → Carta):
  - en la ficha de una categoría se eligen sus grupos de modificadores, ordenados arrastrando. Los tienen
    todos los productos de la categoría, también los que se creen o se muevan a ella después (los de tipo
    menú no; los platos de dentro de un menú, sí, los de su propia categoría);
  - en la ficha del producto, pestaña Modificadores, se ven los «De la categoría», con la opción «No
    aplicar en este producto», y los propios del producto, ahora también ordenables;
  - en caja salen primero los de la categoría y después los propios; un grupo que viene de los dos sitios
    sale una sola vez;
  - en la ficha de un grupo se ve dónde se aplica, y «Aplicar a categorías…» lo añade a varias de golpe,
    con la opción de quitar las asignaciones producto a producto que ya cubre la categoría.
- Lo ya vendido no cambia: pedidos, tickets y facturas guardan sus modificadores como siempre.
- **Pantallas 4:3 y bajas (1024×768, 800×600):**
  - al cobrar «Por productos», el botón «Cobrar a este cliente» ya no queda fuera de la pantalla;
    la lista de productos y la columna de pago desplazan cada una por su cuenta;
  - en «Nuevo pedido» (para llevar y a domicilio), «Guardar cliente» y «Crear y añadir productos»
    quedan fijos abajo, y «Para llevar sin teléfono» sube junto al título;
  - en el móvil, los botones de cobrar quedan fijos abajo.

### Para el taller

- **Migraciones:** solo tablas nuevas (`category_modifier_group`, `product_modifier_group_exclusions`),
  compatibles con la versión anterior.
- **Volver a la versión anterior:** esa versión no conoce las tablas nuevas. En caja, los productos se
  quedan solo con los grupos asignados producto a producto: dejan de pedirse los heredados de la
  categoría, también los obligatorios. No afecta a lo ya vendido, y al volver a esta versión todo
  reaparece como estaba. Si hay que volver atrás en un local que ya usa grupos por categoría, avísale.
- **Licencias (fase L3, modo observar):** apagadas por defecto (`TPV_LICENCIA=no`). Ver
  [licencias.md](licencias.md) §12.
