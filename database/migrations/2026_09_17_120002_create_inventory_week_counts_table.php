<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_week_counts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('inventory_week_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('inventory_item_id')
                ->constrained()
                ->restrictOnDelete();

            // stock que el sistema tenía al momento de capturar el conteo
            $table->decimal('system_quantity', 14, 4);

            // lo que se contó físicamente (nulo hasta que se capture)
            $table->decimal('counted_quantity', 14, 4)->nullable();

            // costo promedio del producto al momento del conteo
            $table->decimal('unit_cost', 14, 4);

            $table->timestamp('counted_at')->nullable();
            $table->foreignId('counted_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(['inventory_week_id', 'inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_week_counts');
    }
};
