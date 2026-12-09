# Licencias TPV — encargo para icorebyte.com (panel sencillo)

Este documento es el encargo para el proyecto **icorebyte.com** (Laravel con Filament en `/admin`). Se lee sin
el repositorio de la TPV. Es la versión mínima: sin escritorio ni CRM.

La TPV ya está programada para hablar con esto, con lo que dicen §3 (licencia), §5 (API) y §6 (códigos).
**Esas tres secciones son el contrato entre los dos proyectos: no se cambian sin cambiar también la TPV.**

---

## 1. Qué es

- **Cada equipo TPV** (un mini PC en el local del cliente) tiene **una licencia**. La renueva por internet
  cada 4 horas, llamando a la API de icorebyte.com.
- **Cada respuesta es una licencia firmada con Ed25519.** La TPV la comprueba con la clave pública, que
  lleva dentro. Sin la clave privada, que solo está en el servidor de icorebyte.com, nadie puede fabricar ni
  cambiar una licencia.
- **Desde el panel se decide el estado** de cada licencia: **activa**, **aviso de impago** o
  **bloqueada**.
- **La TPV aplica el estado ella sola**, y nunca en mitad del servicio. Lo que el servidor manda:
  - **aviso de impago:** la TPV lo enseña a los encargados;
  - **bloqueada:** no deja abrir caja ni pedidos nuevos cuando ya no queda ninguno abierto. Lo fiscal
    (consultar, exportar, enviar a Hacienda) funciona siempre.
- **Sin conexión:** si un equipo no renueva en 3 días, avisa; a los 14, se bloquea. Esos plazos van dentro
  de la licencia firmada. Para desbloquear sin internet, el panel genera un **código de 16 caracteres** que
  se dicta por teléfono.
- **Modo `observar`:** la TPV calcula y enseña los avisos, pero **nunca bloquea**. Todas las licencias
  empiezan así. Además, un **interruptor global** pone todas en `observar` de golpe, por si algo sale mal.
- **Privacidad:** la TPV nunca entra en icorebyte.com más allá de esta API, ni icorebyte.com en la TPV. La
  TPV solo envía su ID, una huella, la versión y la hora: nada de ventas ni clientes.

---

## 2. Tablas

Nombres en español, como el resto del encargo. Todas con `created_at` y `updated_at`.

### `tpv_clientes`

Un cliente puede tener varios locales y equipos.

| Columna | Tipo | Notas |
|---|---|---|
| `id` | | |
| `nombre` | string | Razón social o nombre |
| `nif` | string(20), nullable | |
| `contacto` | string, nullable | Persona de contacto |
| `telefono` | string(30), nullable | |
| `email` | string, nullable | |
| `soporte` | json, nullable | Contacto que enseña la **pantalla de bloqueo**: `{"telefono":…, "whatsapp":…, "email":…, "web":…}`. Vacío: la TPV enseña el soporte de iCOREBYTE |
| `notas` | text, nullable | |

### `tpv_licencias`

Una por equipo.

