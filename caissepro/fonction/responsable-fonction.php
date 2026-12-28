<?php

require_once __DIR__ . '/../db/config.php';
require_once __DIR__ . '/admin-fonction.php';

// Crée ou récupère le jeton CSRF associé aux formulaires du responsable.
function obtenirCsrfTokenResponsable() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Vérifie que le jeton soumis correspond exactement à celui conservé en session.
function verifierCsrfTokenResponsable($token) {
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Contrôle le statut et l'état du compte avant toute opération sur un caissier.
function caissierResponsableActif(array $caissier) {
    $statut = mb_strtolower(trim((string) ($caissier['statut'] ?? '')));
    $etat = mb_strtolower(trim((string) ($caissier['etat'] ?? 'actif')));

    return $statut === 'actif'
        && in_array($etat, ['actif', 'active', 'activé', 'activée'], true);
}

// Retourne les caisses placées sous la responsabilité de l'utilisateur connecté.
function obtenirCaissesResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT c.*
         FROM caisse c
         INNER JOIN caisse_responsable cr ON cr.id_caisse = c.id_caisse
         WHERE cr.id_responsable = ?
         ORDER BY c.nom ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCaissePersonnelleResponsable($idResponsable) {
    global $connexion;
    // Une caisse du responsable devient personnelle uniquement lorsqu'elle n'a aucune affiliation avec un caissier.
    $req = $connexion->prepare(
        "SELECT c.*
         FROM caisse c
         INNER JOIN caisse_responsable cr ON cr.id_caisse = c.id_caisse
         WHERE cr.id_responsable = ?
           AND NOT EXISTS (
               SELECT 1
               FROM caisse_caissier cc
               WHERE cc.id_caisse = c.id_caisse
           )
         ORDER BY c.date_creation DESC, c.nom ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCaissiersResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT DISTINCT ca.*, c.id_caisse, c.nom AS caisse, c.reference AS reference_caisse
         FROM caisse_responsable cr
         INNER JOIN caisse c ON c.id_caisse = cr.id_caisse
         INNER JOIN caisse_caissier cc ON cc.id_caisse = c.id_caisse
         INNER JOIN caissier ca ON ca.id_caissier = cc.id_caissier
         WHERE cr.id_responsable = ?
         ORDER BY ca.nom ASC, ca.prenom ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirOperationsResponsable($idResponsable, $recherche = '', $typeFlux = '', $statut = '') {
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
                   t_depense.id_transfert AS transfert_depense_id,
                   COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                            CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                            CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
            FROM caisse_responsable cr
            INNER JOIN operation o ON o.id_caisse = cr.id_caisse
            LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
            LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
            LEFT JOIN transfert_caisse t
              ON t.id_operation_sortie = o.id_operation
              OR t.id_operation_entree = o.id_operation
            LEFT JOIN transfert_caisse t_depense ON t_depense.id_operation_depense = o.id_operation
            LEFT JOIN caissier cai ON cai.id_caissier = o.id_caissier
            LEFT JOIN administrateur auteur_admin
              ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
            LEFT JOIN caissier auteur_caissier
              ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
            LEFT JOIN responsable auteur_responsable
              ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
            WHERE cr.id_responsable = ?";
    $params = [(int) $idResponsable];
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

function obtenirResumeResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS entrees,
            COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS sorties,
            ((SELECT COUNT(*)
              FROM operation ord
              INNER JOIN caisse_responsable crr ON crr.id_caisse = ord.id_caisse
              INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = ord.id_caisse
              WHERE crr.id_responsable = ?
                AND ord.statut_de_validation = 'en attente'
                " . conditionEtatGestion('caisse_operation', 'actif') . "
                AND NOT EXISTS (
                    SELECT 1 FROM transfert_caisse tr
                    WHERE tr.id_operation_sortie = ord.id_operation
                       OR tr.id_operation_entree = ord.id_operation
                       OR tr.id_operation_depense = ord.id_operation
                ))
             + (SELECT COUNT(*)
                FROM transfert_caisse tr
                INNER JOIN operation os ON os.id_operation = tr.id_operation_sortie
                INNER JOIN caisse_responsable crr ON crr.id_caisse = os.id_caisse
                INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = os.id_caisse
                WHERE crr.id_responsable = ?
                  AND os.statut_de_validation = 'en attente'"
                . conditionEtatGestion('caisse_operation', 'actif') . ")) AS en_attente
         FROM caisse_responsable cr
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = cr.id_caisse
         INNER JOIN operation o ON o.id_caisse = cr.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE cr.id_responsable = ?" . conditionEtatGestion('caisse_operation', 'actif')
    );
    $req->execute([(int) $idResponsable, (int) $idResponsable, (int) $idResponsable]);
    return $req->fetch(PDO::FETCH_ASSOC) ?: ['entrees' => 0, 'sorties' => 0, 'en_attente' => 0];
}

function modifierProfilResponsable($idResponsable, $nom, $prenom, $email) {
    global $connexion;
    $nom = trim((string) $nom);
    $prenom = trim((string) $prenom);
    $email = mb_strtolower(trim((string) $email), 'UTF-8');
    if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Nom, prénom et email valide sont obligatoires.');
    }
    verifierEmailUtilisateurDisponible($email, 'responsable', (int) $idResponsable);
    $req = $connexion->prepare(
        "UPDATE responsable SET nom = ?, prenom = ?, email = ? WHERE id_responsable = ?"
    );
    $req->execute([$nom, $prenom, $email, (int) $idResponsable]);
    $_SESSION['nom'] = $nom;
    $_SESSION['prenom'] = $prenom;
    $_SESSION['email'] = $email;
}

function modifierMotDePasseResponsable($idResponsable, $motDePasseActuel, $nouveauMotDePasse) {
    global $connexion;
    $req = $connexion->prepare("SELECT mot_de_passe FROM responsable WHERE id_responsable = ?");
    $req->execute([(int) $idResponsable]);
    $hash = $req->fetchColumn();
    if ($hash === false || !password_verify((string) $motDePasseActuel, $hash)) {
        throw new RuntimeException('Le mot de passe actuel est incorrect.');
    }
    validerPolitiqueMotDePasse($nouveauMotDePasse);
    if (password_verify((string) $nouveauMotDePasse, (string) $hash)) {
        throw new InvalidArgumentException('Le nouveau mot de passe doit être différent du mot de passe actuel.');
    }
    $req = $connexion->prepare(
        "UPDATE responsable
         SET mot_de_passe = ?, must_change_password = 0
         WHERE id_responsable = ?"
    );
    if (!$req->execute([password_hash((string) $nouveauMotDePasse, PASSWORD_DEFAULT), (int) $idResponsable])) {
        throw new RuntimeException('Impossible de modifier le mot de passe.');
    }
    renouvelerSessionApresChangementMotDePasse();
}

function responsablePeutTraiterOperation($idResponsable, $idOperation) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT 1
         FROM caisse_responsable cr
         INNER JOIN operation o ON o.id_caisse = cr.id_caisse
         WHERE cr.id_responsable = ? AND o.id_operation = ?
         FOR UPDATE"
    );
    $req->execute([(int) $idResponsable, (int) $idOperation]);
    return (bool) $req->fetchColumn();
}

function validerOperationResponsable($idResponsable, $idOperation) {
    global $connexion;
    if (!responsablePeutTraiterOperation($idResponsable, $idOperation)) {
        throw new RuntimeException('Cette opération n’appartient pas à vos caisses.');
    }

    $connexion->beginTransaction();
    try {
        if (!responsablePeutTraiterOperation($idResponsable, $idOperation)) {
            throw new RuntimeException('Cette opération n’appartient pas à vos caisses.');
        }

        $transfert = obtenirTransfertCaisseAssocie($idOperation);

        if ($transfert) {
            throw new DomainException(
                'Le traitement des transferts et des opérations associées est réservé à l’administrateur.'
            );
        } else {
            $req = $connexion->prepare(
                "SELECT o.id_caisse, o.montant, COALESCE(o.type_flux, c.type_flux) AS type_flux
                 FROM operation o
                 LEFT JOIN categorie c ON c.id_categorie = o.id_categorie
                 WHERE o.id_operation = ? AND o.statut_de_validation = 'en attente'
                 FOR UPDATE"
            );
            $req->execute([(int) $idOperation]);
            $operation = $req->fetch(PDO::FETCH_ASSOC);
            if (!$operation) {
                throw new RuntimeException('Opération introuvable ou déjà traitée.');
            }

            if ($operation['type_flux'] === 'sortie') {
                $req = $connexion->prepare("SELECT id_caisse FROM caisse WHERE id_caisse = ? FOR UPDATE");
                $req->execute([(int) $operation['id_caisse']]);
                if ($req->fetchColumn() === false) {
                    throw new RuntimeException('La caisse de cette opération n’existe plus.');
                }
                if ((float) obtenirSoldeCaisse((int) $operation['id_caisse']) < (int) $operation['montant']) {
                    throw new RuntimeException('Validation impossible : cette opération rendrait le solde de la caisse négatif.');
                }
            }

            $req = $connexion->prepare(
                "UPDATE operation
                 SET statut_de_validation = 'valider', date_validation = NOW(), id_responsable = ?
                 WHERE id_operation = ? AND statut_de_validation = 'en attente'"
            );
            $req->execute([(int) $idResponsable, (int) $idOperation]);
            if ($req->rowCount() !== 1) {
                throw new RuntimeException('Cette opération a déjà été traitée.');
            }
        }
        $connexion->commit();
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

function rejeterOperationResponsable($idResponsable, $idOperation) {
    global $connexion;
    if (!responsablePeutTraiterOperation($idResponsable, $idOperation)) {
        throw new RuntimeException('Cette opération n’appartient pas à vos caisses.');
    }

    $connexion->beginTransaction();
    try {
        if (!responsablePeutTraiterOperation($idResponsable, $idOperation)) {
            throw new RuntimeException('Cette opération n’appartient pas à vos caisses.');
        }

        $transfert = obtenirTransfertCaisseAssocie($idOperation);

        if ($transfert) {
            throw new DomainException(
                'Le traitement des transferts et des opérations associées est réservé à l’administrateur.'
            );
        } else {
            $req = $connexion->prepare(
                "UPDATE operation
                 SET statut_de_validation = 'rejeter', date_validation = NOW(), id_responsable = ?
                 WHERE id_operation = ? AND statut_de_validation = 'en attente'"
            );
            $req->execute([(int) $idResponsable, (int) $idOperation]);
            if ($req->rowCount() !== 1) {
                throw new RuntimeException('Cette opération a déjà été traitée.');
            }
        }
        $connexion->commit();
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

function obtenirOperationsResponsableFiltrees($idResponsable, $recherche = '', $typeFlux = '', $idCaisse = '', $idCategorie = '', $statut = '', $idCaissier = '') {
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
                            CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur,
                   CASE
                     WHEN o.statut_de_validation = 'en attente' THEN NULL
                     WHEN o.saisi_par_role = 'administrateur' AND o.id_responsable IS NOT NULL
                       THEN CONCAT('responsable ', res.prenom, ' ', res.nom)
                     WHEN o.saisi_par_role = 'responsable' AND o.id_admin IS NOT NULL
                       THEN CONCAT('administrateur ', adm.prenom, ' ', adm.nom)
                     WHEN o.id_admin IS NOT NULL
                       THEN CONCAT('administrateur ', adm.prenom, ' ', adm.nom)
                     WHEN o.id_responsable IS NOT NULL
                       THEN CONCAT('responsable ', res.prenom, ' ', res.nom)
                     ELSE NULL
                   END AS validateur
            FROM caisse_responsable cr
            INNER JOIN operation o ON o.id_caisse = cr.id_caisse
            LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
            LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
            LEFT JOIN transfert_caisse t
              ON t.id_operation_sortie = o.id_operation
              OR t.id_operation_entree = o.id_operation
            LEFT JOIN transfert_caisse t_depense ON t_depense.id_operation_depense = o.id_operation
            LEFT JOIN caissier cai ON cai.id_caissier = o.id_caissier
            LEFT JOIN responsable res ON res.id_responsable = o.id_responsable
            LEFT JOIN administrateur adm ON adm.id_admin = o.id_admin
            LEFT JOIN administrateur auteur_admin
              ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
            LEFT JOIN caissier auteur_caissier
              ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
            LEFT JOIN responsable auteur_responsable
              ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
            WHERE cr.id_responsable = ?";
    $params = [(int) $idResponsable];

    if ($recherche !== '') {
        $sql .= " AND (o.reference LIKE ? OR o.motif LIKE ?)";
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }
    if ($typeFlux !== '') {
        $sql .= " AND COALESCE(o.type_flux, cat.type_flux) = ?";
        $params[] = $typeFlux;
    }
    if ($idCaisse !== '') {
        $sql .= " AND o.id_caisse = ?";
        $params[] = (int) $idCaisse;
    }
    if ($idCategorie !== '') {
        $sql .= " AND o.id_categorie = ?";
        $params[] = (int) $idCategorie;
    }
    if ($statut !== '') {
        $sql .= " AND o.statut_de_validation = ?";
        $params[] = $statut;
    }
    if ($idCaissier !== '') {
        $sql .= " AND o.id_caisse IN (
            SELECT cc.id_caisse FROM caisse_caissier cc WHERE cc.id_caissier = ?
        )";
        $params[] = (int) $idCaissier;
    }
    $sql .= " ORDER BY o.date_heure DESC, o.id_operation DESC";
    $req = $connexion->prepare($sql);
    $req->execute($params);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCategoriesResponsable($idResponsable, $filtreEtat = 'tous', $caissesActivesUniquement = false) {
    global $connexion;
    $filtreCaissesActives = $caissesActivesUniquement
        ? " AND EXISTS (
              SELECT 1 FROM caisse caisse_associee
              WHERE caisse_associee.id_caisse = cr.id_caisse"
            . conditionEtatGestion('caisse_associee', 'actif') . "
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
                 SELECT cr.id_caisse
                 FROM caisse_responsable cr
                 WHERE cr.id_responsable = ?" . $filtreCaissesActives . "
             )
         WHERE 1 = 1" . conditionEtatGestion('c', $filtreEtat) . "
         GROUP BY c.id_categorie, c.libelle, c.type_flux, c.etat
         ORDER BY c.libelle ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCategorieResponsableParId($idCategorie, $idResponsable) {
    global $connexion;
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
                 SELECT id_caisse FROM caisse_responsable WHERE id_responsable = ?
             )
         WHERE c.id_categorie = ?
         GROUP BY c.id_categorie, c.libelle, c.type_flux, c.etat"
    );
    $req->execute([(int) $idResponsable, (int) $idCategorie]);
    return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

function creerCategorieResponsable($libelle, $typeFlux) {
    global $connexion;
    $libelle = trim((string) $libelle);
    if ($libelle === '') {
        throw new InvalidArgumentException('Le libellé de la catégorie est obligatoire.');
    }
    if (!in_array($typeFlux, ['entree', 'sortie'], true)) {
        throw new InvalidArgumentException('Type de flux invalide.');
    }
    verifierLibelleCategorieDisponible($libelle);
    $req = $connexion->prepare(
        "SELECT id_categorie FROM categorie
         WHERE LOWER(TRIM(libelle)) = LOWER(TRIM(?))"
    );
    $req->execute([$libelle]);
    if ($req->fetchColumn() !== false) {
        throw new RuntimeException('Cette catégorie existe déjà.');
    }
    $req = $connexion->prepare("INSERT INTO categorie (libelle, type_flux, etat) VALUES (?, ?, 'Activée')");
    $req->execute([$libelle, $typeFlux]);
    return (int) $connexion->lastInsertId();
}

function modifierCategorieResponsable($idCategorie, $libelle, $typeFlux) {
    global $connexion;
    $libelle = trim((string) $libelle);
    if ($libelle === '') {
        throw new InvalidArgumentException('Le libellé de la catégorie est obligatoire.');
    }
    if (!in_array($typeFlux, ['entree', 'sortie'], true)) {
        throw new InvalidArgumentException('Type de flux invalide.');
    }
    verifierLibelleCategorieDisponible($libelle);
    $idCategorie = (int) $idCategorie;
    $req = $connexion->prepare("SELECT type_flux, etat FROM categorie WHERE id_categorie = ?");
    $req->execute([$idCategorie]);
    $categorieActuelle = $req->fetch(PDO::FETCH_ASSOC);
    if (!$categorieActuelle) {
        throw new RuntimeException('Catégorie introuvable.');
    }
    if (!etatGestionActif($categorieActuelle['etat'])) {
        throw new RuntimeException('Cette catégorie est inactive et ne peut pas être modifiée.');
    }
    $typeActuel = $categorieActuelle['type_flux'];

    $req = $connexion->prepare(
        "SELECT id_categorie FROM categorie
         WHERE LOWER(TRIM(libelle)) = LOWER(TRIM(?))
           AND id_categorie <> ?"
    );
    $req->execute([$libelle, $idCategorie]);
    if ($req->fetchColumn() !== false) {
        throw new RuntimeException('Cette catégorie existe déjà.');
    }

    if ($typeActuel !== $typeFlux) {
        $req = $connexion->prepare("SELECT COUNT(*) FROM operation WHERE id_categorie = ?");
        $req->execute([$idCategorie]);
        if ((int) $req->fetchColumn() > 0) {
            throw new RuntimeException('Le type de flux ne peut pas être modifié car des opérations utilisent cette catégorie.');
        }
    }

    $req = $connexion->prepare("UPDATE categorie SET libelle = ?, type_flux = ? WHERE id_categorie = ?");
    $req->execute([$libelle, $typeFlux, $idCategorie]);
}

function obtenirResumeCaissierResponsable($idResponsable, $idCaissier, $idCaisse) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT c.id_caisse, c.nom AS caisse, c.reference AS reference_caisse,
                COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS entrees,
                COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS sorties,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente' THEN 1 ELSE 0 END), 0) AS nombre_attente,
                COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente' THEN o.montant ELSE 0 END), 0) AS montant_attente
         FROM caisse_responsable cr
         INNER JOIN caisse c ON c.id_caisse = cr.id_caisse
         INNER JOIN caisse_caissier cc ON cc.id_caisse = c.id_caisse
         LEFT JOIN operation o ON o.id_caisse = c.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE cr.id_responsable = ? AND cc.id_caissier = ? AND c.id_caisse = ?
         GROUP BY c.id_caisse, c.nom, c.reference"
    );
    $req->execute([(int) $idResponsable, (int) $idCaissier, (int) $idCaisse]);
    return $req->fetch(PDO::FETCH_ASSOC) ?: [
        'id_caisse' => null, 'caisse' => '', 'reference_caisse' => '',
        'entrees' => 0, 'sorties' => 0, 'nombre_attente' => 0, 'montant_attente' => 0
    ];
}

function obtenirOperationsCaissierResponsable($idResponsable, $idCaissier, $idCaisse, $limite = null) {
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
                t_depense.id_transfert AS transfert_depense_id,
                COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                         CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                         CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
         FROM caisse_responsable cr
         INNER JOIN operation o ON o.id_caisse = cr.id_caisse
         INNER JOIN caisse_caissier cc ON cc.id_caisse = o.id_caisse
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
         WHERE cr.id_responsable = ? AND cc.id_caissier = ? AND cc.id_caisse = ?
         ORDER BY o.date_heure DESC, o.id_operation DESC
         ";
    if ($limite !== null) {
        $sql .= 'LIMIT ' . max(1, (int) $limite);
    }
    $req = $connexion->prepare($sql);
    $req->execute([(int) $idResponsable, (int) $idCaissier, (int) $idCaisse]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirDerniereOperationCaissier($idResponsable, $idCaissier, $idCaisse) {
    $operations = obtenirOperationsCaissierResponsable($idResponsable, $idCaissier, $idCaisse, 1);
    return $operations[0] ?? null;
}

function rechercherCaissiersResponsable($idResponsable, $recherche = '', $statut = '') {
    global $connexion;
    $sql = "SELECT DISTINCT ca.*, c.id_caisse, c.nom AS caisse, c.reference AS reference_caisse,
                   c.etat AS etat_caisse
            FROM caisse_responsable cr
            INNER JOIN caisse c ON c.id_caisse = cr.id_caisse
            INNER JOIN caisse_caissier cc ON cc.id_caisse = c.id_caisse
            INNER JOIN caissier ca ON ca.id_caissier = cc.id_caissier
            WHERE cr.id_responsable = ?";
    $params = [(int) $idResponsable];
    if ($recherche !== '') {
        $sql .= " AND (ca.nom LIKE ? OR ca.prenom LIKE ? OR ca.email LIKE ? OR c.nom LIKE ? OR c.reference LIKE ?)";
        for ($i = 0; $i < 5; $i++) {
            $params[] = '%' . $recherche . '%';
        }
    }
    if ($statut !== '') {
        $etatActif = "LOWER(TRIM(COALESCE(ca.etat, 'actif'))) IN ('actif', 'active', 'activee', 'activé', 'activée')";
        $statutActif = "LOWER(TRIM(COALESCE(ca.statut, ''))) = 'actif'";
        if ($statut === 'actif') {
            $sql .= " AND {$statutActif} AND {$etatActif}";
        } else {
            $sql .= " AND NOT ({$statutActif} AND {$etatActif})";
        }
    }
    $sql .= " ORDER BY ca.nom ASC, ca.prenom ASC";
    $req = $connexion->prepare($sql);
    $req->execute($params);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirFluxSeptJoursResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT DATE(o.date_heure) AS jour,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' THEN o.montant ELSE 0 END) AS entrees,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' THEN o.montant ELSE 0 END) AS sorties
         FROM caisse_responsable cr
         INNER JOIN operation o ON o.id_caisse = cr.id_caisse
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = cr.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE cr.id_responsable = ?
           AND o.statut_de_validation = 'valider'
           " . conditionEtatGestion('caisse_operation', 'actif') . "
           AND o.date_heure >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(o.date_heure)"
    );
    $req->execute([(int) $idResponsable]);
    $flux = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $flux[$ligne['jour']] = $ligne;
    }
    return $flux;
}

function obtenirPreferencesResponsable($idResponsable) {
    $cleSession = 'preferences_responsable_' . (int) $idResponsable;
    $valeursParDefaut = [
        'devise' => 'XOF',
        'format_date' => 'court',
        'notif_attente' => 1,
        'notif_negatif' => 1
    ];
    $preferences = $_SESSION[$cleSession] ?? [];
    return is_array($preferences) ? array_merge($valeursParDefaut, $preferences) : $valeursParDefaut;
}

function modifierPreferencesResponsable($idResponsable, $devise, $formatDate, $notifAttente, $notifNegatif) {
    $cleSession = 'preferences_responsable_' . (int) $idResponsable;
    $_SESSION[$cleSession] = [
        'devise' => 'XOF',
        'format_date' => in_array($formatDate, ['court', 'jj/mm/aaaa', 'iso'], true) ? $formatDate : 'court',
        'notif_attente' => $notifAttente ? 1 : 0,
        'notif_negatif' => $notifNegatif ? 1 : 0
    ];
    return true;
}

function formaterDateResponsable($valeur, $formatDate = 'court', $avecHeure = false) {
    if ($valeur === null || $valeur === '') {
        return '-';
    }

    $horodatage = strtotime((string) $valeur);
    if ($horodatage === false) {
        throw new UnexpectedValueException('Date invalide pour l’affichage.');
    }

    $formats = [
        'court' => 'd/m/y',
        'jj/mm/aaaa' => 'd/m/Y',
        'iso' => 'Y-m-d',
    ];
    $format = $formats[$formatDate] ?? $formats['court'];
    if ($avecHeure) {
        $format .= ' H:i';
    }
    return date($format, $horodatage);
}