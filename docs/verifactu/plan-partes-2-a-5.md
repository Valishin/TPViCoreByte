# VERI*FACTU — plan de las partes 2 a 5

Estado: **propuesta, sin programar. Espera el OK.** Los códigos F1–F12 son las carencias de
[../verifactu-cumplimiento.md](../verifactu-cumplimiento.md), apartado 6.

## 1. Orden y estimación

| Bloque | Contenido | Jornadas |
|---|---|---|
| **0. Parche urgente** | F1, F12: fecha nueva, sin bloqueo de la venta | 0,75 |
| **A. Base** | F2, F5, F11: registros atascados, instalación de pruebas, entorno por registro, auditoría | 3 |
| **B. Parte 2** | F7, F4: validación local, columnas en /admin, declaración por versión | 4,5 |
| **C. Parte 4** | F9, F10: certificado del cliente | 2,5 |
| **D. Parte 3** | F8: prueba completa en el taller | 4 |
| **E. Restauración** | F3: continuar tras restaurar una copia | 3 |
| **F. Parte 5** | F6: fecha de activación, avisos, `tpv-verifactu` | 5 |
| **Total** | | **≈ 23** |

- La parte 4 va antes que la 3 porque la prueba real necesita el certificado y «Probar conexión».
- La restauración va detrás de la prueba porque usa la misma consulta a la AEAT.
- Cada bloque: commits pequeños en `main`, todos los tests en verde y comprobación en el navegador.
- Las migraciones solo **añaden** columnas y tablas. No se toca ningún dato fiscal.

---

## 2. Bloque 0 — parche urgente

- Fecha de obligación única: **6/10/2028**, para todos. La pregunta de Sociedades desaparece de la puesta en
  marcha; la columna se queda.
- Llegar a la fecha **ya no bloquea** la emisión: avisa. El bloqueo por faltar los datos fiscales del
  local (nombre, NIF…) se mantiene.
- Equipos **programados** para el 1/1/2027 o el 1/7/2027 que aún no han empezado: se desprograman al
  actualizar y queda en auditoría. Los que ya estén activos no se tocan.
- Aviso previo de 30 días: deja de salir ahora.

Hay que tenerlo en todos los clientes **antes del 31 de diciembre**.

---

## 3. Bloque A — base

**Instalación de pruebas.** Nuevo modo `pruebas` en `TPV_INSTALL_MODE`, junto a `cliente` y `demo`. Solo
lo cambia root en el equipo, con el instalador. El entorno deja de ser un ajuste y **sale del modo**:

| Modo | Entorno posible |
|---|---|
| `cliente` | Solo producción |
| `pruebas` | Solo pruebas de la AEAT |
| `demo` | Ninguno |

- Se comprueba en dos sitios: en la configuración y, otra vez, en `AeatClient` justo antes de enviar.
- No se puede pasar de `cliente` a `pruebas`, ni al revés, conservando los datos.
- El entorno se guarda en cada registro. El QR usa ese, no el actual.
- Banda fija «MODO PRUEBAS AEAT» en caja, móviles y /admin, y texto «PRUEBA — SIN VALIDEZ FISCAL» en lo impreso.
- `tpv:verifactu:test-send`, con sus tickets inventados, se elimina.

**Registros atascados (F2).** Un registro «enviado» sin respuesta vuelve a la cola a los 5 minutos, con
incidencia. Si la AEAT ya lo tenía, responderá «duplicado» y se comprueba que la huella coincide.

**Auditoría (F11).** Certificado, fecha, activación y NIF del emisor. Con la cadena empezada, el NIF no se
puede cambiar.

---

## 4. Bloque B — parte 2: estado en /admin

**Columna «VERI*FACTU»** en Tickets y Facturas, con color, icono y texto, y filtro por estado:

| Estado | Cuándo |
|---|---|
| Desactivado | Emitido sin VERI*FACTU y sin validar (tickets anteriores) |
| Generado (validado en local) | Emitido sin VERI*FACTU; la validación local es correcta |
| Error en la validación local | La validación encontró algo (**estado añadido**: no estaba en tu lista) |
| Pendiente de envío | En cola, o enviado y sin respuesta |
| Aceptado / con errores / rechazado | Respuesta de la AEAT real |
| Aceptado **en pruebas** / rechazado **en pruebas** | Respuesta del entorno de pruebas. Otro color y siempre con «en pruebas» |
| Anulado | Su registro de anulación está aceptado |

El detalle muestra la huella, el registro anterior, el CSV, el código, el error, los intentos y la validación local.

**Validación local.** `LocalValidator` comprueba el XML contra el XSD oficial y las reglas de VAL que no
necesitan a la AEAT: sumas, tipos de IVA, campos según el tipo de factura, formato del NIF y fechas.