| Columna | Tipo | Notas |
|---|---|---|
| `id` | | |
| `cliente_id` | FK `tpv_clientes` | |
| `local` | string | Nombre del local («Carnicería Pepe», «Restaurante Pepe») |
| `equipo_id` | string(16), único, nullable | `tpv-` + 12 caracteres `[a-z0-9]`. Lo rellena la activación |
| `estado` | string(15) | `activa` · `aviso_impago` · `bloqueada`. Por defecto `activa` |
| `mensaje` | string(500), nullable | Texto del aviso o del bloqueo que se enseña en la TPV |
| `modo` | string(10) | `observar` (por defecto) · `aplicar` |
| `dias_aviso` | smallint, 3 | Días sin conexión hasta que la TPV avisa |
| `dias_caducidad` | smallint, 14 | Días sin conexión hasta que se bloquea |
| `horas_renovacion` | smallint, 4 | Cada cuánto renueva |
| `max_dias_codigo` | smallint, 30 | Máximo de días de un código de desbloqueo |
| `modulos` | json, nullable | Módulos de pago, como `["peso"]`. `null`: no se mandan y la TPV decide en local |
| `token_hash` | string(64), nullable | SHA-256 en hex del token del equipo. **El token en claro no se guarda** |
| `secreto` | text, nullable | Secreto de los códigos de desbloqueo (32 bytes), **cifrado con `encrypt()`** de Laravel |
| `serie` | integer, 0 | Número de la última licencia emitida; sube en cada una |
| `contador_codigos` | integer, 0 | Último código de desbloqueo generado |
| `huella` | string(64), nullable | Huella del último equipo que renovó |
| `huella_anterior` | string(64), nullable | La de antes, si cambió |
| `alerta_clon` | timestamp, nullable | Cuándo se vio un posible clon (§5.3) |
| `ultima_conexion` | timestamp, nullable | |
| `ultima_ip` | string(45), nullable | |
| `version` | string(20), nullable | Versión de la TPV informada |
| `desfase_reloj_s` | integer, nullable | Hora del equipo menos hora del servidor |
| `avisos` | json, nullable | Los últimos que mandó el equipo (por ejemplo, `reloj_atras`) |
| `caduca_at` | timestamp, nullable | La `caduca` de la última licencia emitida, para listar y ordenar |
| `baja_at` | timestamp, nullable | Dada de baja: la API responde 410 |

### `tpv_codigos_activacion`

Para dar de alta un equipo.

| Columna | Notas |
|---|---|
| `id`, `licencia_id` (FK) | |
| `codigo_hash` | SHA-256 en hex del código (§6.1). El código en claro solo se enseña al crearlo |
| `caduca_at` | 24 h |
| `usado_at`, `usado_equipo_id` | |
| `user_id` | Quién lo creó |

### `tpv_licencias_historial`

**Registro de cambios.** Solo se añaden filas, nunca se editan ni se borran: el modelo lo impide.

| Columna | Notas |
|---|---|
| `id`, `licencia_id` (nullable: los cambios globales no tienen) | |
| `user_id` (nullable: los que hace la API) | |
| `accion` | `estado`, `modo`, `plazos`, `modulos`, `codigo_desbloqueo`, `codigo_activacion`, `activada`, `baja`, `clon_visto`, `clon_revisado`, `interruptor_global`, `codigo_usado` |
| `antes`, `despues` | json |
| `motivo` | string, obligatorio en las acciones de una persona |
| `created_at` | |

### `tpv_ajustes`

Una sola fila.

| Columna | Notas |
|---|---|
| `bloqueos_suspendidos` | boolean, `false`. El interruptor global (§4.3) |
| `kid_activo` | string, `2026-a`. Con qué clave se firma (§7) |

---

## 3. La licencia (contrato)

Es un texto de una línea: **`L1.<datos>.<firma>`**.

- `<datos>`: el JSON de abajo, en UTF-8 y codificado en **base64url sin relleno** (`=`).
- `<firma>`: firma **Ed25519** (`sodium_crypto_sign_detached`) de los bytes ASCII de `L1.<datos>`, también
  en base64url sin relleno.
- Las horas, en **UTC con `Z`** y sin decimales: `2026-12-10T08:00:00Z`.

```json
{
  "v": 1,
  "kid": "2026-a",
  "equipo": "tpv-k3j9x0a1b2c3",
  "serie": 418,
  "emitida": "2026-12-10T08:00:00Z",
  "estado": "activa",
  "mensaje": null,
  "modo": "observar",
  "aviso_desde": "2026-12-13T08:00:00Z",
  "caduca": "2026-12-24T08:00:00Z",
  "renovar_cada": 4,
  "max_dias_codigo": 30,
  "cliente": { "nombre": "Carnicería Pepe S.L.", "nif": "B12345678", "local": "Carnicería Pepe" },
  "soporte": null,
  "modulos": ["peso"]
}
```

