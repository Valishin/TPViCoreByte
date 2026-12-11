# Contribuir

Reglas del proyecto: [CLAUDE.md](CLAUDE.md). Aquí, solo el registro de cambios.

## Novedades de cada versión (registro de cambios)

Lo que trae cada versión **para el cliente** está en
[`resources/changelog/changelog.json`](resources/changelog/changelog.json). Se ve en «Acerca de»
(caja, móviles y /admin) y en el aviso «Novedades de la versión X» que sale una vez en cada
dispositivo después de actualizar. Va dentro de la imagen: funciona sin internet.

**La versión la fija la etiqueta git `vX.Y.Z`** (de ella salen `APP_VERSION`, lo que ve
VERI\*FACTU y la declaración responsable). El registro solo cuenta qué trae cada una, y
`tpv-publicar` **no publica una versión sin su entrada con cambios**.

### Antes de publicar una versión

1. Crea la entrada vacía (fecha de hoy y canal estable; `--beta` o `--fecha=AAAA-MM-DD` si no):

   ```bash
   ./vendor/bin/sail artisan tpv:changelog:new 1.4.0
   ```

2. Rellena sus `changes` en `resources/changelog/changelog.json`:

   ```json
   { "type": "corregido", "text": "El ticket de cocina ya no sale duplicado al reenviar una comanda." }
   ```

   - `type`: `nuevo` (algo que antes no había), `mejorado` (algo que ya había y ahora va mejor) o
     `corregido` (algo que fallaba).
   - `text`: para el dueño del bar o el camarero. Qué notan ellos, con los nombres que ven en
     pantalla («Cobrar», «Nuevo pedido»…). Sin jerga técnica (nada de «endpoint», «migración»,
     «caché»…). Una frase por cambio.
   - Lo que solo afecta al taller (scripts, copias, documentación) no va aquí: va en
     [docs/notas-de-version.md](docs/notas-de-version.md).

3. Comprueba que está bien y que es la más nueva:

   ```bash
   ./vendor/bin/sail artisan tpv:changelog:check 1.4.0
   ```

4. Commit, etiqueta y publica ([docs/actualizar-a-mano.md](docs/actualizar-a-mano.md) §1):

   ```bash
   git tag v1.4.0 && git push origin main --tags
   ```

```bash
scripts/taller/tpv publicar v1.4.0
```

Una versión ya publicada no se rehace: si las novedades tienen un error, se corrigen en la
siguiente (se puede editar la entrada antigua; se verá corregida desde esa versión).

## Biblioteca de imágenes

Las fotos de platos y bebidas que vienen con la TPV se generan a partir de
`docs/image-library-prompts.csv` y se construyen con `tpv:image-library:build`. Antes de publicar,
si las has cambiado:

```bash
./vendor/bin/sail artisan tpv:image-library:check
```

Todo el flujo está en [docs/biblioteca-imagenes.md](docs/biblioteca-imagenes.md).
