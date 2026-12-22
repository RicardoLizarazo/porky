<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_weeks', function (Blueprint $table) {
            $table->id();

            $table->date('start_date');
            $table->date('end_date');

            // open | closed
            $table->string('status', 20)->default('open');

            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique('start_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_weeks');
    }
};
