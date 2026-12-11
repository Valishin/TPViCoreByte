# Diseño táctil y teclado en pantalla

Requisitos de diseño de la SPA del TPV (caja y móviles). Recoge lo definido en
las fases 5-6 (sala), 9 (cobro y caja) y los ajustes posteriores. Toda pantalla
nueva debe cumplirlos.

## Contexto

- Pensado para un **bar en pleno servicio**: se usa de pie, con prisa, con los
  dedos mojados y a veces a pleno sol en la terraza.
- **Una sola app con dos disposiciones:**
  - **Caja**: pantalla táctil horizontal de **≥ 1024 px** (el mini PC, Chromium
    en modo kiosko).
  - **Móvil**: vertical, los móviles de los camareros por la IP local.

## Reglas generales

1. **Alto contraste** y **legible a un metro de distancia**.
2. **Objetivos táctiles mínimos: 64 px en caja y 48 px en móvil.**
3. **Sin animaciones lentas** (como mucho una transición breve).
4. **Ninguna acción frecuente debe necesitar más de 2 toques.**
5. **Evitar confirmaciones**, salvo para **anular algo ya enviado** (y acciones
   irreversibles equivalentes: anular un ticket, cerrar caja con mesas abiertas).
6. **Temas:** **oscuro por defecto en caja** y **claro disponible en ambas**
   disposiciones, con un interruptor que se recuerda **por dispositivo**
   (localStorage). **Ambos de alto contraste.**
7. **Estilos con SCSS y metodología BEM.** Sin Tailwind ni frameworks
   utility-first ni frameworks de UI en la SPA.
8. Antes de programar pantallas: **tokens** (colores, tipografía, espaciados,
   tamaños táctiles) y una **librería de componentes BEM reutilizables**: botón,
   teclado numérico, hoja inferior, modal, tarjeta de mesa, tarjeta de
   producto, línea de pedido y toast.

## Elementos siempre visibles

- **Camarero actual**, **indicador de conexión** y **avisos de impresora**.
- **Botón de bloquear** (en móvil, dentro del menú de la barra).
- **Barra superior en móvil:** solo el camarero, la conexión y los avisos. El
  **nombre del local solo en caja** (recortado en móvil no aporta).
- **Avisos de impresión persistentes** (no un toast que desaparece) en todas
  las pantallas, con mesa e impresora, y acciones **Reintentar** y **Enviar a
  otra impresora**.

## Botones principales siempre a la vista (cualquier pantalla)

Los botones que cierran una tarea (**Cobrar**, **Añadir pago**, **Cancelar**, **Guardar**, **Crear**,
**Enviar**…) **nunca dependen de que la pantalla sea panorámica o alta**: si no caben, desplaza el
contenido, no los botones.

- **Vista con lista larga:** la lista lleva su propio desplazamiento (`min-height: 0` +
  `overflow-y: auto`) y la columna o vista no crece más que la pantalla (en una rejilla,
  `grid-template-rows: minmax(0, 1fr)`; si no, una fila `auto` crece con el contenido y empuja los
  botones fuera).
- **Barra de acciones:** `c-action-bar`, como hijo directo del `<main>` (pegada abajo), o la barra
  pegajosa de la propia columna (`v-checkout__actions`). En móvil y por debajo de 1024 px, donde
  desplaza la página entera, la barra va fija abajo y el contenido le reserva el hueco.
- **Modales:** `ModalDialog` con los botones en `#actions` (pegados abajo; el contenido desplaza) y
  `BottomSheet` con su pie. No poner los botones dentro del contenido.
- Un botón secundario que no quepa abajo se sube junto al título (como «Para llevar sin teléfono»).

### Resoluciones con las que se prueba la caja

Cada pantalla o modal nuevo de la SPA se mira, como mínimo, a:

| Resolución | Qué es | Disposición |
|---|---|---|
| **1024×768** | Monitor 4:3 del taller y muchas cajas táctiles: **la de referencia** | caja |
| 1280×1024 | 5:4 | caja |
| 1366×768 | Panorámica baja | caja |
| 800×600 | Pantallas pequeñas (por debajo de 1024 px se usa la de móvil) | móvil |
| 390×844 | Móvil de camarero | móvil |

En cada una: ningún botón principal fuera de la pantalla ni tapado, y la página entera no debe
desplazar en caja (cada zona desplaza por su cuenta).

## Teclado en pantalla

### Reglas del teclado y del ratón

- **En la caja no se usa el teclado del sistema** (el del sistema operativo o
  el del navegador en modo kiosko): todo se introduce con teclados propios de la
  app.
- **Números** (PIN, importes, cantidades, comensales, fondo y arqueo):
  **teclado numérico propio**.
- **Notas rápidas configurables en Filament:** cada categoría tiene su lista
  ordenable ("Sin hielo", "Poco hecha"…) y hay unas **generales del local**
  (Ajustes del local) para todas. En la línea del pedido salen como botones,
  primero las de la categoría y después las generales: **un toque añade o
  quita**, se pueden marcar varias, y **"Nota libre"** queda para lo demás. La
  nota de la línea es un solo texto: las rápidas en su orden y detrás la libre.
- **Teclado en pantalla propio para texto** (`c-keyboard`): QWERTY español
  con **ñ**, fila de números, signos básicos (`, . - / @ º ª #`), espacio
  grande, borrar y **"Hecho"**. **Acentos con tecla muerta:** `´` y después la
  vocal da á é í ó ú (mientras está pendiente, las vocales ya se ven con
  tilde); `¨` + u da ü; dos pulsaciones escriben el signo. Mayúsculas: un toque
  para una letra, dos para bloquear. Pone mayúscula al empezar el campo o la
  frase (no en email/URL).
  - **Alto fijo y como mucho un 40 % de la pantalla** (`clamp()` en `_keyboard.scss`): las teclas
    se reparten ese alto, entre 44 y 64 px. No cambia de alto al pasar de un campo a otro.
  - **Aparece al enfocar cualquier campo de texto en la caja.** Mientras está abierto publica su
    alto en `--keyboard-height` (`html[data-keyboard="open"]`) y **la app y las ventanas usan
    solo lo que queda encima** (`100dvh - --keyboard-height`): nada queda debajo del teclado.
  - **El campo activo siempre a la vista:** al enfocarlo se desplaza su contenedor (la vista, el
    cuerpo de la hoja o el modal; nunca la página) para que se vean la etiqueta y el campo y, si
    caben, el campo de antes y el de después. Las barras de botones pegadas abajo cuentan como
    tapadas.
  - **Ventanas con el teclado abierto:** pegadas arriba y con todo el alto disponible; cabecera y
    pie compactos (botones de 48 px).
  - **Barras de botones de abajo** (`c-action-bar`, pie de las hojas, botones de los modales):
    con el teclado abierto se quedan en una fila justo encima de él. Al cerrarlo vuelven a su
    sitio.
  - **Vista previa** (etiqueta y texto en una franja fina encima del teclado): **solo si el campo
    no se ve** (lo tapa algo); si se ve, no sale y no gasta sitio.
  - **"Siguiente →"** pasa al siguiente campo de texto de la misma ventana (o de la vista) sin
    cerrar el teclado; en el último no hace nada. **"Hecho"** confirma y cierra. **"Ocultar"**
    esconde el teclado sin soltar el campo (se puede seguir con el teclado físico); vuelve al
    tocar el campo.
  - **Modo numérico compacto** (3 columnas de cifras y una de acciones, `+` y `-`; con `,` y `.`
    en importes) en los campos `type="tel"` o `inputmode="numeric|tel|decimal"`, o con
    `keyboard="numeric"` / `v-keyboard="'numeric'"`. `keyboard="text"` lo fuerza a texto. Los
    NIF/CIF van con el de texto: llevan letras.
  - **Avisos de validación** (`TextField :error`): no salen mientras se rellena el campo por
    primera vez, sino al salir de él o cuando el formulario ha intentado enviarse
    (`:validated`). Los botones de guardar no se desactivan por un campo vacío: al tocarlos se
    dice lo que falta.
  - **Convive con el teclado físico:** se puede escribir con los dos en el
    mismo campo.
  - **En caja nunca se abre el teclado del sistema** (`inputmode="none"` en
    todos los campos de texto, también con el ajuste desactivado).
  - **En móvil no se usa:** se usa el teclado del teléfono (numérico en los
    campos numéricos).
