# Venta al peso con balanza conectada — análisis

Estado: **análisis, sin código. Espera tu revisión.** Primer cliente: una carnicería con restaurante al lado.
Balanza: **Dibal G-325** (peso-precio-importe, 15/30 kg, RS-232, con torre) con un adaptador
**USB–RS-232 FTDI**.

---

## 1. Resumen

- **«Venta al peso» es un módulo de pago.** Viene desactivado y, así, la TPV funciona exactamente igual
  que hoy. Lo activas tú desde /admin, con tu usuario de soporte, o desde el taller con `tpv-modulo`. El
  diseño de módulos es genérico: cuando existan las licencias, el módulo vendrá activado o no según la
  licencia.
- Un producto puede venderse **por unidad** (como ahora) o **por peso**, con precio por kg. Si se marca,
  también se puede vender por unidad.
- **Quién calcula el importe:** la balanza. La TPV le manda el precio por kg y la balanza devuelve el peso
  y el importe. La TPV usa esos valores tal cual y comprueba que cuadran. Así el cálculo lo hace un
  instrumento verificado (§7).
- **La balanza la maneja un servicio aparte**, `balanza`, como el de impresión. Ninguna petición web abre
  el puerto ni espera a la balanza.
- **Importes en céntimos y pesos en gramos**, siempre enteros. Nunca floats.
- **VERI\*FACTU no cambia:** el registro no lleva líneas, solo el total y el desglose por tipo de IVA, que
  ya se calculan en céntimos.
- **Estimación: unas 12 jornadas de desarrollo**, más una mañana con la balanza real (§10).

---

## 2. Módulos activables (genérico)

### 2.1 Dónde se guarda

- En `settings`, columna `modules` (JSON). Por ejemplo:
  `{"peso": {"activo": true, "origen": "soporte", "cambiado": "2026-12-10T10:00:00+01:00", "por": "Alex (soporte)"}}`.
- `App\Support\Modules`:
  - `Modules::enabled('peso')`: lo consulta todo el código;
  - `Modules::all()`: la lista de módulos conocidos, con nombre y descripción.

  Hoy solo existe `peso`. Añadir otro es una línea en esa lista y sus comprobaciones.
- **Con licencias** (cuando existan): la licencia firmada podrá llevar `modulos: ["peso", …]`. Si la
  licencia trae esa lista, manda ella. Si no la trae (licencias antiguas o equipos sin licencia), manda el
  ajuste local. El origen queda a la vista en /admin: «activado por la licencia» o «activado por
  soporte».
- **Cada cambio va a la auditoría**: quién, cuándo, de qué a qué y desde dónde (/admin o taller).

### 2.2 Quién lo activa

- **Usuario de soporte en /admin:** un administrador con la marca `is_support` (columna booleana nueva en
  `users`).
  - Solo él ve la página **/admin › Módulos**. El administrador del cliente ni la ve ni puede cambiarla.
  - Va como marca y no como un rol nuevo por compatibilidad hacia atrás. Un rol nuevo (`soporte`) en la
    base de datos haría fallar la versión anterior al volver atrás, porque no lo conoce.
  - La marca no se pone desde /admin: solo con `tpv-modulo soporte <equipo>` desde el taller, o en el
    instalador.
- **Desde el taller:** `tpv-modulo peso activar|desactivar <equipo>` (y `tpv-modulo <equipo>` para ver
  el estado). Por SSH, como `tpv-desplegar`, ejecuta `php artisan tpv:modulo peso activar` en el equipo.
  - Valen también `--todos`, `--grupo` y `--excepto`, con la misma lista y confirmación.
  - `tpv-estado` enseña los módulos activos de cada equipo.

### 2.3 Qué pasa al desactivarlo

- **No se borra nada.** Los productos por peso se **ocultan**: no salen en la caja, el catálogo de la API
  no los manda y `OrderService` rechaza añadirlos (`modulo_desactivado`).
- **Los pedidos abiertos con líneas por peso se pueden cobrar.** Nunca se interrumpe el servicio.
- **/admin › Productos:** con el módulo desactivado no hay campos ni filtros de peso. Sale un aviso:
  «Hay 12 productos por peso ocultos porque el módulo Venta al peso está desactivado».
- **Al reactivarlo**, todo vuelve tal cual: productos, precios, taras y la configuración de la balanza.
- **Lo ya emitido se ve y se exporta siempre:** tickets, facturas, rectificativos, informes, cierres Z y
  la exportación fiscal muestran las líneas por peso con su peso y precio por kg. Lo emitido no depende
  del módulo, solo lo que se vende a partir de ahora. Es la misma idea que la regla 8 de CLAUDE.md.

