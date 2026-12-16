-- Ejecutar en la base de VUT antes de subir el código.
-- Agrega solo las columnas de firma que falten. Es seguro volver a ejecutarlo.
SELECT GROUP_CONCAT(CONCAT('ADD COLUMN `', faltantes.nombre, '` ', faltantes.definicion)
                    ORDER BY faltantes.orden SEPARATOR ', ')
INTO @vut_columnas_firma
FROM (
    SELECT 1 AS orden, 'firma_recibido' AS nombre, 'LONGTEXT NULL' AS definicion
    UNION ALL SELECT 2, 'firma_recibido_nombre', 'VARCHAR(150) NULL'
    UNION ALL SELECT 3, 'firma_recibido_fecha', 'DATETIME NULL'
    UNION ALL SELECT 4, 'firma_recibido_observaciones', 'TEXT NULL'
) AS faltantes
WHERE NOT EXISTS (
    SELECT 1
    FROM INFORMATION_SCHEMA.COLUMNS AS c
    WHERE c.TABLE_SCHEMA = DATABASE()
      AND c.TABLE_NAME = 'solicitudes'
      AND c.COLUMN_NAME = faltantes.nombre
);

SET @vut_sql_firma = IF(@vut_columnas_firma IS NULL,
    'SELECT ''Las columnas de firma de VUT ya existen'' AS resultado',
    CONCAT('ALTER TABLE `solicitudes` ', @vut_columnas_firma));
PREPARE vut_firma FROM @vut_sql_firma;
EXECUTE vut_firma;
DEALLOCATE PREPARE vut_firma;
