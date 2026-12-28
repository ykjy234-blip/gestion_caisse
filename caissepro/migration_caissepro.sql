-- Migration CaissePro : états normalisés et relation plusieurs-à-plusieurs

UPDATE caisse SET etat = 'Supprimée'
WHERE LOWER(TRIM(etat)) IN ('supprimee', 'supprimée', 'supprimé', 'inactive', 'inactif');

UPDATE caisse SET etat = 'Activée'
WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('active', 'activé', 'activée', 'actif');

UPDATE categorie SET etat = 'Supprimée'
WHERE LOWER(TRIM(etat)) IN ('supprimee', 'supprimée', 'supprimé', 'inactive', 'inactif');

UPDATE categorie SET etat = 'Activée'
WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('active', 'activé', 'activée', 'actif');

UPDATE administrateur SET etat = 'Inactif'
WHERE LOWER(TRIM(etat)) IN ('inactif', 'inactive', 'supprimee', 'supprimée', 'supprimé', 'désactivé', 'desactive');
UPDATE administrateur SET etat = 'Actif'
WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('actif', 'active', 'activé', 'activée');

UPDATE caissier SET etat = 'Inactif'
WHERE LOWER(TRIM(etat)) IN ('inactif', 'inactive', 'supprimee', 'supprimée', 'supprimé', 'désactivé', 'desactive');
UPDATE caissier SET etat = 'Actif'
WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('actif', 'active', 'activé', 'activée');

UPDATE responsable SET etat = 'Inactif'
WHERE LOWER(TRIM(etat)) IN ('inactif', 'inactive', 'supprimee', 'supprimée', 'supprimé', 'désactivé', 'desactive');
UPDATE responsable SET etat = 'Actif'
WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('actif', 'active', 'activé', 'activée');

ALTER TABLE caisse
    MODIFY etat ENUM('Activée', 'Supprimée') NOT NULL DEFAULT 'Activée';

ALTER TABLE categorie
    MODIFY etat ENUM('Activée', 'Supprimée') NOT NULL DEFAULT 'Activée';

ALTER TABLE administrateur
    MODIFY etat VARCHAR(15) NOT NULL DEFAULT 'Actif';

ALTER TABLE caissier
    MODIFY etat VARCHAR(15) NOT NULL DEFAULT 'Actif';

ALTER TABLE responsable
    MODIFY etat VARCHAR(15) NOT NULL DEFAULT 'Actif';

CREATE TABLE IF NOT EXISTS caisse_caissier (
    id_affiliation INT(11) NOT NULL AUTO_INCREMENT,
    id_caisse INT(11) NOT NULL,
    id_caissier INT(11) NOT NULL,
    date_affiliation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_affiliation),
    UNIQUE KEY unique_caisse_caissier (id_caisse, id_caissier),
    KEY idx_aff_caissier_caisse (id_caisse),
    CONSTRAINT fk_aff_caissier_caisse FOREIGN KEY (id_caisse)
        REFERENCES caisse(id_caisse) ON DELETE CASCADE,
    CONSTRAINT fk_aff_caissier_user FOREIGN KEY (id_caissier)
        REFERENCES caissier(id_caissier) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @caissepro_role_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'operation'
      AND column_name = 'saisi_par_role'
);
SET @caissepro_role_column_sql = IF(
    @caissepro_role_column_exists = 0,
    'ALTER TABLE operation ADD COLUMN saisi_par_role VARCHAR(20) NULL',
    'DO 0'
);
PREPARE caissepro_add_saisi_par_role FROM @caissepro_role_column_sql;
EXECUTE caissepro_add_saisi_par_role;
DEALLOCATE PREPARE caissepro_add_saisi_par_role;