---

## 3. Productos por peso

En /admin › Productos, solo con el módulo activo, un bloque **«Venta al peso»**:

| Campo | Columna | Notas |
|---|---|---|
| Se vende | `sale_unit`: `unidad` (por defecto) o `peso` | Con `peso`, el precio del producto es **por kg** |
| Precio por kg | `price` (el de siempre) | Céntimos por kg |
| Mostrar en | `weight_display`: `kg` o `g` | Solo cómo se escribe (1,235 kg o 1.235 g). Se guarda siempre en gramos |
| Tara | `tare_g`, opcional | Gramos que se restan: bandeja, papel… (§5.3) |
| Peso mínimo | `min_weight_g`, opcional | Por debajo, «Peso insuficiente» y no se añade |
| También por unidad | `unit_sale_price`, opcional | Si tiene precio, se puede vender también por unidad (por ejemplo, «Hamburguesa» pesada o la pieza envasada) |

- Las migraciones **solo añaden columnas**, con valores por defecto que dejan todo como ahora.
- **Un producto por peso no lleva variantes, modificadores ni menú** en esta primera versión: en la
  carnicería no hacen falta y simplifica mucho. Duda 6.
- El IVA es el del producto (la carne fresca, al 10 %, o el que tenga), como cualquier otro.

---

## 4. La balanza

### 4.1 Conexión

- El adaptador **FTDI** crea `/dev/ttyUSB0` (driver `ftdi_sio`, dispositivo de carácter 188). Como con
  las impresoras, el número puede cambiar al reenchufar.
- **Regla udev** que instala `install.sh`: `/dev/balanza-<fabricante>-<modelo>-<serie>`. El FTDI tiene
  número de serie, así que el nombre es estable aunque se cambie de puerto USB.
- **Docker:** el servicio `balanza` recibe los dispositivos en `compose.override.yaml`, igual que
  `printing` con las impresoras, con `device_cgroup_rules: ['c 188:* rmw']` y `/dev` montado. Así
  aguanta que se desenchufe y se vuelva a enchufar sin reiniciar nada. Grupo `dialout`.
- **Reconexión:** si el puerto desaparece o deja de responder, el servicio lo cierra y lo reintenta cada 2
  segundos. El estado se ve en la caja con un icono de balanza (conectada, sin respuesta o
  desenchufada) y en /admin.

### 4.2 Configuración en /admin › Balanza (con el módulo activo)

- **Puerto:** lista de las balanzas detectadas (`/dev/balanza-…`), como las impresoras USB.
- **Velocidad, bits de datos, paridad y bits de parada:** por defecto los del manual de la G-325.
  Lo típico es 9600, 8, N, 1, a confirmar con el manual.
- **Protocolo:** `dibal` (el primero), `simulada`; más adelante `epelsa`, `cas`, `mettler-toledo`.
- **Tiempo máximo para un peso estable:** 5 s por defecto.
- **«Probar balanza»:** pide un peso con un precio de prueba y enseña lo que responde (peso, estable o no,
  importe y la trama en hexadecimal para soporte). Sigue la regla 9: la petición web no toca el puerto,
  se lo pide al servicio y espera como mucho 5 s.
- Una balanza por equipo en esta versión: la de la caja.

### 4.3 El servicio `balanza`

- Contenedor nuevo, `php artisan tpv:balanza`: un proceso permanente y el **único que abre el puerto**.
  - Lectura y escritura **no bloqueantes**, con `stream_select` y plazos, como `UsbDeviceWriter`.
  - El puerto se configura con `stty`, que ya trae la imagen.
- **Peticiones:** la caja llama a `POST /api/balanza/pesar` con el producto. La API comprueba el módulo y
  el producto, apunta la petición (tabla `scale_requests`) y responde al momento con su id.
- **Respuestas:** el servicio recoge la petición (mira cada 100 ms), habla con la balanza y deja el
  resultado en la misma fila. La caja lo recibe por **Reverb** (evento `ScaleReading` en el canal `pos`)
  o, si se pierde el evento, preguntando por el id.
- Las peticiones de más de 30 s se dan por caducadas. Los mantenimientos borran las de más de un día.

### 4.4 Drivers: uno por protocolo

Cada protocolo es una clase con la misma interfaz:

- `configure(SerialConfig)`;
- `weigh(int $pricePerKgCents, ?int $tareG): ScaleReading`;
- `parse(string $bytes)`.

`ScaleReading` lleva:
- `estado`: `estable`, `inestable`, `sobrecarga`, `negativo`, `sin_respuesta` o `error`;
- `peso_g`, `precio_kg` e `importe` (en céntimos), tal como los da la balanza;
- `trama`: los bytes en bruto, para «Probar balanza» y el registro.

