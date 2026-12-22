<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_batch_ingredients', function (Blueprint $table) {
            $table->id();

            $table->foreignId('production_batch_id')
                ->constrained('production_batches')
                ->cascadeOnDelete();

            $table->foreignId('ingredient_inventory_item_id');
            $table->foreign('ingredient_inventory_item_id', 'pbi_ingredient_item_fk')
                ->references('id')->on('inventory_items')
                ->restrictOnDelete();

            // consumo congelado en la unidad base del ingrediente
            $table->decimal('quantity_consumed', 14, 4);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('subtotal', 14, 4);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_batch_ingredients');
    }
};
