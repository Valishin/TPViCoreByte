<?php

namespace App\Console\Commands;

use App\Support\SystemDeclaration;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Throwable;

/** Declaración responsable de cada versión: se prepara en el Mac, se firma y se sube al repositorio (docs/actualizar-a-mano.md). */
#[Signature('tpv:declaracion
    {version? : Versión publicada (1.1.5)}
    {--fecha= : Fecha de firma, AAAA-MM-DD (por defecto, hoy)}
    {--borrador : PDF sin fecha para que lo revise el asesor}
    {--web : Página con todas las firmadas para icorebyte.com, en dist/web}')]
#[Description('Prepara la declaración responsable de una versión, lista para firmar')]
class DeclarationCommand extends Command
{
    public function handle(): int
    {
        if (app()->isProduction()) {
            return $this->refuse('Esto se hace en el Mac, no en un equipo.');
        }
        if ($this->option('web')) {
            return $this->web();
        }
        $version = ltrim((string) $this->argument('version'), 'v');
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            return $this->refuse('Di la versión: tpv:declaracion 1.1.5');
        }
        $template = SystemDeclaration::template();
        if ($this->option('borrador')) {
            $file = config('verifactu.declaration.output_dir')."/declaracion-{$version}-borrador.pdf";
            $this->pdf($file, SystemDeclaration::fill($template, $version), $version, true);
            $this->info("Borrador para el asesor: {$file}");

            return self::SUCCESS;
        }

        $dir = config('verifactu.declaration.signed_dir');
        if (is_file("{$dir}/{$version}.pdf")) {
            return $this->refuse("La {$version} ya tiene su declaración firmada: no se cambia. Si algo está mal, publica otra versión.");
        }
        if (SystemDeclaration::isDraft(str_replace(['{{version}}', '{{fecha}}'], '', $template))) {
            return $this->refuse('El texto sigue siendo un borrador. Cuando el asesor lo apruebe, quita el aviso del principio de docs/verifactu/declaracion-responsable.md.');
        }
        try {
            $date = $this->option('fecha') ? Carbon::createFromFormat('!Y-m-d', $this->option('fecha')) : now();
        } catch (Throwable) {
            $date = null;
        }
        if (! $date || ($this->option('fecha') && $date->format('Y-m-d') !== $this->option('fecha')) || $date->isFuture()) {
            return $this->refuse('Fecha de firma no válida (AAAA-MM-DD, no futura).');
        }
        $markdown = SystemDeclaration::fill($template, $version, $date);
        File::ensureDirectoryExists($dir);
        File::put("{$dir}/{$version}.md", $markdown);
        $this->pdf("{$dir}/{$version}-sin-firmar.pdf", $markdown, $version);
        $this->info("Lista para firmar: {$dir}/{$version}-sin-firmar.pdf");
        $this->line("1. Fírmala con AutoFirma (PAdES) y guárdala al lado como {$version}.pdf");
        $this->line("2. git add docs/verifactu/declaraciones && git commit -m \"Declaración responsable de la {$version}\" && git push");
        $this->line("3. tpv-desplegar ya puede llevar la {$version} a los clientes.");

        return self::SUCCESS;
    }

    private function web(): int
    {
        $dir = config('verifactu.declaration.signed_dir');
        $versions = collect(File::glob("{$dir}/*.md"))->map(fn ($f) => basename($f, '.md'))
            ->filter(fn ($v) => preg_match('/^\d+\.\d+\.\d+$/', $v) && SystemDeclaration::isSignedPdf("{$dir}/{$v}.pdf"))
            ->sort('version_compare')->reverse()->values();
        if ($versions->isEmpty()) {
            return $this->refuse('Todavía no hay ninguna declaración firmada: no hay nada que publicar.');
        }
        $out = config('verifactu.declaration.output_dir').'/web/tpv/declaracion-responsable';
        File::ensureDirectoryExists($out);
        foreach ($versions as $v) {
            File::copy("{$dir}/{$v}.pdf", "{$out}/declaracion-responsable-icorebyte-tpv-{$v}.pdf");
        }
        File::put("{$out}/index.html", view('web.declarations', [
            'versions' => $versions, 'html' => SystemDeclaration::toHtml(File::get("{$dir}/{$versions[0]}.md")),
        ])->render());
        $this->info("Página para la web: {$out} ({$versions->count()} versiones). Cómo subirla: docs/verifactu/web-icorebyte.md");

        return self::SUCCESS;
    }

    private function pdf(string $file, string $markdown, string $version, bool $draft = false): void
    {
        File::ensureDirectoryExists(dirname($file));
        File::put($file, Pdf::loadView('pdf.declaration', ['html' => SystemDeclaration::toHtml($markdown), 'version' => $version, 'draft' => $draft])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output());
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
