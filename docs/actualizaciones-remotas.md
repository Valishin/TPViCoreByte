# Actualizaciones remotas de todas las TPV

> **Aplazado; de momento se actualiza a mano (ver [actualizar-a-mano.md](actualizar-a-mano.md)).**

Análisis y propuesta (diciembre de 2026). Todavía no hay nada implementado: este
documento sirve para decidir. Al final están las fases, para lanzarlas como prompts
separados, y las dudas que conviene resolver antes.

**Objetivo:** publicar una versión una sola vez (commit → release) y que se actualicen
todas las TPV, o las que se elijan, sin ir local por local ni entrar por SSH en cada una.
Siempre fuera de servicio, con copia previa, comprobación del arranque y vuelta atrás.

## 0. Decisiones tomadas (2/12/2026)

Prevalecen sobre lo que diga el resto del documento.

- **GitHub:** organización **`icorebyte`** (repositorio y paquetes) con una **cuenta de
  máquina**. La CI publica con el `GITHUB_TOKEN` del workflow (`packages: write`); la
  cuenta de máquina solo **lee** paquetes desde los equipos (token `read:packages`).
  **Se hace en F0**, no con el panel: se retira el token personal de todos los equipos.
- **Rotar el token** (cada 90 días, o ya si se filtra):
  1. Crear el token nuevo en la cuenta de máquina.
  2. `flota token --nuevo` lo guarda en cada equipo en línea (`docker login` en
     `/root/.docker/config.json`) y comprueba que descarga un manifiesto.
  3. Los equipos sin conexión quedan como **«token pendiente»** en `flota estado` y se
     actualizan al volver.
  4. Cuando todos están al día, se revoca el token anterior.

  Hasta que exista `flota` (F4), se hace igual con un bucle de `tailscale ssh` documentado
  en F0.
- **Los scripts del mini PC viajan en cada release:**
  - Qué son: el agente, `tpv-update`, `tpv-restore`, las unidades systemd y las tareas
    programadas.
  - Cómo se instalan: el agente los extrae de la imagen nueva y los instala él mismo, con
    vuelta atrás si algo falla.
  - **Nunca más se reinstala para cambiar un script.** Solo hace falta **una última
    intervención manual** por equipo: instalar el primer agente (en F3, por `tailscale ssh`
    con un script de arranque).
- **Siempre se conserva en local la imagen anterior** (la que hay antes de actualizar), además
  de la actual y de la ya descargada para la siguiente. Así se puede volver atrás sin
  internet. Antes de descargar, se comprueba el espacio libre.
- **Ventana:** **03:00–04:15** por defecto, **configurable por cliente en /admin** (los
  bares de copas cierran más tarde en verano). Manda siempre la condición de caja cerrada y
  sin pedidos.
- **Pedidos olvidados:**
  - **Sin líneas** (también la venta rápida vacía): se **cancelan solos pasadas 6 h** y queda
    registrado en la auditoría.
  - **Con líneas:** **nunca** se cancelan solos. Se avisa en /admin y en `flota` y la
    actualización se pospone.
- **Sin internet:** se actualiza igualmente si se cumplen las tres condiciones:
  1. la imagen ya está **descargada y verificada** (digest de la orden y, desde F7, firma);
  2. la orden tiene **menos de 72 h**;
  3. se cumplen las condiciones de la ventana.
- **El diseñador de salas no se publica en clientes** hasta tener F0–F2 y el canal beta.
  Su migración es «sin vuelta atrás de imagen» (§4.8) y va primero al TPV de pruebas y a
  beta.
- **Cada equipo tiene un ID único y un nombre legible:**
  - El **ID** se genera al instalar (`tpv-` + 12 caracteres aleatorios, en
    `/etc/tpv/equipo.id`) y **no cambia** aunque cambien la IP, el nombre del equipo o el
    de Tailscale. Los equipos ya instalados lo reciben con el script de arranque de F3.
  - El **nombre** («Taller», «Bar X») se cambia cuando quieras.
- **Canales por equipo, sin lista fija de beta:**
  - Cada equipo está en `beta` o `estable` (**estable por defecto**). Se cambia cuando
    quieras con `flota canal <id> beta|estable`, y `flota fijar <id> <versión>` lo fija.
    Más adelante, lo mismo desde el panel.
  - **Versión concreta a equipos elegidos:** `flota probar <versión> <id>…` manda esa
    versión a esos equipos aunque estén en estable (para probar un arreglo en el bar que
    tenía el problema). Se instala en su ventana con las mismas condiciones, y el equipo se
    queda fijado hasta `flota canal <id> …`.
  - `flota estado` enseña, por equipo: ID, nombre, canal, versión instalada y deseada, en
    línea, último resultado, última copia, pendiente o pospuesto (y por qué).
- **Equipos iniciales:**
  - **«Taller»**: PC normal (no mini PC) con Debian 13, impresora térmica USB de caja e
    impresora de red de cocina. Es el **TPV de pruebas** y está siempre en **beta**: cada
    versión beta llega primero aquí.
  - **Un segundo PC de confianza**, también en **beta**: recibe la versión justo
    **después** del Taller (cuando el Taller la ha instalado bien).
  - **Clientes**: en **estable** por defecto.