SET @caissepro_id_column_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'operation'
      AND column_name = 'saisi_par_id'
);
SET @caissepro_id_column_sql = IF(
    @caissepro_id_column_exists = 0,
    'ALTER TABLE operation ADD COLUMN saisi_par_id INT(11) NULL',
    'DO 0'
);
PREPARE caissepro_add_saisi_par_id FROM @caissepro_id_column_sql;
EXECUTE caissepro_add_saisi_par_id;
DEALLOCATE PREPARE caissepro_add_saisi_par_id;

UPDATE operation
SET saisi_par_role = CASE
        WHEN saisi_par_role IS NOT NULL AND TRIM(saisi_par_role) <> '' THEN saisi_par_role
        WHEN id_responsable IS NOT NULL THEN 'responsable'
        WHEN id_caissier IS NOT NULL THEN 'caissier'
        ELSE 'historique'
    END,
    saisi_par_id = CASE
        WHEN saisi_par_id IS NOT NULL THEN saisi_par_id
        WHEN saisi_par_role IS NOT NULL AND TRIM(saisi_par_role) <> '' THEN saisi_par_id
        WHEN id_responsable IS NOT NULL THEN id_responsable
        WHEN id_caissier IS NOT NULL THEN id_caissier
        ELSE NULL
    END
WHERE saisi_par_id IS NULL OR saisi_par_role IS NULL;

CREATE TABLE IF NOT EXISTS transfert_caisse (
    id_transfert INT(11) NOT NULL AUTO_INCREMENT,
    id_operation_sortie INT(11) NOT NULL,
    id_operation_entree INT(11) NOT NULL,
    id_operation_depense INT(11) DEFAULT NULL,
    montant INT(11) NOT NULL,
    cle_requete CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    PRIMARY KEY (id_transfert),
    UNIQUE KEY unique_transfert_sortie (id_operation_sortie),
    UNIQUE KEY unique_transfert_entree (id_operation_entree),
    UNIQUE KEY unique_transfert_depense (id_operation_depense),
    UNIQUE KEY unique_transfert_cle_requete (cle_requete),
    CONSTRAINT fk_transfert_operation_sortie FOREIGN KEY (id_operation_sortie)
        REFERENCES operation(id_operation) ON DELETE CASCADE,
    CONSTRAINT fk_transfert_operation_entree FOREIGN KEY (id_operation_entree)
        REFERENCES operation(id_operation) ON DELETE CASCADE,
    CONSTRAINT fk_transfert_operation_depense FOREIGN KEY (id_operation_depense)
        REFERENCES operation(id_operation) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @caissepro_transfer_request_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'transfert_caisse'
      AND column_name = 'cle_requete'
);
SET @caissepro_transfer_request_sql = IF(
    @caissepro_transfer_request_exists = 0,
    'ALTER TABLE transfert_caisse ADD COLUMN cle_requete CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
    'DO 0'
);
PREPARE caissepro_add_transfer_request FROM @caissepro_transfer_request_sql;
EXECUTE caissepro_add_transfer_request;
DEALLOCATE PREPARE caissepro_add_transfer_request;

SET @caissepro_transfer_request_index_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'transfert_caisse'
          AND non_unique = 0
        GROUP BY index_name
        HAVING COUNT(*) = 1 AND MAX(column_name) = 'cle_requete'
    ) AS caissepro_transfer_request_indexes
);
SET @caissepro_transfer_request_index_sql = IF(
    @caissepro_transfer_request_index_exists = 0,
    'ALTER TABLE transfert_caisse ADD UNIQUE KEY unique_transfert_cle_requete (cle_requete)',
    'DO 0'
);
PREPARE caissepro_add_transfer_request_index FROM @caissepro_transfer_request_index_sql;
EXECUTE caissepro_add_transfer_request_index;
DEALLOCATE PREPARE caissepro_add_transfer_request_index;