- **`dibal`:** primero, con el modo en que la TPV manda el precio por kg y la balanza devuelve peso,
  precio e importe. **Los detalles (tramas, códigos de estado y suma de control) salen del manual**; hasta
  tenerlo no se programa. Duda 1.
- **`simulada`** (§8).
- Después, `epelsa`, `cas` y `mettler-toledo`: un driver y sus tests con tramas reales por cada uno, sin
  tocar nada más.

---

## 5. Flujo en caja

Solo en la caja del equipo que tiene la balanza. Los móviles no ven el botón de pesar: en un móvil un
producto por peso sale atenuado, con «Se pesa en caja».

### 5.1 Pesar

1. Se toca el producto, por ejemplo «Solomillo de ternera · 18,90 €/kg».
2. Sale **«Pesando…»** a pantalla grande, con el producto y el precio por kg, y **Cancelar**. Pulsar
   otra vez no lanza otra petición.
3. Con un **peso estable**, se añade la línea «Solomillo de ternera — 1,235 kg × 18,90 €/kg = 23,34 €»,
   en un toque y sin confirmar, como cualquier producto.
4. **Errores**, a pantalla grande y con botón **Reintentar**:
   - «Peso inestable: espera a que la balanza se quede quieta» (pasados los 5 s);
   - «La balanza no responde»;
   - «Balanza desenchufada»;
   - «Peso insuficiente (mínimo 0,050 kg)»;
   - «Sobrecarga»;
   - «Peso negativo: revisa la tara».

   **No se añade nada sin un peso estable.**

### 5.2 Repesar y quitar

- Tocar una línea por peso ofrece **Repesar**: pesa otra vez y sustituye la línea, sin dejar rastro como
  línea anulada mientras el pedido no se haya enviado ni cobrado.
- **Quitar** funciona igual que hoy (papelera), con el mismo permiso.
- **Las líneas por peso nunca se juntan.** Cada pesada es su propia línea, aunque sea el mismo producto.
- **No se cambia la cantidad a mano.** Si hacen falta dos piezas, se pesan juntas o se hacen dos pesadas.

### 5.3 Tara

Dos maneras, y la de la balanza manda:
- **En la balanza** (botón de tara, o tara previa): la balanza ya devuelve el peso neto.
- **Del producto** (`tare_g`): la TPV la manda en la petición si el protocolo lo permite (tara previa).
  Si no lo permite, no se resta a mano en la TPV, porque el importe dejaría de ser el de la balanza
  (§7). En ese caso, la tara del producto solo sirve como recordatorio en pantalla: «Pon la bandeja y
  pulsa TARA». Duda 3.

### 5.4 Por unidad

- Un producto con «También por unidad» enseña dos botones grandes: **Pesar** y **Por unidad (4,50 €)**.
- Por unidad se comporta como un producto normal (cantidad entera y se juntan las líneas iguales).

---

## 6. Ticket, factura, informes, cierre Z y VERI\*FACTU

### 6.1 Datos de la línea (pedido y ticket, como copia)

Columnas nuevas, que solo añaden:

| Columna | En la línea por peso | En las demás |
|---|---|---|
| `measure` | `kg` | `null` |
| `measure_qty` | Gramos (1,235 kg → `1235`) | `null` |
| `unit_price` | Precio por kg, en céntimos (el que devolvió la balanza) | El de siempre |
| `quantity` | `1` | La de siempre |
| `line_total` | El importe de la balanza, en céntimos | El de siempre |
| `scale_reading` | JSON: estado, peso, precio, importe, protocolo, número de serie de la balanza y hora | `null` |

- **`quantity` sigue siendo un entero**, siempre 1 en las líneas por peso. Por eso nada de lo que suma
  cantidades se rompe ni se cuela un decimal: todo lo que entiende de peso mira `measure`.
- **Los descuentos e invitaciones de línea y de pedido funcionan igual**, sobre `line_total`, con
  `App\Support\Money`.
- **Tickets inmutables (regla 3):** las columnas nuevas se rellenan al emitir y no cambian. El trigger no
  se toca.

### 6.2 Impreso

- **Ticket y factura simplificada:**

  ```
  Solomillo de ternera
    1,235 kg x 18,90 €/kg              23,34
  ```

  Peso con 3 decimales y precio por kg. El desglose de IVA, igual que ahora.
- **Factura completa** (/admin y PDF): las columnas «Cantidad» y «Precio» enseñan `1,235 kg` y `18,90 €/kg`.
- **Rectificativo:** una línea por peso se rectifica **entera**. No se devuelve medio solomillo. Duda 5.
- `Format::weight()` (PHP) y `formatWeight()` en `format.js`, con coma decimal.