- **Cualquier PC con Debian 13:** nada del agente ni de los scripts da por hecho un modelo
  de mini PC (ni nombres de interfaz, discos o dispositivos concretos). Lo propio de cada
  equipo se detecta o se configura.
- **Avisos por correo de `flota`:** **solo si hay algo que revisar** (avisos, equipos sin
  señal, actualizaciones pospuestas o fallidas). Nunca un correo diario de «todo bien».
- **Sistema operativo:** las actualizaciones de **seguridad de Debian se instalan solas,
  incluidas las del kernel**, y **nunca se reinicia solo**. El agente avisa si el equipo
  pide reiniciar (`/var/run/reboot-required`), y el reinicio se hace en la ventana **solo
  si lo marcas tú** (`flota reiniciar <id>`). **Docker no se actualiza nunca solo** (su
  repositorio queda fuera de las actualizaciones automáticas).
- **Las 7 dudas por defecto de §7**, aceptadas con esos dos matices (correo y sistema
  operativo).

---

## 1. Cómo está ahora

### 1.1 Instalación

- **`install.sh`** (→ `scripts/install/install.sh`) se lanza desde la carpeta del proyecto
  copiada al mini PC (pendrive o `scripts/make-install-bundle.sh`, que hace un
  `git archive`). Tiene dos modos:
  - **build** (por defecto): **construye la imagen en el mini PC** (`docker build` con el
    código copiado). No hace falta acceso a GitHub.
  - **`--ghcr TOKEN`**: `docker login ghcr.io` con ese token y `docker compose pull` de
    `TPV_IMAGE:TPV_VERSION`. El token queda en `/root/.docker/config.json`.
- **Ficheros en el mini PC:**

  | Ruta | Qué es |
  |---|---|
  | `/opt/tpv/compose.yaml` | Copia de `docker-compose.prod.yml` del momento de la instalación |
  | `/opt/tpv/compose.override.yaml` | Generado; lo propio del equipo |
  | `/opt/tpv/.env` | Ajustes del cliente |
  | `/usr/local/bin/tpv-update`, `/usr/local/bin/tpv-restore` | Scripts de actualización y restauración |
  | `/usr/local/sbin/tpv-*` | Kiosco, discos, Tailscale, mantenimiento |
  | Unidades systemd | Las de esos servicios |

- **Imagen:** `scripts/build-image.sh` la construye **en el Mac** (buildx, linux/amd64)
  con `APP_VERSION` (la etiqueta git `vX.Y.Z` del commit; ya no hay fichero `VERSION`) y `APP_COMMIT` (añade `-dirty` si hay cambios sin
  commit). Le pone las etiquetas `:<versión>` y `:latest`, y la sube con `--push` o la
  exporta con `--tar`.
- **Sin CI:** no hay `.github/workflows`, ni etiquetas git, ni releases. El repositorio
  remoto existe (`origin`), pero el nombre de la imagen en `docker-compose.prod.yml` y
  `env.example` sigue siendo `ghcr.io/CAMBIAR/tpv-hosteleria`: falta pasar
  `scripts/github-setup.sh`.

### 1.2 Actualización (`tpv-update <versión> | latest | --tar | --local`)

1. Descarga o carga la imagen (`latest` se traduce a la versión real con la etiqueta
   OCI `org.opencontainers.image.version`).
2. `php artisan tpv:update-check`: **no sigue** si la caja está abierta, si hay pedidos
   abiertos (cualquier tipo, también **ventas rápidas de barra olvidadas**) o si hay
   domicilios sin liquidar.
3. Copia cifrada (`tpv:backup --reason=actualizacion`): BD con age, claves y archivos,
   que después van al disco aparte y al destino remoto.
4. Volcado de vuelta atrás sin cifrar `rollback/pre-update.dump` (600, solo el último).
5. Cambia `TPV_VERSION` en `.env`, para la app, `migrate --force`, `up -d` y espera
   hasta 180 s a que el contenedor `app` esté *healthy* (`/api/health`).
6. **Si falla** alguno de esos pasos: vuelve a `TPV_VERSION` anterior y **restaura el
   volcado** (`tpv-restore --yes`). La base de datos queda como antes de actualizar.
7. Borra las imágenes más antiguas que la anterior; deja la nueva y la anterior.

### 1.3 Dónde vive lo propio de cada cliente

Una actualización no lo toca, **siempre que solo cambie la imagen**:

| Dato | Dónde |
|---|---|
| APP_KEY, contraseñas de BD, número de instalación VERI*FACTU, `TPV_IMAGE`/`TPV_VERSION`, puerto… | `/opt/tpv/.env` (y copia de las claves en `/root/tpv-credenciales.txt`) |
| Ajustes del local, datos fiscales, **certificado VERI*FACTU** (cifrado con APP_KEY), carta, mesas, tickets, cadena | PostgreSQL (volumen `pgsql`) |
| Logo, **imágenes de fondo de las salas**, exportaciones | Volumen `storage` (`/app/storage/app`) |
| Copias locales | Volumen `backups` |
| Tailscale, discos, impresoras USB, kiosco | `/opt/tpv/host/*`, `/etc/tpv/*`, reglas udev, `compose.override.yaml` |

