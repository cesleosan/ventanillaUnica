-- Preparar antes del 01/01/2027. No renumera solicitudes ni reinicia series existentes.
CREATE TABLE IF NOT EXISTS vut_folios_materia (
    anio SMALLINT UNSIGNED NOT NULL,
    codigo_materia SMALLINT UNSIGNED NOT NULL,
    ultimo INT UNSIGNED NOT NULL,
    PRIMARY KEY (anio, codigo_materia)
) ENGINE=InnoDB;
