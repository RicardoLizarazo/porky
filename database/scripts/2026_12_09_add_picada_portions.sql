-- =====================================================================
-- Picadas: cambiar por separado cada longaniza, arepa o porción de rellena
-- Fecha: 2026-12-09
--
-- Equivale a la migración 2026_12_09_120001_add_picada_portions para
-- servidores donde no se puede ejecutar "php artisan migrate".
--
-- Requiere 2026_11_24_create_picada_tables.sql (ya ejecutado).
-- EJECUTAR ANTES de subir el código: al armar una picada se guarda en la
-- columna order_detail_components.swaps.
--
-- No modifica pedidos ni fichas técnicas. Se puede ejecutar más de una vez.
-- Compatible con MariaDB (producción) y MySQL 8 (local).
-- Ejecutar el script completo de una vez en phpMyAdmin (pestaña SQL).
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: Tamaño de la porción de cada componente (rellena = 280 g)
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'picada_components'
                  AND COLUMN_NAME = 'portion_quantity');
SET @sql := IF(@existe = 0,
    'ALTER TABLE picada_components ADD COLUMN portion_quantity DECIMAL(14,4) NULL AFTER step',
    'SELECT ''portion_quantity ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Sólo la primera vez: después se cambia en la pantalla Componentes de picada
SET @sql := IF(@existe = 0,
    'UPDATE picada_components pc JOIN inventory_items i ON i.id = pc.inventory_item_id JOIN units u ON u.id = pc.unit_id SET pc.portion_quantity = 280 WHERE i.name LIKE ''Rellena%'' AND u.name = ''Gramo''',
    'SELECT ''la porción de la rellena no se toca'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 2: Porciones cambiadas en cada picada vendida
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'order_detail_components'
                  AND COLUMN_NAME = 'swaps');
SET @sql := IF(@existe = 0,
    'ALTER TABLE order_detail_components ADD COLUMN swaps JSON NULL AFTER replaced_quantity',
    'SELECT ''swaps ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 3: Registrar la migración como ejecutada
-- ---------------------------------------------------------------------
INSERT INTO migrations (migration, batch)
SELECT '2026_12_09_120001_add_picada_portions', m.siguiente
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS siguiente FROM migrations) m
WHERE NOT EXISTS (
    SELECT 1 FROM migrations WHERE migration = '2026_12_09_120001_add_picada_portions'
);


-- ---------------------------------------------------------------------
-- VERIFICACIÓN
-- 1) La rellena debe aparecer con porción 280.
-- 2) Longaniza, arepa y rellena de cada picada: revisar que la cantidad sea
--    la correcta (si en una ficha se puso dos veces el mismo producto, sólo
--    quedó guardada la última fila).
-- ---------------------------------------------------------------------
SELECT name, reference_quantity, reference_value, portion_quantity
FROM picada_components WHERE portion_quantity IS NOT NULL;

SELECT p.name AS picada, i.name AS producto, r.quantity AS cantidad, u.name AS unidad
FROM recipe_ingredients r
JOIN products p ON p.id = r.product_id AND p.is_picada = 1
JOIN inventory_items i ON i.id = r.inventory_item_id
JOIN units u ON u.id = r.unit_id
WHERE i.name LIKE 'Longaniza%' OR i.name LIKE 'Arepa%' OR i.name LIKE 'Rellena%'
ORDER BY p.name, i.name;
