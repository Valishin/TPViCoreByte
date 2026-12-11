# Actualizar los TPV a mano, equipo por equipo

Pocos clientes: se publica en el **PC del taller** y se lleva a cada equipo por **Tailscale
SSH**, sin GitHub Actions ni registro de imágenes. Lo automático (CI, agente, panel) está
aplazado: [actualizaciones-remotas.md](actualizaciones-remotas.md).

| Pieza | Dónde | Qué hace |
|---|---|---|
| `tpv-publicar vX.Y.Z` | taller | Construye la etiqueta tras pasar **todas** las pruebas; deja la release y actualiza el taller |
| `tpv-desplegar <equipo> X.Y.Z` (o `--todos`, `--grupo beta`) | taller (o `scripts/taller/tpv` desde el Mac) | Exige la declaración responsable firmada (a clientes), envía la release, comprueba la suma y la deja **pendiente** (o `--ahora`) |
| `tpv-estado` | taller | Salud (si responde), versión, caja, pedidos, copia, VERI\*FACTU (activo, programado, fecha y Sociedades), pendiente y última actualización de cada equipo |
| `tpv-update` | cada equipo | La actualización en sí: comprobaciones, copia, migraciones, health check, vuelta atrás |
| `tpv-vigilante` (timer) | cada equipo | Instala la pendiente tras el cierre Z |
| `puerta` | cada equipo | Pantalla «Actualizando» mientras la app está parada |

**Reglas:**
- **Para actualizar, nunca se usa `install.sh`;** solo `tpv-update`, y si se lanza, se niega.
- La actualización **no toca** el `.env` (salvo `TPV_IMAGE`/`TPV_VERSION`), el certificado,
  los ajustes ni los archivos del cliente.
