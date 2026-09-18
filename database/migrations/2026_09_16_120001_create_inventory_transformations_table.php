<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transformations', function (Blueprint $table) {
            $table->id();

            // merma | desposte
            $table->string('type', 20);

            $table->foreignId('source_inventory_item_id')
                ->constrained('inventory_items')
                ->restrictOnDelete();

            $table->decimal('source_quantity', 14, 4);

            // costo promedio del insumo capturado al momento (no depende de que cambie después)
            $table->decimal('source_unit_cost', 14, 4);
            $table->decimal('total_cost', 14, 4);

            $table->foreignId('purchase_id')
                ->nullable()
                ->constrained('purchases')
                ->nullOnDelete();

            // sólo aplica a merma: limpieza | danado | vencido | otro
            $table->string('reason', 30)->nullable();

            $table->date('event_date');
            $table->text('notes')->nullable();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamps();

            $table->index(['source_inventory_item_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transformations');
    }
};
