-- Migration additive vers les affectations directes de la table caisse.
-- Ne lancez pas cette migration sur la base réelle sans autorisation préalable.
--
-- Résolution des anciennes ambiguïtés :
-- - lorsqu'une caisse a plusieurs caissiers, le caissier avec la date_affiliation la plus récente est conservé ;
-- - lorsqu'une caisse a plusieurs responsables, le responsable avec la date_affiliation la plus récente est conservé ;
-- - toute caisse sans responsable bloque la migration avec une erreur explicite.

SET @migration_column_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'caisse' AND column_name = 'id_responsable'
);
SET @migration_column_sql = IF(
    @migration_column_exists = 0,
    'ALTER TABLE caisse ADD COLUMN id_responsable INT(11) NULL AFTER id_admin',
    'DO 0'
);
PREPARE caissepro_add_responsable FROM @migration_column_sql;
EXECUTE caissepro_add_responsable;
DEALLOCATE PREPARE caissepro_add_responsable;

SET @migration_column_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'caisse' AND column_name = 'id_caissier'
);
SET @migration_column_sql = IF(
    @migration_column_exists = 0,
    'ALTER TABLE caisse ADD COLUMN id_caissier INT(11) NULL AFTER id_responsable',
    'DO 0'
);
PREPARE caissepro_add_caissier FROM @migration_column_sql;
EXECUTE caissepro_add_caissier;
DEALLOCATE PREPARE caissepro_add_caissier;

SET @migration_column_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'caisse' AND column_name = 'date_affiliation'
);
SET @migration_column_sql = IF(
    @migration_column_exists = 0,
    'ALTER TABLE caisse ADD COLUMN date_affiliation DATETIME NULL AFTER id_caissier',
    'DO 0'
);
PREPARE caissepro_add_date_affiliation FROM @migration_column_sql;
EXECUTE caissepro_add_date_affiliation;
DEALLOCATE PREPARE caissepro_add_date_affiliation;

DROP TEMPORARY TABLE IF EXISTS caissepro_migration_affectations;
CREATE TEMPORARY TABLE caissepro_migration_affectations (
    id_caisse INT(11) PRIMARY KEY,
    ancien_nombre_responsables INT NOT NULL DEFAULT 0,
    ancien_nombre_caissiers INT NOT NULL DEFAULT 0
);

INSERT INTO caissepro_migration_affectations (
    id_caisse,
    ancien_nombre_responsables,
    ancien_nombre_caissiers
)
SELECT c.id_caisse,
       (SELECT COUNT(*) FROM caisse_responsable cr WHERE cr.id_caisse = c.id_caisse),
       (SELECT COUNT(*) FROM caisse_caissier cc WHERE cc.id_caisse = c.id_caisse)
FROM caisse c;

SELECT m.id_caisse, c.nom,
       m.ancien_nombre_responsables, m.ancien_nombre_caissiers
FROM caissepro_migration_affectations m
JOIN caisse c ON c.id_caisse = m.id_caisse
WHERE m.ancien_nombre_responsables > 1 OR m.ancien_nombre_caissiers > 1 OR m.ancien_nombre_responsables = 0;

-- Aborte si une caisse reste sans responsable obligatoire.
DROP PROCEDURE IF EXISTS caissepro_verifier_responsables_migration;
DELIMITER //
CREATE PROCEDURE caissepro_verifier_responsables_migration()
BEGIN
    DECLARE nombre_caisses_sans_responsable INT DEFAULT 0;
    SELECT COUNT(*) INTO nombre_caisses_sans_responsable
    FROM caissepro_migration_affectations
    WHERE ancien_nombre_responsables = 0;
    IF nombre_caisses_sans_responsable > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migration bloquee : une ou plusieurs caisses n ont aucun responsable';
    END IF;
END//
DELIMITER ;
CALL caissepro_verifier_responsables_migration();
DROP PROCEDURE caissepro_verifier_responsables_migration;

