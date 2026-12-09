@php
    /** Avisos de la licencia en /admin (App\Services\License\LicenseStatus). */
    $notices = \App\Services\License\LicenseStatus::notices('admin');
@endphp
@foreach ($notices as $n)
    <div role="alert" style="margin:0 0 1rem;padding:.75rem 1rem;border-radius:.5rem;font-weight:600;{{ $n['level'] === 'danger' ? 'border:2px solid #b91c1c;background:#fee2e2;color:#450a0a' : 'border:2px solid #b45309;background:#fef3c7;color:#451a03' }}">
        ⚠ {{ $n['text'] }}
    </div>
@endforeach
