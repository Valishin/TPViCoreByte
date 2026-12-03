# VERI*FACTU — auditoría de cumplimiento

Fecha: **3 de diciembre de 2026**. Código revisado: `a70ebb1` (posterior a la versión 1.1.4).
Es una revisión técnica propia contra los textos oficiales, **no un dictamen legal**. Las dudas de
interpretación están en el apartado 7. El plan para las partes 2 a 5 está en
[verifactu/plan-partes-2-a-5.md](verifactu/plan-partes-2-a-5.md).

Citas: **RRSIF** = reglamento del RD 1007/2023 · **OM** = Orden HAC/1177/2024 · **ROF** = RD 1619/2012 ·
**VAL** = Validaciones y errores · **SW** = Descripción de los servicios web · **FAQ** = Aclaraciones a
desarrolladores. Salvo otra indicación, las clases están en `app/Services/Verifactu/`.

Estados: **✓ cumple** · **⚠ parcial** · **✗ falta** · **— no aplica**.

---

> **Al día:** F1 (fechas antiguas y bloqueo) queda resuelto en la **1.1.5**; de F5, el
> entorno ya depende del tipo de instalación y se guarda en cada registro. **F2** (registros atascados
> tras un apagón) está resuelto: vuelven solos a la cola. De **F3**, los números ya no se repiten al
> restaurar una copia; falta continuar la cadena desde la AEAT y comparar los duplicados. **F4** (declaración responsable):
> cada versión lleva la suya, firmada, y `tpv-desplegar` la exige para los clientes; falta que el asesor
> apruebe el texto. El resto del documento
> describe el código de antes.

## 1. Resumen

- **La parte central está bien**: registros de alta y anulación, huella encadenada, QR, tipos de
  factura, subsanación, control de flujo e inmutabilidad. Los 83 tests de VERI*FACTU pasan.
- **Nunca se ha comprobado contra la AEAT**: no hay constancia en el proyecto de un envío real, ni
  siquiera al entorno de pruebas. La parte 3 lo resuelve.
- **El aplazamiento ya está en el BOE**, no está pendiente (apartado 2).
- **Hay un problema urgente (F1)**: el programa conserva las fechas antiguas y **deja de emitir tickets**
  al llegar. Afecta desde la versión 1.1.0: el **1/1/2027** a los equipos marcados con Impuesto sobre
  Sociedades y el **1/7/2027** al resto, si no tienen certificado válido y VERI*FACTU activo.
- **Antes de activar en un cliente** hay que resolver F2 a F5: envíos interrumpidos, restauración de
  copias, declaración responsable y separación entre pruebas y producción.

---

## 2. Plazos: qué dice el BOE