- **Con VERI*FACTU apagado** se construye el XML, se valida y solo se guarda el resultado, en una tabla
  aparte. **No hay registro fiscal, huella definitiva, cadena ni QR**: si los hubiera, sería un sistema
  a medias. Por eso en el detalle no aparece la huella.
- Se hace después de confirmar la venta, en la cola. Nunca frena un cobro.
- **Con VERI*FACTU activo** un registro que no cumple el XSD se aparta y avisa, porque la AEAT
  rechazaría **el envío entero** por él.
- Los tickets ya emitidos se pueden validar con un comando, sin modificarlos.

**Declaración responsable (F4).**

> **Hecho** ([actualizar-a-mano.md](../actualizar-a-mano.md) §3). Falta que el asesor apruebe el texto.

- `tpv-publicar` construye y actualiza el taller sin ella; **`tpv-desplegar` la exige para los clientes**
  (firmada, de esa versión y sin borrador).
- Se archiva en `docs/verifactu/declaraciones/` y va al equipo con la versión.
- «Acerca de» muestra la de la versión instalada; en /admin se descarga el PDF firmado.
- Se publica en icorebyte.com ([web-icorebyte.md](web-icorebyte.md)).

---

## 5. Bloque C — parte 4: certificado del cliente

Ya existe la subida, el cifrado con la `APP_KEY` y el acceso solo para admin. Se añade:

- **Al subirlo:** contraseña, clave privada, caducidad y NIF. Si no se puede leer el NIF, no se
  acepta. Cada error dice en castellano qué hacer.
- **«Probar conexión»:** una *consulta* a la AEAT. Comprueba el certificado y el permiso sin enviar facturas.
  Si no hay internet, el certificado se guarda y la conexión queda «sin probar».
- **Nunca sale del equipo:** tests de que no aparece en logs, exportaciones ni errores. En las copias
  viaja doblemente cifrado (`APP_KEY` y age).
- **Avisos** a 60 y 15 días; caducado, aviso rojo fijo. La cola sigue guardando sin enviar. En
  `tpv-estado`, lo mismo.
- Al subir uno nuevo se **reintenta en bloque** lo rechazado por el certificado anterior (F9).
- **`docs/certificado-cliente.md`:** exportarlo desde Windows, Mac y Firefox, y subirlo. Con enlace en /admin.

---

## 6. Bloque D — parte 3: prueba real en el taller

Botón y comando `tpv:verifactu:prueba-completa`. Solo funciona en modo `pruebas`.

| Paso | Qué hace | Resultado esperado |
|---|---|---|
| 1 | Comprobaciones: modo, certificado, NIF, conexión | Correctas |
| 2 | Ticket **F2** | Aceptado |
| 3 | Factura completa **F1** | Aceptado |
| 4 | **Rectificativa** del ticket (R5) | Aceptado |
| 5 | Otro ticket y su **anulación** | Aceptados |
| 6 | Dos tickets **sin internet** | Quedan en cola y no se pierde ninguno |
| 7 | Vuelve la conexión | Se envían con `Incidencia = S` y se aceptan |
| 8 | Registro con **error a propósito**: cuota total que no cuadra (código 1216) | Rechazado. **Cuenta como correcto si se rechaza** |
| 9 | Subsanación del anterior | Aceptado |
| 10 | **Consulta** a la AEAT | Huella, importes y encadenamiento iguales |

- El «sin internet» se simula **dentro de la TPV**: la red y Tailscale no se tocan.
- El error no necesita inventar ningún NIF. Solo esa prueba puede saltarse la validación local.
- Los productos y los importes salen de la carta del taller.
- La espera entre envíos que pide la AEAT se respeta: la prueba tardará **varios minutos** y muestra el avance.
- **Informe** en /admin y en fichero (PDF y JSON): cada registro con estado, código y error, y «X de Y
  correctos». Sin certificado ni contraseñas. Se guardan los anteriores.
- **QR** en pantalla y en papel, con dirección del cotejo de pruebas, para escanearlo con el móvil.
- Guía: `docs/verifactu-prueba-aeat.md`.

La consulta completa (F8) sirve también para la comprobación nocturna de los clientes, que pasa a leer por tramos.

---

## 7. Bloque E — continuar tras restaurar una copia

> **Hecho ya:** la numeración no se repite (`tpv:numeracion`), con o sin VERI*FACTU. En otro
> equipo, el último número de cada serie es obligatorio: sin él, la TPV no arranca. Falta lo que depende de la consulta a la AEAT: la cadena y los duplicados.