### 1.4 Versión instalada

- **Fuente única: la etiqueta git `vX.Y.Z`.** De ella salen, al construir la imagen, la
  etiqueta OCI, `APP_VERSION`/`APP_COMMIT`/`APP_DATE` dentro del contenedor y
  `config('app.version')` («Acerca de», /estado, VERI\*FACTU). `TPV_VERSION` en el `.env` del
  equipo solo dice qué imagen arrancar. Las novedades para el cliente
  (`resources/changelog/changelog.json`) se guardan por versión y `tpv-publicar` exige la de la
  etiqueta; no fijan la versión.
- En VERI*FACTU va en el campo **`Version`** de `SistemaInformatico`
  (`config('verifactu.system.version')`) y en la **declaración responsable**
  (`docs/verifactu/declaracion-responsable.md`, con `{{version}}`).
- **No hay ningún sitio que reúna la versión de todos los equipos.**

### 1.5 Riesgos actuales

| # | Riesgo | Consecuencia |
|---|---|---|
| R1 | Actualizar es manual, equipo a equipo (SSH/Tailscale) | No escala: con 20 locales, una tarde por versión. Se quedan equipos atrás sin que se note |
| R2 | Dos modos de instalación (build en el mini PC / GHCR) | Equipos con imágenes construidas en sitios distintos: no son iguales a la misma versión, y lo construido allí no está probado |
| R3 | La imagen se construye en el Mac, sin tests obligatorios; `-dirty` posible; `:latest` se mueve en cada build | Se puede publicar algo sin pasar la suite o no reproducible. `latest` no sirve para un despliegue por fases |
| R4 | Token de GHCR: un PAT clásico personal (`read:packages`) en cada equipo | Si se filtra uno, se filtran todos (mismo token). Si caduca, las actualizaciones fallan en silencio. No se puede revocar un solo cliente |
| R5 | `tpv:update-check` bloquea con **cualquier** pedido abierto (una venta rápida de barra olvidada, por ejemplo) | La actualización no se hace nunca y nadie se entera |
| R6 | La vuelta atrás **restaura la BD** | Bien dentro de la actualización (con la caja cerrada no se ha emitido nada). **Fatal si se hiciera después:** se perderían tickets ya enviados a la AEAT y se rompería la cadena de VERI*FACTU. Hoy no hay reglas de migraciones compatibles hacia atrás |
| R7 | Los ficheros del host (`compose.yaml`, `tpv-update`, `tpv-restore`, unidades systemd) solo cambian **reinstalando** | Cada equipo queda con los scripts de su instalación; un arreglo en `tpv-update` no llega solo |
| R8 | Sin bloqueo (`flock`) ni coordinación con las tareas nocturnas (VERI*FACTU 04:30/04:45, copia diaria 05:00) | Dos procesos a la vez (actualización y copia), o una actualización a medio envío |
| R9 | `postgres:18-alpine` y la imagen base sin fijar por *digest* | Un `compose pull` podría traer otro PostgreSQL menor sin querer |
| R10 | Sin visibilidad: versión, resultado de la última actualización, última copia, en línea | Te enteras de los problemas por el cliente |
| R11 | El *health check* solo mira `/api/health` del contenedor `app` | Una cola de impresión o Reverb caídos tras actualizar no provocan vuelta atrás (sí tienen su healthcheck en compose, pero `tpv-update` no los espera) |

**Lo que ya está bien y se reutiliza:** la idea de imagen versionada, `tpv:update-check`,
la copia cifrada, el volcado previo, la vuelta atrás automática dentro de la
actualización, la versión en VERI*FACTU y la separación de los datos del cliente.

---

## 2. Opciones

### 2.1 Descripción

1. **Pull programado.** En cada TPV, un *timer* de systemd («agente») consulta cada
   X minutos si hay versión nueva (etiquetas en GHCR o GitHub Releases) y la instala en su
   ventana horaria con `tpv-update`. El «canal» (beta/estable) o la versión fijada se
   configuran en el propio equipo.
2. **Push desde tu equipo.** Desde el Mac, un script propio o Ansible recorre los equipos
   por Tailscale (`tailscale ssh` o SSH) y lanza `tpv-update` en todos o en un grupo
   (por etiquetas de Tailscale o un inventario).
3. **Panel central propio.** Un servicio de iCOREBYTE (VPS en la UE) con la lista de TPV.
   Cada agente **le consulta** («¿qué versión quieres que tenga?») y **le informa**
   (versión, estado, última copia, resultado). En el panel eliges a quién y cuándo. El
   panel nunca entra en los equipos.
4. **Herramientas existentes:**
   - **Watchtower:** actualiza contenedores cuando cambia la imagen. No sabe de
     migraciones, copias, ventanas ni «caja abierta», y su mantenimiento es incierto.
     **No encaja.**
   - **balena / Mender:** gestión de flotas con imágenes de sistema A/B. Exigen su SO o
     su agente, se pagan por dispositivo y su punto fuerte (cambiar todo el sistema) no es
     el problema aquí. **Sobredimensionado.**
   - **Portainer (agente Edge) / Komodo y similares:** paneles de Docker con agentes que
     consultan. Ven y lanzan contenedores, pero la lógica de copia, comprobación y vuelta
     atrás seguiría en `tpv-update`. Las versiones de pago se cobran por nodo.
   - **Ansible con AWX/Semaphore:** es la opción 2 con interfaz.
