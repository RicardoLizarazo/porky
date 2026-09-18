<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_recipe_ingredients', function (Blueprint $table) {
            $table->id();

            $table->foreignId('output_inventory_item_id')
                ->constrained('inventory_items')
                ->cascadeOnDelete();

            $table->foreignId('ingredient_inventory_item_id')
                ->constrained('inventory_items')
                ->restrictOnDelete();

            $table->foreignId('unit_id')
                ->constrained()
                ->restrictOnDelete();

            // cantidad de esta unidad por 1 unidad base del producto de salida
            $table->decimal('quantity', 14, 4);

            $table->timestamps();

            $table->unique(['output_inventory_item_id', 'ingredient_inventory_item_id'], 'bri_output_ingredient_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_recipe_ingredients');
    }
};
