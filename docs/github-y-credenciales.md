# GitHub, imagen y credenciales de los TPV (F0)

Fase F0 de [actualizaciones-remotas.md](actualizaciones-remotas.md). Se trata de
dejar el código y las imágenes en la **organización `icorebyte`** y de que los equipos
descarguen con una **cuenta de máquina de solo lectura**, nunca con tu token personal.

| Qué | Dónde | Credencial |
|---|---|---|
| Código | `github.com/icorebyte/TPViCoreByte` (privado) | Tu cuenta (administrador) |
| Imagen | `ghcr.io/icorebyte/tpv-hosteleria` (privada) | **Publicar:** la CI con el `GITHUB_TOKEN` del workflow (F1); hasta entonces, tú desde el Mac |
| Descargar en cada TPV | `/root/.docker/config.json` del equipo | Cuenta de máquina **`icorebyte-tpv`**, token clásico **solo `read:packages`**, 90 días |

> **CI y cuenta de máquina:** para publicar, la CI no necesita la cuenta de máquina. El
> `GITHUB_TOKEN` de cada ejecución (permiso `packages: write`) dura lo que la ejecución y
> no hay que rotarlo. La cuenta de máquina queda **solo para leer** paquetes desde los
> equipos. Si algún día la CI necesitara algo fuera del repositorio, se le daría un token
> propio de esa cuenta.

## 1. Organización y repositorio (tú, en GitHub)

1. **Crear la organización** `icorebyte` (plan Free): github.com → «+» → *New
   organization*. Tu cuenta queda como propietaria.
   - **Ajustes de la organización:**
     - *Member privileges* → *Base permissions*: **No permission** (los miembros no ven
       los repositorios salvo que se les dé acceso).
     - *Authentication security*: exigir 2FA.
2. **Transferir el repositorio:** `Valishin/TPViCoreByte` → *Settings* → *Danger zone* →
   *Transfer ownership* → `icorebyte`. GitHub redirige el nombre antiguo, pero conviene
   cambiar el remoto:

   ```bash
   git remote set-url origin https://github.com/icorebyte/TPViCoreByte.git
   ```

3. **Nombre de la imagen** en el código: ya hecho con
   `scripts/github-setup.sh icorebyte TPViCoreByte`
   (`ghcr.io/icorebyte/tpv-hosteleria`).
4. **Protecciones** (`brew install gh && gh auth login`, como administrador):

   ```bash
   scripts/github-protect.sh icorebyte/TPViCoreByte
   ```

   - En `main`: no se puede borrar ni hacer *force-push*.
   - En las etiquetas `v*`: solo las crean los administradores y **nadie** las mueve ni
     las borra.
   - **Aviso:** en un repositorio **privado** con el plan Free de organización, GitHub
     no aplica estas reglas (piden el plan Team). El script lo detecta y lo dice. Sin
     ellas, la disciplina es la misma (nunca *force-push* en `main` ni mover etiquetas
     `v*`) y la CI de F1 comprobará las etiquetas.

## 2. Cuenta de máquina (tú, una vez)

1. **Crear una cuenta de GitHub** `icorebyte-tpv` con un correo propio que leas (p. ej.
   un alias). Por ese correo llegan los avisos de caducidad del token. Activar 2FA y guardar
   la contraseña, los códigos de recuperación y el 2FA en el gestor de contraseñas.
2. **Invitarla a la organización** como *Member*. Con *Base permissions: No permission*
   no ve ningún repositorio.
3. **Acceso al paquete** (cuando exista `ghcr.io/icorebyte/tpv-hosteleria`, ver §3):
   - Organización → *Packages* → `tpv-hosteleria` → *Package settings* → *Manage access*:
     añadir **`icorebyte-tpv` con rol Read**.
   - En la misma página, *Manage Actions access*: añadir el repositorio `TPViCoreByte`
     con **Write** (para que la CI de F1 publique).
4. **Token** (con la sesión de la cuenta de máquina): *Settings* → *Developer settings* →
   *Personal access tokens* → **Tokens (classic)** → *Generate new token (classic)*:
   - **Nombre:** `TPV equipos AAAA-MM`.
   - **Caducidad: 90 días.**
   - **Permisos: solo `read:packages`** (nada más).
   - Se guarda en el gestor de contraseñas. **Nunca** en el repositorio, en un chat ni
     en un correo.
   - Hoy GHCR solo acepta tokens **clásicos**; los *fine-grained* no sirven para paquetes.
     Compruébalo al crearlo, por si GitHub lo cambia.
   - Aunque la cuenta tuviera acceso a algún repositorio, con solo `read:packages` el
     token **no puede leer el código**.
5. **Recordatorio** en el calendario una semana antes de que caduque (§5).

## 3. Primera imagen en la organización

Hasta F1 la publicas tú desde el Mac (con tu token `write:packages`, que **no** va a
ningún equipo):