5. **Híbrido (propuesta):** **agente pull en cada TPV** (lo de la opción 1), al principio
   sin servidor (canales como etiquetas de GHCR y estado consultado por Tailscale). Después,
   el **mismo agente apunta a un panel propio** (opción 3) cuando haya suficientes
   clientes. El push (opción 2) se queda solo para urgencias y soporte.

### 2.2 Comparativa

Trabajo = horas tuyas por versión publicada (no de desarrollo).

| | 1. Pull programado | 2. Push desde el Mac | 3. Panel central | 4. Herramientas (Portainer/balena…) | 5. Híbrido recomendado |
|---|---|---|---|---|---|
| **Complejidad** | Baja-media (agente + CI) | Baja (script/Ansible + CI) | Media-alta (servicio, API, panel, alertas) | Media (aprender e integrar) más la lógica propia de todos modos | Baja al empezar; media al crecer |
| **Coste** | 0 € (GHCR + Actions del plan de GitHub; ver nota) | 0 € | VPS en la UE ~5–15 €/mes + dominio + copias del panel | balena/Mender/Portainer BE: por dispositivo o nodo (crece con los clientes) | 0 € al empezar; VPS al llegar al panel |
| **Seguridad** | Buena: el equipo solo **sale** (HTTPS a GHCR); credencial de solo lectura | Hace falta acceso de **entrada** (SSH/Tailscale) a todos desde tu Mac: si tu Mac cae, caen todos | Buena: solo salida; token por equipo, revocable; el panel es un objetivo valioso (fortificarlo) | Agente de terceros con permisos sobre Docker (root de hecho) | Como la 1, y como la 3 al crecer |
| **Sin internet en el local** | Sigue igual; se actualiza cuando vuelva (o con la imagen ya descargada) | El push falla para ese equipo; hay que repetirlo a mano | Igual que la 1: el agente aplica la última orden recibida cuando vuelve | Según la herramienta (los agentes Edge reintentan) | Igual que la 1 |
| **Si falla la actualización** | Vuelta atrás local (`tpv-update`) y lo deja apuntado; **solo te enteras si miras** | Lo ves en el momento en tu terminal | Lo ves en el panel y te llega aviso | Lo ves en su panel; la vuelta atrás sigue siendo nuestra | Lo ves con `tpv-flota estado`; después, panel y avisos |
| **Ventana y caja cerrada** | Natural: decide el equipo, en su hora | Tienes que lanzarlo de madrugada (o programarlo en tu Mac, que debe estar encendido) | Natural (lo decide el agente) | Hay que programarla encima | Natural |
| **Por fases / fijar versión** | Por canal (beta/estable) en cada equipo; fijar = configurar el equipo | Por grupo de inventario | Anillos, fijar y pausar desde el panel | Según la herramienta | Canal por equipo al principio; panel después |
| **Trabajo con 5 clientes** | ~10 min (publicar y mirar) | ~20 min (lanzar y vigilar) | ~10 min, pero el panel cuesta mantenerlo | ~15 min y la cuota | ~10 min |
| **… con 20** | ~20 min (mirar cada uno sin panel cansa) | 1–2 h (equipos sin conexión, reintentos, madrugadas) | ~10 min | ~15 min y la cuota ×20 | ~20 min; buen momento para el panel |
| **… con 50** | ~1 h y se escapan cosas (sin alertas) | Inviable sin automatizar más | ~15 min | ~20 min y la cuota ×50 | ~15 min (ya con panel) |

> **Nota sobre GHCR y Actions:** con un repositorio privado, los minutos de Actions y el
> almacenamiento/transferencia de paquetes privados tienen cupos según el plan de GitHub.
> Hay que **comprobar las condiciones vigentes** antes de llegar a 50 equipos. Cada equipo
> solo baja las capas que cambian (el código de la app), no la imagen entera. Si un día
> sale caro, la alternativa es un registro propio (o un *pull-through cache*) en el VPS del
> panel.

---

## 3. Recomendación

### 3.1 Empezar ya: CI + releases + agente pull + estado por Tailscale (opción 5, primera etapa)

**Por qué:**
- Cumple todos los requisitos sin servidor nuevo y sin abrir puertos.
- Reutiliza `tpv-update` (que ya hace copia, comprobación y vuelta atrás).
- El agente es la pieza que se queda cuando llegue el panel: solo cambia de dónde lee la
  versión deseada.

**Piezas:**

1. **CI en GitHub Actions** (el único sitio donde se construye):
   - En cada push/PR: Pint, suite PHP contra PostgreSQL (servicio `postgres:18`), Vitest y
     `npm run build`.
   - Al crear la etiqueta `vX.Y.Z` (que debe coincidir con `VERSION`): repite los tests y
     después hace lo siguiente:
     - construye **linux/amd64** con caché;
     - sube `ghcr.io/<owner>/tpv-hosteleria:X.Y.Z` y `:sha-<commit>`;
     - crea la **GitHub Release** con las notas, el *digest* de la imagen y la
       **declaración responsable de esa versión** como adjunto (ver §5).
   - Las etiquetas de versión son **inmutables** (no se reescriben).
   - Opcional: firmar la imagen con cosign y verificar la firma en el agente.