- **Ajuste "Mostrar teclado en pantalla en caja"** (Ajustes del local → TPV,
  activado por defecto). Desactivado, en la caja solo se escribe con el
  teclado físico.
- **El ratón no puede romper nada:** todo funciona igual con un clic que con
  un toque (sin gestos que solo existan en táctil, sin dobles disparos con
  dobles clics). **Nada depende del hover:** ninguna acción ni información se
  ve solo al pasar el ratón por encima. El hover puede cambiar el color, pero
  nada más.

> **Estado (29/10/2026):** todo lo anterior está implementado (teclados
> numéricos, teclado en pantalla con modo numérico, ajuste del local y notas
> rápidas por categoría y generales).

### PIN (entrada y autorización de encargado)

- **Rejilla de usuarios** con iniciales y color, y **teclado numérico grande**
  para el PIN.
- **Igual en caja y en móvil:** primero **"Seleccione el usuario"** (personal
  de sala y, aparte, **Repartidores**); al tocar uno, la lista se sustituye por
  el usuario elegido (con **"Cambiar"**) y el teclado con **"Introduce tu
  PIN"**. En caja, todo **centrado**.
- Tras un bloqueo, el usuario que estaba ya viene elegido: solo teclea el PIN.
- La **autorización de encargado** se pide en un modal (elegir encargado y
  teclear su PIN) **sin cerrar la sesión del camarero**.

### Importes (cobro, fondo de caja, arqueo)

- **Entrada en euros normales, no tipo datáfono:** teclear **"20" son
  20,00 €**; la tecla **","** introduce los céntimos (**máximo 2 decimales**);
  **tecla de borrar**.
- **Botones rápidos de billetes (5, 10, 20, 50 €) e "Importe exacto".**
- En **tarjeta y Bizum** (datáfono externo) se **propone por defecto el
  importe pendiente**; solo se confirma.
- **Teclado numérico propio** para el fondo inicial y el arqueo, con
  **desglose opcional por billetes y monedas**.

## Pantallas

### Plano de mesas

- Pestañas por sala. En **caja**, la sala **tal como se diseñó** en /admin
  (lienzo en unidades lógicas escalado al hueco, nunca píxeles fijos), con su
  decoración; en **móvil**, **rejilla compacta** por número o «Plano» a escala
  con zoom (botones y pellizco).
- **Tamaño mínimo táctil** de cada mesa en pantalla (64 px en caja, 48 en
  móvil) aunque en el diseño sea pequeña, agrandada desde su centro.
- **Contenido según el tamaño en pantalla:** completo (número, grupo, importe,
  cuentas, tiempo, comensales, camarero), compacto (número, importe y cuentas)
  o mínimo (número e importe). El texto se ajusta y **nunca se corta**; lo que
  no cabe está en la etiqueta accesible, al tocarla o en la comanda.
- **Giro:** gira la forma de la mesa; el contenido queda siempre horizontal.
- **Colores por estado**, **importe** y **tiempo abierta** en cada mesa.
- Mesa libre: al tocarla se piden los comensales y se abre.
- Mesa con **varias cuentas**: muestra **"N cuentas"** con el total de todas y
  al tocarla se elige cuál abrir (importe y líneas resumidas).

### Comanda

