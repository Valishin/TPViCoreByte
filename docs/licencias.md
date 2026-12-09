# Licencias del TPV de alquiler — análisis

Estado: **dudas contestadas (§11); L3 hecha en la TPV, en modo observar (§12)**; icorebyte.com, por hacer
([licencias-icorebyte.md](licencias-icorebyte.md)). Este documento describe el diseño de las dos partes:

- **la TPV**, este repositorio;
- **icorebyte.com**, el servidor de licencias y el panel en su `/admin`, que es otro repositorio.

La parte de icorebyte.com (§7) está escrita para copiarla tal cual como encargo en ese proyecto.

---

## 1. Resumen

- Cada equipo TPV tiene una **licencia firmada con Ed25519**.
  - La emite icorebyte.com con su clave privada.
  - La TPV la comprueba con la clave pública, que viaja en la imagen.
  - Sin la clave privada nadie puede fabricar ni modificar una licencia.
- La licencia lleva **fechas absolutas**:
  - `emitida`;
  - `aviso_desde`, por defecto emitida + 3 días;
  - `caduca`, por defecto emitida + 14 días.

  Con internet, la TPV la renueva cada pocas horas y las fechas avanzan solas. Sin internet, la última licencia válida va consumiendo su plazo.
- El servidor solo decide **el estado comercial**: `activa`, `aviso_impago` o `bloqueada`. La caducidad por falta de conexión la calcula la TPV con las fechas firmadas.
- Ningún fallo de red o del servidor bloquea por sí mismo. Solo cuentan:
  - una respuesta **firmada** de «bloqueada»;
  - que la licencia firmada caduque.

  Una caída de icorebyte.com es «sin conexión», con el mismo plazo.
- **El bloqueo nunca interrumpe el servicio.** Se aplica al intentar *empezar* a trabajar: abrir caja o abrir un pedido sin caja ni pedidos abiertos.
  - Con caja o pedidos abiertos solo se avisa.
  - Consultar y exportar los datos fiscales funciona siempre (regla 8 de CLAUDE.md, `ReadOnlyMode` y `#[AllowedInReadOnly]`, que ya existen).
- **Desbloqueo sin internet:** un código corto (16 caracteres) que se dicta por teléfono. Va atado al ID del equipo, se usa una sola vez y amplía N días.

---

## 2. Arquitectura

```
icorebyte.com (Laravel + Filament)                      Equipo TPV (local)
┌───────────────────────────────────┐   HTTPS   ┌──────────────────────────────────┐
│ /admin → Licencias TPV            │◄──────────│ tpv:licencia:renovar (scheduler) │
│ API /api/tpv/v1/{activar,renovar} │──────────►│ LicenseService (verifica firma)  │
│ Clave privada Ed25519 (fichero)   │  licencia │ LicenseGate (abrir caja/pedido)  │
│ Tablas tpv_licencias, historial…  │  firmada  │ Clave(s) pública(s) en la imagen │
└───────────────────────────────────┘           └──────────────────────────────────┘
```

- **La TPV siempre inicia la conexión** (saliente, HTTPS 443). icorebyte.com nunca entra en los equipos; Tailscale no interviene.
- **TLS normal** (certificados de la imagen), sin fijar el certificado: la firma ya garantiza la integridad. Un intermediario solo puede cortar la conexión, y eso es «sin conexión».
- **Claves públicas en la imagen:** una lista con identificador (`kid`). Lleva la actual y, cuando toque rotar, también la siguiente. Rotar la clave = publicar una versión de la TPV con la nueva y, cuando todos los equipos la tengan, firmar con ella.

### 2.1 ID de equipo

Hoy existen dos identificadores distintos:

- **`EquipmentId`** (`tpv-xxxxxxxxxxxx`, en `storage/app/private/equipo.id`). Lo usan las copias. Viaja dentro de las copias, así que un equipo de sustitución restaurado conserva el ID.
- **El nombre de equipos.txt y el host de Tailscale.** Lo usan `tpv-estado`, `tpv-desplegar` y las actualizaciones. Estos scripts **no conocen todavía el `tpv-…`**.

La licencia se ata a **`EquipmentId`**, que es el ID estable del equipo. Para que sea «el mismo que usan tpv-estado y las actualizaciones», en la fase 5:

- `tpv:estado --json` incluye el ID y el estado de la licencia;
- `tpv-estado` lo enseña en una columna;
- `tpv-equipo-alta` lo apunta junto al nombre y el host.

### 2.2 Huella de la instalación

