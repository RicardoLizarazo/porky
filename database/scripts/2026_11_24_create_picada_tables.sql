-- =====================================================================
-- Picadas a la medida (punto 1)
-- Fecha: 2026-11-24
--
-- Equivale a la migración 2026_11_24_120001_create_picada_tables
-- para servidores donde no se puede ejecutar "php artisan migrate".
--
-- EJECUTAR ANTES de subir el código: el modelo Product lee la columna
-- products.is_picada en todas sus consultas.
--
-- No modifica pedidos existentes. Se puede ejecutar más de una vez.
-- Compatible con MariaDB (producción) y MySQL 8 (local).
-- Ejecutar el script completo de una vez en phpMyAdmin (pestaña SQL).
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: products.is_picada (sólo la primera vez marca las "Picada...")
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'products'
                  AND COLUMN_NAME = 'is_picada');
SET @sql := IF(@existe = 0,
    'ALTER TABLE products ADD COLUMN is_picada TINYINT(1) NOT NULL DEFAULT 0 AFTER allow_manual_price',
    'SELECT ''is_picada ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(@existe = 0,
    'UPDATE products SET is_picada = 1 WHERE name LIKE ''Picada%''',
    'SELECT ''picadas ya marcadas'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 2: Valor unitario de los componentes
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS picada_components (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  inventory_item_id BIGINT UNSIGNED NOT NULL,
  unit_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  reference_quantity DECIMAL(14,4) NOT NULL,
  reference_value DECIMAL(12,2) NOT NULL,
  step DECIMAL(10,4) NOT NULL DEFAULT 1.0000,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY picada_components_inventory_item_id_unique (inventory_item_id),
  KEY picada_components_unit_id_foreign (unit_id),
  CONSTRAINT picada_components_inventory_item_id_foreign FOREIGN KEY (inventory_item_id) REFERENCES inventory_items (id) ON DELETE CASCADE,
  CONSTRAINT picada_components_unit_id_foreign FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------
-- PASO 3: Contenido de cada picada modificada
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_detail_components (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_detail_id BIGINT UNSIGNED NOT NULL,
  inventory_item_id BIGINT UNSIGNED NOT NULL,
  unit_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  base_quantity DECIMAL(14,4) NOT NULL,
  quantity DECIMAL(14,4) NOT NULL,
  unit_value DECIMAL(14,4) DEFAULT NULL,
  replaced_by_item_id BIGINT UNSIGNED DEFAULT NULL,
  replaced_quantity DECIMAL(14,4) DEFAULT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY order_detail_components_detail_item_unique (order_detail_id, inventory_item_id),
  KEY order_detail_components_inventory_item_id_foreign (inventory_item_id),
  KEY order_detail_components_unit_id_foreign (unit_id),
  CONSTRAINT order_detail_components_order_detail_id_foreign FOREIGN KEY (order_detail_id) REFERENCES order_details (id) ON DELETE CASCADE,
  CONSTRAINT order_detail_components_inventory_item_id_foreign FOREIGN KEY (inventory_item_id) REFERENCES inventory_items (id) ON DELETE RESTRICT,
  CONSTRAINT order_detail_components_unit_id_foreign FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------
-- PASO 4: order_details.base_price (precio de carta de la modificada)
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'order_details'
                  AND COLUMN_NAME = 'base_price');
SET @sql := IF(@existe = 0,
    'ALTER TABLE order_details ADD COLUMN base_price DECIMAL(10,2) NULL AFTER price',
    'SELECT ''base_price ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- ---------------------------------------------------------------------
-- PASO 5: Registrar la migración como ejecutada
-- ---------------------------------------------------------------------
INSERT INTO migrations (migration, batch)
SELECT '2026_11_24_120001_create_picada_tables', m.siguiente
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS siguiente FROM migrations) m
WHERE NOT EXISTS (
    SELECT 1 FROM migrations WHERE migration = '2026_11_24_120001_create_picada_tables'
);


-- ---------------------------------------------------------------------
-- VERIFICACIÓN: 30 picadas marcadas aprox., 2 tablas y 1 migración
-- ---------------------------------------------------------------------
SELECT COUNT(*) AS picadas FROM products WHERE is_picada = 1;
SHOW TABLES LIKE '%components';
SELECT migration, batch FROM migrations WHERE migration = '2026_11_24_120001_create_picada_tables';