- **Caja:** categorías (con su color), productos y líneas del pedido **a la vez**.
- **Móvil:** categorías → productos, con el resumen del pedido en una **hoja
  inferior desplegable**.
- Producto con variantes, modificadores, menú o mitad y mitad: **hoja de
  configuración paso a paso** con validación de mínimos/máximos.
- **Las líneas pendientes de enviar se distinguen claramente** de las enviadas:
  **arriba y destacadas**. Las enviadas, **agrupadas por envío**
  ("1.er envío 21:14", "2.º envío 21:32"), cada envío con su estado de
  impresión (impreso / fallido).
- **Botón "Enviar" grande con el número de líneas pendientes.**
- **Tocar un producto lo selecciona** y debajo salen sus acciones: **papelera**
  (icono SVG, no emoji: el kiosko no tiene fuente de emojis) **Quitar** si no
  se ha enviado o **Anular** si ya se envió (pide motivo e imprime la
  ANULACIÓN), **Cantidad y notas** y **Quitar descuento / invitación**. Otro
  toque lo deselecciona.
- **Descuentos e invitaciones a la vista** en cada producto (tipo, motivo y lo
  que restan) y el desglose antes del total; se pueden quitar mientras no se
  haya cobrado (también el descuento al pedido).

### Cobro

- **Resumen grande**: líneas, descuentos, desglose de IVA y **TOTAL muy visible**.
- **Métodos de pago con botones grandes**: Efectivo, Tarjeta, Bizum, Otro.
- **Cambio mostrado en grande.**
- El botón **Cobrar se deshabilita mientras el cobro está en curso**.

---

## Cómo se aplica en el código

- Tokens en `resources/scss/_tokens.scss` y temas en `_themes.scss`
  (`html[data-theme]`). Tamaño táctil en `var(--touch)`: 48 px y 64 px con
  `html[data-layout="pos"]`.
- La disposición la decide `resources/js/composables/useLayout.js` (caja si la
  pantalla es horizontal y de al menos 1024 px).
- Componentes BEM en `resources/scss/components/` (`c-…`) y vistas en
  `resources/scss/views/` (`v-…`). Teclados: `NumericKeypad.vue` (PIN y
  números) y `AmountKeypad.vue` (importes en euros).
- **Ventanas superpuestas** (modales, hojas, «Unir mesas»): pila de
  `composables/useLayer.js`. La última abierta queda siempre encima (z-index
  por su posición en la pila, no por el orden del DOM) y es la única que
  recibe toques y teclas: las de debajo y la app quedan `inert`; el foco pasa
  a la ventana nueva y vuelve al cerrarla. El teclado en pantalla y los avisos
  van por encima de toda la pila. Una ventana nueva usa `ModalDialog` o
  `BottomSheet` (o `useLayer` si es propia).
- **Importes fuera de lo normal:** fondo de caja, arqueo, efectivo entregado y
  propina tienen un máximo (Ajustes del local → TPV); por encima se pide
  confirmación con el importe en grande (`stores/amountGuard.js`). El importe
  que se envía se fija al pulsar, antes de pedir la autorización.
- Teclado en pantalla: `components/OnScreenKeyboard.vue` (montado una vez en
  `App.vue`, escucha el foco de **cualquier** `<input>` de texto o
  `<textarea>`) con la lógica en `composables/useOnScreenKeyboard.js`. Para un
  campo nuevo no hay que hacer nada; para elegir el modo:
  `<TextField v-model="…" label="Teléfono" keyboard="numeric" />` o la
  directiva `v-keyboard="'numeric'"` (`'off'` lo desactiva en ese campo).
  Estilos en `scss/components/_keyboard.scss`.
- Notas rápidas: `components/QuickNotes.vue` con `catalog.quickNotesFor(productId)`
  y `utils/notes.js`; vienen en la carta (`/api/catalog`: `categories[].quick_notes`
  y `quick_notes` generales).