-- Transfert conservateur : dernière affectation pour chaque rôle.
UPDATE caisse c
JOIN (
    SELECT cc.id_caisse,
           cc.id_caissier,
           cc.date_affiliation
    FROM caisse_caissier cc
    JOIN (
        SELECT id_caisse, MAX(date_affiliation) AS date_affiliation
        FROM caisse_caissier
        GROUP BY id_caisse
    ) selectionnee
      ON selectionnee.id_caisse = cc.id_caisse
     AND selectionnee.date_affiliation = cc.date_affiliation
    JOIN (
        SELECT id_caisse, date_affiliation, MAX(id_affiliation) AS id_affiliation
        FROM caisse_caissier
        GROUP BY id_caisse, date_affiliation
    ) tie
      ON tie.id_caisse = cc.id_caisse
     AND tie.date_affiliation = cc.date_affiliation
     AND tie.id_affiliation = cc.id_affiliation
) transfert
  ON transfert.id_caisse = c.id_caisse
SET c.id_caissier = transfert.id_caissier,
    c.date_affiliation = transfert.date_affiliation;

UPDATE caisse c
JOIN (
    SELECT cr.id_caisse,
           cr.id_responsable,
           cr.date_affiliation
    FROM caisse_responsable cr
    JOIN (
        SELECT id_caisse, MAX(date_affiliation) AS date_affiliation
        FROM caisse_responsable
        GROUP BY id_caisse
    ) selectionnee
      ON selectionnee.id_caisse = cr.id_caisse
     AND selectionnee.date_affiliation = cr.date_affiliation
    JOIN (
        SELECT id_caisse, date_affiliation, MAX(id_affiliation) AS id_affiliation
        FROM caisse_responsable
        GROUP BY id_caisse, date_affiliation
    ) tie
      ON tie.id_caisse = cr.id_caisse
     AND tie.date_affiliation = cr.date_affiliation
     AND tie.id_affiliation = cr.id_affiliation
) transfert
  ON transfert.id_caisse = c.id_caisse
SET c.id_responsable = transfert.id_responsable,
    c.date_affiliation = CASE
        WHEN c.date_affiliation IS NULL THEN transfert.date_affiliation
        ELSE GREATEST(c.date_affiliation, transfert.date_affiliation)
    END;

-- Index et contraintes après vérification des affectations.
SET @migration_index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'caisse' AND index_name = 'idx_caisse_responsable'
);
SET @migration_index_sql = IF(
    @migration_index_exists = 0,
    'ALTER TABLE caisse ADD INDEX idx_caisse_responsable (id_responsable)',
    'DO 0'
);
PREPARE caissepro_index_responsable FROM @migration_index_sql;
EXECUTE caissepro_index_responsable;
DEALLOCATE PREPARE caissepro_index_responsable;

SET @migration_index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'caisse' AND index_name = 'idx_caisse_caissier'
);
SET @migration_index_sql = IF(
    @migration_index_exists = 0,
    'ALTER TABLE caisse ADD INDEX idx_caisse_caissier (id_caissier)',
    'DO 0'
);
PREPARE caissepro_index_caissier FROM @migration_index_sql;
EXECUTE caissepro_index_caissier;
DEALLOCATE PREPARE caissepro_index_caissier;

SET @migration_fk_exists = (
    SELECT COUNT(*) FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'caisse'
      AND constraint_name = 'fk_caisse_responsable'
);
SET @migration_fk_sql = IF(
    @migration_fk_exists = 0,
    'ALTER TABLE caisse ADD CONSTRAINT fk_caisse_responsable FOREIGN KEY (id_responsable) REFERENCES responsable(id_responsable) ON DELETE RESTRICT',
    'DO 0'
);
PREPARE caissepro_fk_responsable FROM @migration_fk_sql;
EXECUTE caissepro_fk_responsable;
DEALLOCATE PREPARE caissepro_fk_responsable;

SET @migration_fk_exists = (
    SELECT COUNT(*) FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'caisse'
      AND constraint_name = 'fk_caisse_caissier'
);
SET @migration_fk_sql = IF(
    @migration_fk_exists = 0,
    'ALTER TABLE caisse ADD CONSTRAINT fk_caisse_caissier FOREIGN KEY (id_caissier) REFERENCES caissier(id_caissier) ON DELETE SET NULL',
    'DO 0'
);
PREPARE caissepro_fk_caissier FROM @migration_fk_sql;
EXECUTE caissepro_fk_caissier;
DEALLOCATE PREPARE caissepro_fk_caissier;

ALTER TABLE caisse MODIFY id_responsable INT(11) NOT NULL;

-- Important : les deux anciennes tables ne sont supprimées que volontairement,
-- après vérification complète des données transférées.
-- DROP TABLE caisse_caissier;
-- DROP TABLE caisse_responsable;
