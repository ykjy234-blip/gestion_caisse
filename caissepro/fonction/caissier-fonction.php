<?php

require_once __DIR__ . '/../db/config.php';
require_once __DIR__ . '/admin-fonction.php';

// Crée ou récupère le jeton CSRF associé aux formulaires du caissier.
function obtenirCsrfTokenCaissier() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Vérifie le jeton soumis sans révéler de détail sur sa validité.
function verifierCsrfTokenCaissier($token) {
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Retourne toutes les caisses auxquelles le caissier est affilié, pour préserver l’accès à leur historique.
function obtenirCaissesCaissier($idCaissier) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT c.*
         FROM caisse c
         WHERE c.id_caissier = ?
         ORDER BY c.nom ASC"
    );
    $req->execute([(int) $idCaissier]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Recherche les opérations du caissier avec filtres optionnels sur le texte, le flux et le statut.
function obtenirOperationsCaissier($idCaissier, $recherche = '', $typeFlux = '', $statut = '') {
    global $connexion;
    $sql = "SELECT o.*, ca.nom AS caisse,
                   CASE WHEN t.id_transfert IS NOT NULL THEN 'Transfert'
                        ELSE COALESCE(cat.libelle, CASE o.type_flux
                       WHEN 'entree' THEN 'Transfert entrant'
                       WHEN 'sortie' THEN 'Transfert sortant'
                   END) END AS categorie,
                   COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                   t.id_transfert AS transfert_id,
                   CASE WHEN t.id_operation_sortie = o.id_operation THEN 'sortie'
                        WHEN t.id_operation_entree = o.id_operation THEN 'entree'
                   END AS transfert_direction,
                   t_depense.id_transfert AS transfert_depense_id
            FROM caisse c
            INNER JOIN operation o ON o.id_caisse = c.id_caisse
            LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
            LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
            LEFT JOIN transfert_caisse t
              ON t.id_operation_sortie = o.id_operation
              OR t.id_operation_entree = o.id_operation
            LEFT JOIN transfert_caisse t_depense ON t_depense.id_operation_depense = o.id_operation
            WHERE c.id_caissier = ?";
    $params = [(int) $idCaissier];

    if ($recherche !== '') {
        $sql .= " AND (o.reference LIKE ? OR o.motif LIKE ?)";
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }
    if ($typeFlux !== '') {
        $sql .= " AND COALESCE(o.type_flux, cat.type_flux) = ?";
        $params[] = $typeFlux;
    }
    if ($statut !== '') {
        $sql .= " AND o.statut_de_validation = ?";
        $params[] = $statut;
    }
    $sql .= " ORDER BY o.date_heure DESC, o.id_operation DESC";
    $req = $connexion->prepare($sql);
    $req->execute($params);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Agrège les totaux du caissier pour alimenter les indicateurs du tableau de bord.
function obtenirResumeCaissier($idCaissier) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT COUNT(o.id_operation) AS nombre_operations,
            COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_entrees,
            COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_sorties,
            COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente' THEN 1 ELSE 0 END), 0) AS operations_en_attente,
            COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente' THEN o.montant ELSE 0 END), 0) AS montant_en_attente
         FROM operation o
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE EXISTS (
             SELECT 1
             FROM caisse c_acces
             WHERE c_acces.id_caisse = o.id_caisse
               AND c_acces.id_caissier = ?
         )" . conditionEtatGestion('caisse_operation', 'actif')
    );
    $req->execute([(int) $idCaissier]);
    $resume = $req->fetch(PDO::FETCH_ASSOC) ?: [
        'nombre_operations' => 0,
        'total_entrees' => 0,
        'total_sorties' => 0,
        'operations_en_attente' => 0,
        'montant_en_attente' => 0
    ];
    $resume['entrees'] = $resume['total_entrees'];
    $resume['sorties'] = $resume['total_sorties'];
    $resume['en_attente'] = $resume['operations_en_attente'];
    return $resume;
}

