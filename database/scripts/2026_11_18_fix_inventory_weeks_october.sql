-- =====================================================================
-- Ajuste de semanas de inventario de octubre
-- Fecha: 2026-11-18
--
-- 1. Cierra la semana 12/10 – 18/10, que quedó abierta sin ningún conteo.
-- 2. Crea, ya cerradas, las semanas 05/10 – 11/10 y 19/10 – 25/10, que no
--    existían, para que el reporte de utilidad semanal pueda consultarlas.
--
-- NO toca stock ni crea movimientos: una semana sin conteo no tiene nada
-- que ajustar. Las semanas con conteo NO se modifican.
-- Se puede ejecutar más de una vez: cada paso revisa si ya se aplicó.
--
-- Ejecutar el script completo de una vez en phpMyAdmin (pestaña SQL).
-- =====================================================================


-- ---------------------------------------------------------------------
-- PASO 1: Respaldo de la tabla de semanas (solo la primera vez)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inventory_weeks_backup_20261118 AS
SELECT * FROM inventory_weeks;


-- ---------------------------------------------------------------------
-- PASO 2: Cerrar la semana 12/10 – 18/10 si sigue abierta y sin conteos
-- ---------------------------------------------------------------------
UPDATE inventory_weeks w
SET w.status = 'closed',
    w.closed_at = NOW(),
    w.notes = TRIM(CONCAT(COALESCE(CONCAT(w.notes, '\n'), ''),
        'Cerrada en ajuste de datos del 18/11/2026. Sin conteo físico: no se ajustó inventario.')),
    w.updated_at = NOW()
WHERE w.start_date = '2026-10-12'
  AND w.status = 'open'
  AND NOT EXISTS (SELECT 1 FROM inventory_week_counts c WHERE c.inventory_week_id = w.id);


-- ---------------------------------------------------------------------
-- PASO 3: Crear las semanas faltantes, ya cerradas
-- ---------------------------------------------------------------------
INSERT INTO inventory_weeks (start_date, end_date, status, closed_at, closed_by, notes, created_at, updated_at)
SELECT s.start_date, s.end_date, 'closed', NOW(), NULL,
       'Semana creada en ajuste de datos del 18/11/2026 para el reporte de utilidad. Sin conteo físico: no se ajustó inventario.',
       NOW(), NOW()
FROM (
    SELECT DATE('2026-10-05') AS start_date, DATE('2026-10-11') AS end_date
    UNION ALL
    SELECT DATE('2026-10-19'), DATE('2026-10-25')
) s
WHERE NOT EXISTS (SELECT 1 FROM inventory_weeks w WHERE w.start_date = s.start_date);


-- ---------------------------------------------------------------------
-- VERIFICACIÓN: las semanas de octubre deben quedar consecutivas y
-- cerradas; las de 05/10, 12/10 y 19/10 con 0 conteos.
-- ---------------------------------------------------------------------
SELECT w.id, w.start_date, w.end_date, w.status, w.closed_at,
       (SELECT COUNT(*) FROM inventory_week_counts c WHERE c.inventory_week_id = w.id) AS conteos,
       LEFT(w.notes, 60) AS nota
FROM inventory_weeks w
ORDER BY w.start_date DESC;


-- ---------------------------------------------------------------------
-- REVERSIÓN (solo si algo salió mal; ejecutar manualmente):
--   DELETE FROM inventory_weeks
--    WHERE start_date IN ('2026-10-05', '2026-10-19')
--      AND id NOT IN (SELECT id FROM inventory_weeks_backup_20261118);
--   UPDATE inventory_weeks w
--     JOIN inventory_weeks_backup_20261118 b ON b.id = w.id
--      SET w.status = b.status, w.closed_at = b.closed_at, w.notes = b.notes
--    WHERE w.start_date = '2026-10-12';
-- Cuando todo esté verificado, se puede borrar el respaldo:
--   DROP TABLE inventory_weeks_backup_20261118;
-- ---------------------------------------------------------------------
