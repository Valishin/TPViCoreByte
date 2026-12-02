<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retención de las copias (/admin → Copias de seguridad): la misma en el equipo, el disco y el remoto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('backup_keep_daily')->default(7);
            $table->unsignedSmallInteger('backup_keep_weekly')->default(4);
            $table->unsignedSmallInteger('backup_keep_monthly')->default(12);
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['backup_keep_daily', 'backup_keep_weekly', 'backup_keep_monthly']));
    }
};