function obtenirCaisseCaissier($idCaissier) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT c.*
         FROM caisse c
         WHERE c.id_caissier = ?
           " . conditionEtatGestion('c', 'actif') . "
         ORDER BY c.nom ASC"
    );
    $req->execute([(int) $idCaissier]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirOperationsCaisseCaissier($idCaissier, $recherche = '', $typeFlux = '', $statut = '', $limite = null) {
    global $connexion;
    $sql = "SELECT o.*, ca.nom AS caisse, ca.reference AS reference_caisse,
                   CASE WHEN t.id_transfert IS NOT NULL THEN 'Transfert'
                        ELSE COALESCE(cat.libelle, CASE o.type_flux
                       WHEN 'entree' THEN 'Transfert entrant'
                       WHEN 'sortie' THEN 'Transfert sortant'
                   END) END AS categorie,
                   COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                   t.id_transfert AS transfert_id,
                   CASE WHEN t.id_operation_sortie = o.id_operation THEN 'sortie'
                        WHEN t.id_operation_entree = o.id_operation THEN 'entree'
                   END AS transfert_direction,
                   t_depense.id_transfert AS transfert_depense_id,
                   COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                            CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                            CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
            FROM operation o
            LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
            LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
            LEFT JOIN transfert_caisse t
              ON t.id_operation_sortie = o.id_operation
              OR t.id_operation_entree = o.id_operation
            LEFT JOIN transfert_caisse t_depense ON t_depense.id_operation_depense = o.id_operation
            LEFT JOIN responsable res ON res.id_responsable = o.id_responsable
            LEFT JOIN caissier cai ON cai.id_caissier = o.id_caissier
            LEFT JOIN administrateur adm ON adm.id_admin = o.id_admin
            LEFT JOIN administrateur auteur_admin
              ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
            LEFT JOIN caissier auteur_caissier
              ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
            LEFT JOIN responsable auteur_responsable
              ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
            WHERE EXISTS (
                SELECT 1
                FROM caisse c_acces
                WHERE c_acces.id_caisse = o.id_caisse
                  AND c_acces.id_caissier = ?
            )
            ";
    $params = [(int) $idCaissier];
    if ($recherche !== '') {
        $sql .= " AND (o.reference LIKE ? OR o.motif LIKE ?)";
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }
    if ($typeFlux !== '') {
        $sql .= " AND COALESCE(o.type_flux, cat.type_flux) = ?";
        $params[] = $typeFlux;
    }
    if ($statut !== '') {
        $sql .= " AND o.statut_de_validation = ?";
        $params[] = $statut;
    }
    $sql .= " ORDER BY o.date_heure DESC, o.id_operation DESC";
    if ($limite !== null) {
        $sql .= ' LIMIT ' . max(1, min(1000, (int) $limite));
    }
    $req = $connexion->prepare($sql);
    $req->execute($params);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function modifierProfilCaissier($idCaissier, $nom, $prenom, $email) {
    global $connexion;
    $nom = trim((string) $nom);
    $prenom = trim((string) $prenom);
    $email = mb_strtolower(trim((string) $email), 'UTF-8');
    if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Nom, prénom et email valide sont obligatoires.');
    }
    verifierEmailUtilisateurDisponible($email, 'caissier', (int) $idCaissier);
    $req = $connexion->prepare(
        "UPDATE caissier SET nom = ?, prenom = ?, email = ? WHERE id_caissier = ?"
    );
    if (!$req->execute([$nom, $prenom, $email, (int) $idCaissier])) {
        throw new RuntimeException('Impossible de modifier le profil.');
    }
    $_SESSION['nom'] = $nom;
    $_SESSION['prenom'] = $prenom;
    $_SESSION['email'] = $email;
}

function modifierMotDePasseCaissier($idCaissier, $motDePasseActuel, $nouveauMotDePasse) {
    global $connexion;
    $req = $connexion->prepare("SELECT mot_de_passe FROM caissier WHERE id_caissier = ?");
    $req->execute([(int) $idCaissier]);
    $hash = $req->fetchColumn();
    if ($hash === false || !password_verify((string) $motDePasseActuel, $hash)) {
        throw new RuntimeException('Le mot de passe actuel est incorrect.');
    }
    validerPolitiqueMotDePasse($nouveauMotDePasse);
    if (password_verify((string) $nouveauMotDePasse, (string) $hash)) {
        throw new InvalidArgumentException('Le nouveau mot de passe doit être différent du mot de passe actuel.');
    }
    $req = $connexion->prepare(
        "UPDATE caissier
         SET mot_de_passe = ?, must_change_password = 0
         WHERE id_caissier = ?"
    );
    if (!$req->execute([password_hash((string) $nouveauMotDePasse, PASSWORD_DEFAULT), (int) $idCaissier])) {
        throw new RuntimeException('Impossible de modifier le mot de passe.');
    }
    renouvelerSessionApresChangementMotDePasse();
}

function construireFiltresOperationsCaisseCaissier($idCaissier, $recherche, $typeFlux, $statut, $dateDebut, $dateFin, $idCaisse) {
    $conditions = ['c.id_caissier = ?'];
    $params = [(int) $idCaissier];

    if ($idCaisse !== null && $idCaisse !== '') {
        $conditions[] = 'c.id_caisse = ?';
        $params[] = (int) $idCaisse;
    }
    if ($recherche !== '') {
        $conditions[] = '(o.reference LIKE ? OR o.motif LIKE ?)';
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }
    if ($typeFlux !== '') {
        $conditions[] = 'COALESCE(o.type_flux, cat.type_flux) = ?';
        $params[] = $typeFlux;
    }
    if ($statut !== '') {
        $conditions[] = 'o.statut_de_validation = ?';
        $params[] = $statut;
    }
    if ($dateDebut !== '') {
        $conditions[] = 'DATE(o.date_heure) >= ?';
        $params[] = $dateDebut;
    }
    if ($dateFin !== '') {
        $conditions[] = 'DATE(o.date_heure) <= ?';
        $params[] = $dateFin;
    }

    return [$conditions, $params];
}

function obtenirNombreOperationsCaisseCaissierFiltres($idCaissier, $recherche = '', $typeFlux = '', $statut = '', $dateDebut = '', $dateFin = '', $idCaisse = null) {
    global $connexion;
    [$conditions, $params] = construireFiltresOperationsCaisseCaissier(
        $idCaissier,
        $recherche,
        $typeFlux,
        $statut,
        $dateDebut,
        $dateFin,
        $idCaisse
    );
    $req = $connexion->prepare(
        "SELECT COUNT(DISTINCT o.id_operation)
         FROM caisse c
         INNER JOIN operation o ON o.id_caisse = c.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE " . implode(' AND ', $conditions)
    );
    $req->execute($params);
    return (int) $req->fetchColumn();
}

function obtenirOperationsCaisseCaissierFiltres($idCaissier, $recherche = '', $typeFlux = '', $statut = '', $dateDebut = '', $dateFin = '', $idCaisse = null, $limite = null, $offset = 0) {
    global $connexion;
    [$conditions, $params] = construireFiltresOperationsCaisseCaissier(
        $idCaissier,
        $recherche,
        $typeFlux,
        $statut,
        $dateDebut,
        $dateFin,
        $idCaisse
    );
    $sql = "SELECT o.*, ca.nom AS caisse, ca.reference AS reference_caisse,
                   CASE WHEN t.id_transfert IS NOT NULL THEN 'Transfert'
                        ELSE COALESCE(cat.libelle, CASE o.type_flux
                       WHEN 'entree' THEN 'Transfert entrant'
                       WHEN 'sortie' THEN 'Transfert sortant'
                   END) END AS categorie,
                   COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                   t.id_transfert AS transfert_id,
                   CASE WHEN t.id_operation_sortie = o.id_operation THEN 'sortie'
                        WHEN t.id_operation_entree = o.id_operation THEN 'entree'
                   END AS transfert_direction,
                   t_depense.id_transfert AS transfert_depense_id,
                   CONCAT(adm.prenom, ' ', adm.nom) AS validateur_admin,
                   CONCAT(res.prenom, ' ', res.nom) AS validateur_responsable,
                   COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                            CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                            CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
            FROM caisse c
            INNER JOIN operation o ON o.id_caisse = c.id_caisse
            LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
            LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
            LEFT JOIN transfert_caisse t
              ON t.id_operation_sortie = o.id_operation
              OR t.id_operation_entree = o.id_operation
            LEFT JOIN transfert_caisse t_depense ON t_depense.id_operation_depense = o.id_operation
            LEFT JOIN administrateur adm ON adm.id_admin = o.id_admin
            LEFT JOIN responsable res ON res.id_responsable = o.id_responsable
            LEFT JOIN caissier cai ON cai.id_caissier = o.id_caissier
            LEFT JOIN administrateur auteur_admin
              ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
            LEFT JOIN caissier auteur_caissier
              ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
            LEFT JOIN responsable auteur_responsable
              ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY o.date_heure DESC, o.id_operation DESC";
    if ($limite !== null) {
        $sql .= ' LIMIT ' . max(1, min(1000, (int) $limite))
            . ' OFFSET ' . max(0, (int) $offset);
    }
    $req = $connexion->prepare($sql);
    $req->execute($params);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirResumeCaissierCaisse($idCaissier) {
    $caisses = obtenirCaisseCaissier($idCaissier);
    if (!$caisses) {
        return [
            'nombre_operations' => 0,
            'operations_en_attente' => 0,
            'total_entrees' => 0,
            'total_sorties' => 0,
            'montant_en_attente' => 0
        ];
    }
    global $connexion;
    $idsCaisses = array_map(static fn($caisse) => (int) $caisse['id_caisse'], $caisses);
    $placeholders = implode(',', array_fill(0, count($idsCaisses), '?'));
    $req = $connexion->prepare(
        "SELECT COUNT(o.id_operation) AS nombre_operations,
                (SELECT COUNT(*)
                 FROM operation od
                 WHERE od.id_caisse IN ($placeholders)
                   AND od.statut_de_validation = 'en attente'
                   AND NOT EXISTS (
                       SELECT 1 FROM transfert_caisse t
                       WHERE t.id_operation_sortie = od.id_operation
                          OR t.id_operation_entree = od.id_operation
                          OR t.id_operation_depense = od.id_operation
                   )
                )
                + (SELECT COUNT(*)
                   FROM transfert_caisse t
                   INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
                   WHERE os.id_caisse IN ($placeholders)
                     AND os.statut_de_validation = 'en attente') AS operations_en_attente,
                COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_entrees,
                COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_sorties,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente'
                                      AND NOT EXISTS (
                                          SELECT 1 FROM transfert_caisse t
                                          WHERE t.id_operation_sortie = o.id_operation
                                             OR t.id_operation_entree = o.id_operation
                                             OR t.id_operation_depense = o.id_operation
                                      ) THEN o.montant ELSE 0 END), 0)
                + (SELECT COALESCE(SUM(t.montant), 0)
                   FROM transfert_caisse t
                   INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
                   WHERE os.id_caisse IN ($placeholders)
                     AND os.statut_de_validation = 'en attente') AS montant_en_attente
         FROM operation o
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE o.id_caisse IN ($placeholders)"
    );
    $params = array_merge($idsCaisses, $idsCaisses, $idsCaisses, $idsCaisses);
    $req->execute($params);
    return $req->fetch(PDO::FETCH_ASSOC) ?: [
        'nombre_operations' => 0, 'operations_en_attente' => 0,
        'total_entrees' => 0, 'total_sorties' => 0, 'montant_en_attente' => 0
    ];
}

