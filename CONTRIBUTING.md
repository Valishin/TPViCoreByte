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

## Entorno temporal para capturas y pruebas en el navegador

Las comprobaciones en el navegador nunca se hacen contra la base de desarrollo (`laravel`,
`localhost:8081`). Se usa un entorno aparte, con su base, sus assets y su cookie:

```bash
scripts/ui-tmp.sh up            # dataset pizzeria_mixta; otro: scripts/ui-tmp.sh up bar_tapas
scripts/ui-tmp.sh artisan tinker --execute '…'   # artisan contra la base temporal
scripts/ui-tmp.sh down          # borra contenedor, base ui_tmp y archivos
```

Se abre en `http://127.0.0.1:8091` (no `localhost`, para que su cookie no se mezcle con la de
`:8081`). Reglas, las cumpla el script o se monte a mano:

- **Antes de arrancar**, comprobar que la base de datos, la caché, las sesiones y la cola apuntan a la
  base temporal (el script lo lee de la configuración real de Laravel y no arranca si algo apunta a
  otra base).
- **Después de arrancar**, comprobar que una petición web guarda su sesión en la base temporal y no
  añade nada a la de desarrollo (el script lo hace y, si falla, desmonta).
- **Nunca `artisan serve`**: su proceso hijo no hereda las variables de entorno y usa el `.env`, es
  decir, la base de desarrollo. El script usa `php -S`.
- No tocar `public/hot` ni `public/build`: los assets se compilan aparte.
- Al terminar, desmontar (`down`) y confirmar que la base de desarrollo sigue igual.

## Biblioteca de imágenes

Las fotos de platos y bebidas que vienen con la TPV se generan a partir de
`docs/image-library-prompts.csv` y se construyen con `tpv:image-library:build`. Antes de publicar,
si las has cambiado:

```bash
./vendor/bin/sail artisan tpv:image-library:check
```

Todo el flujo está en [docs/biblioteca-imagenes.md](docs/biblioteca-imagenes.md).
