<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medios de pago de los domicilios (punto 2). Equivale al script
 * database/scripts/2026_11_30_create_delivery_payment_methods.sql.
 */
return new class extends Migration
{
    const DEFAULTS = ['Efectivo', 'Nequi', 'Daviplata', 'QR', 'Transferencia'];

    // permiso => [descripción, permiso de cajas cuyos roles lo reciben]
    const PERMISSIONS = [
        'delivery-payment-methods.view' => ['Ver medios de pago de domicilio', 'cash-registers.view'],
        'delivery-payment-methods.create' => ['Crear medios de pago de domicilio', 'cash-registers.create'],
        'delivery-payment-methods.edit' => ['Editar y desactivar medios de pago de domicilio', 'cash-registers.edit'],
    ];

    public function up(): void
    {
        Schema::create('delivery_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Los que ya se venían usando en los domicilios, primero los conocidos
        $used = DB::table('orders')->whereNull('table_id')
            ->whereNotNull('payment_method')->where('payment_method', '<>', '')
            ->distinct()->pluck('payment_method')->map(fn ($n) => trim($n));

        $names = collect(self::DEFAULTS)->merge($used)->unique(fn ($n) => mb_strtolower($n))->values();

        foreach ($names as $i => $name) {
            DB::table('delivery_payment_methods')->insert([
                'name' => $name,
                'sort_order' => $i + 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('delivery_payment_method_id')->nullable()->after('payment_method')
                ->constrained('delivery_payment_methods')->restrictOnDelete();
        });

        DB::statement('UPDATE orders o JOIN delivery_payment_methods m ON m.name = TRIM(o.payment_method)
            SET o.delivery_payment_method_id = m.id WHERE o.table_id IS NULL');

        // Pagos de cada domicilio: puede pagarse con varios medios (mitad en
        // efectivo y mitad por Nequi). orders.payment_method queda como resumen
        // ("Efectivo + Nequi") y delivery_payment_method_id, el de mayor valor.
        Schema::create('order_delivery_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_payment_method_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['order_id', 'delivery_payment_method_id'], 'order_delivery_payments_order_method_unique');
        });

        // Los domicilios existentes: un solo pago por el total
        DB::statement('INSERT INTO order_delivery_payments (order_id, delivery_payment_method_id, amount, created_at, updated_at)
            SELECT o.id, o.delivery_payment_method_id, o.total, NOW(), NOW()
            FROM orders o WHERE o.table_id IS NULL AND o.delivery_payment_method_id IS NOT NULL');

        // Permisos de la pantalla, a los roles que ya administran las cajas
        foreach (self::PERMISSIONS as $name => [$description, $like]) {
            $id = DB::table('permissions')->insertGetId([
                'name' => $name,
                'description' => $description,
                'guard_name' => 'sanctum',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $roles = DB::table('role_has_permissions as rp')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('p.name', $like)
                ->pluck('rp.role_id');

            foreach ($roles as $roleId) {
                DB::table('role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $roleId]);
            }
        }

        Cache::forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        Schema::dropIfExists('order_delivery_payments');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_payment_method_id');
        });

        Schema::dropIfExists('delivery_payment_methods');

        DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->delete();

        Cache::forget(config('permission.cache.key'));
    }
};
