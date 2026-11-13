-- =====================================================================
-- Corrección de pagos duplicados en cash_payments (doble clic en "Cobrar")
-- Fecha: 2026-11-12
--
-- Criterio: se considera duplicado un pago con el mismo pedido, método,
-- monto y sesión de caja que otro, SOLO cuando la suma de pagos del pedido
-- supera el total del pedido. Se conserva el registro con menor id.
-- Así NO se tocan pagos divididos legítimos con el mismo método
-- (ej. pedido 11856: Nequi 96.500 + Nequi 96.500 = total 193.000).
--
-- Compatible con phpMyAdmin: cada ejecución abre una conexión nueva,
-- por eso se usan tablas normales (no TEMPORARY) y el respaldo sirve
-- como mecanismo de reversión en lugar de ROLLBACK.
--
-- Ejecutar cada PASO por separado, en orden.
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: Respaldo completo de la tabla
-- Si da error "la tabla ya existe", NO la borres sin revisar: puede ser
-- el respaldo original. Solo bórrala si aún no se ha ejecutado el PASO 4.
-- ---------------------------------------------------------------------
CREATE TABLE cash_payments_backup_20261112 AS SELECT * FROM cash_payments;


-- ---------------------------------------------------------------------
-- PASO 2: Identificar los duplicados y guardar el detalle
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS cash_payments_dup_20261112;
CREATE TABLE cash_payments_dup_20261112 AS
SELECT cp.id, cp.order_id, cp.payment_method, cp.amount, cp.cash_session_id,
       cp.created_at, o.total AS total_pedido
FROM cash_payments cp
JOIN orders o ON o.id = cp.order_id
JOIN (
    SELECT order_id, payment_method, amount, cash_session_id, MIN(id) AS keep_id
    FROM cash_payments
    GROUP BY order_id, payment_method, amount, cash_session_id
    HAVING COUNT(*) > 1
) d ON  d.order_id        = cp.order_id
    AND d.payment_method  = cp.payment_method
    AND d.amount          = cp.amount
    AND d.cash_session_id = cp.cash_session_id
    AND cp.id            <> d.keep_id
JOIN (
    SELECT order_id, SUM(amount) AS pagado
    FROM cash_payments
    GROUP BY order_id
) s ON s.order_id = cp.order_id
WHERE s.pagado > o.total;


-- ---------------------------------------------------------------------
-- PASO 3: Revisar qué se va a eliminar
-- ---------------------------------------------------------------------
SELECT * FROM cash_payments_dup_20261112 ORDER BY order_id, id;

SELECT COUNT(*)                 AS registros_a_eliminar,
       COUNT(DISTINCT order_id) AS pedidos_afectados,
       SUM(amount)              AS valor_a_descontar
FROM cash_payments_dup_20261112;


-- ---------------------------------------------------------------------
-- PASO 4: Eliminar duplicados
-- ---------------------------------------------------------------------
DELETE cp
FROM cash_payments cp
JOIN cash_payments_dup_20261112 t ON t.id = cp.id;


-- ---------------------------------------------------------------------
-- PASO 5: Verificación
-- Pedidos pagados cuyos pagos aún no cuadran con el total. Debe quedar
-- solo el pedido 16706 (QR 214.000 sobre total 180.000: pago electrónico
-- mayor al total, no es duplicado) o casos similares a revisar a mano.
-- ---------------------------------------------------------------------
SELECT o.id, o.total, SUM(cp.amount) AS pagado
FROM orders o
JOIN cash_payments cp ON cp.order_id = o.id
WHERE o.is_paid = 1
GROUP BY o.id, o.total
HAVING SUM(cp.amount) <> o.total;


-- ---------------------------------------------------------------------
-- REVERSIÓN (solo si algo salió mal): restaura los registros eliminados
-- desde el respaldo, con su mismo id.
-- ---------------------------------------------------------------------
-- INSERT INTO cash_payments
-- SELECT b.* FROM cash_payments_backup_20261112 b
-- JOIN cash_payments_dup_20261112 t ON t.id = b.id
-- LEFT JOIN cash_payments cp ON cp.id = b.id
-- WHERE cp.id IS NULL;


-- ---------------------------------------------------------------------
-- LIMPIEZA (días después, ya validado):
-- ---------------------------------------------------------------------
-- DROP TABLE cash_payments_dup_20261112;
-- DROP TABLE cash_payments_backup_20261112;
