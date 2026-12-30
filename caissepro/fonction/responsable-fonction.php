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

function operationAuteurEstAutoriseResponsable(array $operation, $idResponsable, $idCaissierAffecte) {
    $idResponsable = (int) $idResponsable;
    if ($idResponsable <= 0) {
        return false;
    }

    $idAuteur = (int) ($operation['saisi_par_id'] ?? 0);
    if (($operation['saisi_par_role'] ?? '') === 'responsable') {
        return $idAuteur === $idResponsable;
    }

    $idCaissierAffecte = (int) $idCaissierAffecte;
    return ($operation['saisi_par_role'] ?? '') === 'caissier'
        && $idCaissierAffecte > 0
        && $idAuteur === $idCaissierAffecte
        && (int) ($operation['id_caissier'] ?? 0) === $idCaissierAffecte;
}

function operationEstActionnableResponsable(array $operation, $idResponsable) {
    $idResponsable = (int) $idResponsable;
    return $idResponsable > 0
        && ($operation['statut_de_validation'] ?? '') === 'en attente'
        && (int) ($operation['id_responsable_caisse'] ?? 0) === $idResponsable
        && !operationHistoriqueLieeATransfert($operation)
        && operationAuteurEstAutoriseResponsable(
            $operation,
            $idResponsable,
            $operation['id_caissier_caisse'] ?? 0
        );
}

function formaterAuteurOperationResponsable(array $operation) {
    return trim((string) ($operation['auteur'] ?? ''));
}

function rendreActionsOperationResponsable(array $operation, $idResponsable) {
    if (($operation['statut_de_validation'] ?? '') !== 'en attente') {
        return;
    }
    if (operationHistoriqueLieeATransfert($operation)) {
        echo '<small>Traitement du transfert réservé à l’administrateur.</small>';
        return;
    }
    if (!operationEstActionnableResponsable($operation, $idResponsable)) {
        echo '<small>Traitement réservé à l’administrateur pour cette opération.</small>';
        return;
    }

    $idOperation = (int) ($operation['id_operation'] ?? 0);
    if ($idOperation <= 0) {
        return;
    }
    $csrfToken = htmlspecialchars(obtenirCsrfTokenResponsable(), ENT_QUOTES, 'UTF-8');
    ?>
    <form method="post" action="" class="cellule-actions cellule-actions-icones">
      <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
      <input type="hidden" name="id_operation" value="<?= $idOperation ?>">
      <button type="submit" name="action" value="valider_operation" class="btn-enregistrer"
              aria-label="Valider l'opération" title="Valider"
              data-confirm="Confirmer la validation de cette opération ?"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
      <button type="submit" name="action" value="rejeter_operation" class="btn-rejeter"
              aria-label="Rejeter l'opération" title="Rejeter"
              data-confirm="Confirmer le rejet de cette opération ?"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </form>
    <?php
}

// Retourne les caisses placées sous la responsabilité de l'utilisateur connecté.
function obtenirCaissesResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT c.*
         FROM caisse c
         WHERE c.id_responsable = ?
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
         WHERE c.id_responsable = ?
           AND c.id_caissier IS NULL
         ORDER BY c.date_creation DESC, c.nom ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCaissiersResponsable($idResponsable) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT DISTINCT ca.*, c.id_caisse, c.nom AS caisse, c.reference AS reference_caisse
         FROM caisse c
         INNER JOIN caissier ca ON ca.id_caissier = c.id_caissier
         WHERE c.id_responsable = ?
         ORDER BY ca.nom ASC, ca.prenom ASC"
    );
    $req->execute([(int) $idResponsable]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirOperationsResponsable($idResponsable, $recherche = '', $typeFlux = '', $statut = '', $limite = null) {
    global $connexion;
    $sql = "SELECT o.*, c.id_responsable AS id_responsable_caisse,
                   c.id_caissier AS id_caissier_caisse, ca.nom AS caisse,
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
            FROM caisse c
            INNER JOIN operation o ON o.id_caisse = c.id_caisse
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
            WHERE c.id_responsable = ?";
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
    if ($limite !== null) {
        $sql .= ' LIMIT ' . max(1, min(1000, (int) $limite));
    }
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
              INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = ord.id_caisse
              WHERE caisse_operation.id_responsable = ?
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
                INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = os.id_caisse
                WHERE caisse_operation.id_responsable = ?
                  AND os.statut_de_validation = 'en attente'"
                . conditionEtatGestion('caisse_operation', 'actif') . ")) AS en_attente
         FROM caisse caisse_operation
         INNER JOIN operation o ON o.id_caisse = caisse_operation.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE caisse_operation.id_responsable = ?" . conditionEtatGestion('caisse_operation', 'actif')
    );
    $req->execute([(int) $idResponsable, (int) $idResponsable, (int) $idResponsable]);
    return $req->fetch(PDO::FETCH_ASSOC) ?: [
        'entrees' => 0,
        'sorties' => 0,
        'en_attente' => 0
    ];
}