| Campo | Cómo se calcula |
|---|---|
| `serie` | `tpv_licencias.serie + 1` (se guarda). La TPV no acepta una serie menor que la que tiene |
| `emitida` | Ahora, en el servidor |
| `estado`, `mensaje` | Los de la licencia |
| `modo` | `observar` si el **interruptor global** está puesto; si no, el de la licencia |
| `aviso_desde` | `emitida` + `dias_aviso` días |
| `caduca` | `emitida` + `dias_caducidad` días |
| `renovar_cada` | `horas_renovacion` |
| `cliente` | Nombre y NIF del cliente, y el local |
| `soporte` | `tpv_clientes.soporte` (o `null`) |
| `modulos` | `tpv_licencias.modulos`; si es `null`, el campo no se incluye |

Al emitir, `caduca_at` = `caduca`.

---

## 4. Panel: «Licencias TPV» en Filament

### 4.1 Listado

Agrupado por **cliente** y ordenado por local.

- **Columnas:**
  - cliente;
  - local;
  - ID de equipo;
  - estado (insignia: verde, ámbar o roja);
  - modo;
  - última conexión;
  - **días sin conexión**: ámbar desde `dias_aviso` y rojo desde `dias_caducidad`;
  - caduca;
  - versión;
  - alertas (clon o reloj).
- **Filtros:** cliente, estado, modo, «sin conexión más de 3 días», «con alertas», «dadas de baja».
- **Búsqueda** por cliente, local, NIF e ID de equipo.

### 4.2 Botones de cada licencia

Todos piden un **motivo** y lo guardan en el historial.

- **Activa**.
- **Aviso de impago**: con mensaje (por ejemplo, «Tienes 2 recibos pendientes. Llama al 678…»).
- **Bloqueada**: con mensaje. Pide confirmación con el texto «Se aplica cuando el local intente abrir
  caja o un pedido sin tener ninguno abierto. Nunca en mitad del servicio».
- **Generar código de desbloqueo**:
  - se eligen los días (1 a `max_dias_codigo`);
  - el código sale en grande, en grupos (`K7Q2-9XMB-T4HN-3PVD`), con «Caduca el dd/mm a las hh:mm» (48 h);
  - solo se enseña esa vez.

  Si la licencia está bloqueada por impago, se recuerda que el código desbloquea, pero que en la siguiente
  conexión manda el estado del panel.
- **Modo observar / aplicar**.
- **Cambiar plazos y módulos**.
- **Nuevo código de activación**: para dar de alta el equipo o sustituir uno roto (§5.1). El código sale
  una sola vez y caduca en 24 h.
- **Clon revisado**: quita la alerta (§5.3).
- **Dar de baja**.

**Crear:**
- **«Nuevo cliente»**;
- **«Nueva licencia»**: cliente y local. Crea la licencia en `observar` y enseña su código de activación.

**Ficha de una licencia:** sus datos y su **historial**, de solo lectura.

### 4.3 Interruptor global

En la página **Licencias TPV › Ajustes**, «**Suspender todos los bloqueos**».

- Al activarlo, todas las licencias que se emitan salen con `modo: observar`: la TPV avisa, pero **ningún
  equipo bloquea**. Llega a cada equipo en su siguiente renovación, como mucho en 4 horas.
- Pide confirmación y motivo, y se apunta en el historial.
- Mientras está puesto, el listado enseña un aviso rojo arriba.
- Es para un fallo nuestro que bloquee a quien no debe.

### 4.4 Registro de cambios

Cada acción de §4.2 y §4.3, cada activación de un equipo, cada código de desbloqueo usado (lo informa la
TPV) y cada alerta de clon dejan una fila en `tpv_licencias_historial`, con quién, cuándo, antes, después
y motivo. Se ve en la ficha de cada licencia y en una página general con filtros.

---

## 5. API para la TPV (contrato)

- Base: `https://icorebyte.com/api/tpv/v1`. Solo HTTPS. JSON en la petición y en la respuesta.
- **Límites de peticiones** (`RateLimiter` de Laravel):
  - `/renovar`: 30 por minuto por IP;
  - `/activar`: 5 por hora por IP;
  - además, 10 códigos de activación fallidos en una hora bloquean esa IP 24 h.