2. **Canales como etiquetas que se mueven en GHCR:** `beta` y `estable`, que apuntan a una
   versión. Promocionar = un workflow manual («Promocionar X.Y.Z a estable») que retiquetaría
   sin reconstruir. Se deja de usar `latest`.
3. **Agente en cada TPV** (`tpv-agente.service` + `.timer`, cada 15 min, en bash como el
   resto de los scripts del host):
   - **Configuración:**
     - En `/opt/tpv/agente.conf` (lo cambia `flota`): `CANAL=beta|estable`, o
       `FIJAR=1.4.2`, y `PAUSADO=no`.
     - La **ventana** se configura **en /admin** (por defecto 03:00–04:15) y el agente la
       lee de la app.
   - **Fuera de la ventana:**
     - Lee la versión del canal (manifiesto de GHCR con la credencial de solo lectura).
     - Si cambia, la **descarga ya** (`docker pull`, con poca prioridad). Así la ventana
       no depende de internet.
   - **Dentro de la ventana, si hay una versión pendiente:**
     - Con `flock` (un solo proceso), y nunca mientras haya copia o tareas de VERI*FACTU
       en marcha.
     - Pasa `tpv:update-check`. Si no se cumple, **pospone** y lo anota con el motivo
       («caja abierta», «2 pedidos abiertos»…).
     - Si se cumple, lanza `tpv-update <versión>` (copia, migraciones, comprobación,
       vuelta atrás).
   - **Estado:** escribe `/opt/tpv/estado/agente.json` con la versión, la deseada, el
     último intento, el resultado, el motivo de posponer, la última copia, el espacio en
     disco y la hora.
   - **Ficheros del host:** cada versión trae dentro de la imagen sus scripts del host
     (`tpv-update`, `tpv-restore`, `compose.yaml` base, unidades). El agente los instala
     **antes** de usarlos, con su propia vuelta atrás. Se acaba R7.
   - **En /admin y en la caja:** «Actualización a X.Y.Z pendiente: se instalará esta
     noche si la caja está cerrada», o «pospuesta: hay 1 venta rápida abierta (Mesa…)»,
     con un enlace para resolverla. Se acaba R5 en silencio.
4. **Estado de toda la flota desde el Mac** (`scripts/flota`, por Tailscale):
   - `flota estado`: tabla con todos los equipos: versión, canal, en línea, último
     resultado, última copia, pendiente/pospuesto.
   - `flota canal <equipo|tag> beta|estable`, `flota fijar <equipo> 1.4.2`,
     `flota pausar <equipo>`: cambia `agente.conf` por `tailscale ssh`.
   - `flota ya <equipo>`: «actualiza ahora» para soporte. Pasa igualmente por
     `tpv:update-check`.
   - Los equipos se agrupan con **etiquetas de Tailscale** (`tag:tpv`, `tag:tpv-beta`) y
     las ACL limitan que solo tu dispositivo pueda entrar en ellos.
   - Esto es la opción 2, pero **solo para cambiar la configuración y consultar**. La
     actualización la sigue decidiendo cada equipo en su ventana.
5. **Credencial de solo lectura** (F0):
   - La **cuenta de máquina** de la organización `icorebyte` con un token
     `read:packages`, nunca tu token personal. Se rota con `flota token` (§0).
   - Hoy GHCR no permite un token por cliente con permisos finos: la revocación
     individual llegará con el panel (tokens por equipo emitidos por el panel, o un
     registro propio).
   - El agente avisa si la autenticación falla (token caducado).

### 3.2 Hacia dónde crecer: panel central (al llegar a ~15–20 clientes)

- **Servidor:** un servicio pequeño en un VPS de la UE (Laravel + Filament, como el
  backoffice), con su copia de seguridad.
- **Lo que hace el agente:**
  - **Heartbeat** cada 15 min (`POST /api/agentes/latido`) con el `agente.json`. Recibe
    la orden: versión deseada, ventana, pausa.
  - Sin respuesta, sigue con la última orden guardada (caduca a los 7 días). Nunca
    depende del panel para funcionar.
- **Lo que hace el panel:**
  - **Anillos:** 0 = tu TPV de pruebas, 1 = beta, 2 = resto. Promoción automática al
    anillo siguiente tras N horas sin fallos en el anterior (o manual).
  - **Fijar** un cliente en una versión, **pausar**, ventana por cliente.
  - **Avisos** (correo/Telegram): equipo sin latido > 24 h, actualización fallida,
    pospuesta 3 noches seguidas, copia > 48 h, certificado VERI*FACTU a punto de caducar,
    disco lleno.
  - **Registro de versiones publicadas** (fecha, *digest*, notas, declaración responsable)
    e **historial por cliente** (qué versión tuvo cada día). Es útil para VERI*FACTU.
  - **Token por equipo** (alta con un código desde /admin del TPV), revocable.
  - Opcional: el panel hace de **proxy del registro**. Cada equipo descarga con su token
    del panel y desaparece el token compartido de GHCR.
