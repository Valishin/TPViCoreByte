# Instalación en el mini PC (producción)

Del USB de Debian al TPV funcionando en la pantalla táctil. Para cada cliente,
usa además [checklist-instalacion.md](checklist-instalacion.md).

**Equipo previsto:** mini PC Intel N100/N150, 8-16 GB, **disco SSD** (SATA o
NVMe; no eMMC ni HDD: la base de datos escribe a menudo), pantalla táctil
(HDMI + USB), impresoras de red y/o USB, SAI opcional ([sai-nut.md](sai-nut.md)).

**El día de la instalación:** copiar la carpeta del proyecto al mini PC,
`sudo bash install.sh`, esperar, y abrir `/admin`. El instalador no pregunta
nada: la empresa, el NIF, el régimen, las impresoras, las copias, Tailscale y
VERI\*FACTU se configuran después en /admin con el asistente **Puesta en marcha**.

**Paquetes de Debian 13 que usa:** chromium, ufw, unattended-upgrades,
systemd-timesyncd; cage y wlr-randr solo sin escritorio; nut (SAI); Docker CE
del repositorio de Docker; Tailscale de su repositorio. age, rclone y ssh-keyscan
van dentro de la imagen del TPV.

**Qué se instala:** Debian 13 (trixie), **con o sin escritorio** · Docker · el
TPV en contenedores (`/opt/tpv`) · kiosko (usuario `kiosk`: Chromium a pantalla
completa; sin escritorio con cage en tty1, con escritorio con inicio de sesión
automático) · Tailscale (se une desde /admin) · copias de seguridad cifradas.

---

## 0. Antes de ir al local (en tu Mac)

1. **Carpeta del proyecto** en un pendrive: `scripts/make-install-bundle.sh` →
   `dist/tpv-<versión>.tar.gz` (el código tal cual está en git; la imagen se
   construye en el mini PC). También vale copiar la carpeta del repositorio.
2. **Imagen en GHCR** (`ghcr.io/icorebyte/tpv-hosteleria`) y el **token de solo
   lectura de la cuenta de máquina** `icorebyte-tpv` (ver
   [GitHub y credenciales](github-y-credenciales.md)). Construir la imagen en el equipo
   queda solo para instalar sin internet.