- Los errores devuelven `{"error": "<codigo>", "mensaje": "<texto en español>"}`.
- **Nunca se escriben en los logs** el token, el secreto ni los códigos.

### 5.1 `POST /activar`: dar de alta un equipo

Petición:

```json
{
  "codigo": "ABCD-EFGH-JKMN",
  "equipo_id": "tpv-k3j9x0a1b2c3",
  "huella": "5f2c…(64 hex)",
  "version": "1.2.0"
}
```

Respuesta **200**:

```json
{
  "token": "q8Hk…(43 caracteres base64url = 32 bytes)",
  "secreto": "Zm9v…(base64 de 32 bytes)",
  "licencia": "L1.eyJ2IjoxLC….MEUCIQ…",
  "ahora": "2026-12-10T08:00:00Z"
}
```

- Comprueba que el código existe por su hash, no está usado ni caducado, y que su licencia no está dada de
  baja.
- Genera un **token** nuevo (32 bytes aleatorios) y un **secreto** nuevo (32 bytes aleatorios). Guarda el
  hash del token, el secreto cifrado, `equipo_id`, `huella` y `version`, y pone `contador_codigos` a 0.
- Marca el código como usado y lo apunta en el historial.
- **Sustituir un equipo roto:** un código nuevo de la misma licencia la reasigna al equipo nuevo. El token
  del viejo deja de valer, porque el hash ya no coincide.

Errores:

| Código | `error` | Cuándo |
|---|---|---|
| 422 | `codigo_no_valido` | No existe, caducado o usado |
| 409 | `equipo_en_otra_licencia` | Ese `equipo_id` ya está en **otra** licencia sin dar de baja |
| 410 | `licencia_de_baja` | |
| 429 | `demasiados_intentos` | |

### 5.2 `POST /renovar`

Cabecera `Authorization: Bearer <token>`. Petición:

```json
{
  "equipo_id": "tpv-k3j9x0a1b2c3",
  "huella": "5f2c…",
  "version": "1.2.0",
  "hora_equipo": "2026-12-10T08:00:03Z",
  "serie": 417,
  "codigos_usados": [3],
  "avisos": ["reloj_atras"],
  "estado_local": "activa"
}
```

- `codigos_usados`: los contadores de los códigos de desbloqueo que se han escrito en la TPV desde la
  última renovación.
- `avisos`: por ahora solo `reloj_atras`.
- `estado_local`: es informativo. Vale `activa`, `aviso`, `sin_conexion`, `bloqueo_pendiente`,
  `bloqueada` o `provisional`.

Respuesta **200**:

```json
{ "licencia": "L1.….…", "ahora": "2026-12-10T08:00:00Z" }
```

En cada renovación, el servidor:

1. Busca la licencia por `sha256(token)` y comprueba que su `equipo_id` es el de la petición. Si no, 401.
2. Guarda `ultima_conexion`, `ultima_ip`, `version`, `avisos` y `desfase_reloj_s` (`hora_equipo` − ahora).
3. Compara la huella (§5.3).
4. Apunta en el historial los `codigos_usados` que no estuvieran apuntados.
5. Emite una licencia nueva (§3) y la devuelve.

Errores: **401** `token_no_valido` y **410** `licencia_de_baja`. La TPV los trata como «sin conexión» y
avisa en su /admin.

### 5.3 Clones

La **huella** es un valor propio de cada instalación (64 hex). No viaja en las copias de seguridad, pero
el token sí. Si alguien restaura la copia de un equipo en un segundo PC, los dos renuevan con el mismo token
y huellas distintas.

- Si la huella que llega **no es la guardada**, y la guardada renovó hace **menos de 7 días**: se pone
  `alerta_clon` = ahora, se guarda la anterior en `huella_anterior` y se apunta en el historial.
- Si la guardada no renovaba desde hace 7 días o más, es una **sustitución normal** (equipo roto restaurado
  en otro): se cambia la huella sin alerta y se apunta en el historial como «cambio de equipo».
