<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajuste de las fotos propias en las tarjetas: encajar (entera) o rellenar (recorta).
        Schema::table('settings', function (Blueprint $table) {
            $table->string('product_image_fit')->default('encajar');
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn('product_image_fit'));
    }
};
