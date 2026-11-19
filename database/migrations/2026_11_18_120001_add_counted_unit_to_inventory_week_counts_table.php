<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_week_counts', function (Blueprint $table) {
            // Unidad en la que se digitó el conteo (Kg, Libra, Bulto…) y la
            // cantidad tal como se escribió. counted_quantity sigue siendo la
            // cantidad en unidad base, que es con la que opera el sistema.
            $table->foreignId('counted_unit_id')
                ->nullable()
                ->after('counted_quantity')
                ->constrained('units')
                ->nullOnDelete();

            $table->decimal('counted_unit_quantity', 14, 4)
                ->nullable()
                ->after('counted_unit_id');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_week_counts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('counted_unit_id');
            $table->dropColumn('counted_unit_quantity');
        });
    }
};
