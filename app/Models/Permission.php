<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;
use Illuminate\Support\Str;

class Permission extends SpatiePermission
{
    protected $appends = ['readable_name', 'module_label'];

    /**
     * Nombre en español de cada módulo (coincide con los títulos de las pantallas).
     */
    public const MODULES = [
        'floor_map'             => 'Mapa de Mesas',
        'tables'                => 'Mesas',
        'floors'                => 'Pisos',
        'locations'             => 'Ubicaciones',
        'categories'            => 'Categorías',
        'products'              => 'Productos',
        'product_rules'         => 'Reglas de Productos',
        'orders'                => 'Pedidos',
        'kitchen'               => 'Cocina',
        'kitchen_dispatch'      => 'Despacho de Cocina',
        'cashier'               => 'Caja',
        'cash_registers'        => 'Cajas Registradoras',
        'customers'             => 'Clientes',
        'suppliers'             => 'Proveedores',
        'purchases'             => 'Compras',
        'purchase_returns'      => 'Devoluciones a Proveedor',
        'units'                 => 'Unidades de Medida',
        'inventory_items'       => 'Productos de Inventario',
        'inventory_movements'   => 'Salidas y Ajustes de Inventario',
        'inventory_weeks'       => 'Cierre Semanal de Inventario',
        'inventory_sync_issues' => 'Pendientes de Inventario',
        'production_batches'    => 'Producción por Tanda',
        'despostes'             => 'Desposte',
        'mermas'                => 'Merma / Alistamiento',
        'waste_report'          => 'Informe de Merma',
        'dish_costs'            => 'Costo de Platos',
        'price_history'         => 'Historial de Precios',
        'weekly_profit_report'  => 'Informe Semanal de Rentabilidad',
        'order_type_report'     => 'Rentabilidad por Tipo de Pedido',
        'restaurant_reports'    => 'Reportes Restaurante',
        'reports'               => 'Reportes',
        'routes'                => 'Rutas',
        'audit_logs'            => 'Registros de Auditoría',
        'roles'                 => 'Roles',
        'permissions'           => 'Permisos',
        'users'                 => 'Usuarios',
        'dashboard'             => 'Panel Principal',
        'settings'              => 'Configuración',
    ];

    /**
     * Nombre en español de cada acción genérica (módulo.acción).
     */
    public const ACTIONS = [
        'create'          => 'Crear',
        'edit'            => 'Editar',
        'delete'          => 'Eliminar',
        'view'            => 'Ver',
        'view_all'        => 'Ver Todo',
        'list'            => 'Listar',
        'show'            => 'Mostrar',
        'update'          => 'Actualizar',
        'confirm'         => 'Confirmar',
        'resolve'         => 'Resolver',
        'open'            => 'Abrir',
        'close'           => 'Cerrar',
        'dispatch'        => 'Despachar',
        'import_excel'    => 'Importar desde Excel',
        'export_excel'    => 'Exportar a Excel',
        'export_pdf'      => 'Exportar a PDF',
        'send_pdf'        => 'Enviar PDF',
        'assign'          => 'Asignar',
        'approve'         => 'Aprobar',
        'reject'          => 'Rechazar',
        'filter'          => 'Filtrar',
        'access'          => 'Acceder',
        'manage'          => 'Gestionar',
        'configure'       => 'Configurar',
        'deactivate'      => 'Desactivar',
    ];

    /**
     * Permisos cuyo nombre "módulo.acción" no se traduce bien de forma
     * genérica (acción + módulo) y necesitan una frase propia.
     */
    public const OVERRIDES = [
        'floor_map.open_table'          => 'Abrir Mesas',
        'floor_map.add_product'         => 'Agregar Producto a Mesa de Otro Mesero',
        'floor_map.merge_tables'        => 'Unir Mesas',
        'orders.override'               => 'Gestionar Pedidos de Cualquier Mesero',
        'kitchen_dispatch.view_all'     => 'Ver Despacho de Todas las Estaciones',
        'inventory_sync_issues.resolve' => 'Resolver Pendientes de Inventario',
        'inventory_weeks.close'         => 'Cerrar Semana de Inventario',
        'purchases.confirm'             => 'Confirmar Compras',
        'cashier.charge'                => 'Cobrar Mesas',
        'cashier.dashboard'             => 'Panel de Caja',
        'cashier.pay'                   => 'Registrar Pago',
        'cashier.report'                => 'Reporte de Caja',
        'order_type_report.view'        => 'Rentabilidad por Tipo de Pedido',
        'restaurant_reports.dashboard'  => 'Dashboard Comercial',
        'restaurant_reports.floor'      => 'Ventas por Piso',
        'restaurant_reports.table'      => 'Ventas por Mesa',
        'restaurant_reports.waiter'     => 'Ventas por Mesero',
        'restaurant_reports.cash_closings' => 'Cierres de Caja',
        'reports.products'              => 'Productos Vendidos',
        'reports.customers'             => 'Clientes Frecuentes',
        'reports.delivery'              => 'Domiciliarios',
        'reports.payments'              => 'Métodos de Pago',
        'reports.sales'                 => 'Reporte de Ventas',
        'reports.waiters'               => 'Reporte de Meseros',
        'reports.cash'                  => 'Reporte de Caja',
    ];

    public function getReadableNameAttribute(): string
    {
        $name = $this->name ?? '';

        if (array_key_exists($name, self::OVERRIDES)) {
            return self::OVERRIDES[$name];
        }

        $parts = explode('.', $name);
        $moduleKey = $parts[0] ?? null;
        $actionKey = $parts[1] ?? null;

        if (!$actionKey) {
            return $this->getModuleLabelAttribute();
        }

        $moduleLabel = $this->getModuleLabelAttribute();

        $normalizedAction = Str::of($actionKey)
            ->replace([' ', '-'], '_')
            ->lower()
            ->__toString();

        $actionLabel = self::ACTIONS[$normalizedAction] ?? Str::title(str_replace(['_', '-'], ' ', $actionKey));

        return "{$actionLabel} {$moduleLabel}";
    }

    public function getModuleLabelAttribute(): string
    {
        $name = $this->name ?? '';
        $moduleKey = explode('.', $name)[0] ?? '';

        $normalizedModule = Str::of($moduleKey)
            ->replace([' ', '-'], '_')
            ->lower()
            ->__toString();

        return self::MODULES[$normalizedModule] ?? Str::title(str_replace(['_', '-'], ' ', $moduleKey));
    }
}
