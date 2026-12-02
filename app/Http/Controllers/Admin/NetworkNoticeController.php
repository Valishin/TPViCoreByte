<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\LanAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** «Entendido» en el aviso de /admin de que la IP local del equipo ha cambiado. */
class NetworkNoticeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()?->role?->canAccessBackoffice(), 403);
        LanAddress::acknowledge();

        return redirect()->back();
    }
}