Además del ID, cada instalación tiene una **huella**: un UUID aleatorio que se crea al instalar y que **no** viaja en las copias, combinado con un hash de `/etc/machine-id`. La TPV la envía en cada renovación. Sirve para detectar que el mismo ID se usa a la vez en dos sitios, por ejemplo una copia restaurada en un segundo PC (§6). No bloquea por sí sola: avisa en el panel.

---

## 3. Formato de la licencia

Es un texto de una línea: `L1.<datos>.<firma>`.

- `datos`: JSON en base64url.
- `firma`: firma Ed25519 en base64url de `L1.<datos>`.

Se guarda tal cual. Contenido del JSON:

| Campo | Ejemplo | Para qué |
|---|---|---|
| `v` | `1` | Versión del formato |
| `kid` | `2026-a` | Qué clave pública la verifica |
| `equipo` | `tpv-k3j9x0a1b2c3` | ID del equipo: otra licencia no vale en este equipo |
| `serie` | `418` | Número creciente por equipo: no se acepta una licencia más antigua que la guardada |
| `emitida` | `2026-12-02T10:00:00Z` | Hora del servidor al emitirla (también sirve de reloj fiable) |
| `estado` | `activa` / `aviso_impago` / `bloqueada` | Estado comercial que se fija en el panel |
| `mensaje` | `"Tienes 2 recibos pendientes…"` | Texto del aviso o del bloqueo (opcional) |
| `aviso_desde` | emitida + 3 d | Desde cuándo se avisa por falta de conexión |
| `caduca` | emitida + 14 d | Fecha límite: después, bloqueo (con las reglas de §5) |
| `renovar_cada` | `4` (horas) | Cada cuánto renueva la TPV |
| `modo` | `aplicar` / `observar` | `observar`: avisa pero **nunca bloquea** (puesta en marcha, taller, pruebas) |
| `cliente` | `{ "nombre": "Bar X", "nif": "B12…" }` | Para enseñarlo en /admin y en la pantalla de bloqueo |
| `contacto` | `{ "telefono": "…", "whatsapp": "…", "email": "…", "web": "…" }` | Contacto de la pantalla de bloqueo. Si falta, el de `config/tpv.php` |

`aviso_desde` y `caduca` se calculan **en el servidor** con los plazos de cada licencia. Así, cambiar los plazos desde el panel no requiere tocar la TPV.

---

## 4. Renovación y estados

### 4.1 Renovación (con internet)

- **Cuándo.** El comando `tpv:licencia:renovar` está en el scheduler cada 15 minutos, pero solo llama si:
  - han pasado `renovar_cada` horas, con un margen aleatorio de ±20 % para que no llamen todos los equipos a la vez; o
  - el equipo acaba de arrancar; o
  - alguien ha pulsado **«Comprobar ahora»** en /admin o en la pantalla de bloqueo.
- **Si falla** (timeout, DNS, TLS, 5xx, respuesta sin firma válida…):
  - reintenta en 15 minutos y, si sigue fallando, cada hora;
  - no cambia nada: sigue mandando la última licencia válida.
- **Si responde con una licencia firmada válida** (firma correcta, `equipo` = este, `serie` ≥ la guardada), la guarda y se aplica su estado.
- **Si responde 401/403** (equipo desconocido o token revocado), cuenta como sin conexión. Además:
  - /admin avisa «Licencia no reconocida por iCoreByte»;
  - aparece en el panel como intento rechazado.

### 4.2 Estados en la TPV

El estado se calcula siempre a partir de la licencia guardada y de la **hora efectiva** (§4.4):

| Estado | Cuándo | Caja | /admin |
|---|---|---|---|
| **activa** | `estado=activa` y ahora < `aviso_desde` | Nada | «Licencia activa hasta…» |
| **aviso_impago** | `estado=aviso_impago` | Aviso discreto con el `mensaje` (ver dudas: ¿solo encargados?) | Aviso con el mensaje |
| **sin conexión (aviso)** | `aviso_desde` ≤ ahora < `caduca` | Aviso: «Sin conexión con iCoreByte desde el dd/mm. Conecta el equipo a internet antes del dd/mm hh:mm o no se podrá abrir caja.» y el teléfono | El mismo aviso, con la última conexión |
| **bloqueo pendiente** | Debería bloquearse (caducada o `bloqueada`), pero hay caja o pedidos abiertos | Aviso al encargado: «Al cerrar caja no se podrá volver a abrir: …motivo…» | El mismo |
| **bloqueada** | Caducada, o `estado=bloqueada`, sin caja ni pedidos abiertos | Pantalla de bloqueo al intentar abrir caja o un pedido | Banner rojo y página Licencia |