function traiterOperationResponsable($idResponsable, $idOperation, $statut) {
    global $connexion;

    $idResponsable = filter_var($idResponsable, FILTER_VALIDATE_INT);
    $idOperation = filter_var($idOperation, FILTER_VALIDATE_INT);
    if ($idResponsable === false || $idResponsable <= 0 || $idOperation === false || $idOperation <= 0) {
        throw new InvalidArgumentException('Identifiant de responsable ou d’opération invalide.');
    }
    if (($_SESSION['role'] ?? '') !== 'responsable' || (int) ($_SESSION['id'] ?? 0) !== $idResponsable) {
        throw new DomainException('Vous n’êtes pas autorisé à traiter cette opération.');
    }
    if (!in_array($statut, ['valider', 'rejeter'], true)) {
        throw new InvalidArgumentException('Action de traitement invalide.');
    }
    $connexion->beginTransaction();
    try {
        verifierUtilisateurActif('responsable', $idResponsable, true);

        $req = $connexion->prepare(
            "SELECT o.id_operation, o.id_caisse, o.montant, o.statut_de_validation,
                    o.saisi_par_role, o.saisi_par_id, o.id_caissier,
                    COALESCE(o.type_flux, cat.type_flux) AS type_flux
             FROM operation o
             LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
             WHERE o.id_operation = ?
             FOR UPDATE"
        );
        $req->execute([$idOperation]);
        $operation = $req->fetch(PDO::FETCH_ASSOC);
        if (!$operation) {
            throw new DomainException('Cette opération est inexistante ou hors de votre périmètre.');
        }

        $req = $connexion->prepare(
            "SELECT id_responsable, id_caissier
             FROM caisse
             WHERE id_caisse = ?
             FOR UPDATE"
        );
        $req->execute([(int) $operation['id_caisse']]);
        $caisse = $req->fetch(PDO::FETCH_ASSOC);
        if (!$caisse || (int) $caisse['id_responsable'] !== $idResponsable) {
            throw new DomainException('Cette opération est inexistante ou hors de votre périmètre.');
        }

        $idCaissierAffecte = (int) ($caisse['id_caissier'] ?? 0);
        if (!operationAuteurEstAutoriseResponsable($operation, $idResponsable, $idCaissierAffecte)) {
            throw new DomainException('Cette opération n’a pas été saisie par vous ou par un caissier actuellement affecté à cette caisse.');
        }
        if ($operation['statut_de_validation'] !== 'en attente') {
            throw new RuntimeException('Cette opération a déjà été traitée.');
        }

        $req = $connexion->prepare(
            "SELECT id_transfert
             FROM transfert_caisse
             WHERE id_operation_sortie = ?
                OR id_operation_entree = ?
                OR id_operation_depense = ?
             FOR UPDATE"
        );
        $req->execute([$idOperation, $idOperation, $idOperation]);
        if ($req->fetchColumn() !== false) {
            throw new DomainException('Les opérations liées à un transfert doivent être traitées avec le transfert par l’administrateur.');
        }

        if ($statut === 'valider') {
            if (!in_array($operation['type_flux'], ['entree', 'sortie'], true)) {
                throw new RuntimeException('Le type de flux de cette opération est invalide.');
            }
            if ($operation['type_flux'] === 'sortie'
                && (float) obtenirSoldeCaisse((int) $operation['id_caisse']) < (int) $operation['montant']) {
                throw new RuntimeException('Validation impossible : cette opération rendrait le solde de la caisse négatif.');
            }

            $req = $connexion->prepare(
                "UPDATE operation
                 SET statut_de_validation = 'valider', date_validation = NOW(), id_responsable = ?
                 WHERE id_operation = ? AND id_caisse = ? AND statut_de_validation = 'en attente'"
            );
            $req->execute([$idResponsable, $idOperation, (int) $operation['id_caisse']]);
        } else {
            $req = $connexion->prepare(
                "UPDATE operation
                 SET statut_de_validation = 'rejeter', date_validation = NOW(),
                     id_responsable = ?
                 WHERE id_operation = ? AND id_caisse = ? AND statut_de_validation = 'en attente'"
            );
            $req->execute([
                $idResponsable,
                $idOperation,
                (int) $operation['id_caisse']
            ]);
        }
        if ($req->rowCount() !== 1) {
            throw new RuntimeException('Cette opération a déjà été traitée.');
        }

        $connexion->commit();
        return true;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

function validerOperationResponsable($idResponsable, $idOperation) {
    return traiterOperationResponsable($idResponsable, $idOperation, 'valider');
}

function rejeterOperationResponsable($idResponsable, $idOperation) {
    return traiterOperationResponsable($idResponsable, $idOperation, 'rejeter');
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

function construireFiltresOperationsResponsable($idResponsable, $recherche, $typeFlux, $idCaisse, $idCategorie, $statut, $idCaissier) {
    $conditions = ['c.id_responsable = ?'];
    $params = [(int) $idResponsable];

    if ($recherche !== '') {
        $conditions[] = '(o.reference LIKE ? OR o.motif LIKE ?)';
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }
    if ($typeFlux !== '') {
        $conditions[] = 'COALESCE(o.type_flux, cat.type_flux) = ?';
        $params[] = $typeFlux;
    }
    if ($idCaisse !== '') {
        $conditions[] = 'o.id_caisse = ?';
        $params[] = (int) $idCaisse;
    }
    if ($idCategorie !== '') {
        $conditions[] = 'o.id_categorie = ?';
        $params[] = (int) $idCategorie;
    }
    if ($statut !== '') {
        $conditions[] = 'o.statut_de_validation = ?';
        $params[] = $statut;
    }
    if ($idCaissier !== '') {
        $conditions[] = 'o.id_caisse IN (
            SELECT c.id_caisse FROM caisse c WHERE c.id_caissier = ?
        )';
        $params[] = (int) $idCaissier;
    }

    return [$conditions, $params];
}

function obtenirNombreOperationsResponsableFiltrees($idResponsable, $recherche = '', $typeFlux = '', $idCaisse = '', $idCategorie = '', $statut = '', $idCaissier = '') {
    global $connexion;
    [$conditions, $params] = construireFiltresOperationsResponsable(
        $idResponsable,
        $recherche,
        $typeFlux,
        $idCaisse,
        $idCategorie,
        $statut,
        $idCaissier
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

function obtenirOperationsResponsableFiltrees($idResponsable, $recherche = '', $typeFlux = '', $idCaisse = '', $idCategorie = '', $statut = '', $idCaissier = '', $limite = null, $offset = 0) {
    global $connexion;
    [$conditions, $params] = construireFiltresOperationsResponsable(
        $idResponsable,
        $recherche,
        $typeFlux,
        $idCaisse,
        $idCategorie,
        $statut,
        $idCaissier
    );
    $sql = "SELECT o.*, c.id_responsable AS id_responsable_caisse,
                   c.id_caissier AS id_caissier_caisse,
                   ca.nom AS caisse, ca.reference AS reference_caisse,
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
            FROM caisse c
            INNER JOIN operation o ON o.id_caisse = c.id_caisse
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

function obtenirCategoriesResponsable($idResponsable, $filtreEtat = 'tous', $caissesActivesUniquement = false) {
    global $connexion;
    $filtreCaissesActives = $caissesActivesUniquement
        ? conditionEtatGestion('caisse_associee', 'actif')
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
                 SELECT caisse_associee.id_caisse
                 FROM caisse caisse_associee
                 WHERE caisse_associee.id_responsable = ?" . $filtreCaissesActives . "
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
                 SELECT id_caisse FROM caisse WHERE id_responsable = ?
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
         FROM caisse c
         LEFT JOIN operation o ON o.id_caisse = c.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE c.id_responsable = ? AND c.id_caissier = ? AND c.id_caisse = ?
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
    $sql = "SELECT o.*, c.id_responsable AS id_responsable_caisse,
                c.id_caissier AS id_caissier_caisse, ca.nom AS caisse,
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
         FROM caisse c
         INNER JOIN operation o ON o.id_caisse = c.id_caisse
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
         WHERE c.id_responsable = ? AND c.id_caissier = ? AND c.id_caisse = ?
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
            FROM caisse c
            INNER JOIN caissier ca ON ca.id_caissier = c.id_caissier
            WHERE c.id_responsable = ?";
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
         FROM caisse caisse_operation
         INNER JOIN operation o ON o.id_caisse = caisse_operation.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE caisse_operation.id_responsable = ?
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
    $preferences = [
        'format_date' => obtenirFormatDateUtilisateur('responsable', $idResponsable)
    ];
    $preferences['notifications'] = obtenirPreferencesNotifications('responsable', $idResponsable);
    $preferences['notif_attente'] = $preferences['notifications']['operation_soumise'];
    $preferences['notif_negatif'] = $preferences['notifications']['solde_negatif'];
    return $preferences;
}

function modifierPreferencesResponsable($idResponsable, $formatDate, $notifAttente, $notifNegatif, array $notifications = []) {
    $notifications = array_merge(obtenirPreferencesNotifications('responsable', $idResponsable), $notifications);
    $notifications['operation_soumise'] = $notifAttente ? 1 : 0;
    $notifications['solde_negatif'] = $notifNegatif ? 1 : 0;
    return modifierPreferencesUtilisateur('responsable', $idResponsable, $formatDate, $notifications);
}

function formaterDateResponsable($valeur, $formatDate = 'court', $avecHeure = false) {
    return formaterDateCaissepro($valeur, $formatDate, $avecHeure);
}