### 6.3 Informes y cierre Z

- **Ventas por producto:** los productos por peso suman **kg e importe** («Solomillo de ternera: 12,480 kg
  · 235,87 €»), separados de los que se cuentan por unidades.
- **Cierre Z:** los totales no cambian, porque son importes. El resumen por producto, si lo lleva, sigue la
  misma regla.
- **Exportación fiscal:** columnas nuevas `unidad_medida` y `cantidad_medida` (en kg, con 3 decimales) al
  **final** del CSV de líneas, para no mover las que ya leen los gestores. En LEEME.txt se explica.

### 6.4 VERI\*FACTU

- El registro de alta no lleva líneas. Lleva el importe total y el **desglose por tipo de IVA**, que se
  sacan de los importes de las líneas en céntimos, como ahora. **Nada cambia** en el XML, la huella ni el QR.
- La factura simplificada impresa lleva lo que pide el Reglamento de facturación: qué se vende, tipo de
  IVA y total. El peso y el precio por kg son información de más, y conviene llevarla.

---

## 7. Metrología: lo que afecta al software

Pendiente de confirmar con el distribuidor de Dibal (duda 2). Lo que el diseño da por bueno:

- La G-325 es un **instrumento de pesaje de funcionamiento no automático, verificado** (Directiva
  2014/31/UE). Además, calcula precio e importe y los enseña al cliente en la **torre**. Por eso, con la
  balanza haciendo el cálculo, la TPV no forma parte del instrumento: solo copia lo que la balanza ha
  calculado y enseñado.
- **Si la TPV calculara el importe** (peso × precio con su propio redondeo), pasaría a ser parte del
  cálculo legal y podría necesitar su propia evaluación. Por eso la TPV **no recalcula**: usa el importe
  de la balanza. Solo comprueba que `round(peso × precio / 1000)` no se aleja más de 1 céntimo. Si se
  aleja, no añade la línea y lo registra («La balanza devuelve un importe que no cuadra: avisa al
  soporte»).
- **Lo que ve el cliente** es la torre de la balanza: peso, precio e importe. La TPV no necesita una
  pantalla de cliente para esto.
- **Lo impreso** coincide con lo que enseñó la balanza: mismo peso, mismo precio por kg y mismo importe.
- **Peso a mano:** con este diseño no existe. Escribir un peso en la TPV para una venta directa al
  público sería pesar sin un instrumento verificado. Duda 4: los platos al peso del restaurante.
- **Verificación periódica** de la balanza (Orden ICT/155/2020): es del cliente, no del software. La
  pondría como recordatorio en la documentación de la instalación.

---

## 8. Balanza simulada (desarrollo y tests)

- **Driver `simulada`:** en el Mac (Docker Desktop no pasa dispositivos USB) y en los tests de PHP.
  - Responde a `weigh()` según un guion: peso fijo, inestable unos segundos y luego estable, sin
    respuesta, sobrecarga, negativo, o importe que no cuadra.
  - El guion se elige en /admin › Balanza, solo con `TPV_INSTALL_MODE=demo` o `pruebas`, o con
    `SCALE_SIMULATED_SCRIPT` en los tests.
- **Driver `dibal` sin balanza:** sus tests usan **tramas grabadas** de la balanza real, en
  `tests/Fixtures/balanzas/dibal/*.bin`. Se graban el día de la prueba con «Probar balanza», que las
  enseña en hexadecimal.
- **Puerto serie de mentira** con `socat` (dos pseudoterminales conectadas), para probar en Linux el
  servicio completo: apertura, `stty`, plazos y reconexión al «desenchufar».
- **Tests de la SPA** (Vitest): Pesando, éxito, cada error, cancelar, repesar y el móvil sin botón.

---

## 9. Más adelante: etiquetas de balanzas etiquetadoras

- Códigos **EAN-13 de peso o precio variable**, prefijos 20–29. Por ejemplo, `2 PPPPP WWWWW C`: código
  de producto y peso en gramos, o importe en céntimos. El formato exacto se configura por prefijo
  (`21`: producto + peso; `22`: producto + importe…).
- El lector de códigos en la caja funciona como teclado, sin drivers. La caja reconoce el código, busca
  el producto por su **código de balanza** (columna nueva `scale_code`) y añade la línea con ese peso o
  importe, sin pasar por la balanza.
- Comprobación del dígito de control. Si el producto no existe o el código no cuadra: «Código no
  reconocido».
