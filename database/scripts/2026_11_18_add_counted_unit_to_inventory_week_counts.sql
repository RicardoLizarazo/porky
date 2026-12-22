-- =====================================================================
-- Unidad de conteo en el Conteo Semanal
-- Fecha: 2026-11-18
--
-- Equivale a la migración
--   2026_11_18_120001_add_counted_unit_to_inventory_week_counts_table
-- para servidores donde no se puede ejecutar "php artisan migrate".
--
-- Agrega a inventory_week_counts:
--   counted_unit_id        unidad en la que se digitó el conteo (Kg, Libra…)
--   counted_unit_quantity  cantidad tal como se digitó
-- counted_quantity sigue guardando la cantidad en unidad base.
--
-- Solo agrega columnas que admiten NULL: no modifica datos existentes.
-- Se puede ejecutar más de una vez: cada paso revisa si ya se aplicó.
-- Compatible con MariaDB (producción) y MySQL 8 (local).
--
-- Ejecutar el script completo de una vez en phpMyAdmin (pestaña SQL).
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: Columna counted_unit_id
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'inventory_week_counts'
                  AND COLUMN_NAME = 'counted_unit_id');
SET @sql := IF(@existe = 0,
    'ALTER TABLE inventory_week_counts ADD COLUMN counted_unit_id BIGINT UNSIGNED NULL AFTER counted_quantity',
    'SELECT ''counted_unit_id ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 2: Columna counted_unit_quantity
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'inventory_week_counts'
                  AND COLUMN_NAME = 'counted_unit_quantity');
SET @sql := IF(@existe = 0,
    'ALTER TABLE inventory_week_counts ADD COLUMN counted_unit_quantity DECIMAL(14,4) NULL AFTER counted_unit_id',
    'SELECT ''counted_unit_quantity ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 3: Llave foránea hacia units (mismo nombre que crea Laravel)
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'inventory_week_counts'
                  AND CONSTRAINT_NAME = 'inventory_week_counts_counted_unit_id_foreign');
SET @sql := IF(@existe = 0,
    'ALTER TABLE inventory_week_counts ADD CONSTRAINT inventory_week_counts_counted_unit_id_foreign FOREIGN KEY (counted_unit_id) REFERENCES units (id) ON DELETE SET NULL',
    'SELECT ''la llave foránea ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 4: Registrar la migración como ejecutada, para que un futuro
-- "php artisan migrate" no intente aplicarla de nuevo.
-- ---------------------------------------------------------------------
-- (el MAX va en una subconsulta: un MAX() sin filas igual devuelve una
-- fila, y con el NOT EXISTS en el mismo SELECT se insertaría duplicado)
INSERT INTO migrations (migration, batch)
SELECT '2026_11_18_120001_add_counted_unit_to_inventory_week_counts_table', m.siguiente
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS siguiente FROM migrations) m
WHERE NOT EXISTS (
    SELECT 1 FROM migrations
    WHERE migration = '2026_11_18_120001_add_counted_unit_to_inventory_week_counts_table'
);


-- ---------------------------------------------------------------------
-- VERIFICACIÓN: deben aparecer las 2 columnas y 1 fila en migrations
-- ---------------------------------------------------------------------
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'inventory_week_counts'
  AND COLUMN_NAME IN ('counted_unit_id', 'counted_unit_quantity');

SELECT migration, batch FROM migrations
WHERE migration = '2026_11_18_120001_add_counted_unit_to_inventory_week_counts_table';