3. **Claves de las copias (age)** — una vez, en tu Mac (ver [§9](#9-copias-de-seguridad)).
4. (Opcional) **Clave de Tailscale** de un solo uso: admin.tailscale.com → Settings → Keys
   → *Generate auth key* (reusable: no; ephemeral: no; con *tag* `tag:tpv`).
5. El **certificado electrónico** del cliente (`.p12`/`.pfx`) si ya lo tiene: se
   sube en /admin cuando quieras (no hace falta para instalar).
6. **USB de instalación de Debian 13** (`debian-13.x.x-amd64-netinst.iso` de
   debian.org, grabada con balenaEtcher o `dd`).

### Tokens de GitHub y GHCR

Todo está en [github-y-credenciales.md](github-y-credenciales.md):
- la organización `icorebyte`;
- la cuenta de máquina `icorebyte-tpv` con un token **clásico** que **solo** tiene
  `read:packages` y caduca a los 90 días (el mismo en todos los equipos; se rota con
  `scripts/flota/flota-token`);
- y tu token `write:packages` para publicar desde el Mac hasta que lo haga la CI.

**Nunca** pongas un token personal en un equipo.

## 1. BIOS / UEFI del mini PC

Entra con `Supr` o `F2` al encender:

- **Restore on AC Power Loss / After Power Failure → Power On** ("encender al
  recibir corriente"): tras un corte de luz, arranca solo. Imprescindible.
- **Arranque**: primero el disco interno (después de instalar).
- **Suspensión / ErP / Deep sleep**: desactivados.
- Fecha y hora correctas (luego las mantiene NTP).
- (Opcional) Wake-on-LAN activado para el soporte remoto.

## 2. Instalar Debian 13

Arranca desde el USB (`F7`/`F11`/`F12` según la marca) → *Install* (no la
gráfica):

- Idioma español, país España, teclado español.
- **Nombre de equipo**: `tpv-<local>` (p. ej. `tpv-bella-napoli`).
- **Usuario root**: pon contraseña (guárdala en tu gestor de contraseñas).
- Usuario normal: `soporte`.
- Disco: *guiado, todo el disco* (una sola partición).
- **Selección de programas**: **servidor SSH** y **utilidades estándar**. El
  escritorio es opcional: sin él, el kiosko va con cage en tty1; si el equipo
  ya tiene escritorio (GNOME, XFCE o KDE) se queda como está y el kiosko arranca
  con inicio de sesión automático del usuario `kiosk`.
- GRUB en el disco interno. Reinicia y quita el USB.
- Comprueba que el disco es un SSD: `lsblk -d -o NAME,ROTA,TRAN,SIZE` → `ROTA 0`
  y `TRAN sata` o `nvme` (un `mmcblk0` es eMMC: no sirve). El instalador activa
  `fstrim.timer` (TRIM semanal).

## 3. Red: IP fija reservada en el router

El TPV tiene que estar siempre en la misma IP: los móviles de los camareros entran por
ella (`http://192.168.1.10`) y las impresoras de red también deben tener la suya fija. Si el
router la cambia por DHCP, los móviles dejan de encontrar el TPV hasta que se les da la
dirección nueva.

1. **Saca la IP y la MAC** del equipo, en la interfaz con la ruta por defecto (la que sale a
   internet). Usa **cable**, no WiFi:
   ```bash
   ip -4 route show default          # «default via 192.168.1.1 dev enp1s0 …» → la interfaz es enp1s0
   ip -br addr show enp1s0           # IP actual: «enp1s0  UP  192.168.1.36/24 …»
   ip -br link show enp1s0           # MAC: «enp1s0  UP  a8:b8:e0:12:34:56 …»
   sudo tpv-red --ver                # la IP que usa el TPV (descarta Docker y Tailscale)
   ```
   No te confundas con `docker0`, `br-…` ni `tailscale0` (172.17.x, 172.18.x, 100.x): son
   del propio equipo, no de la red del local.
2. En el **router** del local: *DHCP → Reserva de IP / Static lease / IP estática por MAC*.
   Asocia esa MAC a una IP fuera del rango que reparte (p. ej. **192.168.1.10**) y guarda.
3. Para que la coja ya, reinicia la conexión (`sudo systemctl restart networking` o desenchufa
   y vuelve a enchufar el cable) y comprueba con `sudo tpv-red --ver` que tiene la reservada.
4. Reserva también las IP de las **impresoras de red** (o fíjalas en su menú) y apúntalas.
5. Apunta en la ficha del cliente la IP y la MAC ([checklist-instalacion.md](checklist-instalacion.md)).

**Si la IP cambia igualmente** (router cambiado, reserva borrada…): el aviso «Móviles» de la
caja enseña siempre la IP **real** del momento (el equipo la recalcula al arrancar y cada 2
minutos, sin reiniciar nada) y /admin avisa: «Los móviles deben usar la nueva dirección
http://…». Dásela a los camareros y vuelve a hacer la reserva en el router.

> El TPV no necesita abrir puertos en el router: el soporte remoto va por
> Tailscale.

## 4. Lanzar el instalador

Lo normal: con la **release del taller** (`/srv/tpv/releases/X.Y.Z/`, de
`tpv-publicar`; ver [actualizar-a-mano.md](actualizar-a-mano.md)). Copia al equipo
`tpv-instalador-X.Y.Z.tar.gz`, `tpv-hosteleria-X.Y.Z.tar.zst` y `SHA256SUMS` (pendrive o
`scp` por Tailscale) y:

```bash
ssh soporte@192.168.1.10          # o en el propio equipo
tar xzf tpv-instalador-1.3.0.tar.gz && cd tpv-1.3.0
sudo bash install.sh --archivo ../tpv-hosteleria-1.3.0.tar.zst   # SHA256SUMS junto al archivo
```

**Sin preguntas.** Imagen ya construida y comprobada (suma SHA-256), sin compilar en el
equipo ni registro; IP y kiosko detectados. Sin `--archivo`, construye la imagen con el
código copiado (solo para desarrollo: la versión sería `dev-…`). Opciones:

| Opción | Para qué |
|---|---|
| `--demo[=bar\|pizzeria\|pizzeria_mixta]` | demo con datos de ejemplo (por defecto `pizzeria_mixta`); VERI\*FACTU apagado |
| `--archivo FICHERO` | la imagen de la release del taller (`tpv-hosteleria-X.Y.Z.tar.zst`, con su `SHA256SUMS` al lado) |
| `--ghcr` | (aplazado) descargar la imagen de GHCR (pide el token de solo lectura, sin eco) |
| `--ghcr-token-file FICHERO` | lo mismo con el token en un fichero (`-` = entrada estándar) |
| `--config FICHERO` | valores de un fichero (instalaciones automáticas; ver `scripts/install/tpv-install.conf.example`: IP, nombre provisional, horario de pantalla, actualización automática…) |
| `--dry-run` | solo enseña lo que haría |

Qué hace (se puede volver a lanzar sin perder datos ni cambiar claves):

1. **Sistema**: Europe/Madrid con NTP, actualizaciones de seguridad automáticas
   (sin reinicios), TRIM semanal, sin suspensión; cortafuegos **ufw** (SSH, 80 y Tailscale).
2. **Docker CE** con arranque automático y logs rotados.
3. **Kiosko** (usuario `kiosk` sin contraseña ni sudo; Chromium en
   `http://localhost/?kiosk=1` sin barras, traducción, «restaurar páginas» ni
   pellizcar; si se cierra o se cuelga, vuelve a abrirse):
   - **Sin escritorio**: cage + Chromium en tty1 con autologin.
   - **Con escritorio** (detecta GDM, LightDM o SDDM y GNOME, XFCE o KDE): no
     instala cage ni toca tty1; inicio de sesión automático de `kiosk`, Chromium
     desde `~/.config/autostart` y sesión **blindada**: sin bloqueo de pantalla,
     salvapantallas, apagado de pantalla, suspensión, notificaciones, avisos de
     actualizaciones ni teclado en pantalla del escritorio (el TPV tiene el suyo).
     Un escritorio que no sabe blindar lo dice en el resumen (no falla).
4. **Impresoras USB**: regla udev para cualquier impresora →
   `/dev/usb/impresora-<fabricante>-<modelo>[-<serie>]` (se eligen en /admin).
5. **Tailscale** instalado (sin unir) y el servicio que recoge la clave desde /admin.
6. **TPV** en `/opt/tpv`: `.env` con claves nuevas (APP_KEY, base de datos,
   Reverb, número de instalación de VERI\*FACTU), imagen, migraciones y ajustes
   por rellenar (o los datos de demo). **`install.sh` no actualiza nunca:** con otra
   versión ya instalada se niega y remite a `tpv-desplegar` / `tpv-update`
   ([actualizar-a-mano.md](actualizar-a-mano.md)).
7. **Credenciales** en `/root/tpv-credenciales.txt` (600): APP_KEY, claves de la
   base de datos y de Reverb y número de instalación. Se escriben en cuanto se
   crea el `.env`, antes de construir o arrancar nada (si algo falla después,
   las claves ya están guardadas). En la consola solo salen las URL y la ruta
   de ese fichero.

> **Reinstalar tras borrar `/opt/tpv`:** la base de datos vive en un volumen de
> Docker que no se borra con la carpeta. `install.sh` recupera las mismas claves
> de `/root/tpv-credenciales.txt` y pone la contraseña del `.env` en la base de
> datos, así que vuelve a funcionar con los datos de antes. Si tampoco están las
> credenciales, genera claves nuevas y avisa si la base de datos ya tenía datos
> (lo cifrado con la APP_KEY anterior no se podrá leer). Si las credenciales
> tenían otra APP_KEY, el fichero anterior se guarda como
> `tpv-credenciales.txt.anterior-<fecha>`. Para empezar de cero de verdad:
> `docker compose -f /opt/tpv/compose.yaml down -v` antes de borrar la carpeta.

> **Demo → cliente real en el mismo equipo:** `sudo bash install.sh` (sin
> `--demo`) pide escribir **BORRAR**: se borran los datos de demo y la numeración
> empieza de cero. Un cliente real no se convierte en demo.

> **Puerto 80 ocupado** («failed to bind host port 0.0.0.0:80 … address already
> in use»): el TPV necesita el 80. El instalador lo comprueba al empezar y dice
> qué lo ocupa. Un servidor web (Apache, Nginx, Lighttpd, Caddy): desde una
> terminal pregunta si lo para y desactiva (o `sudo systemctl disable --now
> apache2`). Otro contenedor de Docker: `sudo docker update --restart=no NOMBRE
> && sudo docker stop NOMBRE`. Para verlo a mano: `sudo ss -ltnp 'sport = :80'` y
> `sudo docker ps --filter publish=80`.

## 5. Primer acceso y Puesta en marcha (/admin)

1. Abre `http://<IP>/admin` desde la caja, la red local o Tailscale: sale
   **Crear administrador**: tu email y contraseña, y el **encargado** con su
   email y PIN (autoriza en la caja). Hazlo nada más instalar: mientras no hay
   ningún usuario, cualquiera de la red local o de Tailscale podría crearlo.
   Después la pantalla desaparece.
2. Se abre **Puesta en marcha** (7 pasos; cada uno se guarda al pulsar
   «Siguiente» y se puede dejar a medias; el panel muestra «X de 7 pasos»):
   1. **Datos de la empresa**: nombre comercial, razón social, NIF, dirección, logo y pie de ticket.
   2. **Fiscal**: régimen de IVA (**confírmalo con el cliente o su gestor**).
   3. **Tipos de pedido** activos.
   4. **Impresoras**: las USB conectadas aparecen solas; da de alta al menos la de
      tickets y pulsa «Imprimir prueba».
   5. **Copias de seguridad**: clave pública age y destino (S3 compatible o SFTP;
      en SFTP, «Generar clave SSH», «Obtener huella del servidor») y «Probar copia».
   6. **Acceso remoto** (opcional): clave de Tailscale o «Omitir».
   7. **Certificado y VERI\*FACTU**: el `.p12`/`.pfx` se puede subir ya o más adelante en
      /admin → VERI\*FACTU. **No se activa hasta que tú pones la fecha** (ver abajo).
3. **En «cliente», sin los pasos 1 y 2 no se emiten tickets ni facturas** (la caja
   lo avisa). **VERI\*FACTU nunca impide vender**: sin certificado, sin conexión o con
   errores, los registros se guardan en cola y se avisa. En demo se vende con los datos de
   ejemplo.

   **Fecha de activación de VERI\*FACTU** (solo desde la línea de órdenes del equipo; por
   defecto, ninguna):
   `cd /opt/tpv && sudo docker compose exec app php artisan tpv:verifactu:fecha 2028-05-02`
   (`ninguna` la quita; sin nada, la enseña). Se puede cambiar hasta que llega; **una vez
   activo no se puede desactivar**. El entorno de la AEAT depende del tipo de instalación: un
   equipo de cliente solo envía a producción.
4. **Usuarios** (camareros con PIN), **carta** y **sala** en /admin como siempre.
5. **Guarda en el gestor de contraseñas**, por cliente: la APP_KEY (con ella se
   descifran en las copias el certificado, la contraseña SMTP y las claves de las
   copias), la clave privada age y el certificado con su contraseña. Después:
   `sudo shred -u /root/tpv-credenciales.txt`.
6. **VERI\*FACTU activo**: venta de prueba (un café): el ticket sale con el QR y en
   la tabla de registros pasa a «Correcto» en un minuto; escanea el QR con el móvil.

TPV ↔ /admin: en la caja, **⚙ → Administración** lleva al login de /admin; en
/admin, **Ir a la TPV** (cabecera) vuelve a la caja. Cada uno tiene su sesión:
salir de uno no cierra el otro.

## 6. Impresoras

- **De red**: IP fija, puerto 9100. Prueba desde el mini PC:
  `printf 'Prueba\n\n\n\x1dV\x00' | nc -w 3 192.168.1.203 9100`.
- **USB**: enchúfala y enciéndela → /admin → Impresoras → Nueva → Conexión USB →
  elígela en «Impresoras USB conectadas». El enlace no cambia aunque reinicies o la
  cambies de puerto. Problemas típicos en [impresoras-usb.md](impresoras-usb.md).

## 7. Móviles de los camareros

Misma wifi que el mini PC → `http://192.168.1.10` (la dirección aparece abajo
a la derecha en la caja). En Android/iOS: *Añadir a pantalla de inicio*.

## 8. Soporte remoto (Tailscale)

Sin abrir puertos en el router del cliente.

- **Unir el equipo**: /admin → Puesta en marcha → Acceso remoto → pega una clave
  de un solo uso. La app la deja en `/opt/tpv/host/tailscale` (700, solo el
  usuario de la app y root); un servicio de root la recoge, **la borra** (también
  si falla), ejecuta `tailscale up --ssh=true` y /admin muestra «Conectado como …».
  Root solo ejecuta `tailscale`; lo que toca la carpeta compartida lo hace como el
  usuario de la app, y la clave nunca va en la línea de órdenes.
- **SSH de Tailscale siempre activado** (acceso remoto de soporte y actualizaciones desde
  el taller; va en las condiciones de soporte del contrato). Quién entra lo limita la
  **ACL** de tu red Tailscale: tus dispositivos (con `check`) y el taller (`tag:taller`);
  los TPV (`tag:tpv`), a nada. ACL completa en
  [actualizar-a-mano.md](actualizar-a-mano.md#8-tailscale-etiquetas-y-acl). /admin enseña
  «Acceso remoto de soporte: activo». El SSH normal del equipo (`ssh soporte@tpv-<local>`)
  sigue igual.
- **/admin con HTTPS** (solo por Tailscale; en la red local es HTTP):
  `sudo tailscale serve --bg http://localhost:80` → `https://tpv-<local>.<tu-tailnet>.ts.net/admin`.
- En la consola de Tailscale, desactiva la caducidad de la clave del equipo
  (*Disable key expiry*) para que no se desconecte a los 180 días.

## 9. Copias de seguridad

**Qué se copia:** cada copia son **tres ficheros cifrados con age** con la misma
fecha, hora y motivo, y se conservan o se borran juntos:

| Fichero | Qué es |
|---|---|
| `tpv-20261202-163601-cierre_z.dump.age` | La base de datos completa, con `pg_dump` (detalle abajo) |
| `tpv-20261202-163601-cierre_z.claves.env.age` | La APP_KEY y demás claves de **ese momento**: sin ellas no se leen los datos cifrados |
| `tpv-20261202-163601-cierre_z.archivos.tar.age` | El logo, los fondos de las salas y demás archivos de **ese momento** |

**Qué lleva exactamente cada uno:**

- **Base de datos (`.dump`):**
  - carta, salas y mesas, clientes y zonas, usuarios con sus PIN y contraseñas;
  - pedidos, tickets, facturas, rectificativos, cierres Z, auditoría y registros de VERI\*FACTU con su estado en la AEAT;
  - los **ajustes de /admin**: datos fiscales, régimen de IVA, impresoras (IP o enlace USB), destino de las copias y
    disco aparte, retención, fecha de VERI\*FACTU;
  - el certificado electrónico y los secretos de las copias (S3, clave SSH del SFTP), **cifrados con la APP_KEY**.
- **Claves (`.claves.env`):** `APP_KEY`, `DB_PASSWORD`, `REVERB_APP_ID`, `REVERB_APP_KEY`,
  `REVERB_APP_SECRET` y `TPV_INSTALL_MODE`, más el número de instalación de VERI\*FACTU de aquel equipo
  (solo informativo: **no se copia nunca a otro**).
- **Archivos (`.archivos.tar`):** `storage/app` (logo, fondos de las salas, el **ID del equipo** `equipo.id`…),
  sin las impresiones simuladas, las exportaciones ni los temporales.

**Lo que no va en ninguna copia** (es del equipo, no de los datos): el `/opt/tpv/.env` (salvo esas
claves), Debian y sus contraseñas, Tailscale, el kiosko, el SAI (NUT), la clave privada age (nunca está
en el equipo) y la huella SSH que guarda el taller.

**Cuántas se guardan** (/admin → Copias de seguridad → «Cuántas copias se guardan»):
- **todas** las de las últimas **48 h**;
- la última de cada uno de los últimos **7 días**, **4 semanas** y **12 meses**
  (configurable);
- la **previa a cada actualización**, hasta la siguiente actualización correcta, aunque
  haya cierres Z entremedio.

Se aplica igual **en el equipo, en el disco aparte y en el destino remoto**, pero cada uno
sobre lo que **tiene**: no son espejos. Un equipo reinstalado, o con `/backups` vacío, no
borra el historial del disco ni del remoto. En el remoto se sube con `rclone copy` (nunca
`sync`) y la limpieza borra uno a uno solo ficheros `tpv-*.age` de su carpeta.

**Una carpeta por equipo:** el disco y el remoto llevan un `equipo.json` con el ID del
equipo (el de `storage/app/private/equipo.id`, que viaja en los archivos de la copia). Si
la carpeta tiene el de **otro** equipo, no se sube ni se borra nada y lo avisan /admin y
`tpv-estado`. Revisa entonces la carpeta del destino (/admin) o el disco elegido.

**Ver las copias:** /admin → Copias de seguridad → **Copias disponibles** (equipo, disco y
remoto con «Ver copias del destino remoto»): fecha, motivo, tamaño, si está completa y si se
conserva por ser la previa a una actualización. /admin y `tpv-estado` avisan también si el
disco del equipo baja del **15 % libre**.

**Cuándo:** justo después de **cada cierre Z**, **al arrancar** el equipo si la
última copia correcta tiene más de 24 h (para los locales que lo apagan por la
noche) y a las **05:00** (para los que no lo apagan). Antes de cada actualización.
Sin internet, la subida se reintenta cada hora. **/admin avisa** si la última
copia falla o si la del destino remoto tiene más de 48 h.

### Copia en un disco aparte (USB)

Por si se estropea el disco del mini PC o el equipo entero: un disco USB
conectado siempre al mini PC (ext4, exFAT, NTFS o FAT32; mejor uno dedicado).

1. Conéctalo: el equipo lo monta solo (`tpv-disco`, sin ejecutar nada de él) y
   el escritorio no lo toca.
2. /admin → **Copias de seguridad** (o el paso 5 de la Puesta en marcha) →
   **Copia en un disco aparte** → elígelo («Buscar discos» si aún no sale) →
   Guardar → **Copiar ahora al disco**.
3. Desde entonces, en cada cierre Z (y en cada copia) el disco recibe las copias que le
   falten (base de datos, claves y archivos de cada una, todo cifrado) en
   `tpv-copias/<local>-<instalación>/`, con su `equipo.json` y un `LEEME.txt`, y aplica
   la misma retención a lo que tiene.

Si un día no está conectado, las copias quedan pendientes, **/admin avisa** y se
copian solas en cuanto se vuelve a conectar (cada 15 min). Basta el disco aparte
para completar el paso de copias; lo ideal es disco aparte **y** destino remoto.

**Restaurar desde el disco en un equipo nuevo:** instala el TPV, conecta el
disco y, con la clave privada age en un USB:
`age -d -i clave.txt tpv-…-cierre_z.claves.env.age` (las de la copia que vas a restaurar)
→ copia esas claves en `/opt/tpv/.env` (sustituyendo las nuevas; **el número de instalación de
VERI\*FACTU no**: el equipo nuevo conserva el suyo) y
`sudo docker compose -f /opt/tpv/compose.yaml up -d`; después
`sudo tpv-restore <copia>.dump.age --identity clave.txt`. Pregunta el último
número emitido de cada serie y **sin contestarlo la TPV no arranca**: ten a mano los últimos
tickets, facturas y cierres Z en papel. Restaura también los
**archivos de esa misma copia** (`…archivos.tar.age` al lado; o `--files ruta`). (age:
`sudo apt install age`, o en el Mac con Homebrew.)

### Generar las claves (una vez, en tu Mac)

```bash
brew install age
age-keygen -o tpv-copias-age.txt
#   Public key: age1qyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqszqgpqyqs…
```

- La línea **`Public key: age1…`** es la que va en /admin → Copias de seguridad
  (puede ser la misma para todos tus clientes, o una por cliente).
- **El fichero `tpv-copias-age.txt` es la clave PRIVADA.** No va nunca al mini
  PC. Guárdala en **dos sitios seguros distintos** fuera de él (p. ej. tu gestor
  de contraseñas como nota segura + un USB cifrado guardado en otro lugar).
  **Si se pierde, las copias son irrecuperables**: nadie, ni tú, puede
  descifrarlas.

### Destino remoto

Las copias contienen **datos personales de clientes** (nombres, teléfonos,
direcciones): el destino debe estar **en la UE** (RGPD) y con contrato de
encargado del tratamiento si es un proveedor. Se configura en **/admin → Copias
de seguridad** (o en el paso 5 de Puesta en marcha):

- **S3 compatible** (proveedor europeo o un MinIO tuyo): endpoint, región, bucket,
  access key y secret key (cifrada en la base de datos). Usa credenciales que solo
  puedan escribir en ese bucket/carpeta.
- **Servidor SFTP**: servidor, puerto y usuario. **Generar clave SSH** crea la
  clave del equipo y enseña la pública para añadirla a `~/.ssh/authorized_keys`
  del servidor. **Obtener huella del servidor** lee su clave (ssh-keyscan) y la
  enseña para compararla con la del servidor
  (`ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`): al confirmarla, rclone
  **solo** se conecta a ese servidor.

**Probar copia** hace una copia real y la sube; el resultado aparece en la misma
pantalla. (Las instalaciones antiguas con `BACKUP_AGE_RECIPIENT`, `BACKUP_REMOTE`
y `RCLONE_CONFIG_*` en el `.env` siguen funcionando mientras /admin esté vacío.)

> **Qué hay que guardar fuera del mini PC, por cliente** (gestor de contraseñas):
> la clave privada age (dos sitios), la **APP_KEY** (`/opt/tpv/.env`) y, con
> VERI\*FACTU, el certificado digital. Sin la clave age no se descifran las
> copias; sin la APP_KEY, los datos cifrados que llevan dentro.

### Restaurar en el mini PC

Trae la clave privada en un USB y bórrala después:

```bash
docker compose -f /opt/tpv/compose.yaml cp scheduler:/backups/tpv-20261104-230000-cierre_z.dump.age /root/
tpv-restore /root/tpv-20261104-230000-cierre_z.dump.age --identity /media/usb/tpv-copias-age.txt
```

Para la app, vacía la base de datos, la restaura, la pone al día si la copia es de una versión
anterior, comprueba la numeración y vuelve a arrancar.

**La numeración no se repite.** Lo emitido después de la copia ya no está en la TPV, pero sí en
manos de los clientes:

- **En el mismo equipo** es automático: los últimos números de cada serie y del cierre Z se guardan
  fuera de la base de datos y la numeración sigue detrás del último emitido.
- **En otro equipo** (o si se ha perdido el disco, o la copia es anterior a la 1.1.5) `tpv-restore`
  pregunta el último número de cada serie: míralo en los últimos tickets, facturas y cierres Z en
  papel (0 si este año no hay ninguno). **Es obligatorio:** sin un número válido para cada serie, igual
  o mayor que el de la copia, la restauración no termina y la TPV **sigue parada**, también si se
  apaga y se enciende. Los datos ya están restaurados; cuando los tengas: `sudo tpv-restore --continuar`.
- Sin nadie delante (o con `--yes` desde un script), los números van en la orden, todos:
  `--ultimo T=154 --ultimo F=12 --ultimo FR=0 --ultimo R=3 --ultimo Z=40`.
- El salto queda en la auditoría, y los números que faltan, en el LEEME.txt de la exportación
  fiscal. Guarda el papel de esos tickets: es lo único que queda de ellos.
- Para ver por dónde va cada serie: `docker compose exec app php artisan tpv:numeracion`.

**VERI\*FACTU al restaurar.** La copia lleva los registros de facturación
encadenados, su estado en la AEAT y el certificado (cifrado con la APP_KEY).
Restaurando **en el mismo equipo** se conserva su número de instalación (está
en `/opt/tpv/.env`, que no se toca). En un **equipo nuevo** es una
reinstalación: `install.sh` le da un número de instalación nuevo y, al
restaurar, la cadena sigue desde el último registro de la copia (pendiente de
confirmar con el asesor: duda Q6 de `docs/verifactu/dudas-asesor.md`). Pon la
misma `APP_KEY` antes de restaurar o vuelve a subir el certificado en /admin →
VERI\*FACTU. Después: `docker compose exec app php artisan tpv:verifactu:verify`
(debe decir «Cadena correcta»). Con VERI\*FACTU activo, si la copia no es la última,
**avisa al soporte**: los números no se repiten, pero los registros posteriores a la copia
ya están en la AEAT y la cadena local queda por detrás (pendiente: F3 de
`docs/verifactu-cumplimiento.md`).

### Prueba de restauración (cada 3 meses)

Una copia que nunca se ha restaurado no está probada. **Cada 3 meses**, y siempre que
cambies algo de las copias, restaura una copia real en el **taller** (o en un PC de
pruebas), **nunca en el equipo del cliente**. Anótalo en la ficha del cliente.

1. En el taller, haz antes una copia del propio taller (/admin → Copias de seguridad →
   «Probar copia») para volver a dejarlo como estaba.
2. Trae una copia del cliente del **destino remoto** o del **disco**: los tres ficheros
   de una copia (`…dump.age`, `…claves.env.age`, `…archivos.tar.age`). Por ejemplo, con
   rclone:
   ```bash
   rclone copy copias:tpv-copias/bella-napoli/ ./prueba/ --include 'tpv-20261202-163601-cierre_z.*'
   ```
3. Trae la **clave privada age** en un USB (no la copies al disco del taller).
4. Las claves de esa copia en el `.env` del taller (APP_KEY, para leer el certificado y los
   datos cifrados):
   ```bash
   age -d -i /media/usb/tpv-copias-age.txt prueba/tpv-…-cierre_z.claves.env.age
   ```
   Sustituye esas líneas en `/opt/tpv/.env` (guarda antes las del taller).
5. Restaura (base de datos y archivos de esa copia):
   ```bash
   sudo tpv-restore prueba/tpv-…-cierre_z.dump.age --identity /media/usb/tpv-copias-age.txt
   ```
   Si dice «No encuentro el archivo de clave …», revisa la ruta del USB. Cuando pregunte los
   últimos números emitidos, repite los de la copia (los enseña; 0 donde diga «ninguno»): aquí no
   se va a vender.
6. Comprueba:
   - en /admin, los últimos tickets y el cierre Z de esa fecha;
   - los datos del local, el logo y los fondos de las salas;
   - `docker compose exec app php artisan tpv:verifactu:verify` (debe decir «Cadena
     correcta»).
7. **No emitas nada con esos datos:** el taller está haciendo de ese cliente.
8. Devuelve el taller a lo suyo: sus claves en `/opt/tpv/.env` y `tpv-restore` de la copia
   del paso 1. Quita el USB con la clave privada.

### Riesgo pendiente: un equipo comprometido puede borrar su historial remoto

Hoy cada equipo tiene permiso para **escribir y borrar** en su carpeta remota (la retención
la hace él). Si alguien toma el control de un equipo, podría borrar sus copias remotas: las
del disco aparte, si no está conectado, y las de otros equipos (otras carpetas) no se ven
afectadas, pero el historial remoto de ese equipo sí. **No está resuelto todavía**; opciones
para más adelante:

- **SFTP con un usuario sin permiso de borrado** (solo puede subir ficheros nuevos; por
  ejemplo, con `internal-sftp` y una ACL o un `chattr +a`), y la **limpieza del lado del
  servidor** con un script propio que aplique la misma retención. El equipo dejaría de
  borrar nada en el remoto.
- **S3 con Object Lock** (modo *compliance* o *governance*) y una retención mínima (por
  ejemplo, 30 días): durante ese tiempo nadie, ni el propio equipo, puede borrar ni
  sobrescribir una copia. La limpieza de lo más antiguo la hace el ciclo de vida del bucket.
  Hay que elegir un proveedor europeo que lo soporte.

En los dos casos, el equipo usaría `rclone copy` y dejaría de hacer el borrado remoto (la
retención local y la del disco seguirían igual).

### Sustituir un equipo: qué reconfigurar tras restaurar en uno nuevo

La lista para marcar está en [checklist-instalacion.md](checklist-instalacion.md#sustituir-un-equipo-restaurar-en-uno-nuevo).
Lo que hay que saber:

1. **El equipo viejo se retira**, no se deja funcionando: la copia lleva su ID (`equipo.id`) y los dos
   harían copias en la misma carpeta. Quítalo también de Tailscale (*Machines* → *Remove*) antes de dar de
   alta el nuevo, para que el nuevo pueda llevar el mismo nombre (`tpv-<local>`) y no `tpv-<local>-1`.
2. **Instala el nuevo con `install.sh`**, en el mismo modo (`cliente`, `pruebas` o `demo`, el
   `TPV_INSTALL_MODE` de las claves) y con la versión de la copia o una posterior. Le da un **número de
   instalación de VERI\*FACTU nuevo**; es lo correcto (no se repite nunca).
3. **Claves:** de la `.claves.env` de esa copia, copia al `/opt/tpv/.env` del nuevo **solo** `APP_KEY` y los
   tres `REVERB_*`, y aplícalas con `docker compose -f /opt/tpv/compose.yaml up -d`.
   - **No copies `DB_PASSWORD`:** la base de datos del equipo nuevo ya se creó con la suya y la TPV no
     arrancaría.
   - Sin la `APP_KEY` de la copia se restaura igual, pero el certificado y los secretos de las copias no se
     pueden leer: hay que volver a subir el certificado y a configurar el destino en /admin.
4. **Restaura** con `tpv-restore` (abajo). En otro equipo pregunta el **último número de cada serie**: ten a
   mano los últimos tickets, facturas y cierres Z en papel.
5. **Vuelve con la copia, sin tocar nada:** carta, salas, usuarios y PIN, datos fiscales, ajustes, impresoras
   de red, destino remoto y retención, logo y fondos.
6. **Hay que revisar o volver a hacer:**
   - **IP fija:** la reserva del router va por la MAC, que es otra. Reserva la misma IP para el equipo
     nuevo y quita la vieja; así los móviles siguen entrando por la misma dirección.
   - **Impresoras USB:** el enlace lleva fabricante, modelo y número de serie; con las mismas impresoras
     no cambia. Si es otra impresora, elígela otra vez en /admin. **Imprimir prueba** en todas.
   - **Disco aparte de las copias:** se reconoce por su UUID; con el mismo disco, basta enchufarlo.
   - **Destino SFTP:** su clave SSH viaja en la copia (con la APP_KEY de la copia sigue valiendo). **Probar copia**.
   - **Tailscale:** el alta es nueva (paso 6 de la Puesta en marcha) y *key expiry* desactivado. En el
     taller: `tpv-equipo-alta "<nombre>" <host>`, porque la huella SSH es otra.
   - **Declaración responsable:** `tpv-desplegar "<nombre>" <versión>` desde el taller (no reinstala nada).
   - **VERI\*FACTU:** `docker compose exec app php artisan tpv:verifactu:verify` → «Cadena correcta». Si el
     certificado no se lee, súbelo otra vez. Si estaba activo y la copia no es la última, **avisa al soporte**.
   - **SAI:** NUT se configura otra vez ([sai-nut.md](sai-nut.md)).
   - **Lo que estuviera cambiado a mano en el `.env` viejo** (por ejemplo `TPV_SUPPORT_PHONE`): otra vez.
7. **Comprueba** como en una instalación: pedido de prueba, comanda, cobro, ticket con QR (si
   VERI\*FACTU está activo), un móvil en la wifi y **Probar copia** en /admin.

### Descifrar y restaurar en otro equipo (equipo nuevo, comprobación, inspección)

```bash
rclone copy copias:tpv-copias/bella-napoli/ . --include 'tpv-20261104-230000-cierre_z.*'   # o del USB
age -d -i tpv-copias-age.txt -o copia.dump tpv-20261104-230000-cierre_z.dump.age
# a) en un mini PC nuevo, después de install.sh:
tpv-restore copia.dump
# b) en cualquier PostgreSQL 18 para mirar los datos:
createdb tpv_copia && pg_restore --no-owner --no-acl -d tpv_copia copia.dump
```

## 10. Actualizar

Desde el **taller**, nunca con `install.sh`: `tpv-publicar` y `tpv-desplegar` (por
defecto, la versión queda pendiente y se instala tras el cierre Z, con aviso en la caja).
Todo en **[actualizar-a-mano.md](actualizar-a-mano.md)**: publicar, probar en el taller,
desplegar, volver atrás, equipo apagado y corte de luz.

En el propio equipo, solo para soporte:

```bash
sudo tpv-update --release /opt/tpv/releases/1.3.0   # la release que dejó tpv-desplegar
sudo tpv-update --local 1.2.0                        # volver a la anterior (sin enviar nada)
sudo tpv-update --estado                             # resultado de la última
```

### Apagar o reiniciar desde la caja

En la caja del propio equipo, **⚙ Ajustes → Apagar TPV** (o **Reiniciar TPV**), al final.
Encargado o admin (un camarero, con el PIN del encargado). Si hay caja o pedidos abiertos lo
avisa, pero deja hacerlo: no se pierde nada. Con una actualización o una restauración en marcha,
no deja. Los dos esperan antes a que terminen la cola y la impresión (como mucho 60 s), y queda
en la auditoría quién lo hizo.
- **Reiniciar TPV** reinicia solo la aplicación, no el equipo (menos de un minuto). La caja y los
  móviles ven «Reiniciando la TPV…» y vuelven solos a la pantalla de PIN.
- **Apagar TPV** apaga el equipo. Docker para los contenedores al apagarse y los arranca al
  encender. Los móviles ven «La TPV se está apagando».
- **Siempre se vuelve a entrar con PIN**: al arrancar la aplicación (encendido, reinicio,
  actualización) y al pulsar cualquiera de los dos, el servidor cierra todas las sesiones de la
  TPV, también las de los móviles. Las de /admin no.
- Solo sale y solo funciona en el propio equipo (entrando por `http://localhost`); desde un
  móvil o por la red, no. Si en un equipo concreto dijera «Solo se puede apagar… desde la caja
  del propio equipo» estando en la caja, abre `http://localhost/api/equipo/energia` (con la
  sesión de la caja): `diagnostico` enseña la IP vista y la puerta de enlace; pon esa IP en
  `TPV_HOST_GATEWAY` en `/opt/tpv/.env` y reinicia la app.

### Si al encender la TPV no arranca

- `tpv-salud` (servicio del equipo, fuera de Docker) comprueba al encender y cada 2 minutos que
  todos los servicios están en marcha y la app responde. Si no, `docker compose up -d`; al tercer
  intento, si la app está en marcha pero colgada, la reinicia. Si tras 3 intentos sigue igual, lo
  registra y espera 30 minutos. No toca nada con una actualización, un apagado o una restauración
  en curso.
- Se ve en `tpv-estado` (columna «Salud») y en `/opt/tpv/estado/actualizaciones.log` («Salud: …»).
- Para tener la TPV parada a mano: `sudo systemctl stop tpv-salud.timer`, y `start` al acabar. Si
  no, la vuelve a levantar en 2 minutos.
- Mientras, la caja enseña «El TPV está arrancando». A los 5 minutos dice que se reinicie el
  equipo y el teléfono de soporte (`TPV_SUPPORT_PHONE` en `/opt/tpv/.env`); sigue comprobando
  y, si arranca, entra sola.
- A mano: `cd /opt/tpv && sudo docker compose up -d`.

## 11. Comandos útiles

```bash
cd /opt/tpv
docker compose ps                       # estado (todos "healthy")
docker compose logs -f app printing     # logs
docker compose restart printing         # tras cambiar una impresora USB
cat /opt/tpv/.env | grep TPV_VERSION    # versión instalada (también al pie de /admin)
sudo tpv-mantenimiento                  # estado del kiosko
```

### Salir del kiosko para mantenimiento

El kiosko no tiene barras ni menús y se vuelve a abrir solo. Para entrar con tu
usuario (p. ej. `alex`):

1. En la caja: **Ctrl+Alt+F3** → consola de texto → entra con tu usuario (o
   conéctate por SSH / Tailscale).
2. `sudo tpv-mantenimiento on`: el kiosko deja de arrancar, se quita el inicio
   automático y se cierra su sesión; aparece la pantalla de inicio de sesión (con
   escritorio) o la consola (sin escritorio) para entrar con tu usuario.
3. Al terminar: `sudo tpv-mantenimiento off` y cierra tu sesión (o reinicia): el
   kiosko vuelve solo.

Un camarero no puede hacerlo por accidente: hace falta tu contraseña (y el
usuario `kiosk` no tiene sudo).

## 12. SAI

Ver [sai-nut.md](sai-nut.md): NUT apaga el equipo limpiamente con la batería
baja, y la BIOS lo vuelve a encender al volver la corriente.
