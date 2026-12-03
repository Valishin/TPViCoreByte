<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Copia restaurada en un equipo que no sabe cuál fue el último número emitido: aviso hasta confirmarlo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->timestamp('numbering_review_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('numbering_review_at'));
    }
};