SET @caissepro_transfer_source_index_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'transfert_caisse'
          AND non_unique = 0
        GROUP BY index_name
        HAVING COUNT(*) = 1 AND MAX(column_name) = 'id_operation_sortie'
    ) AS caissepro_transfer_source_indexes
);
SET @caissepro_transfer_source_index_sql = IF(
    @caissepro_transfer_source_index_exists = 0,
    'ALTER TABLE transfert_caisse ADD UNIQUE KEY unique_transfert_sortie (id_operation_sortie)',
    'DO 0'
);
PREPARE caissepro_add_transfer_source_index FROM @caissepro_transfer_source_index_sql;
EXECUTE caissepro_add_transfer_source_index;
DEALLOCATE PREPARE caissepro_add_transfer_source_index;

SET @caissepro_transfer_destination_index_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'transfert_caisse'
          AND non_unique = 0
        GROUP BY index_name
        HAVING COUNT(*) = 1 AND MAX(column_name) = 'id_operation_entree'
    ) AS caissepro_transfer_destination_indexes
);
SET @caissepro_transfer_destination_index_sql = IF(
    @caissepro_transfer_destination_index_exists = 0,
    'ALTER TABLE transfert_caisse ADD UNIQUE KEY unique_transfert_entree (id_operation_entree)',
    'DO 0'
);
PREPARE caissepro_add_transfer_destination_index FROM @caissepro_transfer_destination_index_sql;
EXECUTE caissepro_add_transfer_destination_index;
DEALLOCATE PREPARE caissepro_add_transfer_destination_index;

SET @caissepro_transfer_expense_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'transfert_caisse'
      AND column_name = 'id_operation_depense'
);
SET @caissepro_transfer_expense_sql = IF(
    @caissepro_transfer_expense_exists = 0,
    'ALTER TABLE transfert_caisse ADD COLUMN id_operation_depense INT(11) DEFAULT NULL',
    'DO 0'
);
PREPARE caissepro_add_transfer_expense FROM @caissepro_transfer_expense_sql;
EXECUTE caissepro_add_transfer_expense;
DEALLOCATE PREPARE caissepro_add_transfer_expense;

SET @caissepro_transfer_expense_index_exists = (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'transfert_caisse'
      AND index_name = 'unique_transfert_depense'
);
SET @caissepro_transfer_expense_index_sql = IF(
    @caissepro_transfer_expense_index_exists = 0,
    'ALTER TABLE transfert_caisse ADD UNIQUE KEY unique_transfert_depense (id_operation_depense)',
    'DO 0'
);
PREPARE caissepro_add_transfer_expense_index FROM @caissepro_transfer_expense_index_sql;
EXECUTE caissepro_add_transfer_expense_index;
DEALLOCATE PREPARE caissepro_add_transfer_expense_index;

SET @caissepro_transfer_expense_fk_exists = (
    SELECT COUNT(*)
    FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'transfert_caisse'
      AND constraint_name = 'fk_transfert_operation_depense'
);
SET @caissepro_transfer_expense_fk_sql = IF(
    @caissepro_transfer_expense_fk_exists = 0,
    'ALTER TABLE transfert_caisse ADD CONSTRAINT fk_transfert_operation_depense FOREIGN KEY (id_operation_depense) REFERENCES operation(id_operation) ON DELETE CASCADE',
    'DO 0'
);
PREPARE caissepro_add_transfer_expense_fk FROM @caissepro_transfer_expense_fk_sql;
EXECUTE caissepro_add_transfer_expense_fk;
DEALLOCATE PREPARE caissepro_add_transfer_expense_fk;

SET @caissepro_operation_flux_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'operation'
      AND column_name = 'type_flux'
);
SET @caissepro_operation_flux_sql = IF(
    @caissepro_operation_flux_exists = 0,
    'ALTER TABLE operation ADD COLUMN type_flux VARCHAR(10) NULL DEFAULT NULL AFTER id_categorie',
    'DO 0'
);
PREPARE caissepro_add_operation_flux FROM @caissepro_operation_flux_sql;
EXECUTE caissepro_add_operation_flux;
DEALLOCATE PREPARE caissepro_add_operation_flux;

