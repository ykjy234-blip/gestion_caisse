-- Migration idempotente pour les références et l'historique paginé.
-- Ne pas exécuter avant d'avoir vérifié les résultats du contrôle ci-dessous.
-- Aucun montant, statut, auteur, historique ou référence existante n'est modifié.

SELECT 'operation.reference' AS colonne,
       COUNT(*) AS lignes,
       COALESCE(SUM(reference IS NULL), 0) AS valeurs_nulles,
       COALESCE(SUM(reference IS NOT NULL AND TRIM(reference) = ''), 0) AS valeurs_vides,
       (
           SELECT COUNT(*)
           FROM (
               SELECT reference
               FROM operation
               GROUP BY reference
               HAVING COUNT(*) > 1
           ) AS doublons_operation
       ) AS groupes_doublons
FROM operation
UNION ALL
SELECT 'caisse.reference' AS colonne,
       COUNT(*) AS lignes,
       COALESCE(SUM(reference IS NULL), 0) AS valeurs_nulles,
       COALESCE(SUM(reference IS NOT NULL AND TRIM(reference) = ''), 0) AS valeurs_vides,
       (
           SELECT COUNT(*)
           FROM (
               SELECT reference
               FROM caisse
               GROUP BY reference
               HAVING COUNT(*) > 1
           ) AS doublons_caisse
       ) AS groupes_doublons
FROM caisse;

SET @caissepro_references_uniques_valides = (
    (SELECT COUNT(*) FROM operation WHERE reference IS NULL OR TRIM(reference) = '') = 0
    AND (
        SELECT COUNT(*)
        FROM (
            SELECT reference FROM operation GROUP BY reference HAVING COUNT(*) > 1
        ) AS doublons_operation
    ) = 0
    AND (SELECT COUNT(*) FROM caisse WHERE reference IS NULL OR TRIM(reference) = '') = 0
    AND (
        SELECT COUNT(*)
        FROM (
            SELECT reference FROM caisse GROUP BY reference HAVING COUNT(*) > 1
        ) AS doublons_caisse
    ) = 0
);

SELECT IF(
    @caissepro_references_uniques_valides = 1,
    'Préconditions des références vérifiées.',
    'AUCUN index unique ne sera créé : références NULL, vides ou en doublon à examiner.'
) AS resultat_preconditions;

SET @caissepro_unique_operation_ref_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'operation'
          AND non_unique = 0
        GROUP BY index_name
        HAVING COUNT(*) = 1
           AND MAX(column_name) = 'reference'
           AND MAX(sub_part) IS NULL
    ) AS index_operation_reference_unique
);
SET @caissepro_unique_operation_ref_sql = IF(
    @caissepro_references_uniques_valides = 1
        AND @caissepro_unique_operation_ref_exists = 0,
    'ALTER TABLE operation ADD UNIQUE KEY unique_operation_reference (reference)',
    'DO 0'
);
PREPARE caissepro_add_unique_operation_ref FROM @caissepro_unique_operation_ref_sql;
EXECUTE caissepro_add_unique_operation_ref;
DEALLOCATE PREPARE caissepro_add_unique_operation_ref;

SET @caissepro_unique_caisse_ref_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'caisse'
          AND non_unique = 0
        GROUP BY index_name
        HAVING COUNT(*) = 1
           AND MAX(column_name) = 'reference'
           AND MAX(sub_part) IS NULL
    ) AS index_caisse_reference_unique
);
SET @caissepro_unique_caisse_ref_sql = IF(
    @caissepro_references_uniques_valides = 1
        AND @caissepro_unique_caisse_ref_exists = 0,
    'ALTER TABLE caisse ADD UNIQUE KEY unique_caisse_reference (reference)',
    'DO 0'
);
PREPARE caissepro_add_unique_caisse_ref FROM @caissepro_unique_caisse_ref_sql;
EXECUTE caissepro_add_unique_caisse_ref;
DEALLOCATE PREPARE caissepro_add_unique_caisse_ref;

-- Le filtre caisse/date est la liste paginée observée avec Using filesort.
-- L'index simple id_caisse reste utile aux agrégations et aux comptages.
SET @caissepro_operation_caisse_date_index_exists = (
    SELECT COUNT(*)
    FROM (
        SELECT index_name
        FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'operation'
          AND index_type = 'BTREE'
        GROUP BY index_name
        HAVING MAX(CASE WHEN seq_in_index = 1 THEN column_name END) = 'id_caisse'
           AND MAX(CASE WHEN seq_in_index = 2 THEN column_name END) = 'date_heure'
           AND MAX(CASE WHEN seq_in_index = 3 THEN column_name END) = 'id_operation'
    ) AS index_operation_caisse_date
);
SET @caissepro_operation_caisse_date_index_sql = IF(
    @caissepro_operation_caisse_date_index_exists = 0,
    'ALTER TABLE operation ADD INDEX idx_operation_caisse_date_id (id_caisse, date_heure, id_operation)',
    'DO 0'
);
PREPARE caissepro_add_operation_caisse_date_index FROM @caissepro_operation_caisse_date_index_sql;
EXECUTE caissepro_add_operation_caisse_date_index;
DEALLOCATE PREPARE caissepro_add_operation_caisse_date_index;
