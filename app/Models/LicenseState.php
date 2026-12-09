<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/** La licencia de este equipo (una sola fila). La maneja App\Services\License. */
#[Unguarded]
class LicenseState extends Model
{
    protected $table = 'license_state';

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'secret' => 'encrypted',
            'activated_at' => 'datetime',
            'provisional_since' => 'datetime',
            'last_attempt_at' => 'datetime',
            'last_success_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'last_server_time' => 'datetime',
            'last_local_seen' => 'datetime',
            'clock_back_at' => 'datetime',
            'pending_warnings' => 'array',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }
}
