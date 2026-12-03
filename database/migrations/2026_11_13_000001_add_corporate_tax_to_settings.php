<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paso 2 de la puesta en marcha: ¿el titular declara el Impuesto sobre
 * Sociedades? Decidía la fecha de VERI*FACTU; desde la 1.1.5 no se pregunta ni
 * decide nada (solo se ve en tpv-estado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->boolean('corporate_tax')->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('corporate_tax'));
    }
};
