<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transformation_details', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transformation_id')
                ->constrained('inventory_transformations')
                ->cascadeOnDelete();

            $table->foreignId('output_inventory_item_id');
            $table->foreign('output_inventory_item_id', 'itd_output_item_fk')
                ->references('id')->on('inventory_items')
                ->restrictOnDelete();

            $table->decimal('quantity', 14, 4);

            // valor relativo asignado por el restaurante (peso para el reparto del costo)
            $table->decimal('assigned_value', 14, 4)->default(1);

            $table->decimal('allocated_cost', 14, 4);
            $table->decimal('unit_cost', 14, 4);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transformation_details');
    }
};