```bash
echo "$TOKEN_ESCRITURA" | docker login ghcr.io -u <tu-usuario> --password-stdin
scripts/build-image.sh --push                      # ghcr.io/icorebyte/tpv-hosteleria:<VERSION>
```

Si los equipos instalados usan una versión publicada antes en el paquete personal, cópiala
a la organización **sin reconstruir** (mismo contenido, mismo digest):

```bash
docker buildx imagetools create \
  -t ghcr.io/icorebyte/tpv-hosteleria:1.0.0 ghcr.io/<tu-usuario>/tpv-hosteleria:1.0.0
```

## 4. Cambiar el token personal por el de la cuenta de máquina en los equipos instalados

Se hace **una vez**, desde el Mac, por Tailscale. No hay que reinstalar: el envío lleva el
script `tpv-ghcr-login`, que se instala solo.

**Requisitos:**
- Cada TPV con la **etiqueta `tag:tpv`** en Tailscale (consola de Tailscale → *Machines*
  → *Edit ACL tags*). Las claves de alta nuevas ya la llevan.
- **SSH de Tailscale permitido** en esos equipos (en el /admin del TPV: Tailscale →
  «Permitir SSH por Tailscale»; se puede quitar al acabar). La ACL de la tailnet debe
  dejar entrar como `root` solo a tus usuarios, por ejemplo:

  ```json
  "tagOwners": { "tag:tpv": ["autogroup:admin"] },
  "ssh": [
    { "action": "check", "src": ["autogroup:admin"], "dst": ["tag:tpv"], "users": ["root"] }
  ]
  ```

**Pasos:**

```bash
scripts/flota/flota-token --lista                  # qué equipos ve y cuáles están en línea
scripts/flota/flota-token --imagen ghcr.io/icorebyte/tpv-hosteleria
#   pide el token nuevo (sin eco) y en cada equipo:
#   1. docker login con la cuenta de máquina
#   2. comprueba que lee SU versión en ghcr.io/icorebyte/…; si no, deja la credencial anterior
#   3. retiqueta las imágenes locales al nombre nuevo (sin volver a descargarlas; la anterior
#      se conserva para volver atrás sin internet) y cambia TPV_IMAGE en /opt/tpv/.env
scripts/flota/flota-token --imagen ghcr.io/icorebyte/tpv-hosteleria --pendientes
#   los que estaban sin conexión o sin SSH, cuando vuelvan
```

**Sin Tailscale SSH** (en el local): copia `scripts/host/tpv-ghcr-login` al equipo y
ejecuta `sudo bash tpv-ghcr-login --imagen ghcr.io/icorebyte/tpv-hosteleria`. Pide el
token sin eco.

Los equipos instalados en **modo build** (imagen construida en el equipo,
`TPV_IMAGE=tpv-hosteleria`) no usan GHCR: `tpv-ghcr-login` lo dice y no toca nada. Pasan
a GHCR con el script de arranque del agente (F3).

**Al terminar** (cuando `--pendientes` diga que no queda ninguno):
1. Revoca **tu** token personal de lectura (y cualquier token por cliente que hubiera).
2. Borra el paquete personal antiguo, o déjalo privado hasta estar seguro.

## 5. Rotar el token (cada 90 días, o ya si se filtra)

1. Con la cuenta de máquina, **crea el token nuevo** (§2.4). El anterior sigue valiendo
   mientras tanto.
2. `scripts/flota/flota-token`. En F4 será `flota token --nuevo`. Pone el nuevo en todos
   los equipos en línea y comprueba que cada uno lee su imagen.
3. `scripts/flota/flota-token --pendientes` hasta que no quede ninguno. Mientras tanto,
   los pendientes siguen con el token anterior.
4. **Revoca el anterior** en GitHub.

**Si se filtra un token:**
1. Crea el nuevo y pásalo **primero** (pasos 1–3).
2. Revoca el filtrado enseguida, aunque queden pendientes: esos equipos no podrán
   descargar versiones nuevas hasta que vuelvan y reciban el nuevo, pero **siguen
   funcionando** con la imagen que tienen.

Como el token es de solo lectura, quien lo tenga solo puede **descargar la imagen**: ni
código, ni datos de clientes, ni publicar nada.

Cada equipo guarda el resultado en `/opt/tpv/estado/ghcr.json`
(`sudo tpv-ghcr-login --estado`). En F3/F4 aparece en `flota estado`.

## 6. Instalar un equipo nuevo

```bash
sudo bash install.sh --ghcr                        # pide el token de solo lectura (sin eco)
sudo bash install.sh --ghcr-token-file /media/usb/token.txt     # o desde un fichero (bórralo después)
```

El usuario de GHCR es `icorebyte-tpv` por defecto (`GHCR_USER` en `--config`) y queda en
`/opt/tpv/.env`. Todavía se acepta `--ghcr TOKEN` por compatibilidad, pero avisa de que el
token queda en el historial de la shell.