- **Nunca se bloquea solo.** Solo sale la alerta en el listado, hasta que se pulse «Clon revisado».

---

## 6. Códigos (contrato)

### 6.1 Código de activación

- 12 caracteres aleatorios del alfabeto **Crockford base32** (`0123456789ABCDEFGHJKMNPQRSTVWXYZ`), en tres
  grupos: `ABCD-EFGH-JKMN`.
- Se guarda solo su SHA-256, calculado sin guiones y en mayúsculas.
- Al comprobarlo: quitar guiones y espacios, pasar a mayúsculas y cambiar `O`→`0` e `I`,`L`→`1`.

### 6.2 Código de desbloqueo (sin internet)

Se dicta por teléfono. Solo sirve en ese equipo, una sola vez, durante 48 h, y amplía N días el plazo de la
licencia en la TPV, aunque esté bloqueada.

**Bits:** 80 bits = 10 bytes, en orden big-endian:

| Bits | Campo |
|---|---|
| 16 | `contador`: `contador_codigos + 1` (se guarda) |
| 8 | `dias`: de 1 a `max_dias_codigo` |
| 16 | `dia`: días desde el 1-1-2026 (UTC) hasta hoy (UTC) |
| 40 | `mac`: los 5 primeros bytes de `HMAC-SHA256(secreto, mensaje)` |

**`mensaje`**, en ASCII: `U1|<equipo_id>|<contador>|<dias>|<dia>`, con los números en decimal y sin ceros
a la izquierda. Por ejemplo: `U1|tpv-k3j9x0a1b2c3|3|7|343`. El `secreto` son los 32 bytes en binario (los
del base64 de la activación).

**Texto:** los 10 bytes en Crockford base32 son exactamente **16 caracteres**, en grupos de 4:
`K7Q2-9XMB-T4HN-3PVD`.

La TPV lo acepta si:
- el MAC coincide;
- `contador` es mayor que el último que usó;
- `dia` es de hoy, de ayer o de anteayer (UTC);
- `dias` está entre 1 y `max_dias_codigo`.

Como mucho, 5 intentos cada 15 minutos.

**Caso de prueba**, el mismo en los tests de los dos proyectos:
- secreto: los 32 bytes `0x01, 0x02, …, 0x20`;
- equipo `tpv-k3j9x0a1b2c3`, contador 3, días 7, día 343 (10-12-2026).

Resultado:
- bytes: `00 03 07 01 57 f4 3b 2c 2b a1`;
- **código: `001G-E0AQ-YGXJ-RAX1`**.

---

## 7. Firma Ed25519 y la clave privada

- **Con libsodium**, que ya trae PHP: `sodium_crypto_sign_keypair`, `sodium_crypto_sign_detached`.
- **Comando** `php artisan licencias:clave-nueva {kid}` (por ejemplo `2026-a`):
  - escribe la privada en un fichero e imprime la **pública en base64**;
  - la pública se manda al proyecto de la TPV, que la lleva dentro, en `config/licencia.php`.
- **Dónde va la privada:** en un fichero **fuera del repositorio y fuera del directorio web**, por ejemplo
  `/etc/icorebyte/licencias/2026-a.key`. Su propietario es el usuario de PHP y sus permisos, `0400`.
  - En el `.env`, solo la ruta: `TPV_LICENCIA_CLAVES=/etc/icorebyte/licencias`. Se usa la de `kid_activo`.
  - **Nunca** en la base de datos, en el repositorio ni en las copias normales de la web.
- **Copia de la privada:**
  - cifrada (por ejemplo con `age -p`) en un USB guardado aparte;
  - la frase de paso, en el gestor de contraseñas.

  Si se pierde, ningún equipo puede renovar hasta publicar una versión de la TPV con una clave nueva.
- **Rotación**, si hiciera falta:
  1. Generar `2027-a`.
  2. Publicar una versión de la TPV con las dos públicas.
  3. Cuando todos los equipos la tengan, poner `kid_activo = 2027-a`.