- Días 1 a 3 sin conexión: no se ve nada, porque `aviso_desde` está en el futuro.
- Con `modo=observar`, los estados se calculan y se enseñan, pero el bloqueo pasa a ser un aviso.

### 4.3 Desbloqueo

- **Con internet.** En el panel se marca la licencia como activa. La TPV se entera en la siguiente renovación, o en el momento si alguien pulsa «Comprobar ahora» en la pantalla de bloqueo.
- **Sin internet: código offline.**
  1. En el panel: «Generar código» y se eligen los días (por ejemplo 7, con un máximo configurable).
  2. Se dicta por teléfono: `K7Q2-9XMB-T4HN-3PVD`.
  3. En la TPV se escribe en la pantalla de bloqueo o en /admin › Licencia, con el teclado propio.

  Efecto: `caduca` pasa a ser max(caduca, ahora efectiva) + N días y se levanta el bloqueo, del motivo que sea, hasta esa fecha. Si después la TPV conecta, manda lo que diga el servidor. Por eso, si el bloqueo era por impago, el panel recuerda activar también la licencia.

#### Por qué el código no es una firma Ed25519

Una firma Ed25519 ocupa 64 bytes, unos 100 caracteres: no se puede dictar. El código es un **MAC corto** con un secreto propio de cada equipo, que se entrega al darlo de alta por HTTPS y se guarda cifrado en los dos lados.

- **Contenido** (80 bits = 16 caracteres en base32 Crockford, sin O/0 ni I/1 que confundan):
  - contador (16 bits);
  - días (8 bits);
  - día de emisión (16 bits);
  - HMAC-SHA256 truncado a 40 bits.
- **Garantías:**
  - El HMAC incluye el ID del equipo, así que el código solo sirve en ese equipo.
  - El contador solo puede subir: un código no se reutiliza.
  - Caduca 48 h después de generarlo.
  - Se limitan los intentos: 5 cada 15 minutos.
  - Con 40 bits y ese límite, adivinarlo es inviable.
- **Riesgo asumido:** quien tenga root en el equipo puede leer el secreto. Pero quien tenga root también puede modificar el código de la TPV (§6), así que no se pierde nada.

### 4.4 Protección del reloj

- **Qué se guarda.** La TPV guarda en la base de datos, y en un fichero del volumen de la app, dos marcas:
  - **la última hora local vista**, que el scheduler actualiza cada minuto y también se actualiza en cada petición relevante;
  - **la última hora del servidor**: el `ahora` de cada respuesta y el `emitida` de la licencia.
- **Hora efectiva** = max(hora local, última hora local vista, última hora del servidor). Todos los plazos se comparan con la hora efectiva, así que atrasar el reloj no da días extra.
- **Salto hacia atrás de más de 10 minutos:**
  - se registra en `audit_logs`;
  - /admin avisa «El reloj del equipo ha ido hacia atrás»;
  - se informa al servidor en la siguiente renovación y aparece en el panel.
- **Reloj adelantado por error** (por ejemplo, el año 2030 y luego se corrige): la marca quedaría en 2030 y caducaría todo antes de tiempo. Por eso, **cada renovación correcta reinicia las marcas a la hora del servidor**, que es la fiable. Sin internet y con el reloj adelantado, el peor caso es caducar antes; lo resuelve un código offline.
- **Desfase en cada renovación.** Se compara la hora del equipo con la del servidor. Si hay más de 2 minutos de diferencia, /admin avisa, porque VERI\*FACTU necesita la hora correcta.

---

## 5. Qué se bloquea y qué no

### 5.1 Punto de bloqueo

El bloqueo se comprueba **solo al empezar a trabajar**, en los servicios y no en los controladores, para que valga también para Filament y cualquier otra entrada:

- `CashSessionService::open` (abrir caja);
- `OrderService::open` (mesa, barra, para llevar, a domicilio) y la venta rápida, **solo si no hay caja abierta ni pedidos abiertos**.

Hoy se puede vender sin abrir caja (los tickets admiten `cash_session_id` nulo). Por eso no basta con bloquear «abrir caja»: ver duda 1.

Con caja abierta o pedidos abiertos **todo sigue funcionando hasta el cierre Z**, con el aviso de «bloqueo pendiente». Es el mismo criterio que ya usan las actualizaciones al cerrar caja.

Error de la API: **423** con `code: license_blocked`, el motivo, desde cuándo y el contacto. La SPA enseña la pantalla de bloqueo.

### 5.2 Tabla

