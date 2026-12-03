<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Textos legales de «Acerca de»: ficheros Markdown de docs/legal, para editarlos sin tocar el
 * código. El aviso «Borrador…» es parte del texto: se quita a mano cuando esté revisado.
 */
final class LegalText
{
    public static function html(string $name): string
    {
        $markdown = (string) @file_get_contents(base_path("docs/legal/{$name}.md"));

        return Str::markdown(Manufacturer::fill($markdown), ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
