@php
    /** Aviso de /admin: la IP local del equipo ha cambiado (ver App\Support\LanAddress). */
    $notice = \App\Support\LanAddress::changeWarning();
@endphp
@if ($notice)
    <div role="alert" style="margin:0 0 1rem;padding:.75rem 1rem;border-radius:.5rem;border:2px solid #1d4ed8;background:#dbeafe;color:#172554;font-weight:600;display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap">
        <span>ℹ {{ $notice }}</span>
        <form method="POST" action="{{ route('admin.network.ack') }}">
            @csrf
            <button type="submit" style="padding:.4rem .9rem;border-radius:.4rem;background:#1d4ed8;color:#fff;font-weight:700">Entendido</button>
        </form>
    </div>
@endif