function obtenirCategoriesCaissier($idCaissier, $caissesActivesUniquement = false) {
    global $connexion;
    if (!obtenirCaissesCaissier($idCaissier)) {
        return [];
    }
    $filtreCaisses = $caissesActivesUniquement
        ? " AND EXISTS (
              SELECT 1 FROM caisse caisse_affiliee
              WHERE caisse_affiliee.id_caisse = c.id_caisse"
            . conditionEtatGestion('caisse_affiliee', 'actif') . "
          )"
        : '';
    $req = $connexion->prepare(
        "SELECT c.id_categorie, c.libelle, c.type_flux, c.etat,
                COUNT(o.id_operation) AS nombre_operations,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'valider' THEN 1 ELSE 0 END), 0) AS nombre_operations_validees,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente' THEN 1 ELSE 0 END), 0) AS nombre_operations_en_attente,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'rejeter' THEN 1 ELSE 0 END), 0) AS nombre_operations_rejetees,
                COALESCE(SUM(CASE
                    WHEN o.statut_de_validation = 'valider'
                     AND COALESCE(o.type_flux, c.type_flux) = c.type_flux
                    THEN o.montant ELSE 0
                END), 0) AS total_montant
         FROM categorie c
         LEFT JOIN operation o ON o.id_categorie = c.id_categorie
             AND o.id_caisse IN (
                 SELECT c.id_caisse
                 FROM caisse c
                 WHERE c.id_caissier = ?" . $filtreCaisses . "
             )
         WHERE 1 = 1" . conditionEtatGestion('c', 'actif') . "
         GROUP BY c.id_categorie, c.libelle, c.type_flux, c.etat
         HAVING COUNT(o.id_operation) >= 0
         ORDER BY nombre_operations DESC, c.libelle ASC"
    );
    $req->execute([(int) $idCaissier]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCategoriesActivesCaissier() {
    global $connexion;
    $req = $connexion->query(
        "SELECT id_categorie, libelle, type_flux, etat
         FROM categorie c
         WHERE 1 = 1" . conditionEtatGestion('c', 'actif') . "
         ORDER BY libelle ASC"
    );
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirOperationsCategorieCaissier($idCaissier, $idCategorie) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT o.*, ca.nom AS caisse, cat.libelle AS categorie, cat.type_flux
         FROM operation o
         LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE o.id_categorie = ?
           AND EXISTS (
               SELECT 1
               FROM caisse c_acces
               WHERE c_acces.id_caisse = o.id_caisse
                 AND c_acces.id_caissier = ?
           )
         ORDER BY o.date_heure DESC, o.id_operation DESC"
    );
    $req->execute([(int) $idCategorie, (int) $idCaissier]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirFluxSeptJoursCaissier($idCaissier) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT DATE(o.date_heure) AS jour,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' THEN o.montant ELSE 0 END) AS entrees,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' THEN o.montant ELSE 0 END) AS sorties
         FROM operation o
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE o.id_caisse IN (
               SELECT c.id_caisse
               FROM caisse c
               WHERE c.id_caissier = ?
           )
           AND o.statut_de_validation = 'valider'
           " . conditionEtatGestion('caisse_operation', 'actif') . "
           AND o.date_heure >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(o.date_heure)"
    );
    $req->execute([(int) $idCaissier]);
    $flux = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $flux[$ligne['jour']] = $ligne;
    }
    return $flux;
}

function obtenirPreferencesCaissier($idCaissier) {
    $preferences = [
        'format_date' => obtenirFormatDateUtilisateur('caissier', $idCaissier)
    ];
    $preferences['notifications'] = obtenirPreferencesNotifications('caissier', $idCaissier);
    $preferences['notif_validee'] = $preferences['notifications']['operation_validee'];
    $preferences['notif_rejete'] = $preferences['notifications']['operation_rejetee'];
    $preferences['notif_negatif'] = $preferences['notifications']['solde_negatif'];
    return $preferences;
}

function modifierPreferencesCaissier($idCaissier, $formatDate, $notifValidee, $notifRejete, array $notifications = []) {
    $notifications = array_merge(obtenirPreferencesNotifications('caissier', $idCaissier), $notifications);
    $notifications['operation_validee'] = $notifValidee ? 1 : 0;
    $notifications['operation_rejetee'] = $notifRejete ? 1 : 0;
    return modifierPreferencesUtilisateur('caissier', $idCaissier, $formatDate, $notifications);
}