---

## 8. Seguridad mínima

- **El panel, solo para ti:**
  - la sección «Licencias TPV» (y su API de administración, si la hubiera) solo es accesible con el permiso
    o la policy de **tu usuario**;
  - **2FA obligatoria** para ese usuario, con la autenticación de varios factores de Filament (aplicación
    TOTP) y códigos de recuperación guardados en el gestor de contraseñas.
- **La API:**
  - solo HTTPS y con HSTS;
  - límites de §5;
  - tokens y códigos comparados por hash con `hash_equals`;
  - sin datos sensibles en los logs.
- **Secretos:**
  - el secreto de cada equipo, cifrado con `encrypt()`, que usa la `APP_KEY` de icorebyte.com: **guárdala**
    en el gestor de contraseñas;
  - la clave privada de firma, como en §7.
- **Copias de la base de datos de icorebyte.com:** no llevan la clave privada, pero sí los secretos
  cifrados. Trátalas como confidenciales.
- **Vigilancia:** un monitor de disponibilidad sobre `/api/tpv/v1/renovar` (un `POST` sin token tiene que
  dar 401). Si icorebyte.com cae, las TPV siguen 14 días sin problema.

---

## 9. Tests (en icorebyte.com)

- **Licencia:**
  - el JSON tiene todos los campos de §3;
  - la firma se verifica con la pública;
  - `serie` sube en cada emisión;
  - plazos según `dias_aviso` y `dias_caducidad`;
  - con el interruptor global, `modo` sale `observar`;
  - `modulos`, solo si no es `null`.
- **`/activar`:**
  - con código bueno: token, secreto y licencia;
  - código usado, caducado o inexistente → 422;
  - equipo en otra licencia → 409;
  - licencia de baja → 410;
  - el código queda usado;
  - un código nuevo de la misma licencia la reasigna y el token viejo deja de valer;
  - límite de 5 por hora.
- **`/renovar`:**
  - token bueno → licencia nueva y datos de conexión guardados;
  - token malo o de otro equipo → 401;
  - licencia de baja → 410;
  - huella distinta antes de 7 días → alerta de clon, sin bloquear;
  - después de 7 días → cambio de equipo sin alerta;
  - `codigos_usados` al historial, sin duplicar;
  - límite de 30 por minuto.
- **Códigos de desbloqueo:**
  - el caso de prueba de §6.2 da el código fijado;
  - el contador sube;
  - no se pueden pedir más días que `max_dias_codigo`.
- **Panel:**
  - cada botón cambia lo que debe y deja su fila en el historial, con motivo obligatorio;
  - solo tu usuario entra en la sección;
  - sin 2FA no se entra;
  - el historial no se puede editar ni borrar.

---

## 10. Lo que hace la TPV (para saber qué esperar)

No hay que programarlo aquí; está en el proyecto de la TPV.

- Renueva cada `renovar_cada` horas, al arrancar y con «Comprobar ahora». Si no puede renovar, sigue con la
  última licencia válida.
- **Plazos:** de 0 a 3 días sin conexión, nada; de 3 a 14, aviso; después, bloqueo (si el modo es
  `aplicar`).
- **Bloqueo:** nunca en mitad del servicio. Se aplica al abrir caja o un pedido **sin ningún pedido
  abierto**. Si la caja lleva más de 48 h abierta con la licencia caducada, aviso fijo: «Haz el cierre Z
  para continuar».
- **Lo que funciona siempre:** consultar y exportar lo fiscal, cerrar caja, cobrar lo abierto y los
  rectificativos desde /admin (solo encargados).
- **Aviso de impago:** solo para los encargados y en /admin.
- **Equipo nuevo sin activar:** 7 días provisionales.
- **Contacto de la pantalla de bloqueo:** el `soporte` de la licencia o, si no viene, el de iCOREBYTE.
- **Reloj:** si alguien lo atrasa, no gana días (usa la hora más alta que haya visto) y lo informa con
  `reloj_atras`.