| Norma | Qué dice |
|---|---|
| [Real Decreto-ley 43/2026](https://www.boe.es/buscar/doc.php?id=BOE-A-2026-24701), de 24 de noviembre (BOE 25/11/2026), disposición final primera | Reescribe la disposición final cuarta del RD 1007/2023. **Un solo plazo para todos los obligados** del artículo 3.1: desaparece la diferencia entre Sociedades y el resto. Remite al plazo de la factura electrónica (RD 238/2026, disposición final cuarta, 1.b). |
| [RD 238/2026](https://www.boe.es/buscar/doc.php?id=BOE-A-2026-7295) y [Orden HAC/1028/2026](https://www.boe.es/buscar/doc.php?id=BOE-A-2026-20587) (BOE 5/10/2026) | 24 meses desde la entrada en vigor de la orden. |
| [Nota de la AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/nota-informativa-ampliacion-plazo-adaptacion-facturacion.html) | Concreta la fecha: sistemas adaptados **antes del 6 de octubre de 2028**. |

- **Los productores no tienen aplazamiento.** Desde el **29/07/2025** solo podemos ofrecer productos
  adaptados (disposición final cuarta del RD 1007/2023; FAQ 1). Por eso hay que estar conformes ya.
- Es un real decreto-ley: el Congreso tiene que convalidarlo. No he comprobado si ya lo ha hecho.
- Hasta la fecha se puede usar VERI*FACTU voluntariamente, con plena validez (FAQ 2).

---

## 3. Versiones de los documentos y esquemas

Comprobado el 03/12/2026 comparando las huellas de los ficheros publicados con las de
`docs/verifactu/oficial/`.

| Documento | La nuestra | Vigente | Estado |
|---|---|---|---|
| Descripción de los servicios web | 1.0.3 (28/07/2025) | la misma | ✓ |
| Especificaciones de la huella | 0.1.2 (27/08/2024) | la misma | ✓ |
| Código QR y servicio de cotejo | 0.5.0 (10/12/2025) | la misma | ✓ |
| Validaciones y errores | 1.2.2 (08/04/2026) | la misma | ✓ |
| Diseños de registro | 1.0 (28/10/2024) | la misma | ✓ |
| Aclaraciones a desarrolladores (FAQ) | 1.3 (04/12/2025) | la misma (cita aún los plazos antiguos) | ✓ |
| XSD, WSDL y `errores.properties` | `tikeV1.0` | los mismos que hay hoy en `prewww2` | ✓ |
| Orden HAC/1177/2024 | consolidada | sin modificaciones | ✓ |
| RD 1619/2012 (facturación) | consolidado (31/03/2026) | el mismo | ✓ |
| **RD 1007/2023** | consolidado a 03/12/2025 | **consolidado a 25/11/2026** | ⚠ actualizar |
| **Ejemplos de declaración responsable** | los del portal (17/06/2025) | **la Sede publica la V0.5.1** | ⚠ actualizar |
| **FAQ de la Sede electrónica** | sin copia | actualizada el 27/11/2026 | ⚠ guardar copia |
| Firma XAdES, `EventosSIF.xsd`, validación de no VERI*FACTU | no descargados | — | — solo modalidad no VERI*FACTU |

No hay esquemas más nuevos: **no hay que cambiar el formato de los registros**.

---

## 4. Requisitos

### 4.1 Registros, huella y cadena

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Registro de alta simultáneo a la factura (RRSIF 9 y 10) | `FiscalRecordGenerator::alta()`, en la misma transacción que el ticket (`TicketIssuer`, `RectificationService`, `InvoiceExchanger`). Si falla uno, no se guarda ninguno | ✓ |
| Registro de anulación (RRSIF 11) | `AnnulmentService` → `FiscalRecordGenerator::anulacion()` | ✓ |
| Contenido y formato del XML (OM 10 y 11; XSD) | `RecordBuilder`. Los tests lo validan contra los XSD | ✓ |
| Huella SHA-256 (OM 13) | `Fingerprint`, con los ejemplos oficiales en `VerifactuFingerprintTest` | ✓ |
| Encadenamiento con el registro anterior (OM 7) | Una sola cadena. `verifactu_chain` se bloquea al generar cada registro | ✓ |
| Primer registro (`PrimerRegistro = S`) | `RecordBuilder`. Un índice único impide dos primeros | ✓ |
| Comprobar el último eslabón antes de generar (OM 7) | `FiscalRecordGenerator::checkPrevious()`: huella, enlace y fecha. Avisa y no para la venta | ✓ |
| Comprobar la cadena completa | `ChainVerifier`, cada noche y con un botón. No detecta si faltan registros al final y carga todos en memoria (F8) | ⚠ |
| Cadena al restaurar una copia **en el mismo equipo** | Sigue desde el último registro **de la copia**. Lo emitido después se pierde y sus números se repiten (F3) | ✗ |
| Cadena y número de instalación al restaurar **en otro equipo** | Las claves de la copia traen el número de instalación antiguo. Debe ser nuevo (FAQ 4) (F3) | ✗ |

### 4.2 QR tributario y leyenda

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Contenido: NIF, número, fecha e importe (OM 21) | `TaxQr`, usando el registro ya guardado | ✓ |
| Tamaño entre 30 × 30 y 40 × 40 mm, corrección M, margen de 2 mm | `TaxQr`: 35 mm de objetivo. Hay tests del tamaño en 58 y 80 mm | ✓ |
| Posición: al principio, con «QR tributario:» encima | Plantillas de ticket y de factura PDF | ✓ |
| Leyenda «VERI*FACTU» debajo | Ticket, factura, rectificativa y PDF, solo si el documento tiene registro | ✓ |
| Documentos sin registro | No llevan QR ni leyenda | ✓ |
| URL según el entorno del registro | Usa el entorno **configurado ahora**: si cambia, una reimpresión antigua apuntaría al sitio equivocado (F5) | ⚠ |
| Lectura real con el móvil | Pendiente de la prueba de la parte 3 | ⚠ |

### 4.3 Tipos de factura, rectificación, sustitución, subsanación y anulación

| Caso | Cómo lo cumplimos | Estado |
|---|---|---|
| **F1** factura completa | `RecordBuilder`, con destinatario obligatorio | ✓ |
| **F2** simplificada (ticket) | Sin destinatario, como exige VAL | ✓ |
| **F3** factura que sustituye a un ticket | `InvoiceExchanger`, con `FacturasSustituidas` | ✓ |
| **R1–R4** rectificativas de factura completa | `RectificationService`. El tipo sale del motivo. Falta que el asesor confirme el criterio | ✓ |
| **R5** rectificativa de ticket | `RectificationService`, por diferencias o por sustitución | ✓ |
| Rectificar una F3 | Rectificativa del ticket y nueva factura de canje (FAQ 27) | ✓ |
| Subsanación (`Subsanacion`, `RechazoPrevio`) | `CorrectionService` y /admin → VERI*FACTU. El XML original no cambia | ✓ |
| Anulación de una factura sin registro previo | `SinRegistroPrevio = S` | ✓ |
| Anular o rectificar | `NotDeliveredPolicy`: se anula si no hubo venta; se rectifica si la hubo. Falta que el asesor lo confirme | ✓ |

### 4.4 Modalidad: VERI*FACTU y no VERI*FACTU

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Modalidad VERI*FACTU (RRSIF 15 y 16) | Es la única. Se declara `TipoUsoPosibleSoloVerifactu = S` | ✓ |
| Firma electrónica de los registros | No se exige en VERI*FACTU (RRSIF 16.3) | — |
| Registro de eventos y su exportación (OM 9) | No se exige en VERI*FACTU (OM 3) | — |
| Conservación y accesibilidad en modalidad no VERI*FACTU | No implementada, a propósito | — |
| Coherencia entre «solo VERI*FACTU = S» y venderlo apagado | La FAQ 3 admite un «paquete de productos», pero exige elegirlo al instalar y **prohíbe alternar** («uso dinámico»). Hoy se activa desde /admin (F6) | ⚠ duda legal 1 |
| Mantener la opción hasta el 31 de diciembre (RRSIF 16.5; OM 17) | «Renunciar» envía `FechaFinVeriFactu`. Está al alcance del admin del cliente y contradice la parte 5 | ⚠ |

Si hiciera falta la modalidad no VERI*FACTU, habría que añadir la firma XAdES de cada registro, el
registro de eventos firmado y encadenado, su resumen periódico, la exportación y la respuesta a
requerimientos. Estimación: **20–30 jornadas**. No la recomiendo: con la modalidad VERI*FACTU se cumple.

### 4.5 Remisión a la AEAT

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Certificado cualificado, TLS mutuo | `CertificateStore` y `AeatClient`. La clave solo se descifra en memoria | ✓ |
| Certificado del propio obligado o de un representante | Los dos modos. Si el NIF **no se puede leer** en el certificado, no se compara con el del local (F10) | ⚠ |
| Control de flujo: 60 s al principio y después lo que diga cada respuesta (OM 16.2) | `VerifactuSender::secondsToWait()` | ✓ |
| Máximo de 1.000 registros por envío, en orden | `VerifactuSender::batch()` | ✓ |
| Cola sin internet | El registro queda pendiente y la venta sigue | ✓ |
| Reintentos, al menos cada hora (OM 16.4) | `tpv:verifactu:send`, cada minuto | ✓ |
| Marca `Incidencia = S` en lo retrasado | `technicalFailure()` y `FiscalRecordGenerator` | ✓ |
| Aviso de registros pendientes desde el primer momento (OM 16.4) | `VerifactuStatus`, en caja y /admin. No cubre los atascados de F2 | ⚠ |
| Apagón entre el envío y la respuesta | El registro se marca «enviado» antes de enviarse y **nada lo devuelve a la cola** (F2) | ✗ |
| Se guardan la petición, la respuesta y el CSV | `verifactu_submissions` | ✓ |

**Qué se hace con cada respuesta:**

| Respuesta | Qué hace hoy | Estado |
|---|---|---|
| Correcto | Aceptado, con fecha y CSV del envío | ✓ |
| Aceptado con errores | Queda «por subsanar», salvo los errores que VAL exime (2004 y 2009). /admin ofrece «Subsanar» | ✓ |
| Incorrecto (rechazado) | Queda rechazado, con su código. /admin ofrece «Subsanar» con `RechazoPrevio` | ✓ |
| Duplicado (3000) ya aceptado | Se da por aceptado **sin comprobar que sea el mismo registro** (F3) | ⚠ |
| Duplicado de uno anulado | Rechazado y con alarma | ✓ |
| Error del servidor o sin respuesta | Vuelve a la cola con incidencia | ✓ |
| Rechazo del envío completo (NIF o certificado sin permiso…) | Todo el lote queda en error y hay que reintentar **uno a uno** (F9) | ⚠ |

### 4.6 Integridad, conservación y exportación

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Inalterabilidad (RRSIF 8; OM 6) | `tickets` y `fiscal_records` no se pueden cambiar ni borrar: modelo y *trigger* de PostgreSQL | ✓ |
| Trazabilidad | Cadena, envíos con petición y respuesta, y `audit_logs` de solo inserción. No se apuntan el certificado, la activación, la renuncia ni el cambio de NIF (F11) | ⚠ |
| Conservación | Los registros no se borran nunca. Copias diarias y tras cada Z, cifradas con age | ✓ |
| Exportación de los registros | `FiscalExportService`: `registros_verifactu.csv` y `.xml`. Funciona también en modo solo consulta | ✓ |
| Exportación de eventos | No hay registro de eventos en VERI*FACTU | — |
| Contraste con la AEAT | `Reconciler` compara qué facturas constan y su estado. **No compara huellas, importes ni cadena** (F8) | ⚠ |
| Validar cada registro antes de enviarlo | Solo en los tests. En los equipos no se valida contra el XSD ni las reglas de VAL (F7) | ✗ |

### 4.7 Declaración responsable del productor

| Requisito (RRSIF 13; OM 15) | Cómo lo cumplimos | Estado |
|---|---|---|
| Visible dentro del sistema | «Acerca de», en la caja y en /admin (`SystemDeclaration`) | ✓ |
| Contenido: nombre, código, versión, componentes, productor, NIF, dirección… (OM 15.1) y anexo (otros contactos y webs) | `docs/verifactu/declaracion-responsable.md`; los datos del productor salen de `config/fabricante.php` | ⚠ completo, pero borrador hasta que lo revise el asesor |
| Versión concreta | Sale de `APP_VERSION`, la misma de `tpv-publicar` y la que va en cada registro | ✓ |
| Fecha y lugar de firma | Los pone `tpv:declaracion X.Y.Z` al preparar la de cada versión | ✓ |
| **Cada versión publicada lleva la suya**, por pequeño que sea el cambio (FAQ de la Sede) | `tpv-desplegar` no instala una versión en un cliente sin su declaración firmada | ✓ (falta firmar la primera) |
| Disponible también fuera del programa (PDF, papel o web) | PDF desde «Acerca de»; página para icorebyte.com en `docs/verifactu/web-icorebyte.md` | ⚠ falta publicar la web |
| El productor conserva las de todas las versiones | `docs/verifactu/declaraciones/` en git; en el equipo, el histórico de las instaladas en «Acerca de» | ✓ |
| Solo en sistemas que cumplen (FAQ 3) | Se muestra también con VERI*FACTU apagado | ⚠ duda legal 1 |

### 4.8 Numeración, fechas, NIF e IVA

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Series y numeración correlativa (ROF 6) | Serie + año + contador bloqueado (`TicketNumberService`). Series propias para rectificativas y facturas | ✓ |
| Continuidad desde Doscar | `SeriesStartService`: primer número por serie. Se bloquea en cuanto hay documentos y queda en auditoría | ✓ |
| Fecha y hora con huso | Hora de Madrid con desfase. Se avisa si el registro anterior es posterior a la hora del equipo | ✓ |
| NIF del emisor | Se valida y se copia en cada ticket. Nada impide cambiarlo con la cadena empezada: los registros pendientes se rechazarían (error 1108) (F11) | ⚠ |
| NIF del destinatario | NIF, NIF-IVA, pasaporte y «no censado». **Solo se comprueba el formato**; el censo lo comprueba la AEAT (error 1110 o 2001) | ✓ |
| Desglose de IVA | Por tipo, a partir del IVA copiado en el ticket. Cuadra en céntimos | ✓ |
| Régimen de IVA (general o simplificado) | Se elige en /admin. Falta que el asesor lo confirme | ✓ |

### 4.9 Entidades ficticias

La DGT, en la consulta **V1042-26** (13/05/2026), no admite entidades ficticias en un sistema en
producción, aunque sus facturas no tengan validez. Solo las acepta en un entorno de pruebas. La FAQ 11 va en la
misma línea: una factura «de prueba» en producción es una factura real. He leído
[este](https://www.iberley.es/noticias/la-dgt-veta-entidades-prueba-produccion-veri-factu-37138) y
[este resumen](https://www.fiscal-impuestos.com/sistema-verifactu-programa-facturacion-clientes-crear-entidades-ficticias-pruebas),
**no el texto original**.

| Requisito | Cómo lo cumplimos | Estado |
|---|---|---|
| Datos de demostración fuera de los clientes | Solo se cargan en modo `demo`. Un cliente no se puede convertir en demo, y pasar de demo a cliente borra todo | ✓ |
| La demo nunca envía | `InstallMode::isDemo()` impide activar VERI*FACTU | ✓ |
| Nada ficticio en un equipo real | `tpv:verifactu:test-send` crea tickets inventados y **se puede ejecutar en un cliente**. Van a pruebas, pero debe limitarse (F5) | ✗ |
| Instalación de pruebas diferenciada | No existe: solo hay `cliente` y `demo` (F5) | ✗ |

---

## 5. Activar VERI*FACTU en un equipo que ya tiene tickets

1. Los tickets anteriores **no cambian**: no se les crea registro, ni QR, ni leyenda. Se siguen
   pudiendo consultar, reimprimir y exportar.
2. El primer documento posterior abre la cadena (`PrimerRegistro = S`). **La numeración continúa.**
3. Rectificar un ticket anterior genera un R5 que lo cita por número y fecha. ✓
4. Anular un ticket anterior genera una anulación con `SinRegistroPrevio = S`. ✓
5. Canjear un ticket anterior por factura genera una F3 normal. ✓

**Estado: ✓**, con dos mejoras previstas en la parte 5: hoy se activa a una hora fija, que puede caer en
mitad del servicio, y solo comprueba el certificado, no la conexión ni la cadena.

---

## 6. Lo que falta, por importancia

Estimaciones orientativas en jornadas de trabajo, con tests y documentación.

| # | Qué falta | Por qué importa | Estim. | Parte |
|---|---|---|---|---|
| **F1** | **Fechas antiguas y bloqueo de emisión.** `config/verifactu.php` y `EmissionGuard` | **Un cliente podría no poder vender el 1/1/2027.** Además, un equipo «programado» para esa fecha se activaría solo. Los avisos ya salen en caja desde ayer en los marcados con Sociedades | 0,5 | **Parche urgente, antes del 31/12/2026** |
| **F2** | Registros atascados en «enviado» tras un apagón | Nunca llegarían a la AEAT y nadie se enteraría | 0,5 | Antes de la 3 |
| **F3** | Restauración de copias: reconstruir numeración y cadena desde la AEAT, número de instalación nuevo en otro equipo y comparar los duplicados | Números repetidos con importes distintos. Hoy el duplicado **se da por bueno** y la factura nueva no llega a Hacienda | 3 | Con la 3 |
| **F4** | Declaración responsable firmada, por versión y fuera del programa; `tpv-publicar` la exige y la archiva | Obligación nuestra, vigente desde el 29/07/2025. Todo lo publicado (1.1.0–1.1.4) va sin firmar | 1 | Con la 2 |
| **F5** | Instalación `pruebas`, entorno guardado en cada registro, imposible mezclar; quitar lo ficticio de los clientes | Hoy el admin de un cliente puede elegir «pruebas» y sus tickets no llegarían a Hacienda | 2 | 3 |
| **F6** | Encaje legal de «apagado hasta la fecha» y quitar el interruptor al cliente | Riesgo de «uso dinámico» | 0,5 | 5 (y asesor) |
| **F7** | Validación local (XSD y reglas) en todos los equipos, también con VERI*FACTU apagado | Encontrar los errores antes de que sea obligatorio | 2 | 2 |
| **F8** | Contraste completo con la AEAT (huella, importe, cadena) y comprobación por tramos | Una diferencia no se detectaría. Con años de registros, la comprobación nocturna puede quedarse sin memoria (256 MB) | 1 | 3 |
| **F9** | Reintentar en bloque tras un rechazo del envío completo | Tras arreglar un certificado habría que reintentar uno a uno | 0,5 | 4 |
| **F10** | Certificado: probar conexión, exigir el NIF, avisos a 60 y 15 días | Errores que hoy se descubren al enviar | 1,5 | 4 |
| **F11** | Auditoría de certificado, activación y cambios del emisor; bloquear el cambio de NIF con la cadena empezada | Trazabilidad | 0,5 | 4 y 5 |
| **F12** | Actualizar las copias oficiales y `LEEME.md` | Mantener la referencia al día | 0,25 | Con el parche |

**Total de carencias: unas 13 jornadas**, incluidas en gran parte en las partes 2 a 5.

### Cómo saber si un equipo está afectado por F1

En cada cliente, **/admin → VERI*FACTU → Estado**:

- «Obligatorio desde el 01/01/2027» y «No activo»: **dejaría de emitir ese día**.
- «Programado · Se activará el 01/01/2027»: se activaría solo, en el entorno que se eligiera. Sin
  certificado válido, además, dejaría de emitir.
- «Obligatorio desde el 01/07/2027»: lo mismo, seis meses después.

---

## 7. Dudas legales para el asesor

Las cuatro primeras que ya teníamos siguen abiertas en [verifactu/dudas-asesor.md](verifactu/dudas-asesor.md):
régimen de IVA, tipos R1–R4, domicilios no entregados y cambio de equipo o restauración. Se añaden, por
importancia:

1. **Producto adaptado, pero apagado.** Desde el 29/07/2025 solo podemos ofrecer sistemas adaptados. ¿Es
   válido instalar hoy a un cliente nuevo la TPV con VERI*FACTU apagado hasta su fecha? ¿Se puede
   mantener «solo VERI*FACTU = S», y mostrar la declaración, mientras está apagado? (FAQ 1 y 3)
2. **Versiones ya instaladas sin declaración firmada** (1.1.0–1.1.4). ¿Basta con actualizar a una que la
   lleve, o hay que emitir también las anteriores?
3. **Llegada la fecha sin certificado.** Queremos no bloquear la venta: se generan los registros, se
   imprimen con QR y quedan en cola. ¿Se considera una incidencia admisible (OM 16.4)? ¿Cuánto tiempo?
   ¿Qué responsabilidad tenemos como productor?
4. **Copia restaurada con facturas perdidas.** Recuperar de la AEAT número, fecha e importe y continuar
   la numeración: ¿es suficiente? ¿Cómo se documenta la pérdida del detalle?
5. **Instalaciones de demostración** (ferias, prospectos) con datos inventados, sin envío y separadas de
   los clientes: ¿son compatibles con la V1042-26?
6. **Taller con mi NIF real en el entorno de pruebas.** ¿Confirma que esos documentos no tienen efectos
   fiscales y no hay que incluirlos en la contabilidad?
7. **Activación voluntaria anticipada.** Si un cliente activa antes de octubre de 2028, ¿puede renunciar
   con efectos del 31 de diciembre sin otra modalidad en el programa?
8. **Envío en nombre del cliente** con nuestro certificado: ¿hace falta apoderamiento o colaboración
   social, y nos conviene?
9. **RDL 43/2026:** convalidación y confirmación de la fecha (antes del 6/10/2028) para todos.

---

## 8. Fuentes

- Normas y nota de la AEAT: enlaces del apartado 2. [RD 1007/2023](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840) ·
  [Orden HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138) ·
  [RD 1619/2012](https://www.boe.es/buscar/act.php?id=BOE-A-2012-14696).
- Documentos técnicos, con versión, origen y huella: [verifactu/oficial/LEEME.md](verifactu/oficial/LEEME.md).
- Decisiones de diseño y citas de cada campo: [verifactu/PLAN.md](verifactu/PLAN.md).
