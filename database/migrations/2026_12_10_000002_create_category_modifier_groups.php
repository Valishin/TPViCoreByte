<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos de modificadores por categoría (los heredan sus productos) y exclusiones por producto
 * («No aplicar en este producto»). Solo tablas nuevas: la versión anterior las ignora y sigue
 * con las asignaciones producto a producto (los grupos heredados no los vería).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_modifier_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->unique(['category_id', 'modifier_group_id']);
        });

        Schema::create('product_modifier_group_exclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();

            $table->unique(['product_id', 'modifier_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_modifier_group_exclusions');
        Schema::dropIfExists('category_modifier_group');
    }
};
