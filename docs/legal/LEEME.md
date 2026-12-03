# Textos legales

| Fichero | Dónde se usa |
|---|---|
| `fabricante.md` | «Acerca de» → Fabricante y comercializador |
| `aviso-legal.md` | «Acerca de» → Aviso legal del software |
| `proteccion-datos.md` | «Acerca de» → Protección de datos (con el texto modelo para clientes y empleados) |
| `licencias-terceros.md` | «Acerca de» → Licencias de terceros (la lista de librerías se genera sola) |
| `contrato-clausulas.md` | Solo aquí: borrador de cláusulas para el contrato con el cliente. No va en los equipos |
| `../verifactu/declaracion-responsable.md` | La declaración responsable de cada versión |

- **Se editan como texto** (Markdown) y llegan a los equipos con la siguiente versión.
- **Borrador:** la primera línea de cada uno lo avisa y se ve tal cual en «Acerca de». Cuando el texto esté
  revisado, borra esa línea.
- **Datos del fabricante:** no se escriben aquí. Están en `config/fabricante.php` y se ponen con
  `{{fabricante.nombre}}`, `{{fabricante.marca}}`, `{{fabricante.nif}}`, `{{fabricante.domicilio}}`,
  `{{fabricante.localidad}}`, `{{fabricante.provincia}}`, `{{fabricante.pais}}`, `{{fabricante.telefono}}`,
  `{{fabricante.email}}`, `{{fabricante.web}}`, `{{sistema.nombre}}` y `{{sistema.codigo}}`.
- El aviso legal resume; **manda el contrato**. Si cambias uno, revisa el otro.
