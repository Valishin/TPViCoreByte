<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Services\License\LicenseStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Avisos de la licencia para la caja (en modo observar, solo encargados y administradores). */
class LicenseController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return response()->json(['notices' => LicenseStatus::notices('pos', $request->user())]);
    }
}