| Bloqueado | Permitido siempre |
|---|---|
| Abrir caja | Entrar con PIN y en /admin |
| Abrir mesa o pedido (de cualquier tipo) y la venta rápida, sin caja ni pedidos abiertos | Consultar tickets y facturas, PDF, reenviar por email, reimprimir copia |
| | Cerrar la caja que estuviera abierta (cierre Z) y cobrar los pedidos que hubiera abiertos |
| | Cierres Z, informes y exportación fiscal (`#[AllowedInReadOnly]`) |
| | Registros VERI\*FACTU: consultarlos y **seguir enviando a la AEAT los pendientes**, que es una obligación legal |
| | Copias de seguridad, actualizaciones, apagar o reiniciar, configuración en /admin |
| | Renovar la licencia, «Comprobar ahora», escribir el código de desbloqueo |

Duda 3: rectificativos, abonos y canjes con la licencia bloqueada.

### 5.3 Pantalla de bloqueo (SPA, según diseno-tactil.md)

- El **motivo** en grande:
  - «Este equipo lleva 15 días sin conectar con iCoreByte», o
  - «Licencia bloqueada por impago», más el `mensaje`.
- Desde cuándo y la **última conexión**.
- **Contacto**: teléfono, WhatsApp, email y web. Viene de la licencia o, si falta, de la configuración.
- El **ID del equipo** en grande, para dictarlo por teléfono.
- Botones de 64 px:
  - «Comprobar conexión ahora»;
  - «Tengo un código de desbloqueo» (teclado propio);
  - «Consultas»: tickets, cierres Z, exportación.

---

## 6. Riesgos y mitigación

| Riesgo | Mitigación | Riesgo restante |
|---|---|---|
| **Root en el equipo / modificar el código de la TPV** | El cliente no tiene root: equipo de alquiler, sin contraseña SSH, solo el SSH de Tailscale para el taller. El código va dentro de la imagen. Si se manipula, deja de renovar y en el panel aparece «sin conexión X días» → visita. Cláusula en el contrato. Opcional a futuro: disco cifrado con TPM y arranque seguro | **La licencia disuade, no es un DRM inviolable.** Con acceso físico y conocimientos se puede saltar. El panel lo detecta (no renueva) |
| **Cortar internet a la TPV** | Es «sin conexión»: 14 días y bloqueo | Ninguno más allá del plazo |
| **Atrasar el reloj** | Hora efectiva con marcas (§4.4) y aviso al servidor | Ninguno práctico |
| **Repetir una licencia antigua** (copiar el fichero o restaurar una copia) | `serie` creciente y **fecha `caduca` absoluta y firmada**: una licencia antigua nunca da más plazo que el que tenía | Restaurar una copia antigua devuelve como mucho los días que le quedaban a esa licencia (normalmente ya caducada) |
| **Restaurar la copia en un segundo PC** (clonar) | La huella de instalación cambia. El servidor ve dos huellas con el mismo ID → «posible duplicado» en el panel, sin bloquear sola. Acciones: «Este es el bueno» (revoca el token del otro, que pasa a «sin conexión» y, en 14 días, bloquea) o bloquear | Hasta 14 días de uso del clon si no se mira el panel. Widget de duplicados en el panel |
| **Reinstalar desde cero** (sin restaurar) | ID nuevo → sin licencia → hay que darlo de alta con un código de activación del panel. La licencia antigua se da de baja | Ninguno: no hay licencia sin pasar por el panel |
| **Sustitución de un equipo roto** (restaurar en uno nuevo) | El ID viaja en las copias, así que la licencia sigue. El panel ve una huella nueva y la del viejo deja de renovar: «cambio de equipo» en el historial | Ninguno |
| **icorebyte.com caída** | Es «sin conexión» con el mismo plazo. 14 días son margen de sobra. Monitorizar el endpoint (uptime) | Ninguno si se arregla en < 14 días |
| **Fallo propio que bloquee a todos** (bug, clave mal rotada…) | 1) Modo `observar` para la puesta en marcha (fase 6). 2) **Interruptor global en el panel**: «Suspender bloqueos» → todas las renovaciones devuelven `activa` y modo `observar`. 3) Códigos offline. 4) Nunca se bloquea con caja o pedidos abiertos | Equipos sin internet afectados por un bug local: código offline |
| **Robo de la clave privada** | Fuera del repositorio y de la BD (§7.4), con permisos 0400. Rotación con `kid`: nueva versión de la TPV con la clave nueva y retirada de la vieja | Hasta que todos los equipos actualicen |
| **Robo del token de un equipo** (está en las copias cifradas) | Solo sirve para renovar *ese* equipo: no da más que lo que el panel diga. Aparece como huella distinta | Ninguno práctico |
| **Bloquear el acceso a datos fiscales** (problema legal) | Consultar, exportar y enviar a VERI\*FACTU funciona siempre (§5.2) | Ninguno |
| **Privacidad** | La renovación solo envía: ID, huella, versión, hora del equipo, serie y avisos. Nada de ventas ni clientes | — |

