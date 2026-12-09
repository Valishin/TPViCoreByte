<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Licencia del equipo (una sola fila): la última licencia firmada, el token y el secreto
 * (cifrados con la APP_KEY) y las marcas de hora que impiden ganar días atrasando el reloj.
 * Tabla nueva: la versión anterior no la conoce ni la necesita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_state', function (Blueprint $table) {
            $table->id();
            $table->text('license')->nullable();              // «L1.<datos>.<firma>», tal cual
            $table->unsignedInteger('serie')->default(0);
            $table->text('token')->nullable();                // cifrado
            $table->text('secret')->nullable();               // cifrado (códigos de desbloqueo, fase L5)
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('provisional_since')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->string('last_error_code', 30)->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('last_server_time')->nullable();
            $table->timestamp('last_local_seen')->nullable();
            $table->timestamp('clock_back_at')->nullable();
            $table->integer('clock_skew_s')->nullable();
            $table->json('pending_warnings')->nullable();      // se mandan en la siguiente renovación
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_state');
    }
};