- **El push** (`flota ya`) se queda para soporte; las ventanas las decide el panel.

### 3.3 Flujo completo

```
commit en main ──► CI (Pint, PHPUnit+PostgreSQL, Vitest, build)  ✗ → no se publica
      │
      ▼  subir VERSION, CHANGELOG y etiqueta vX.Y.Z
CI release ──► imagen amd64 en GHCR :X.Y.Z (+ firma) ──► GitHub Release
      │          (notas, digest, declaración responsable X.Y.Z)
      ▼
canal «beta» → X.Y.Z   (automático al publicar)
      │
      ▼  noche 1: TPV de pruebas (anillo 0) y clientes beta (anillo 1)
agente: descarga de día → ventana → update-check → tpv-update
      │   (copia → migraciones → health check → OK  |  vuelta atrás + aviso)
      ▼
flota estado / panel: ¿todos OK? ¿ninguna vuelta atrás? ¿sin quejas en 24–48 h?
      │
      ▼  «Promocionar X.Y.Z a estable» (workflow manual o botón del panel)
canal «estable» → X.Y.Z ──► noches siguientes: resto de clientes (los fijados no)
```

- **Urgencias (hotfix):** misma vía con `X.Y.(Z+1)`. Se puede marcar como «urgente»:
  ventana ampliada (cualquier hora con la caja cerrada y sin pedidos), y nunca salta
  `tpv:update-check`.
- **Congelación:** no promocionar a estable en fechas críticas (p. ej. del 20/12 al 7/01,
  y en los días alrededor de la entrada en vigor de VERI*FACTU para cada tipo de cliente),
  salvo urgencias.

### 3.4 Vuelta atrás: dos casos distintos

| Cuándo | Cómo | Por qué |
|---|---|---|
| **Durante la actualización** (migración, arranque o comprobación fallan) | Lo que ya hace `tpv-update`: versión anterior **y** volcado de la BD | La caja está cerrada: no se ha emitido ni enviado nada |
| **Después** (la versión arrancó, se ha trabajado con ella y aparece un fallo) | **Solo la imagen anterior, sin tocar la BD.** O mejor, publicar enseguida X.Y.(Z+1) | Restaurar la BD borraría tickets ya enviados a la AEAT y rompería la cadena. Por eso las migraciones tienen que dejar funcionar a la versión anterior (§4) |

---

## 4. Reglas para escribir migraciones (compatibles hacia atrás)

**Principio:** la versión **N-1** tiene que funcionar con el esquema de la versión **N**.
Así, volver a la imagen anterior es seguro sin restaurar la BD.

Patrón «expandir → migrar datos → contraer», repartido en releases distintas:

1. **Solo añadir en una release.** Tablas, columnas *nullable* o con valor por defecto,
   índices (`CREATE INDEX CONCURRENTLY` si la tabla es grande) y valores nuevos de enum
   (son `string`: el código antiguo debe tolerar valores que no conoce).
2. **Nunca, en la misma release que deja de usarlos:** borrar o renombrar columnas o
   tablas, cambiar tipos, añadir `NOT NULL` sin valor por defecto, ni endurecer un índice
   único que la versión anterior podría violar.
   - **Renombrar** = columna nueva y escribir en las dos (N); leer de la nueva (N+1);
     borrar la vieja (N+2), cuando ningún equipo pueda volver a N.
   - **Borrar** = dejar de usarla (N), borrarla en N+2.
3. **Migraciones de datos idempotentes y reversibles:** que no fallen si se repiten.
   Conservar lo necesario para deshacer (como `tables.legacy_grid` en el diseñador de
   salas) y un `down()` probado.
4. **Datos fiscales intocables:** ninguna migración modifica ni borra `tickets`,
   `ticket_lines`, registros VERI*FACTU, la cadena ni `audit_logs` (además, ya lo impiden
   los triggers). Añadir columnas a esas tablas solo si son *nullable* y el código antiguo
   las ignora.
5. **Migraciones cortas:** nada que tarde minutos en el mini PC. Los rellenos grandes van
   en un *job* posterior, por lotes.
6. **Cambios de configuración:** si una versión necesita una variable nueva en `.env`, el
   código usa un **valor por defecto** y el agente la añade si falta. Nunca se reescribe
   el `.env` del cliente.
7. **Prueba en CI:** un job que migra al esquema N y pasa la suite de humo de la release
   N-1. Si falla, la release lleva la marca **«sin vuelta atrás de imagen»**: el agente lo
   sabe y, si hay problemas después, solo se arregla hacia delante.
8. **Etiqueta en la release** cuando la migración no es compatible (como la del diseñador
   de salas, que cambia el significado de `pos_x`/`pos_y`): se despliega más despacio
   (más tiempo en beta) y el panel lo muestra.

---

## 5. VERI*FACTU: versiones y obligaciones del productor

> Resumen técnico para orientar la implementación. **Confírmalo con el asesor**; estas
> preguntas conviene añadirlas a `docs/verifactu/dudas-asesor.md`.