---

## 7. Lo que hay que crear en icorebyte.com

Repositorio aparte: Laravel y Filament que ya existen. Todo bajo la sección **«Licencias TPV»** de su `/admin`.

### 7.1 Tablas

**`tpv_licencias`**, una por equipo:

| Columna | Notas |
|---|---|
| `id` | |
| `equipo_id` | `tpv-xxxxxxxxxxxx`, único |
| `cliente_id` / `cliente_nombre`, `cliente_nif`, `local_nombre` | Enlazar con los clientes de icorebyte.com si existen (duda 9) |
| `estado` | `activa`, `aviso_impago` o `bloqueada` |
| `mensaje` | Texto del aviso o del bloqueo |
| `modo` | `aplicar` u `observar` |
| `dias_silencio` (3), `dias_caducidad` (14), `horas_renovacion` (4), `max_dias_codigo` (30) | Plazos por licencia |
| `token_hash` | Hash SHA-256 del token del equipo. El token en claro no se guarda |
| `secreto_desbloqueo` | Cifrado con el `encrypt` de Laravel |
| `serie` | Último número emitido |
| `contador_codigos` | Último código offline emitido |
| `huella_actual`, `huella_alerta` | Duplicado detectado |
| `ultima_conexion`, `ultima_ip`, `version_tpv`, `desfase_reloj_s`, `reloj_atras_at` | |
| `caduca_at` | De la última licencia emitida, para listar y ordenar |
| `notas` | |
| `baja_at` | |
| timestamps | |

**`tpv_codigos_activacion`**: `id`, `licencia_id` (o los datos del cliente si es nueva), `codigo_hash`, `caduca_at` (24 h), `usado_at`, `usado_equipo_id`, `creado_por`.

**`tpv_renovaciones`**, el registro de conexiones (se purga a los 90 días): `licencia_id`, `at`, `ip`, `version`, `huella`, `resultado` (ok / rechazada / token desconocido), `desfase_s`.

**`tpv_codigos_desbloqueo`**: `licencia_id`, `contador`, `dias`, `motivo`, `creado_por`, `created_at`, `caduca_at`, `usado_reportado_at` (la TPV lo informa en la siguiente renovación).

**`tpv_licencias_historial`**: solo se añaden filas, nunca se editan. Columnas: `licencia_id`, `user_id`, `accion`, `antes` (json), `despues` (json), `motivo`, `created_at`.

**`tpv_ajustes`**, una fila: `bloqueos_suspendidos` (interruptor global), `kid_activo`.

### 7.2 Filament — «Licencias TPV»

- **Listado.** Columnas:
  - cliente y local;
  - ID de equipo;
  - estado (insignia);
  - modo;
  - última conexión;
  - **días sin conexión**, en rojo a partir de `dias_silencio`;
  - caduca;
  - versión;
  - alertas: duplicado, reloj.

  Filtros: estado, sin conexión > 3 días, con alertas, dados de baja.
- **Acciones de fila.** Todas piden motivo y lo guardan en el historial:
  - **Activar**;
  - **Aviso de impago**: con mensaje;
  - **Bloquear**: con mensaje; pide confirmación y explica que se aplica en el siguiente intento de abrir caja;
  - **Cambiar plazos**;
  - **Modo observar / aplicar**;
  - **Generar código offline**: se eligen los días (≤ máximo). Se enseña el código en grande, agrupado, con su caducidad;
  - **Huella correcta** (resolver un duplicado);
  - **Dar de baja**.
- **Acción de cabecera:** **«Nuevo equipo»**. Pide los datos del cliente y genera un **código de activación** de un solo uso que caduca en 24 h.
- **Ficha.** Pestañas Historial, Conexiones y Códigos, como relation managers de solo lectura.
- **Widget en el escritorio:** sin conexión > 3 días, con aviso de impago, bloqueadas, duplicados y relojes raros.
- **Página Ajustes:** interruptor «Suspender todos los bloqueos», con confirmación y con entrada en el historial.

### 7.3 API para la TPV

Base `https://icorebyte.com/api/tpv/v1`, solo HTTPS, JSON. Límite: 30 peticiones por minuto y por IP; 5 por hora para activar.

