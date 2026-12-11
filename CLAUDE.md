# TPV Hostelería — reglas del proyecto

TPV local-first para hostelería: Laravel 13 (PHP 8.4) + PostgreSQL + Sanctum
(SPA con cookies) + Reverb + Filament 5 (/admin) + Vue 3 SPA. Entorno con Sail
(`./vendor/bin/sail …`); Vite se ejecuta en el host (`npm run dev`). Ver
README.md y docs/.

## Reglas clave (obligatorias)

1. **Diseño:** toda pantalla de la SPA cumple [docs/diseno-tactil.md](docs/diseno-tactil.md)
   (64 px en caja / 48 px en móvil, alto contraste, ≤ 2 toques, teclados propios…). Los botones
   principales siempre a la vista: se prueba **siempre a 1024×768** (4:3), además de 1280×1024,
   1366×768, 800×600 y móvil 390×844.
2. **Importes en céntimos** (`integer`). Nunca floats. IVA y porcentajes en
   puntos básicos (1000 = 10 %). Aritmética con `App\Support\Money`; formato con
   `App\Support\Format` (PHP) y `resources/js/utils/format.js` (JS).
3. **Tickets inmutables:** no se editan ni se borran (modelo + trigger de
   PostgreSQL). Solo cambian `payment_status`/`paid_at` y `status` de emitido a
   rectificado. Para corregir: rectificativo (`RectificationService`).
4. **Snapshots:** las líneas de pedido y de ticket copian nombre, precio, IVA
   aplicado y modificadores; el pedido a domicilio copia nombre, teléfono y
   dirección del cliente; el ticket copia los datos fiscales del emisor.
   Cambiar la carta o un cliente nunca altera pedidos ni tickets.
5. **SPA con SCSS + BEM**, sin Tailwind ni frameworks de UI (`c-` componentes,
   `v-` vistas, tokens en `resources/scss/_tokens.scss`). Filament usa lo suyo.
6. **El estado de las mesas (`tables.status`) solo lo cambia `OrderService`**
   (los demás servicios lo llaman: `OrderSender`, `TicketIssuer`). Nunca desde controladores,
   Filament ni la SPA.
7. **Cobros con idempotencia:** `/checkout` exige `idempotency_key` (una por
   intento de cobro); la misma clave devuelve el mismo ticket.
8. **La exportación fiscal debe funcionar siempre**, también en el futuro modo
   solo consulta (`App\Support\ReadOnlyMode`, `#[AllowedInReadOnly]`).
9. **La impresión nunca puede bloquear una petición web.** Una petición web
   no imprime: crea el `print_job`, lo manda a la cola `printing` y, si tiene que
   enseñar el resultado ("Imprimir prueba"), espera como mucho
   `PRINTER_WEB_WAIT` (5 s) con `PrintJobDispatcher::waitFor()`. La escritura
   en la impresora tiene siempre un plazo (USB: `UsbDeviceWriter`, no
   bloqueante con `stream_select`, sin depender de pcntl).

## Otras convenciones

- Identificadores en inglés; valores de enum y textos de interfaz en español.
- Lógica de negocio en servicios (`app/Services`); controladores finos.
- Eventos de pantalla: `ShouldBroadcastNow` + `ShouldDispatchAfterCommit` en el
  canal privado `pos`. La impresión va por la cola `printing` (`print_jobs`);
  un envío fallido nunca se reimprime solo.
- Autorización de encargado con `AuthorizationService` (token de un solo uso).
- Tests contra PostgreSQL (`./vendor/bin/sail test`) y de componentes de la SPA
  (`npm run test:js`); toda la suite debe pasar.
  Formato con `./vendor/bin/sail bin pint`.
- **Pruebas en el navegador** siempre en el entorno aislado `scripts/ui-tmp.sh` (base `ui_tmp`,
  `127.0.0.1:8091`), nunca contra la base de desarrollo; ver CONTRIBUTING.md.
- **Migraciones compatibles hacia atrás** (la versión anterior funciona con el esquema
  nuevo): añadir primero, borrar o renombrar dos versiones después; nunca tocar datos
  fiscales. Ver docs/actualizaciones-remotas.md §4.
- **Actualizar los equipos**: desde el taller con `tpv-publicar` y `tpv-desplegar`
  (docs/actualizar-a-mano.md); nunca con `install.sh`. Los scripts del equipo viajan
  en la imagen (`scripts/host/equipo.lista`).
- Commits pequeños por bloques, en español.
