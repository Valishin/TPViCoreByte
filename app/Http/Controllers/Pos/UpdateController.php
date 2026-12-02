<?php

namespace App\Http\Controllers\Pos;

use App\Enums\AuthorizationAction;
use App\Http\Controllers\Controller;
use App\Services\Pos\AuthorizationService;
use App\Services\Updates\UpdateStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Actualización pendiente vista desde la caja: el aviso tras el cierre Z, «Instalar
 * ahora» (con «Cancelar pedidos vacíos y actualizar») y «Posponer hasta el próximo
 * cierre» (encargado o admin, o con su autorización). Lo instala el equipo.
 */
class UpdateController extends Controller
{
    public function __construct(private UpdateStatus $status) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->status->forScreen($request->user())]);
    }

    public function install(Request $request): JsonResponse
    {
        $data = $request->validate(['cancelar_vacios' => ['nullable', 'boolean']]);
        abort_unless($this->status->pending(), 409, 'No hay ninguna actualización pendiente.');
        $cancelled = $this->status->requestInstall($request->user(), (bool) ($data['cancelar_vacios'] ?? false));

        return response()->json(['data' => $this->status->forScreen($request->user()) + ['vacios_cancelados' => $cancelled]]);
    }

    public function postpone(Request $request, AuthorizationService $authorization): JsonResponse
    {
        $data = $request->validate(['authorization_token' => ['nullable', 'string']]);
        abort_unless($this->status->pending(), 409, 'No hay ninguna actualización pendiente.');
        $this->status->assertNotInProgress();   // antes de gastar la autorización del encargado
        $manager = $authorization->require(AuthorizationAction::PostponeUpdate, $request->user(), $data['authorization_token'] ?? null, $this->status->lastClose());
        $this->status->requestPostpone($request->user(), $manager);

        return response()->json(['data' => $this->status->forScreen($request->user())]);
    }
}