**`POST /activar`**: dar de alta un equipo.
- Envía: `codigo`, `equipo_id`, `huella`, `version`, `nombre_local`.
- Devuelve 200: `token` (aleatorio de 256 bits; solo se entrega esta vez), `secreto_desbloqueo`, `licencia` (`L1…`), `ahora`.
- Errores:
  - 422: código no válido, caducado o usado;
  - 409: ese `equipo_id` ya tiene licencia activa. Para sustituirlo hay que dar de baja la anterior en el panel.

**`POST /renovar`**: con la cabecera `Authorization: Bearer <token>`.
- Envía: `equipo_id`, `huella`, `version`, `hora_equipo`, `serie` (la que tiene), `codigos_usados` (contadores), `avisos` (p. ej. `reloj_atras`), `estado_local` (`activa` / `aviso` / `bloqueo_pendiente` / `bloqueada`, informativo).
- Devuelve 200: `licencia` (nueva, con `serie` + 1) y `ahora`.
- Errores:
  - 401: token desconocido o revocado;
  - 410: licencia dada de baja.

  La TPV trata ambos como «sin conexión», con un aviso en /admin.
- El servidor, en cada renovación:
  - registra la conexión;
  - compara la huella (si es distinta y la anterior renovó hace menos de 7 días → `huella_alerta`);
  - calcula `aviso_desde` y `caduca` con los plazos;
  - aplica el interruptor global;
  - firma.

No hace falta ningún endpoint de claves públicas: viajan en la imagen de la TPV.

### 7.4 Claves de firma

- **Dónde.** Par Ed25519 (libsodium, incluido en PHP).
  - **La privada, en un fichero fuera del repositorio y del directorio web**, por ejemplo `/etc/icorebyte/licencias/2026-a.key`, con propietario el usuario de PHP y permisos 0400. La ruta va en el `.env` (`TPV_LICENSE_KEY_PATH`), nunca la clave.
  - No va en la base de datos ni en las copias normales de la web.
- **Copia de la privada.** Cifrada con age (como las copias del TPV), en un USB guardado aparte, y la frase de paso en el gestor de contraseñas. Si se pierde la clave privada, ningún equipo podrá renovar hasta publicar una versión nueva con otra clave.
- **Generación:** un comando de artisan en icorebyte.com, `licencias:clave-nueva {kid}`, que escribe el fichero e imprime la pública. La pública se copia a la TPV, en `config/licencia.php` o en `resources/licencia/claves.json`.
- **Rotación:**
  1. Generar `2027-a`.
  2. Publicar una versión de la TPV con las dos públicas.
  3. Cuando `tpv-estado` y el panel muestren que todos los equipos la tienen, poner `kid_activo=2027-a`.
  4. En una versión posterior, retirar la vieja.

---

## 8. Alta de equipos

- **Equipo nuevo.**
  1. En el panel: «Nuevo equipo» → código de activación.
  2. Durante la instalación (`install.sh` o el asistente de primera puesta en marcha), un paso «Licencia» pide el código y llama a `/activar`. El taller siempre tiene internet al preparar un equipo.

  Sin activación la TPV no deja abrir caja (duda 4).
- **Equipos ya instalados:**
  1. En el panel: «Nuevo equipo» → código.
  2. Desde el taller: `tpv-licencia-alta "Bar X" ABCD-EFGH-JKLM`. Es un script nuevo, como `tpv-equipo-alta`: entra por SSH y ejecuta `php artisan tpv:licencia:activar ABCD-EFGH-JKLM` dentro del contenedor.

  También se puede hacer desde /admin › Licencia, con el código. Se despliega primero en modo `observar` (fase 6), así que activar tarde no bloquea a nadie.
- **`tpv-estado`:** columnas nuevas «ID» y «Licencia», con el estado y los días restantes, en rojo si está en aviso o bloqueada.

---

## 9. Fases y estimación