1. `tpv-restore` deja la TPV en «restaurada: comprobar VERI*FACTU».
2. La TPV consulta a la AEAT qué constaba después de la copia.
3. Muestra las facturas que faltan y propone el siguiente número de cada serie y el último eslabón de la cadena.
4. Un encargado o soporte lo confirma. Los huecos quedan documentados en un informe.
5. Restaurar en **otro equipo** genera un número de instalación nuevo.

Mientras no se confirme, se avisa, pero ¿se puede vender? Es la **pregunta 9**. Un duplicado con huella
distinta deja de darse por bueno: alarma.

---

## 8. Bloque F — parte 5: fecha de activación y avisos

**Quién la cambia.** Nuevo rol **soporte**: el admin del cliente no lo ve, no lo puede crear ni asignar.
El admin ve la fecha, pero no la edita. Cada cambio queda en auditoría.

**A distancia.** `tpv-verifactu fecha AAAA-MM-DD <equipo...|--todos>`, también desde el Mac:

- Pide confirmación y avisa de que, una vez activado, **no se puede desactivar**.
- Al final, una tabla: aplicada, ya activado, rechazada o **sin conexión**. Los que estaban apagados
  no la reciben: se repite el comando.
- Rechaza fechas pasadas y posteriores al límite legal.

**Avisos** (encargado y admin; nunca camareros ni repartidores):

- Modal a 30, 15, 7 y 1 día. «Recordar mañana» la oculta ese día a ese usuario.
- Si el equipo estaba apagado el día exacto, sale al día siguiente: se usa el tramo, no el día.
- Con todo listo, un aviso informativo una sola vez por usuario.
- El encargado no puede subir el certificado (solo el admin). Su modal dirá «Avisa al administrador» y el
  botón le llevará al acceso de /admin.

**Activación automática:**

- A las 00:00 de la fecha, si la caja está cerrada. Si está abierta, **al hacer ese Z**, para no partir la noche.
- Si a las 06:00 sigue abierta, se activa igualmente.
- Si el equipo estaba apagado, al encenderlo y antes del primer ticket.

**Una contradicción en el encargo.** Dice que sin certificado válido «no se activa y avisa», y también que sin
certificado «los registros se generan y quedan en cola». No pueden ser las dos. Propongo:

| Qué falla | Qué hace |
|---|---|
| Falta el certificado o está caducado | **Se activa.** La venta sigue, los registros quedan en cola, aviso diario fuerte |
| No hay conexión con la AEAT | **Se activa.** Es una incidencia normal y la cola se envía al volver |
| La cadena no es correcta o faltan datos fiscales | **No se activa.** Avisa, y lo vuelve a comprobar cada hora |

**`tpv-estado`:** fecha de activación, certificado (falta, válido hasta o caducado) y pendientes de envío.

**Renunciar.** El botón desaparece de /admin. La ley permite renunciar con efectos de 31 de diciembre (OM 17), así
que el código se conserva, solo para soporte.

**Tests:** avisos por fecha, permisos del campo, activación con y sin Z, equipo apagado, cola sin certificado y
envío al subirlo.

---

## 9. Preguntas

**Para empezar (bloquean el parche):**

1. ¿Hago **ya** el parche del bloque 0? Propongo publicarlo como **1.1.5**, junto con lo que hay en `main`.
2. ¿Algún cliente tiene **VERI*FACTU activo o programado**, o está marcado con Impuesto sobre Sociedades?

**Para las partes 2 a 5:**

3. **Fecha por defecto** de los equipos. Propongo el **lunes 2/10/2028**, cuatro días antes del límite. ¿O prefieres
   activar antes y por tandas?
4. **Contradicción del apartado 8:** ¿te parece bien la tabla?
5. **Taller:** ¿tiene tickets que quieras conservar? Pasarlo a `pruebas` supone empezar con la base de datos vacía.
   ¿Es el mismo PC desde el que publicas? Publicar no cambiaría.
6. **Destinatario de la F1 de prueba:** hace falta un NIF real. Propongo usar **el tuyo** también como
   cliente; si la AEAT no lo admite, necesitaré el de alguien que te dé permiso.
7. **Tu certificado:** ¿es personal (FNMT de persona física) o de representante de una sociedad?
   El NIF del emisor del taller debe ser el mismo.
8. **Soporte:** ¿cuenta con contraseña distinta en cada equipo, creada desde el taller (mi propuesta), o solo
   cambios a distancia, sin cuenta?
9. **Tras restaurar una copia**, sin internet para consultar a la AEAT: ¿dejar vender con un aviso fuerte
   (mi propuesta, para no parar el local) o bloquear hasta comprobarlo?
10. **Declaración responsable:** confirma el código postal y la localidad de firma. ¿Te vale publicarla también
    en icorebyte.com?
11. **Certificado de representante** para clientes: ¿se mantiene la opción o solo el del propio cliente?
    Propongo mantenerla, porque una sociedad puede necesitarla.