- **Eres el productor** del sistema informático (RD 1007/2023, RRSIF, art. 13; Orden
  HAC/1177/2024, art. 15). Tienes que certificar con una **declaración responsable** que
  el sistema cumple, y debe constar en el propio sistema y estar accesible. Ya lo está:
  «Acerca de» en /admin, con la versión.
- **La declaración se refiere a una versión concreta** (OM art. 15.1.c, el punto 1.c de
  nuestra plantilla). En la práctica, **cada versión publicada lleva su propia
  declaración**, con su identificador, fecha y lugar. Hay que **guardarlas todas**.
  Propuesta:
  - La CI genera `declaracion-responsable-X.Y.Z` (PDF/MD) y la adjunta a la GitHub
    Release.
  - Se firma (si el asesor lo pide, con firma electrónica).
  - Se mantiene un **registro de versiones comercializadas**: versión, fecha, *digest* de
    la imagen, commit, cambios, si afecta a la parte fiscal.
- **Trazabilidad en cada registro:**
  - Cada alta y anulación lleva `SistemaInformatico.Version`. Con versiones reales y
    únicas por release (nunca `dev`, nunca `-dirty`), cada registro queda ligado al código
    que lo generó.
  - El *digest* inmutable y la etiqueta git permiten reconstruir exactamente esa versión
    si la AEAT lo pide.
  - `IdSistemaInformatico` y el nombre no cambian; el **`NumeroInstalacion` no cambia al
    actualizar** (solo al reinstalar en otro equipo).
- **Actualizar no exige registrarse ni homologarse** ante la AEAT antes de cada versión
  (no hay certificación previa). Pero la versión nueva tiene que cumplir igual, y la
  responsabilidad (sanción del art. 201 bis LGT para productores) cae sobre la versión
  comercializada. Por eso:
  - Ninguna release sale sin pasar la **suite de VERI*FACTU** (encadenamiento, huella,
    QR, XML, rectificativas, inalterabilidad).
  - Las releases que tocan la parte fiscal se marcan como tales y pasan más tiempo en el
    anillo beta (con envíos al entorno de pruebas de la AEAT en tu TPV de pruebas).
- **El propio mecanismo de actualización** no puede abrir una vía para alterar registros:
  - Las migraciones no tocan datos fiscales (§4.4).
  - La vuelta atrás tras el servicio nunca restaura la BD (§3.4).
  - Lo que hace el agente queda en el registro de auditoría del TPV («actualizado de 1.3.0
    a 1.4.0 a las 03:12»).
- **Registro de eventos:** como el sistema es **solo VERI*FACTU**, no aplica el registro
  de eventos de los sistemas NO VERI*FACTU. Aun así, conviene conservar el historial de
  versiones por instalación (lo guarda el panel).
- **Para los clientes:** no tienen que hacer nada. «Acerca de» muestra siempre la versión
  instalada y su declaración. Conviene avisarles en /admin con las notas de la versión
  (también por transparencia contractual).

---

## 6. Fases de implementación

Cada fase está pensada para un prompt separado. Las estimaciones son de trabajo efectivo.

| Fase | Contenido | Estimación | Requisitos |
|---|---|---|---|
| **F0. GitHub y credenciales** (hecha: [github-y-credenciales.md](github-y-credenciales.md)) | Organización `icorebyte`: repositorio y paquetes; cuenta de máquina con token `read:packages`; `scripts/github-setup.sh` con el nombre real de la imagen; protección de `main` y de las etiquetas `v*`; **cambiar el token personal por el de la cuenta de máquina en los equipos instalados** (bucle por `tailscale ssh`); procedimiento de rotación documentado | 0,5–1 día (con tu parte en GitHub) | — |
| **F1. CI y releases** | Workflow de tests (PHP+PostgreSQL, JS, Pint); workflow de release por etiqueta (amd64, caché, `:X.Y.Z` y `:sha-…`, Release con notas y digest); `CHANGELOG.md`; comprobación de que `VERSION` = etiqueta; **los scripts del mini PC** (`tpv-update`, `tpv-restore`, agente, unidades y tareas) **dentro de la imagen**, en `/app/host/` con su propia versión; dejar `build-image.sh --push` solo para emergencias | 1–1,5 días | F0 |
| **F2. Migraciones seguras** | Reglas de §4 en `docs/` y en CLAUDE.md; job de CI «esquema N + humo N-1»; marca «sin vuelta atrás de imagen» en la release (la primera: el diseñador de salas) | 0,5–1 día | F1 |
| **F3. Agente** | `tpv-agente` + timer; `agente.conf` (canal, fijar, pausa); **ventana en /admin** (03:00–04:15 por defecto); descarga anticipada con comprobación de espacio y digest; **imagen anterior siempre en local**; actualización sin conexión (imagen verificada, orden < 72 h); `flock`; coordinación con las tareas nocturnas; `agente.json`; **autoinstalación de los scripts del host** desde la imagen, con vuelta atrás; añadir variables nuevas a `.env` sin pisar; **cancelar pedidos sin líneas tras 6 h** (auditoría) y avisar de los que tienen líneas; registro en auditoría; aviso «actualización pendiente/pospuesta» en /admin y caja; `tpv-update` espera también a reverb, queue y printing; PostgreSQL fijado por digest; **ID único y nombre del equipo** (`/etc/tpv/equipo.id`; el instalador lo genera); aviso de reinicio pendiente y reinicio en la ventana solo si se marca; **ningún supuesto de modelo de mini PC** (probado en el Taller, un PC normal); **script de arranque** para poner el primer agente (e ID) en los equipos ya instalados (la última intervención manual); sustituye la actualización automática por cron de hoy (`AUTO_UPDATE_AT` → `tpv-update latest`); el instalador lo deja activo | 3–4 días | F1 |
| **F4. Canales y flota por Tailscale** | Etiquetas `beta`/`estable` y workflow «Promocionar»; `scripts/flota` por **ID** (estado con canal y versión, canal, fijar, **probar `<versión>` `<id>…`**, pausar, ya, reiniciar, **token**, nombre) con etiquetas y ACL de Tailscale; correo **solo si hay algo que revisar**; beta en orden: primero el **Taller** y, si va bien, el segundo PC de confianza; **primera release con el diseñador de salas: solo al canal beta** | 1–1,5 días | F3 |
| **F5. Declaración por versión** | La CI genera y adjunta la declaración responsable de cada versión; registro de versiones comercializadas; preguntas al asesor | 0,5 día (+ asesor) | F1 |
| **F6. Panel central** | VPS en la UE; Laravel+Filament; alta de equipos con token por equipo; latido y orden; anillos, fijar, pausar, ventanas; avisos; historial; el agente cambia de fuente (GHCR → panel) con la etiqueta de canal como respaldo | 4–6 días | F3, F4; ~15–20 clientes |
| **F7. Endurecer** | Firma de imágenes (cosign) y verificación en el agente; panel como proxy del registro (sin token compartido); copia del panel; prueba de recuperación ante desastres | 1–2 días | F6 |