| Fase | Qué | Dónde | Estimación |
|---|---|---|---|
| **L1** | Tablas, claves y comando, `/activar` y `/renovar`, firma, cálculo de plazos, interruptor global, tests | icorebyte.com | 3–4 días |
| **L2** | Panel Filament: listado, acciones, historial, códigos de activación, widget, tests | icorebyte.com | 2–3 días |
| **L3** | En la TPV:<br>• `LicenseService` (guardar y verificar la licencia, estados, hora efectiva);<br>• `tpv:licencia:renovar` y `tpv:licencia:activar`;<br>• página /admin › Licencia y avisos en /admin y en caja;<br>• **modo observar solamente**;<br>• tests | TPV | 3–4 días |
| **L4** | Bloqueo:<br>• `LicenseGate` en `CashSessionService::open` y `OrderService::open`;<br>• 423 `license_blocked`;<br>• pantalla de bloqueo, «bloqueo pendiente»;<br>• `ReadOnlyMode` conectado a la licencia;<br>• tests PHP y JS, y comprobación en el navegador (caja y móvil) | TPV | 3–4 días |
| **L5** | Códigos offline en los dos lados, con contador, caducidad y límite de intentos, y tests | Ambos | 1,5–2 días |
| **L6** | Altas:<br>• paso en el instalador;<br>• `tpv-licencia-alta`;<br>• ID y licencia en `tpv:estado` y `tpv-estado`;<br>• docs (instalación, actualizar-a-mano) | TPV y taller | 1,5–2 días |
| **L7** | Puesta en marcha:<br>• publicar con todas las licencias en `observar`;<br>• 2 semanas mirando el panel (Taller y beta primero);<br>• pasar a `aplicar` equipo a equipo | — | 2 semanas de calendario |

**Total de desarrollo: 14–19 días**, más el periodo en modo observar. L1 y L2 pueden hacerse a la vez que L3, porque el formato de §3 es el contrato entre las dos partes.

---

## 10. Dudas

1. **Vender sin caja abierta.** Hoy la TPV deja abrir pedidos y cobrar sin caja abierta. Propuesta: con la licencia bloqueada, si no hay caja ni pedidos abiertos, también se bloquea abrir un pedido y la venta rápida, no solo abrir caja. ¿De acuerdo? ¿O prefieres además exigir caja abierta para vender, siempre?
2. **Caja abierta indefinidamente.** Si nunca hacen el cierre Z, nunca se bloquea. ¿Pongo un tope? Por ejemplo: 48 h después de caducar con la caja abierta, no se abren pedidos *nuevos*, aunque se pueden cobrar los abiertos y cerrar caja. Si no, el plazo real es «14 días + hasta el próximo Z».
3. **Rectificativos, abonos y canjes con la licencia bloqueada.** Propuesta: permitidos solo desde /admin y por un encargado, porque corregir una factura errónea es una obligación. ¿O bloqueados hasta desbloquear?
4. **Sin activar.** ¿Una TPV recién instalada sin licencia queda bloqueada, o le doy un periodo provisional (por ejemplo 72 h) por si se instala sin internet?
5. **Aviso de impago en caja.** ¿Lo ven todos los camareros o solo encargados y /admin? Propuesta: solo encargados y /admin, para no exponer al dueño delante del personal.
6. **Renovación cada 4 horas.** ¿Te vale como valor por defecto?
7. **Contacto en la pantalla de bloqueo.** ¿El de la licencia, editable desde tu panel por cliente o comercial, o siempre el fijo de soporte de la TPV?
8. **Código offline.** ¿Te vale un MAC corto de 16 caracteres con un secreto por equipo en lugar de una firma Ed25519? Una firma serían unos 100 caracteres y no se puede dictar. ¿Máximo de días por código, por ejemplo 30?
9. **Clientes en icorebyte.com.** ¿Ya tiene un modelo de clientes o contratos al que enlazar la licencia, o guardo nombre, NIF y local en la propia licencia?
10. **El Taller.** ¿Lleva licencia, en modo `observar` permanente, o queda exento?
11. **Varias TPV en un local** (segunda caja en el futuro): una licencia por equipo. ¿Correcto?
12. **Token y secreto en las copias.** Si el token del equipo y el secreto de desbloqueo viajan en las copias (cifradas), un equipo de sustitución restaurado sigue funcionando sin pasar por el panel; el clon lo detecta la huella. ¿Lo prefieres así, o que tras restaurar haya que reactivar con un código del panel (más seguro, un paso más)?

## 11. Decisiones (9 de diciembre de 2026)

Respuestas a las dudas de §10. Mandan sobre lo escrito antes en este documento.