- Aquí el importe lo calculó la etiquetadora (instrumento verificado): se respeta tal cual, como en §7.

---

## 10. Fases y estimación

| Fase | Contenido | Jornadas |
|---|---|---|
| **P0. Módulos** | `Modules`, columna `modules`, `is_support`, /admin › Módulos, `tpv:modulo`, `tpv-modulo` en el taller (con `--todos`/`--grupo`), `tpv-estado`, auditoría, tests | 2 |
| **P1. Productos y líneas por peso** | Campos del producto, columnas de pedido y ticket, totales, impresos (ticket, factura y PDF), rectificativo de línea entera, informes, exportación fiscal, ocultar con el módulo desactivado y aviso en /admin, tests | 3,5 |
| **P2. Servicio `balanza` y flujo en caja** | Contenedor, peticiones, Reverb, driver `simulada`, Pesando / errores / repesar / tara / por unidad, icono de estado, `socat` en las pruebas, tests PHP y JS, comprobación en el navegador (caja y móvil) | 3,5 |
| **P3. Dibal y equipo** | Driver `dibal` con el manual, udev, `compose.override` con el 188, instalador, /admin › Balanza y «Probar balanza», tramas grabadas, guía `docs/balanzas.md` | 2,5 |
| **P4. Con la balanza real** | En el taller con la G-325 y el FTDI: tramas reales, desenchufar y enchufar, tara, sobrecarga; después, en la carnicería | 0,5 + visita |
| **Total** | | **≈ 12** |
| Más adelante | EAN-13 de peso o precio variable (§9) | 1,5 |

- P0 vale para cualquier módulo futuro y no depende de la balanza: se puede publicar solo.
- P1 y P2 se pueden hacer sin la balanza ni el manual. **P3 necesita el manual de Dibal y P4, la balanza.**
- Cada fase: commits pequeños en `main`, todas las pruebas en verde y comprobación en el navegador.
- Encaja **entre bloques de VERI\*FACTU**, no a la vez que las licencias. P0 deja preparado el enlace
  con la licencia (§2.1), pero no lo usa todavía.

---

## 11. Dudas

1. **Manual de Dibal.** ¿Me pasas el de la G-325, con el protocolo de comunicación con TPV y la versión
   de firmware? Necesito saber si ese modelo admite el modo «la TPV manda el precio y la balanza devuelve
   peso e importe», y si admite **tara previa** desde la TPV. Si no admite mandar el precio, el plan B es
   leer solo el peso. Pero entonces el importe lo calcularía la TPV, lo que choca con la duda 2.
2. **Metrología.** ¿Puedes confirmar con el distribuidor de Dibal que la G-325 conectada así (calcula
   ella el importe, lo enseña en la torre y la TPV lo copia y lo imprime) no necesita nada más por parte
   del software? Pregúntale también si la balanza tiene que ir configurada en algún modo concreto para
   trabajar con una TPV.
3. **Tara.** ¿En la carnicería la hacen con el botón de la balanza (lo más habitual) o quieres tara por
   producto desde la TPV? Si la balanza no admite tara previa, la del producto quedaría solo como
   recordatorio en pantalla.
4. **Restaurante.** ¿Hay platos al peso en el restaurante (chuletón, pescado)? Si se pesan en la cocina
   con otra balanza, la TPV necesitaría «peso a mano», y eso hay que hablarlo antes (§7). Propongo dejarlo
   fuera de esta versión.
5. **Devoluciones.** ¿Te vale que una línea por peso solo se rectifique entera?
6. **Variantes y modificadores.** ¿Te vale que un producto por peso no lleve variantes, modificadores ni
   menú en esta versión? Por ejemplo, «Pollo entero / troceado» serían dos productos.
7. **Dónde está la balanza.** ¿El mostrador de la carnicería está junto a la caja del restaurante, o
   hará falta una segunda caja (otro equipo) en la carnicería? Esto cambia el diseño: una licencia por
   equipo, dos cajas abiertas y en qué caja se cobra lo de la carnicería.
   **Contestada (9/12/2026):** la carnicería es otro local y tiene su propia TPV; la balanza va en
   esa. Cada equipo tiene su licencia, su caja y su módulo de peso, independientes del restaurante.
8. **Precio en pantalla.** ¿Siempre por kg, o algunos productos por 100 g (embutidos)? Se guarda igual;
   solo cambia cómo se escribe.
9. **Cocina.** ¿Algún producto por peso tiene que salir en la comanda de cocina? Propongo que no tengan
   impresora de comanda por defecto.
10. **Precio del módulo.** No afecta al diseño. Cuando existan las licencias, el módulo `peso` irá en la
    licencia de los clientes que lo paguen.
