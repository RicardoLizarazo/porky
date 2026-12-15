<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambios por porción en las picadas (2 longanizas: una se cambia y la otra no).
 * Equivale al script database/scripts/2026_12_09_add_picada_portions.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tamaño de la porción que se cambia por separado. Vacío: lo que va por
        // unidades se divide de a una y lo que va por peso no se divide.
        Schema::table('picada_components', function (Blueprint $table) {
            $table->decimal('portion_quantity', 14, 4)->nullable()->after('step');
        });

        DB::statement("UPDATE picada_components pc
            JOIN inventory_items i ON i.id = pc.inventory_item_id
            JOIN units u ON u.id = pc.unit_id
            SET pc.portion_quantity = 280
            WHERE i.name LIKE 'Rellena%' AND u.name = 'Gramo'");

        // Porciones quitadas o cambiadas de un componente que trae varias
        Schema::table('order_detail_components', function (Blueprint $table) {
            $table->json('swaps')->nullable()->after('replaced_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('order_detail_components', fn (Blueprint $table) => $table->dropColumn('swaps'));
        Schema::table('picada_components', fn (Blueprint $table) => $table->dropColumn('portion_quantity'));
    }
};
