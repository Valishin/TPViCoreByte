<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Foto del producto: WebP cuadrado en el disco public (storage/app/public/productos).
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });

        // Cómo se ven las tarjetas de producto en la pantalla de pedido.
        Schema::table('settings', function (Blueprint $table) {
            $table->string('product_card_style')->default('solo_texto');
            $table->boolean('product_images_mobile')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('image_path'));
        Schema::table('settings', fn (Blueprint $t) => $t->dropColumn(['product_card_style', 'product_images_mobile']));
    }
};
