<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Equipo que emite con esta base de datos (NumberingMarks::machine): al restaurarla en otro, se pregunta el último número. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->string('numbering_machine', 32)->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('numbering_machine'));
    }
};
