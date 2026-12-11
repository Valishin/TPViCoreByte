<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Support\AboutInfo;
use App\Support\Changelog;
use App\Support\LegalText;
use App\Support\SystemDeclaration;
use App\Support\ThirdPartyLicenses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** «Acerca de» (RRSIF 13.2; OM 15.3). Para todo el personal, también los repartidores; solo lectura. */
class AboutController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(AboutInfo::data());
    }

    /** Novedades de la versión instalada y de las anteriores (resources/changelog/changelog.json, sin internet). */
    public function news(): JsonResponse
    {
        return response()->json(Changelog::forInstalled());
    }

    /** PDF de la declaración responsable: la de la versión instalada o una anterior de este equipo. */
    public function declaration(Request $request, ?string $version = null): Response
    {
        $pdf = SystemDeclaration::pdf($version);
        abort_if($pdf === null, 404, 'Este equipo no tiene la declaración de esa versión.');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('descargar') ? 'attachment' : 'inline').'; filename="'.SystemDeclaration::filename($version).'"',
        ]);
    }

    public function licenses(): JsonResponse
    {
        return response()->json(['html' => LegalText::html('licencias-terceros'), 'packages' => ThirdPartyLicenses::all()]);
    }

    public function license(Request $request): JsonResponse
    {
        $text = ThirdPartyLicenses::text((string) $request->query('type'), (string) $request->query('name'));
        abort_if($text === null, 404, 'Esa librería no está en esta versión.');

        return response()->json(['text' => $text]);
    }
}
