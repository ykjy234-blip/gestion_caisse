-- Additive notification storage. This migration never drops or rewrites existing data.
-- It is safe to run after migration_caissepro.sql.
CREATE TABLE IF NOT EXISTS caissepro_notification (
    id_notification BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_destinataire ENUM('administrateur', 'responsable', 'caissier') NOT NULL,
    id_destinataire INT(11) NOT NULL,
    type_evenement VARCHAR(40) NOT NULL,
    titre VARCHAR(160) NOT NULL,
    message VARCHAR(500) NOT NULL,
    id_operation INT(11) DEFAULT NULL,
    id_transfert INT(11) DEFAULT NULL,
    auteur_role ENUM('administrateur', 'responsable', 'caissier') DEFAULT NULL,
    auteur_id INT(11) DEFAULT NULL,
    auteur_nom VARCHAR(160) DEFAULT NULL,
    id_caisse INT(11) DEFAULT NULL,
    id_categorie INT(11) DEFAULT NULL,
    role_utilisateur_cible ENUM('administrateur', 'responsable', 'caissier') DEFAULT NULL,
    id_utilisateur_cible INT(11) DEFAULT NULL,
    cle_evenement VARCHAR(120) NOT NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_lecture DATETIME DEFAULT NULL,
    date_toast DATETIME DEFAULT NULL,
    PRIMARY KEY (id_notification),
    UNIQUE KEY unique_notification_dest_event (
        role_destinataire,
        id_destinataire,
        cle_evenement
    ),
    KEY idx_notification_recipient_date (
        role_destinataire,
        id_destinataire,
        date_creation,
        id_notification
    ),
    KEY idx_notification_unread (
        role_destinataire,
        id_destinataire,
        date_lecture
    ),
    KEY idx_notification_read_at (date_lecture),
    KEY idx_notification_operation (id_operation),
    KEY idx_notification_transfer (id_transfert),
    KEY idx_notification_caisse (id_caisse),
    KEY idx_notification_categorie (id_categorie),
    KEY idx_notification_target (role_utilisateur_cible, id_utilisateur_cible),
    CONSTRAINT fk_notification_operation
        FOREIGN KEY (id_operation) REFERENCES operation(id_operation)
        ON DELETE SET NULL,
    CONSTRAINT fk_notification_transfer
        FOREIGN KEY (id_transfert) REFERENCES transfert_caisse(id_transfert)
        ON DELETE SET NULL,
    CONSTRAINT fk_notification_caisse
        FOREIGN KEY (id_caisse) REFERENCES caisse(id_caisse)
        ON DELETE SET NULL,
    CONSTRAINT fk_notification_categorie
        FOREIGN KEY (id_categorie) REFERENCES categorie(id_categorie)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'date_toast') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN date_toast DATETIME DEFAULT NULL AFTER date_lecture',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

-- Upgrade installations where the notification table predates event metadata.
SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'auteur_role') = 0,
    "ALTER TABLE caissepro_notification ADD COLUMN auteur_role ENUM('administrateur','responsable','caissier') DEFAULT NULL AFTER id_transfert",
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'auteur_id') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN auteur_id INT(11) DEFAULT NULL AFTER auteur_role',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'auteur_nom') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN auteur_nom VARCHAR(160) DEFAULT NULL AFTER auteur_id',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'id_caisse') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN id_caisse INT(11) DEFAULT NULL AFTER auteur_nom',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'id_categorie') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN id_categorie INT(11) DEFAULT NULL AFTER id_caisse',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'role_utilisateur_cible') = 0,
    "ALTER TABLE caissepro_notification ADD COLUMN role_utilisateur_cible ENUM('administrateur','responsable','caissier') DEFAULT NULL AFTER id_categorie",
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification' AND column_name = 'id_utilisateur_cible') = 0,
    'ALTER TABLE caissepro_notification ADD COLUMN id_utilisateur_cible INT(11) DEFAULT NULL AFTER role_utilisateur_cible',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
       AND index_name = 'idx_notification_read_at') = 0,
    'CREATE INDEX idx_notification_read_at ON caissepro_notification (date_lecture)',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
       AND column_name = 'id_caisse' AND seq_in_index = 1) = 0,
    'CREATE INDEX idx_notification_caisse ON caissepro_notification (id_caisse)',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
       AND column_name = 'id_categorie' AND seq_in_index = 1) = 0,
    'CREATE INDEX idx_notification_categorie ON caissepro_notification (id_categorie)',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
        GROUP BY index_name
        HAVING MAX(CASE WHEN seq_in_index = 1 THEN column_name END) = 'role_utilisateur_cible'
           AND MAX(CASE WHEN seq_in_index = 2 THEN column_name END) = 'id_utilisateur_cible'
    ) AS notification_target_indexes) = 0,
    'CREATE INDEX idx_notification_target ON caissepro_notification (role_utilisateur_cible, id_utilisateur_cible)',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.key_column_usage
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
       AND column_name = 'id_caisse' AND referenced_table_name = 'caisse'
       AND referenced_column_name = 'id_caisse') = 0,
    'ALTER TABLE caissepro_notification ADD CONSTRAINT fk_notification_caisse FOREIGN KEY (id_caisse) REFERENCES caisse(id_caisse) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.key_column_usage
     WHERE table_schema = DATABASE() AND table_name = 'caissepro_notification'
       AND column_name = 'id_categorie' AND referenced_table_name = 'categorie'
       AND referenced_column_name = 'id_categorie') = 0,
    'ALTER TABLE caissepro_notification ADD CONSTRAINT fk_notification_categorie FOREIGN KEY (id_categorie) REFERENCES categorie(id_categorie) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE migration_stmt FROM @sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

-- User IDs are intentionally polymorphic across role tables and have no FK,
-- so account deletion never cascades into the notification history.
CREATE TABLE IF NOT EXISTS caissepro_notification_preference (
    role_utilisateur ENUM('administrateur', 'responsable', 'caissier') NOT NULL,
    id_utilisateur INT(11) NOT NULL,
    type_evenement VARCHAR(40) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (role_utilisateur, id_utilisateur, type_evenement)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
