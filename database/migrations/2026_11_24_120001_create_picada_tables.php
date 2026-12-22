<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_picada')->default(false)->after('allow_manual_price');
        });

        DB::table('products')->where('name', 'like', 'Picada%')->update(['is_picada' => true]);

        // Valor unitario de cada componente: reference_quantity (en unit_id)
        // vale reference_value pesos.
        Schema::create('picada_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('reference_quantity', 14, 4);
            $table->decimal('reference_value', 12, 2);
            $table->decimal('step', 10, 4)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Contenido de una picada modificada, por unidad vendida. Una línea de
        // pedido sin filas aquí se vendió con su contenido normal.
        Schema::create('order_detail_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_detail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('base_quantity', 14, 4);
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_value', 14, 4)->nullable();
            $table->unsignedBigInteger('replaced_by_item_id')->nullable();
            $table->decimal('replaced_quantity', 14, 4)->nullable();
            $table->timestamps();

            $table->unique(['order_detail_id', 'inventory_item_id'], 'order_detail_components_detail_item_unique');
        });

        // Precio de carta de una picada modificada; "price" guarda el recalculado.
        Schema::table('order_details', function (Blueprint $table) {
            $table->decimal('base_price', 10, 2)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('order_details', function (Blueprint $table) {
            $table->dropColumn('base_price');
        });

        Schema::dropIfExists('order_detail_components');
        Schema::dropIfExists('picada_components');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_picada');
        });
    }
};
