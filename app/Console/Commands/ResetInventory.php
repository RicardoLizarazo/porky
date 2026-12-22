<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResetInventory extends Command
{
    protected $signature = 'inventory:reset {--force : Ejecuta sin pedir confirmación interactiva}';

    protected $description = 'Borra las TRANSACCIONES del módulo de Inventario (compras, movimientos, desposte/merma, tandas, cierres semanales) y pone stock/costo en cero. Conserva catálogo (productos de inventario, unidades, proveedores) y fichas técnicas/de producción.';

    /**
     * Sólo tablas transaccionales. El catálogo (inventory_items,
     * inventory_item_units, units, suppliers) y las fichas de configuración
     * (recipe_ingredients, batch_recipe_ingredients) NO se tocan.
     */
    private array $tables = [
        'inventory_sync_issues',
        'inventory_week_counts',
        'inventory_weeks',
        'production_batch_ingredients',
        'production_batches',
        'inventory_transformation_details',
        'inventory_transformations',
        'inventory_movements',
        'purchase_return_details',
        'purchase_returns',
        'purchase_details',
        'purchases',
        'supplier_inventory_item',
    ];

    public function handle(): int
    {
        $this->warn('Esto va a BORRAR PERMANENTEMENTE las transacciones del módulo de Inventario:');
        $this->line('  - Compras y devoluciones');
        $this->line('  - Movimientos de inventario (kardex)');
        $this->line('  - Desposte y merma');
        $this->line('  - Tandas de producción');
        $this->line('  - Cierres semanales');
        $this->line('  - Stock y costo promedio de cada producto de inventario (quedan en 0)');
        $this->newLine();
        $this->line('NO se tocan: el catálogo (productos de inventario, unidades, proveedores),');
        $this->line('las fichas técnicas de los platos, las fichas de producción por tanda,');
        $this->line('usuarios, roles, mesas, pedidos, caja ni clientes.');
        $this->newLine();

        if (!$this->option('force') && !$this->confirm('¿Ya hiciste un backup de la base de datos y quieres continuar de todas formas?', false)) {
            $this->info('Cancelado. No se tocó nada.');
            return self::FAILURE;
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach ($this->tables as $table) {
                DB::table($table)->truncate();
                $this->line("  Vaciada: {$table}");
            }

            DB::table('inventory_items')->update(['stock' => 0, 'average_cost' => 0]);
            $this->line('  Stock y costo promedio reiniciados en inventory_items');
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->newLine();
        $this->info('Listo. Las transacciones de Inventario quedaron en blanco; el catálogo y las fichas se conservaron tal cual.');

        return self::SUCCESS;
    }
}
