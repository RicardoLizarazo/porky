-- =====================================================================
-- Medios de pago para domicilios (punto 2)
-- Fecha: 2026-11-30
--
-- Equivale a la migración 2026_11_30_120001_create_delivery_payment_methods
-- para servidores donde no se puede ejecutar "php artisan migrate".
--
-- EJECUTAR ANTES de subir el código: el modelo Order lee la columna
-- orders.delivery_payment_method_id en todas sus consultas.
--
-- No cambia el texto del medio de pago de ningún pedido: sólo lo enlaza a
-- la nueva tabla. Se puede ejecutar más de una vez.
-- Compatible con MariaDB (producción) y MySQL 8 (local).
-- Ejecutar el script completo de una vez en phpMyAdmin (pestaña SQL).
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: Tabla de medios de pago
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS delivery_payment_methods (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY delivery_payment_methods_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ---------------------------------------------------------------------
-- PASO 2: Medios iniciales y los que ya se usaban en domicilios
-- ---------------------------------------------------------------------
INSERT IGNORE INTO delivery_payment_methods (name, sort_order, is_active, created_at, updated_at) VALUES
  ('Efectivo', 1, 1, NOW(), NOW()),
  ('Nequi', 2, 1, NOW(), NOW()),
  ('Daviplata', 3, 1, NOW(), NOW()),
  ('QR', 4, 1, NOW(), NOW()),
  ('Transferencia', 5, 1, NOW(), NOW());

INSERT IGNORE INTO delivery_payment_methods (name, sort_order, is_active, created_at, updated_at)
SELECT DISTINCT TRIM(payment_method), 10, 1, NOW(), NOW()
FROM orders
WHERE table_id IS NULL AND payment_method IS NOT NULL AND TRIM(payment_method) <> '';


-- ---------------------------------------------------------------------
-- PASO 3: orders.delivery_payment_method_id
-- ---------------------------------------------------------------------
SET @existe := (SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'orders'
                  AND COLUMN_NAME = 'delivery_payment_method_id');
SET @sql := IF(@existe = 0,
    'ALTER TABLE orders ADD COLUMN delivery_payment_method_id BIGINT UNSIGNED NULL AFTER payment_method, ADD CONSTRAINT orders_delivery_payment_method_id_foreign FOREIGN KEY (delivery_payment_method_id) REFERENCES delivery_payment_methods (id) ON DELETE RESTRICT',
    'SELECT ''delivery_payment_method_id ya existe'' AS aviso');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Enlaza los domicilios existentes con su medio de pago (por nombre)
UPDATE orders o
JOIN delivery_payment_methods m ON m.name = TRIM(o.payment_method)
SET o.delivery_payment_method_id = m.id
WHERE o.table_id IS NULL AND o.delivery_payment_method_id IS NULL;


-- ---------------------------------------------------------------------
-- PASO 4: Pagos de cada domicilio (uno o varios medios con su valor)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_delivery_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  delivery_payment_method_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY order_delivery_payments_order_method_unique (order_id, delivery_payment_method_id),
  KEY order_delivery_payments_delivery_payment_method_id_foreign (delivery_payment_method_id),
  CONSTRAINT order_delivery_payments_order_id_foreign FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT order_delivery_payments_delivery_payment_method_id_foreign FOREIGN KEY (delivery_payment_method_id) REFERENCES delivery_payment_methods (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Los domicilios existentes: un solo pago por el total (sólo los que aún no tienen)
INSERT INTO order_delivery_payments (order_id, delivery_payment_method_id, amount, created_at, updated_at)
SELECT o.id, o.delivery_payment_method_id, o.total, NOW(), NOW()
FROM orders o
WHERE o.table_id IS NULL AND o.delivery_payment_method_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM order_delivery_payments p WHERE p.order_id = o.id);


-- ---------------------------------------------------------------------
-- PASO 5: Permisos de la pantalla (a los roles que administran cajas)
-- ---------------------------------------------------------------------
INSERT INTO permissions (name, description, guard_name, created_at, updated_at)
SELECT n.name, n.description, 'sanctum', NOW(), NOW()
FROM (SELECT 'delivery-payment-methods.view' AS name, 'Ver medios de pago de domicilio' AS description
      UNION ALL SELECT 'delivery-payment-methods.create', 'Crear medios de pago de domicilio'
      UNION ALL SELECT 'delivery-payment-methods.edit', 'Editar y desactivar medios de pago de domicilio') n
WHERE NOT EXISTS (SELECT 1 FROM permissions p WHERE p.name = n.name AND p.guard_name = 'sanctum');

INSERT IGNORE INTO role_has_permissions (permission_id, role_id)
SELECT nuevo.id, rp.role_id
FROM permissions nuevo
JOIN permissions base ON base.guard_name = 'sanctum' AND base.name = REPLACE(nuevo.name, 'delivery-payment-methods.', 'cash-registers.')
JOIN role_has_permissions rp ON rp.permission_id = base.id
WHERE nuevo.guard_name = 'sanctum' AND nuevo.name LIKE 'delivery-payment-methods.%';

-- Para que los permisos nuevos se vean sin esperar 24 horas
DELETE FROM cache WHERE `key` LIKE '%spatie.permission.cache%';


-- ---------------------------------------------------------------------
-- PASO 6: Registrar la migración como ejecutada
-- ---------------------------------------------------------------------
INSERT INTO migrations (migration, batch)
SELECT '2026_11_30_120001_create_delivery_payment_methods', m.siguiente
FROM (SELECT COALESCE(MAX(batch), 0) + 1 AS siguiente FROM migrations) m
WHERE NOT EXISTS (
    SELECT 1 FROM migrations WHERE migration = '2026_11_30_120001_create_delivery_payment_methods'
);


-- ---------------------------------------------------------------------
-- VERIFICACIÓN: los medios, cuántos domicilios quedaron enlazados y los
-- que no (deberían ser sólo los que no tenían medio de pago)
-- ---------------------------------------------------------------------
SELECT m.name, m.is_active, COUNT(p.id) AS domicilios, COALESCE(SUM(p.amount), 0) AS valor
FROM delivery_payment_methods m
LEFT JOIN order_delivery_payments p ON p.delivery_payment_method_id = m.id
GROUP BY m.id, m.name, m.is_active
ORDER BY m.sort_order, m.name;

SELECT COUNT(*) AS domicilios_sin_medio
FROM orders o WHERE o.table_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM order_delivery_payments p WHERE p.order_id = o.id);

SELECT r.name AS rol, p.name AS permiso
FROM permissions p
JOIN role_has_permissions rp ON rp.permission_id = p.id
JOIN roles r ON r.id = rp.role_id
WHERE p.name LIKE 'delivery-payment-methods.%';