SET @caissepro_operation_category_nullable = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'operation'
      AND column_name = 'id_categorie'
      AND is_nullable = 'NO'
);
SET @caissepro_operation_category_nullable_sql = IF(
    @caissepro_operation_category_nullable > 0,
    'ALTER TABLE operation MODIFY id_categorie INT(11) NULL DEFAULT NULL',
    'DO 0'
);
PREPARE caissepro_make_operation_category_nullable FROM @caissepro_operation_category_nullable_sql;
EXECUTE caissepro_make_operation_category_nullable;
DEALLOCATE PREPARE caissepro_make_operation_category_nullable;

UPDATE operation o
LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
SET o.type_flux = cat.type_flux
WHERE o.type_flux IS NULL AND cat.type_flux IS NOT NULL;

UPDATE operation o
INNER JOIN transfert_caisse t ON t.id_operation_sortie = o.id_operation
SET o.type_flux = 'sortie',
    o.id_categorie = NULL
WHERE o.type_flux IS NULL OR o.type_flux <> 'sortie' OR o.id_categorie IS NOT NULL;

UPDATE operation o
INNER JOIN transfert_caisse t ON t.id_operation_entree = o.id_operation
SET o.type_flux = 'entree',
    o.id_categorie = NULL
WHERE o.type_flux IS NULL OR o.type_flux <> 'entree' OR o.id_categorie IS NOT NULL;

UPDATE operation o
INNER JOIN categorie cat ON cat.id_categorie = o.id_categorie
SET o.type_flux = COALESCE(o.type_flux, cat.type_flux),
    o.id_categorie = NULL
WHERE LOWER(TRIM(cat.libelle)) IN ('transfert de compte', 'transfert de comptes');

-- Preserve every record while removing duplicate references before adding UNIQUE constraints.
UPDATE operation o
JOIN (
    SELECT reference, MIN(id_operation) AS id_garde
    FROM operation
    WHERE reference IS NOT NULL AND TRIM(reference) <> ''
    GROUP BY reference
    HAVING COUNT(*) > 1
) doublons ON doublons.reference = o.reference
SET o.reference = CONCAT(o.reference, '-D', o.id_operation)
WHERE o.id_operation <> doublons.id_garde;

UPDATE caisse c
JOIN (
    SELECT reference, MIN(id_caisse) AS id_garde
    FROM caisse
    WHERE reference IS NOT NULL AND TRIM(reference) <> ''
    GROUP BY reference
    HAVING COUNT(*) > 1
) doublons ON doublons.reference = c.reference
SET c.reference = CONCAT(c.reference, '-D', c.id_caisse)
WHERE c.id_caisse <> doublons.id_garde;

SET @caissepro_unique_operation_ref_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'operation'
      AND index_name = 'unique_operation_reference'
);
SET @caissepro_unique_operation_ref_sql = IF(
    @caissepro_unique_operation_ref_exists = 0,
    'ALTER TABLE operation ADD UNIQUE KEY unique_operation_reference (reference)',
    'DO 0'
);
PREPARE caissepro_add_unique_operation_ref FROM @caissepro_unique_operation_ref_sql;
EXECUTE caissepro_add_unique_operation_ref;
DEALLOCATE PREPARE caissepro_add_unique_operation_ref;

SET @caissepro_unique_caisse_ref_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'caisse'
      AND index_name = 'unique_caisse_reference'
);
SET @caissepro_unique_caisse_ref_sql = IF(
    @caissepro_unique_caisse_ref_exists = 0,
    'ALTER TABLE caisse ADD UNIQUE KEY unique_caisse_reference (reference)',
    'DO 0'
);
PREPARE caissepro_add_unique_caisse_ref FROM @caissepro_unique_caisse_ref_sql;
EXECUTE caissepro_add_unique_caisse_ref;
DEALLOCATE PREPARE caissepro_add_unique_caisse_ref;