| # | Decisión |
|---|---|
| 1 | Como se proponía: con la licencia bloqueada, sin caja ni pedidos abiertos, tampoco se abre un pedido ni una venta rápida. Con la licencia al día no se exige caja abierta para vender. |
| 2 | **Cambio.** Pasadas 48 h con la licencia caducada y la caja abierta: aviso fijo «Haz el cierre Z para continuar». El bloqueo de pedidos nuevos se aplica **en cuanto no quede ningún pedido abierto**, nunca en mitad del servicio. Se pueden cobrar los abiertos y cerrar caja. |
| 3 | Rectificativos, abonos y canjes con la licencia bloqueada: solo desde /admin y por un encargado. |
| 4 | **Cambio.** Una TPV sin activar tiene **7 días** provisionales (no 72 h). |
| 5 | El aviso de impago lo ven solo los encargados y /admin. |
| 6 | Renovación cada 4 horas. |
| 7 | Contacto de la pantalla de bloqueo: el de la licencia, editable por cliente en el panel; si está vacío, el de `config/fabricante.php`. |
| 8 | Código offline de 16 caracteres con secreto por equipo; como mucho 30 días por código y de un solo uso. |
| 9 | icorebyte.com no tiene modelo de clientes: la licencia guarda nombre, NIF, local, contacto y teléfono, **agrupadas por cliente** (un cliente, varios locales y equipos). Confirmado. |
| 10 | El Taller lleva licencia, en modo `observar` permanente. |
| 11 | Una licencia por equipo; en el panel, agrupadas por cliente y local. |
| 12 | El token y el secreto viajan cifrados en las copias. Un clon se detecta por la huella del equipo y **solo avisa en el panel**: nunca se bloquea solo. |

Orden: primero el encargo de icorebyte.com (solo el panel sencillo) y la fase L3 en la TPV, en modo
observar; después `tpv-descargar-copia`. Nunca a la vez que VERI\*FACTU.

## 12. Fase L3 en la TPV: modo observar

Hecha. La TPV renueva la licencia y avisa, pero **nunca bloquea**, diga lo que diga la licencia
(también con `"modo": "aplicar"`). El bloqueo es la fase L4.

**Encendido, por equipo**, en `/opt/tpv/.env`:

| Variable | Valores |
|---|---|
| `TPV_LICENCIA` | `no` (por defecto: ni conecta ni avisa) · `observar` |
| `TPV_LICENCIA_URL` | `https://icorebyte.com/api/tpv/v1` (por defecto) · `simulada` (solo demo, pruebas y desarrollo) |

La clave pública de icorebyte.com se añade en `config/licencia.php` (`keys`) cuando se genere con
`licencias:clave-nueva`. Hasta entonces, en los clientes se deja `TPV_LICENCIA=no`.

**Qué hace:**

- Cada minuto (`tpv:licencia:renovar`) guarda la última hora vista. Si el reloj va más de 10 minutos
  hacia atrás, lo apunta en el log de auditoría (`licencia.reloj_atras`), lo avisa en /admin y lo
  manda al servidor en la siguiente renovación (`avisos`).
- Renueva cada `renovar_cada` horas ±20 %. Si falla, reintenta a los 15 minutos y después cada hora;
  mientras tanto sigue valiendo la última licencia guardada.
- Solo guarda una licencia con firma válida, para este equipo y con una `serie` igual o mayor que la
  guardada.
- Calcula el estado con la hora efectiva: la mayor entre la del equipo, la última vista y la última del
  servidor. Los estados son: sin activar (7 días provisionales), activa, aviso de impago, sin conexión,
  caducada, bloqueada y no válida.
- La huella de la instalación (`storage/app/private/instalacion/huella`) no viaja en las copias.
- El token y el secreto se guardan cifrados con la APP_KEY (tabla `license_state`).

**Dónde se ve:**

- /admin → Licencia (solo el administrador): estado, ID del equipo, cliente y local, caducidad, última
  conexión, último error, y los botones «Comprobar ahora» y «Activar».
- Franja de avisos en todas las páginas de /admin.
- En la caja, la misma franja, pero **solo para encargados y administradores**. Los camareros no ven
  nada mientras sea modo observar.

**Órdenes:**

```bash
php artisan tpv:licencia:activar XXXX-XXXX-XXXX   # alta con el código del panel
php artisan tpv:licencia:renovar --ahora           # renueva ya y enseña el estado
```

**Servidor simulado** (`TPV_LICENCIA_URL=simulada`), para probar sin icorebyte.com. Firma con su propia
clave, guardada en `storage/app/private/licencia-simulada/`, que en una instalación de cliente no se
acepta. Acepta cualquier código bien formado y se maneja como el panel:

```bash
php artisan tpv:licencia:simulada                                 # ver
php artisan tpv:licencia:simulada estado aviso_impago --mensaje="Recibo pendiente"
php artisan tpv:licencia:simulada estado bloqueada
php artisan tpv:licencia:simulada modo aplicar
php artisan tpv:licencia:simulada plazos --aviso=0 --caducidad=1 --horas=1
php artisan tpv:licencia:simulada caido si                         # «sin conexión»
php artisan tpv:licencia:simulada modulos peso
php artisan tpv:licencia:simulada reiniciar
```

Los cambios llegan al equipo en la siguiente renovación, o al momento con `tpv:licencia:renovar --ahora`.
