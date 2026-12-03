# Declaración responsable en icorebyte.com

Qué hay que añadir en el proyecto de la web. Es una carpeta estática (una página y los PDF firmados): no
lleva rutas, controladores ni base de datos, y no toca nada de lo que ya hay. La web es Laravel con Vue, así
que basta con dejarla en `public/`.

**Solo cuando haya una declaración firmada.** Mientras el texto sea un borrador no se publica nada: el
comando se niega.

## Cada vez que se firma una versión

1. En este proyecto:
   ```bash
   ./vendor/bin/sail artisan tpv:declaracion --web
   ```
   Deja en `dist/web/tpv/declaracion-responsable/` el `index.html` (todas las versiones y el texto de la
   última) y un PDF firmado por versión.
2. Copia esa carpeta en el proyecto de la web como `public/tpv/declaracion-responsable/` y súbela como
   siempre. Las versiones anteriores siguen en la lista: no borres ningún PDF.
3. Comprueba https://icorebyte.com/tpv/declaracion-responsable/ y abre el PDF de la última versión.

## Una sola vez

- **Enlace en el pie** (el componente del layout público, junto a los enlaces legales). Un `<a>` normal, no
  el enlace interno de la SPA, porque la página está fuera de ella:
  ```html
  <a href="/tpv/declaracion-responsable/">Declaración responsable de iCOREBYTE TPV</a>
  ```
- **`sitemap.xml`**, si la web lo tiene:
  ```xml
  <url><loc>https://icorebyte.com/tpv/declaracion-responsable/</loc></url>
  ```
- Comprueba que la web no tiene ya una ruta que empiece por `/tpv`: la carpeta de `public/` iría por delante.

**Lo que queda a la vista de todos:** tu nombre, NIF y dirección. La Orden pide que estén en la declaración.
