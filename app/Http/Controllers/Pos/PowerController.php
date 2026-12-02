<?php

namespace App\Http\Controllers\Pos;

use App\Enums\AuthorizationAction;
use App\Http\Controllers\Controller;
use App\Services\Pos\AuthorizationService;
use App\Services\Updates\PowerService;
use App\Support\LocalRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** «Apagar TPV» / «Reiniciar TPV»: solo desde la caja del propio equipo y con encargado (o su PIN). */
class PowerController extends Controller
{
    public function __construct(private PowerService $power) {}

    public function show(Request $request): JsonResponse
    {
        $local = LocalRequest::fromEquipment($request);
        $data = $this->power->status() + ['local' => $local];
        // Entrando por localhost pero sin reconocerlo: para diagnosticarlo (ver TPV_HOST_GATEWAY).
        if (! $local && in_array(strtolower($request->getHost()), ['localhost', '127.0.0.1'], true)) {
            $data['diagnostico'] = ['ip' => $request->ip(), 'puerta_de_enlace' => LocalRequest::hostGateway()];
        }

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, AuthorizationService $authorization): JsonResponse
    {
        $data = $request->validate([
            'accion' => ['required', 'in:'.implode(',', PowerService::ACTIONS)],
            'authorization_token' => ['nullable', 'string'],
        ]);
        abort_unless(LocalRequest::fromEquipment($request), 403, 'Solo se puede apagar o reiniciar desde la caja del propio equipo.');
        // Antes de gastar la autorización: con una actualización en marcha, no.
        if ($this->power->status()['update_in_progress']) {
            return response()->json(['message' => 'Hay una actualización en marcha; espera a que termine.', 'code' => 'update_in_progress'], 409);
        }
        $manager = $authorization->require(AuthorizationAction::PowerOff, $request->user(), $data['authorization_token'] ?? null);
        $this->power->request($data['accion'], $request->user(), $manager);

        return response()->json(['data' => ['accion' => $data['accion']]]);
    }
}