**Orden recomendado:** F0 → F1 → F2 → F3 → F4 → F5 (ya se puede publicar a 5–20
clientes con seguridad; unos 7–9 días en total), y F6/F7 cuando el número de clientes lo
pida. **El diseñador de salas espera en `main` y no llega a ningún cliente** hasta tener
F0–F2 y el canal beta (F4).

---

## 7. Dudas

**Resueltas** (2/12/2026): ventana, pedidos olvidados, sin internet, GitHub, equipos y canales (ver §0).

**Aceptadas** (2/12/2026), con los matices de §0 (correo solo si hay algo que revisar;
kernel incluido, sin reinicios automáticos):

| # | Duda | Por defecto |
|---|---|---|
| 1 | **Dónde alojar el panel (F6)** | VPS en la UE a nombre de iCOREBYTE (proveedor europeo, ~5–10 €/mes), subdominio `panel.<dominio de iCOREBYTE>` con HTTPS y copia diaria cifrada. Solo para las TPV al principio; sin licencias ni soporte (se pueden añadir después) |
| 2 | **Canal de avisos** | Hasta el panel, **correo** desde `flota` **solo si hay algo que revisar** y el aviso en /admin de cada equipo. Con el panel, **correo y Telegram** (bot propio, gratuito): equipo sin latido > 24 h, actualización fallida o vuelta atrás, pospuesta 3 noches, copia > 48 h, certificado VERI*FACTU a < 30 días, disco < 15 %. WhatsApp no (exige un proveedor de pago) |
| 3 | **Notas de versión y aprobación del cliente** | En /admin, aviso **«Novedades de la X.Y.Z»** tras actualizar (notas para el cliente, aparte de las técnicas). **Sin aprobación previa:** basta una cláusula de actualizaciones automáticas en el contrato. Un cliente que la exija se queda **fijado** y se actualiza cuando él diga |
| 4 | **Versionado** | **Semver.** PATCH = arreglos; MINOR = funciones y migraciones compatibles; MAJOR = algo que exige intervención (sin vuelta atrás de imagen, cambio en el host, PostgreSQL mayor). Una release es **«fiscal»** si toca tickets, series, rectificativas, VERI*FACTU, cierre Z o exportación fiscal: **≥ 7 días en beta** (≥ 48 h las demás) |
| 5 | **Firma de la declaración responsable** | La CI genera el **PDF fechado de cada versión**, que se adjunta a la Release y queda en el registro de versiones. **Firma electrónica solo si el asesor lo pide** (la pregunta va a `dudas-asesor.md`). En el TPV, «Acerca de» sigue mostrando la de la versión instalada |
| 6 | **Sistema operativo y Docker** | Se mantiene: actualizaciones de seguridad de Debian automáticas y **sin reinicios**. El agente **avisa** (en `flota` y en el panel) si el sistema pide reiniciar o si Docker está desfasado; el reinicio, en la ventana y solo si tú lo marcas. Docker y el kernel no se actualizan solos |
| 7 | **Equipos instalados en modo build** | Se pasan a GHCR **en remoto** con el script de arranque de F3 (por `tailscale ssh`): pone el token de la cuenta de máquina, cambia `TPV_IMAGE` y deja el agente. La siguiente versión ya llega por el canal. El modo build se queda solo para instalar sin internet (y el agente lo pasa a GHCR cuando haya conexión) |
