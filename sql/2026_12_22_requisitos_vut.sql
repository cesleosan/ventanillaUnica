-- Ejecutar en la base de VUT. Conserva los nombres completos y las filas existentes.
-- No reducir una columna que ya sea TEXT, MEDIUMTEXT o LONGTEXT.
SET @vut_sql_requisitos = (
    SELECT CASE
        WHEN DATA_TYPE IN ('char', 'varchar', 'tinytext') THEN CONCAT(
            'ALTER TABLE `requisitos_presentados` MODIFY COLUMN `nombre_documento` TEXT',
            ' CHARACTER SET ', CHARACTER_SET_NAME, ' COLLATE ', COLLATION_NAME,
            IF(IS_NULLABLE = 'YES', ' NULL', ' NOT NULL')
        )
        WHEN DATA_TYPE IN ('text', 'mediumtext', 'longtext') THEN
            'SELECT ''La columna nombre_documento ya admite requisitos extensos'' AS resultado'
    END
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'requisitos_presentados'
      AND COLUMN_NAME = 'nombre_documento'
);

PREPARE vut_requisitos FROM @vut_sql_requisitos;
EXECUTE vut_requisitos;
DEALLOCATE PREPARE vut_requisitos;

SHOW COLUMNS FROM requisitos_presentados LIKE 'nombre_documento';