- Cada equipo **guarda la imagen actual y la anterior**, para volver atrás sin enviar nada.
- Las migraciones, **compatibles hacia atrás**
  ([reglas](actualizaciones-remotas.md#4-reglas-para-escribir-migraciones-compatibles-hacia-atrás)).

## 1. Publicar una versión

En el Mac, con todo en `main` y **las novedades de la versión escritas** para el cliente
(`php artisan tpv:changelog:new 1.3.0`, rellenarla y `tpv:changelog:check 1.3.0`; ver
[CONTRIBUTING.md](../CONTRIBUTING.md)):

```bash
git tag v1.3.0 && git push origin main --tags
scripts/taller/tpv publicar v1.3.0          # o, en el taller: sudo tpv-publicar v1.3.0
```

`tpv-publicar`:
1. Descarga la etiqueta con la deploy key de solo lectura. **Si no existe, para.** Construye
   exactamente ese commit en una copia limpia; no crea commits ni etiquetas. **Si la versión no
   tiene sus novedades** en `resources/changelog/changelog.json`, también para.
2. Pasa **todas** las pruebas en contenedores, sin opción de saltarlas: PHP con
   PostgreSQL, SPA, formato, instalador y actualizador. Tarda unos minutos. Si alguna
   falla, para.
3. Construye `tpv-hosteleria:1.3.0` con la versión y el commit dentro (los que ve
   VERI\*FACTU, nunca `dev`). Lo comprueba antes de seguir.
4. Deja la release en `/srv/tpv/releases/1.3.0/`:
   - `tpv-hosteleria-1.3.0.tar.zst` (la imagen);
   - `tpv-update` (el de **esta** versión, que es el que la instala en cada equipo);
   - `tpv-instalador-1.3.0.tar.gz` (para equipos nuevos);
   - `SHA256SUMS`.

   Conserva las 5 últimas. Una versión publicada no se rehace: si hay que corregir algo, se
   sube otra etiqueta.
5. **Actualiza el propio taller** con las mismas comprobaciones (caja cerrada, sin pedidos).

## 2. Probar en el taller

Antes de llevarla a ningún cliente, en el taller (`tpv-estado` lo muestra en `1.3.0`):
- Comanda a **cocina** (impresora de red) y ticket por la **USB** de caja.
- Cobro, y el flujo que haya cambiado en esa versión.
- Cierre Z.
- /admin.

## 3. Firmar la declaración responsable

Cada versión lleva la suya (RD 1007/2023, art. 13; Orden HAC/1177/2024, art. 15). **Publicar y probar en
el taller no la necesita; llevarla a un cliente, sí:** sin ella `tpv-desplegar` no envía nada.
Solo se libran el propio taller y los equipos con `TPV_INSTALL_MODE=pruebas`.

1. En el Mac, con la versión ya probada:
   ```bash
   ./vendor/bin/sail artisan tpv:declaracion 1.3.0
   ```
   Deja `1.3.0.md` y `1.3.0-sin-firmar.pdf` en `docs/verifactu/declaraciones/`, con la fecha de hoy
   (u otra con `--fecha=AAAA-MM-DD`).
2. Firma el PDF con **AutoFirma** y tu certificado, y guárdalo al lado como `1.3.0.pdf`. Se comprueba
   que lleva firma electrónica; una firma a mano escaneada no vale.
3. Súbelos a `main` (no hace falta otra etiqueta):
   ```bash
   git add docs/verifactu/declaraciones && git commit -m "Declaración responsable de la 1.3.0" && git push origin main
   ```
4. Actualiza la página de icorebyte.com: [verifactu/web-icorebyte.md](verifactu/web-icorebyte.md).

`tpv-desplegar` la lee de `main`, la deja en el equipo y la TPV la enseña en «Acerca de» (en /admin se
descarga el PDF firmado). En un **equipo nuevo**, tras `install.sh`, lanza también `tpv-desplegar` con esa
misma versión: no reinstala nada y deja la declaración. Una firmada no se cambia ni se borra:
`docs/verifactu/declaraciones/` es el archivo de todas.

### Excepción: un parche urgente sin la declaración firmada (plan B)

Solo si un cliente no puede esperar a que esté firmada, y **con el visto bueno del asesor**:

```bash
scripts/taller/tpv desplegar "Bar X" 1.3.1 --excepcion-sin-declaracion "Arregla el cobro con tarjeta, que no funciona"
```

- **Motivo obligatorio**, de al menos 15 caracteres: qué arregla y por qué no puede esperar.
- Enseña la versión, el motivo y los equipos, y no sigue sin escribir **`SIN DECLARACION`** (con `--todos`
  o `--grupo` sustituye al `SI`). Sin nadie delante, no se hace.
- **Queda registrada:**
  - en el equipo, `/opt/tpv/estado/declaraciones/1.3.1.excepcion.json` (versión, fecha, motivo,
    quién y qué faltaba) y una línea en `actualizaciones.log`;
  - en el taller, `/srv/tpv/excepciones-declaracion.log`, una línea por equipo.
- `tpv-estado` la enseña **en rojo** en ese equipo, con el motivo, hasta que se lleve la firmada.
- Si la versión ya tiene su declaración firmada, la opción no se usa.
- **Para cerrarla:** en cuanto la declaración esté firmada y en `main`, el mismo `tpv-desplegar` sin la
  opción. Lleva la declaración, quita la marca del equipo y lo apunta en el registro del taller.

**El texto** está en [verifactu/declaracion-responsable.md](verifactu/declaracion-responsable.md). Mientras
empiece por el aviso «Borrador…» no se puede firmar: bórralo cuando el asesor lo apruebe. PDF para
enviárselo: `./vendor/bin/sail artisan tpv:declaracion 1.3.0 --borrador` (queda en `dist/`).

## 4. Desplegar

```bash
scripts/taller/tpv desplegar "Bar X" 1.3.0                 # PENDIENTE: tras el próximo cierre Z
scripts/taller/tpv desplegar "Bar X" "Bar Y" 1.3.0         # varios, uno detrás de otro
scripts/taller/tpv desplegar --todos 1.3.0                 # todos los clientes
scripts/taller/tpv desplegar --todos --excepto "Bar Pepe" 1.3.0
scripts/taller/tpv desplegar --grupo beta 1.3.0            # los de un grupo
scripts/taller/tpv desplegar "Bar X" 1.3.0 --ahora         # ya (con la caja cerrada y sin pedidos)
scripts/taller/tpv desplegar --cancelar "Bar X"            # quitar la pendiente
scripts/taller/tpv estado                                  # o: estado --grupo beta
```

Los equipos salen de `/srv/tpv/equipos.txt`: una línea por equipo, con el nombre (puede
llevar espacios) y el host de Tailscale al final. **Se dan de alta con
`tpv-equipo-alta`** (ver abajo), que además guarda su huella SSH. Sin huella,
`tpv-desplegar` y `tpv-estado` dicen «Equipo sin dar de alta: usa tpv-equipo-alta» y no se
conectan. El propio taller no necesita huella: lo que haya que hacer en él se hace en local,
sin ssh.

### Todos los clientes o un grupo

- **`--todos`**: todos los de `equipos.txt` menos el taller y las instalaciones de pruebas. Estas se
  reconocen por `TPV_INSTALL_MODE=pruebas` en el equipo o por el grupo `[pruebas]` en la lista.
- **`--grupo beta`**: exactamente los que llevan ese grupo. Se puede repetir (`--grupo beta --grupo costa`).
- **`--excepto "Bar Pepe"`**: deja uno fuera, con `--todos` o `--grupo`. Para varios, se repite.
- También valen con `--ahora` y con `--cancelar` (`--cancelar --todos` retira una versión que aún no se
  ha instalado).

Los grupos se escriben a mano en `/srv/tpv/equipos.txt`, al final de la línea y entre corchetes:

```
Bar X          tpv-bar-x
Bar Y          tpv-bar-y       [beta]
Bar Pepe       tpv-bar-pepe    [beta, costa]
Banco          tpv-banco       [pruebas]
```

Antes de empezar enseña la lista de equipos y los que quedan fuera, y pide escribir `SI`. Un grupo o un
nombre que no existe (también en `--excepto`) para antes de tocar nada.

**Si algo va mal en un equipo** (también al escribir varios nombres):
- Apagado, sin dar de alta o que no responde: se salta.
- Falla algo solo suyo (caja abierta con `--ahora`, envío dañado…): se apunta y se sigue.
- Con `--ahora`, la versión **no se ha podido instalar**: se para ahí, porque podría fallar en todos.

Al final, el resumen: pendientes, actualizados, fallidos con su motivo, sin contactar y sin intentar. Para
los que no se han podido contactar da la orden ya escrita. Usa esa y no repitas `--todos`: volvería a
dejar pendiente la versión en los equipos donde ya hubiera fallado.

**Costumbre recomendada:** primero `--grupo beta`; unos días después, si `tpv-estado --grupo beta` sale bien,
`--todos`.

### Dar de alta un equipo

```bash
sudo tpv-equipo-alta "Bar X" tpv-bar-x          # o desde el Mac: scripts/taller/tpv alta "Bar X" tpv-bar-x
```

1. Comprueba que el equipo está en línea en Tailscale.
2. Lee su huella SSH (ED25519) y la compara con la que anuncia Tailscale para ese equipo.
   Si no coinciden, no lo da de alta.
3. Te la enseña: compárala, si quieres, en el propio equipo con
   `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` (o
   `/var/lib/tailscale/ssh/ssh_host_ed25519_key.pub`), y escribe `SI`.
4. La guarda en `/srv/tpv/known_hosts` y añade la línea a `equipos.txt`.
5. Comprueba la conexión (`ssh` como root por la red de Tailscale, sin contraseña, según la
   ACL) y la versión del TPV.

Los scripts del taller usan `ssh` normal con **solo** esas huellas (comprobación
estricta), no `tailscale ssh`. Si un equipo se reinstala y cambia de huella, vuelve a
darlo de alta.

En cada equipo, `tpv-desplegar`:
- envía la release solo si no la tiene ya, y comprueba la suma allí. Si no coincide, no
  deja nada.
- **Por defecto** escribe `/opt/tpv/estado/pendiente.json` y termina enseguida.
- Con `--ahora`, ejecuta allí el `tpv-update` de esa versión y enseña el resultado. Si la
  caja está abierta o hay pedidos, no toca nada y dice por qué.

### Qué pasa con una pendiente (al cerrar caja)

1. **Solo el cierre Z** la dispara, y solo uno hecho **después** de dejarla: si la dejas por
   la mañana con la caja cerrada, espera al cierre de esa noche.
2. Tras el Z, la caja enseña: «Hay una actualización (versión X.Y.Z). Se instalará en
   60 s; tarda unos minutos. No apagues el equipo», con:
   - **Instalar ahora**;
   - **Posponer hasta el próximo cierre**: encargado o admin; un camarero necesita su PIN;
   - si hay pedidos **sin productos**, **Cancelar pedidos vacíos y actualizar**. Quedan
     registrados en la auditoría.

   Las demás pantallas (otras cajas, móviles) ven una franja con la cuenta atrás.
3. El **vigilante** del equipo (systemd, cada minuto, fuera de la app) la instala a los 60 s
   si la caja sigue cerrada y no hay pedidos abiertos ni domicilios sin liquidar.
4. Si hay pedidos **con productos**, **nunca** se cancelan: se pospone al próximo cierre y
   `tpv-estado` lo enseña («pospuesta: hay 1 pedido abierto… (Mesa 4 · 23,50 €)»).

**La primera vez** en un equipo con una versión anterior a este sistema, hay que usar
`--ahora`, con la caja cerrada, porque aún no tiene el aviso del cierre Z ni el
vigilante. `tpv-desplegar` lo dice. Si ese equipo descargaba de GHCR, en esa misma
actualización pasa a imagen local y se borra tu token del equipo.

### La pantalla «Actualizando»

- **`puerta`** está siempre encendida y es la que tiene el puerto 80. Mientras la app está
  parada, sirve `/actualizando/`, la misma en la caja (Chromium en modo kiosco) y en los
  móviles.
- Enseña «Actualizando a la versión X.Y.Z — No apagues el equipo», la barra por fases
  (copia → carga de imagen → migraciones → arranque → comprobación) y el tiempo
  transcurrido.
- Al terminar, vuelve sola a la TPV. Si hubo vuelta atrás: «No se ha podido actualizar;
  sigue funcionando la versión anterior».
- Mientras dura, el equipo **no se apaga** ni con el botón de encendido (`systemd-inhibit`).

## 5. Qué hace `tpv-update` (y la vuelta atrás)

0. **Comprobaciones:** caja cerrada, sin pedidos abiertos ni domicilios sin liquidar. Si
   no se cumplen, no toca nada.
1. **Copia:** para `queue` y `scheduler` (desde aquí no sale nada a la AEAT) y `printing`.
   Después, copia cifrada y volcado de vuelta atrás.
2. **Imagen:** comprueba la suma SHA-256, carga la imagen y su versión, y saca los scripts
   del equipo de la propia imagen (`scripts/host/equipo.lista`).
3. **Migraciones:** para la app y arranca `puerta` con la pantalla de «Actualizando».
4. **Arranque:** la app y `puerta`, con health check.
5. **Comprobación:** arranca el resto de servicios. Después instala los scripts del equipo
   de la versión nueva, conserva la imagen anterior y borra las más antiguas.

**Si algo falla desde el paso 3:**
- Vuelven la versión, el compose, los scripts y la **base de datos** de antes. Es seguro:
  la caja estaba cerrada y no había salido nada a la AEAT.
- La pendiente queda **«fallida»** con el motivo, y **no se reintenta** hasta desplegarla
  de nuevo.
- Los aplazamientos (caja abierta, pedidos, «Posponer», copia que no se pudo hacer) y los
  cortes de luz **no** cuentan como fallo: se reintenta en el siguiente cierre Z.

**Volver a la versión anterior a mano, sin enviar nada** (la imagen sigue en el equipo):

```bash
ssh root@<equipo> tpv-update --local 1.2.0         # desde el taller (o tailscale ssh desde el Mac)
```

Esto **no** restaura la base de datos (por eso las migraciones tienen que ser compatibles
hacia atrás). Una versión marcada «sin vuelta atrás de imagen» se arregla publicando otra.

**Registro en el equipo**, en `/opt/tpv/estado/`:
- `actualizaciones.log`;
- `ultima.json` (el resultado; también `sudo tpv-update --estado`);
- `pendiente.json`;
- `progreso.json`.

## 6. Equipo apagado o sin conexión

`tpv-desplegar` dice «está apagado o sin conexión» y **no envía nada**. Con varios equipos,
lo salta, sigue con los demás y lo lista al final. Repítelo cuando esté en línea: `tpv-estado` lo enseña.
Si se apaga a mitad de un envío, no queda nada a medias (se envía a una carpeta temporal y
se comprueba la suma antes de dejarla).

## 7. Corte de luz a mitad de una actualización

Al arrancar, `tpv-recuperar.service` mira `/opt/tpv/estado/en-curso.json`:
- **Antes de parar la app** (comprobaciones, copia, imagen): sigue la versión de antes y
  solo vuelven a arrancar las colas.
- **Durante las migraciones o el arranque:** vuelta atrás completa (versión, compose,
  scripts y base de datos de antes).
- **En la comprobación final** (la app nueva ya había arrancado bien): termina de arrancar.
  Si no puede, vuelve atrás.

En todos los casos lo registra y la pendiente queda para el próximo cierre Z: un corte no
cuenta como fallo.

## 8. Tailscale: etiquetas y ACL

- **Etiquetas:** cada TPV de cliente, `tag:tpv`; el PC del taller, `tag:taller`.
- **SSH de Tailscale siempre activado en los TPV.** Lo activan el instalador y la
  actualización, y el servicio del equipo lo vuelve a activar si alguien lo apaga.
- **En /admin:** Puesta en marcha → Acceso remoto enseña **«Acceso remoto de soporte:
  activo»** y no se puede quitar. Va en las condiciones de soporte del contrato.

ACL de la tailnet (consola de Tailscale → *Access controls*):

```jsonc
{
  "tagOwners": {
    "tag:tpv":    ["autogroup:admin"],
    "tag:taller": ["autogroup:admin"]
  },
  "acls": [
    // Tus dispositivos → el taller y los TPV (la web de los TPV, para ver /admin a distancia).
    { "action": "accept", "src": ["autogroup:admin"], "dst": ["tag:taller:*", "tag:tpv:*"] },
    // El taller → los TPV (solo SSH, que va por Tailscale).
    { "action": "accept", "src": ["tag:taller"], "dst": ["tag:tpv:22"] }
    // tag:tpv → nada: ninguna regla tiene a los TPV como origen.
  ],
  "ssh": [
    // Tú: con verificación en el navegador cada cierto tiempo («check»).
    { "action": "check",  "src": ["autogroup:admin"], "dst": ["tag:taller", "tag:tpv"], "users": ["root", "autogroup:nonroot"] },
    // El taller (una máquina, no puede verificar en el navegador): como root, sin «check».
    { "action": "accept", "src": ["tag:taller"], "dst": ["tag:tpv"], "users": ["root"] }
  ]
}
```

Con esta ACL:
- `tpv-desplegar` y `tpv-estado` funcionan desde el taller (`tag:taller` → `tag:tpv`, SSH
  como root).
- Desde el Mac, `scripts/taller/tpv` entra en el taller con `check`, y todo se ejecuta allí.
- Un TPV no puede abrir conexiones a nada de la tailnet: ni a otros TPV ni al taller.

**Claves de alta:** las de los TPV, con la etiqueta `tag:tpv`; la del taller, con
`tag:taller`. Las dos de un solo uso.

## 9. Seguridad del PC del taller

El taller puede entrar como root en todos los TPV: hay que tratarlo como una llave maestra.

- **Usuario con contraseña** larga y **sin inicio de sesión automático**: nada de kiosco en
  el taller fuera de las pruebas. Pantalla bloqueada a los pocos minutos sin uso.
- **Deploy key de SOLO LECTURA** (`/root/.ssh/tpv-deploy`, solo root):
  - En GitHub: repositorio → *Settings* → *Deploy keys*, sin «Allow write access».
  - Con ella el taller solo puede **leer** el código: nunca publica en GitHub ni cambia
    etiquetas.
- Disco cifrado (LUKS) si se instala de nuevo. Actualizaciones de seguridad de Debian
  automáticas, como en los TPV.
- Nada más en ese PC: ni navegación ni correo.

**Si se pierde o roban el taller**, en este orden y cuanto antes:
1. **Tailscale:** consola → *Machines* → el taller → **Remove** (o *Disable key expiry* →
   *Expire*). Desde ese momento no llega a ningún TPV.
2. **GitHub:** repositorio → *Settings* → *Deploy keys* → **borrar** la del taller.
3. Revisar en la consola de Tailscale que no queda ningún otro dispositivo con
   `tag:taller`.
4. En el taller nuevo: `scripts/taller/preparar-taller` (clave nueva, y su pública a GitHub)
   y alta en Tailscale con `tag:taller`.

## 10. Preparar el taller (una vez)

1. Instalar Debian 13 y el TPV como en cualquier equipo ([instalacion-minipc.md](instalacion-minipc.md)):
   el taller es además el **TPV de pruebas**, con su impresora USB de caja y la de red de
   cocina.
2. Alta en Tailscale con `tag:taller`.
3. Desde una copia del repositorio:

   ```bash
   sudo scripts/taller/preparar-taller git@github.com:<usuario>/TPViCoreByte.git
   ```

   Instala `zstd`, `jq` y `git`, crea la deploy key (te enseña la pública para añadirla en
   GitHub, **sin escritura**), clona en `/srv/tpv/repo` y deja `tpv-publicar`,
   `tpv-desplegar`, `tpv-estado` y `tpv-equipo-alta` en `/usr/local/bin`.
4. Dar de alta los equipos con `sudo tpv-equipo-alta "<nombre>" <host>`. El propio taller
   ya está en la lista.

**Los scripts del taller** (`tpv-publicar`, `tpv-desplegar`, `tpv-estado`) se ejecutan
desde `/usr/local/bin` y salen de **`main`**, no de la etiqueta que se publica. La etiqueta
solo decide qué código se prueba y se construye. Para actualizarlos, tras subir el cambio
a `main` desde el Mac:

```bash
sudo /srv/tpv/repo/scripts/taller/preparar-taller   # trae main con la deploy key y reinstala los scripts
```

Si `tpv-publicar` falla por un error de los scripts del taller antes de dejar la release,
basta con actualizarlos así y repetir **la misma etiqueta**: no hace falta otra versión.

## 11. Equipos que aún descargan de GHCR (con tu token personal)

`tpv-estado` los marca con **origen GHCR**. En su **primera** actualización con este
sistema (`--ahora`):
- pasan a imagen local: retiquetan la que tienen, así que también conservan la anterior;
- se les borra el token (`docker logout ghcr.io`).

Cuando `tpv-estado` diga «Ningún equipo descarga de GHCR» (con **todos** en línea), ya
puedes **revocar el token personal** en GitHub.

## 12. Equipo nuevo

Con la release del taller: copia `tpv-instalador-X.Y.Z.tar.gz` y
`tpv-hosteleria-X.Y.Z.tar.zst` al equipo nuevo e instálalo como siempre
([instalacion-minipc.md](instalacion-minipc.md)). Las siguientes versiones ya llegan con
`tpv-desplegar`.

Después de instalarlo y darlo de alta, lleva también la declaración responsable de su versión (no
reinstala nada): `scripts/taller/tpv desplegar "Bar Nuevo" 1.3.0`.
