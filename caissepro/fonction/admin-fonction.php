<?php

require_once __DIR__ . '/../db/config.php';

function normaliserFiltreEtatGestion($etat) {
    if (!is_string($etat)) {
        return 'actif';
    }

    $etat = strtolower(trim($etat));
    if (in_array($etat, ['actif', 'actifs'], true)) {
        return 'actif';
    }
    if (in_array($etat, ['inactif', 'inactifs'], true)) {
        return 'inactif';
    }
    return $etat === 'tous' ? 'tous' : 'actif';
}

// Produit la condition SQL correspondant au filtre actif ou inactif.
function conditionEtatGestion($alias, $filtre) {
    if (!in_array($filtre, ['actif', 'inactif'], true)) {
        return '';
    }

    $expression = "LOWER(COALESCE(NULLIF(TRIM($alias.etat), ''), 'actif'))";
    $conditionActif = "$expression IN ('actif', 'active', 'activé', 'activée')";
    return $filtre === 'actif'
        ? ' AND ' . $conditionActif
        : ' AND NOT (' . $conditionActif . ')';
}

function etatGestionActif($etat) {
    $etat = trim((string) $etat);
    if ($etat === '') {
        return true;
    }
    $etat = mb_strtolower($etat);
    return in_array($etat, ['actif', 'active', 'activé', 'activée'], true);
}

// Cette fonction calcule le total des montants des opérations d'entrée validées.
function obtenirTotalMontantEntree() {
    global $connexion;

    $query = "SELECT SUM(o.montant) AS total_montant
              FROM operation o
              INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
              LEFT JOIN categorie c ON o.id_categorie = c.id_categorie
              WHERE COALESCE(o.type_flux, c.type_flux) = 'entree'
              AND o.statut_de_validation = 'valider'" . conditionEtatGestion('caisse_operation', 'actif');

    $req = $connexion->prepare($query);
    $req->execute();
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['total_montant'] ?? 0;
}

// Cette fonction calcule le total des montants des opérations de sortie validées.
function obtenirTotalMontantSortie() {
    global $connexion;

    $query = "SELECT SUM(o.montant) AS total_montant
              FROM operation o
              INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
              LEFT JOIN categorie c ON o.id_categorie = c.id_categorie
              WHERE COALESCE(o.type_flux, c.type_flux) = 'sortie'
              AND o.statut_de_validation = 'valider'" . conditionEtatGestion('caisse_operation', 'actif');

    $req = $connexion->prepare($query);
    $req->execute();
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['total_montant'] ?? 0;
}

// Cette fonction compte les opérations dont la validation est en attente.
function obtenirNombreOperationsEnAttente() {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT COUNT(*)
         FROM operation o
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
         WHERE o.statut_de_validation = 'en attente'
           AND " . conditionOperationEnAttenteAValider('o')
            . conditionEtatGestion('caisse_operation', 'actif')
    );
    $req->execute();
    return (int) $req->fetchColumn();
}

function conditionOperationEnAttenteAValider($alias) {
    return "(
        NOT EXISTS (
            SELECT 1 FROM transfert_caisse t
            WHERE t.id_operation_sortie = $alias.id_operation
               OR t.id_operation_entree = $alias.id_operation
               OR t.id_operation_depense = $alias.id_operation
        )
        OR EXISTS (
            SELECT 1 FROM transfert_caisse t
            WHERE t.id_operation_sortie = $alias.id_operation
        )
    )";
}

// Cette fonction calcule le solde global en soustrayant les sorties validées des entrées validées.
function obtenirSoldeTotal() {
    $totalEntree = obtenirTotalMontantEntree();
    $totalSortie = obtenirTotalMontantSortie();

    return $totalEntree - $totalSortie;
}

// Cette fonction récupère la liste des administrateurs triée par nom.
function obtenirAdministrateurs($filtreEtat = 'tous') {
    global $connexion;

    $query = "SELECT id_admin, nom, prenom, email, statut, etat
              FROM administrateur a
              WHERE 1 = 1" . conditionEtatGestion('a', $filtreEtat) . "
              ORDER BY nom ASC, prenom ASC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction récupère la liste des caissiers triée par nom.
function obtenirCaissiers($filtreEtat = 'tous') {
    global $connexion;

    $query = "SELECT id_caissier, nom, prenom, email, statut, etat
              FROM caissier c
              WHERE 1 = 1" . conditionEtatGestion('c', $filtreEtat) . "
              ORDER BY nom ASC, prenom ASC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Liste les caissiers actifs, y compris ceux déjà affiliés à d'autres caisses.
function obtenirCaissiersDisponibles($idCaisse = null) {
    global $connexion;
    $query = "SELECT DISTINCT c.id_caissier, c.nom, c.prenom, c.email, c.statut, c.etat
              FROM caissier c
              WHERE (c.statut = 'Actif'" . conditionEtatGestion('c', 'actif') . ")";
    $parametres = [];
    if ($idCaisse !== null) {
        $idCaisse = filter_var($idCaisse, FILTER_VALIDATE_INT);
        if ($idCaisse === false || $idCaisse <= 0) {
            throw new InvalidArgumentException('Identifiant de caisse invalide.');
        }
        $query .= " OR EXISTS (
                        SELECT 1 FROM caisse_caissier a
                        WHERE a.id_caissier = c.id_caissier AND a.id_caisse = ?
                    )";
        $parametres[] = $idCaisse;
    }
    $query .= " ORDER BY c.nom ASC, c.prenom ASC";
    $req = $connexion->prepare($query);
    $req->execute($parametres);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Liste les responsables actifs disponibles pour superviser une caisse.
function obtenirResponsablesDisponibles($idCaisse = null) {
    global $connexion;
    $query = "SELECT DISTINCT r.id_responsable, r.nom, r.prenom, r.email, r.statut, r.etat
              FROM responsable r
              WHERE (r.statut = 'Actif'" . conditionEtatGestion('r', 'actif') . ")";
    $parametres = [];
    if ($idCaisse !== null) {
        $idCaisse = filter_var($idCaisse, FILTER_VALIDATE_INT);
        if ($idCaisse === false || $idCaisse <= 0) {
            throw new InvalidArgumentException('Identifiant de caisse invalide.');
        }
        $query .= " OR EXISTS (
                        SELECT 1 FROM caisse_responsable a
                        WHERE a.id_responsable = r.id_responsable AND a.id_caisse = ?
                    )";
        $parametres[] = $idCaisse;
    }
    $query .= " ORDER BY r.nom ASC, r.prenom ASC";
    $req = $connexion->prepare($query);
    $req->execute($parametres);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction récupère la liste des responsables triée par nom.
function obtenirResponsables($filtreEtat = 'tous') {
    global $connexion;

    $query = "SELECT id_responsable, nom, prenom, email, statut, etat
              FROM responsable r
              WHERE 1 = 1" . conditionEtatGestion('r', $filtreEtat) . "
              ORDER BY nom ASC, prenom ASC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction récupère toutes les caisses avec le nom de leur administrateur.
function obtenirCaisses($filtreEtat = 'tous') {
    global $connexion;

    $query = "SELECT c.id_caisse,
                     c.reference,
                     c.nom,
                     c.date_creation,
                     c.date_fermeture,
                     c.etat,
                     c.id_admin,
                     CONCAT(a.prenom, ' ', a.nom) AS administrateur
              FROM caisse c
              LEFT JOIN administrateur a ON c.id_admin = a.id_admin
              WHERE 1 = 1" . conditionEtatGestion('c', $filtreEtat) . "
              ORDER BY c.date_creation DESC, c.nom ASC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction recherche une caisse à partir de son identifiant.
function obtenirCaisseParId($idCaisse) {
    global $connexion;

    $query = "SELECT c.id_caisse,
                     c.reference,
                     c.nom,
                     c.date_creation,
                     c.date_fermeture,
                     c.etat,
                     c.id_admin,
                     CONCAT(a.prenom, ' ', a.nom) AS administrateur
              FROM caisse c
              LEFT JOIN administrateur a ON c.id_admin = a.id_admin
              WHERE c.id_caisse = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCaisse]);

    return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Cette fonction récupère toutes les catégories avec les compteurs par statut et les montants validés.
function obtenirCategories($filtreEtat = 'tous', $caissesActivesUniquement = false) {
    global $connexion;

    $filtreCaisse = $caissesActivesUniquement
        ? " AND EXISTS (
              SELECT 1 FROM caisse caisse_operation
              WHERE caisse_operation.id_caisse = o.id_caisse"
            . conditionEtatGestion('caisse_operation', 'actif') . "
          )"
        : '';
    $query = "SELECT c.id_categorie,
                     c.libelle,
                     c.type_flux,
                     c.etat,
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
              LEFT JOIN operation o
                  ON o.id_categorie = c.id_categorie" . $filtreCaisse . "
              WHERE 1 = 1" . conditionEtatGestion('c', $filtreEtat) . "
              GROUP BY c.id_categorie, c.libelle, c.type_flux, c.etat
              ORDER BY c.libelle ASC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction recherche une catégorie à partir de son identifiant et calcule ses statistiques.
function obtenirCategorieParId($idCategorie) {
    global $connexion;

    $query = "SELECT c.id_categorie,
                     c.libelle,
                     c.type_flux,
                     c.etat,
                     COUNT(o.id_operation) AS nombre_operations,
                     COALESCE(SUM(o.montant), 0) AS total_montant
              FROM categorie c
              LEFT JOIN operation o
                  ON o.id_categorie = c.id_categorie
                 AND o.statut_de_validation = 'valider'
              WHERE c.id_categorie = ?
              GROUP BY c.id_categorie, c.libelle, c.type_flux, c.etat";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCategorie]);

    return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Cette fonction récupère toutes les opérations avec les noms liés à chaque opération.
function obtenirOperations() {
    global $connexion;

    $query = "SELECT o.id_operation,
                     o.reference,
                     o.motif,
                     o.montant,
                     o.date_heure,
                     o.statut_de_validation,
                     o.date_validation,
                     o.id_admin,
                     o.id_caissier,
                     o.id_responsable,
                     o.id_caisse,
                     o.id_categorie,
                     ca.nom AS caisse,
                     ca.reference AS reference_caisse,
                     COALESCE(cat.libelle, CASE o.type_flux
                         WHEN 'entree' THEN 'Transfert entrant'
                         WHEN 'sortie' THEN 'Transfert sortant'
                     END) AS categorie,
                     COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                     CONCAT(cai.prenom, ' ', cai.nom) AS caissier,
                     CONCAT(res.prenom, ' ', res.nom) AS responsable,
                     CONCAT(adm.prenom, ' ', adm.nom) AS administrateur,
                     COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                              CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                              CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
              FROM operation o
              LEFT JOIN caisse ca ON o.id_caisse = ca.id_caisse
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              LEFT JOIN caissier cai ON o.id_caissier = cai.id_caissier
              LEFT JOIN responsable res ON o.id_responsable = res.id_responsable
              LEFT JOIN administrateur adm ON o.id_admin = adm.id_admin
              LEFT JOIN administrateur auteur_admin
                ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
              LEFT JOIN caissier auteur_caissier
                ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
              LEFT JOIN responsable auteur_responsable
                ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
              ORDER BY o.date_heure DESC, o.id_operation DESC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction recherche une opération à partir de son identifiant avec ses informations liées.
function obtenirOperationParId($idOperation) {
    global $connexion;

    $query = "SELECT o.*,
                     ca.nom AS caisse,
                     ca.reference AS reference_caisse,
                     COALESCE(cat.libelle, CASE o.type_flux
                         WHEN 'entree' THEN 'Transfert entrant'
                         WHEN 'sortie' THEN 'Transfert sortant'
                     END) AS categorie,
                     COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                     CONCAT(cai.prenom, ' ', cai.nom) AS caissier,
                     CONCAT(res.prenom, ' ', res.nom) AS responsable,
                     CONCAT(adm.prenom, ' ', adm.nom) AS administrateur,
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
              FROM operation o
              LEFT JOIN caisse ca ON o.id_caisse = ca.id_caisse
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              LEFT JOIN caissier cai ON o.id_caissier = cai.id_caissier
              LEFT JOIN responsable res ON o.id_responsable = res.id_responsable
              LEFT JOIN administrateur adm ON o.id_admin = adm.id_admin
              LEFT JOIN administrateur auteur_admin
                ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
              LEFT JOIN caissier auteur_caissier
                ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
              LEFT JOIN responsable auteur_responsable
                ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
              WHERE o.id_operation = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idOperation]);

    return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Cette fonction recherche les opérations selon le motif, la référence, le type de flux, la caisse ou la catégorie.
function rechercherOperations($recherche = '', $typeFlux = '', $idCaisse = null, $idCategorie = null, $statut = '', $limite = null) {
    global $connexion;

    $query = "SELECT o.*,
                     ca.nom AS caisse,
                     COALESCE(cat.libelle, CASE o.type_flux
                         WHEN 'entree' THEN 'Transfert entrant'
                         WHEN 'sortie' THEN 'Transfert sortant'
                     END) AS categorie,
                     COALESCE(o.type_flux, cat.type_flux) AS type_flux,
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
              FROM operation o
              LEFT JOIN caisse ca ON o.id_caisse = ca.id_caisse
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              LEFT JOIN caissier cai ON o.id_caissier = cai.id_caissier
              LEFT JOIN responsable res ON o.id_responsable = res.id_responsable
              LEFT JOIN administrateur adm ON o.id_admin = adm.id_admin
              LEFT JOIN administrateur auteur_admin
                ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
              LEFT JOIN caissier auteur_caissier
                ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
              LEFT JOIN responsable auteur_responsable
                ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
              WHERE 1 = 1";

    $params = [];

    if ($recherche !== '') {
        $query .= " AND (o.motif LIKE ? OR o.reference LIKE ?)";
        $params[] = '%' . $recherche . '%';
        $params[] = '%' . $recherche . '%';
    }

    if ($typeFlux !== '') {
        $query .= " AND COALESCE(o.type_flux, cat.type_flux) = ?";
        $params[] = $typeFlux;
    }

    if ($idCaisse !== null && $idCaisse !== '') {
        $query .= " AND o.id_caisse = ?";
        $params[] = (int) $idCaisse;
    }

    if ($idCategorie !== null && $idCategorie !== '') {
        $query .= " AND o.id_categorie = ?";
        $params[] = (int) $idCategorie;
    }

    if ($statut !== '') {
        $query .= " AND o.statut_de_validation = ?";
        $params[] = $statut;
    }

    $query .= " ORDER BY o.date_heure DESC, o.id_operation DESC";
    if ($limite !== null) {
        $query .= ' LIMIT ' . max(1, min(1000, (int) $limite));
    }

    $req = $connexion->prepare($query);
    $req->execute($params);

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function formaterValidateurOperation($validateur) {
    $validateur = trim((string) $validateur);
    if ($validateur === '') {
        return '';
    }

    if (!preg_match('/^(administrateur|responsable)\s+(.+)$/iu', $validateur, $correspondance)) {
        return $validateur;
    }

    $role = mb_strtolower($correspondance[1], 'UTF-8') === 'administrateur' ? 'admin' : 'respo';
    $noms = preg_split('/\s+/u', trim($correspondance[2]), -1, PREG_SPLIT_NO_EMPTY);
    if (!$noms) {
        return $role;
    }

    $prenom = array_shift($noms);
    $nom = implode(' ', $noms);
    $identite = $nom !== ''
        ? $nom . ' ' . mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8')
        : mb_strtoupper(mb_substr($prenom, 0, 1, 'UTF-8'), 'UTF-8');

    return $role . ' ' . $identite;
}

// Cette fonction récupère les opérations en attente de validation avec leurs informations liées.
function obtenirOperationsEnAttente($caissesActivesUniquement = false) {
    global $connexion;

    $filtreCaisse = $caissesActivesUniquement
        ? conditionEtatGestion('ca', 'actif')
        : '';
    $query = "SELECT o.*,
                     ca.nom AS caisse,
                     COALESCE(cat.libelle, CASE o.type_flux
                         WHEN 'entree' THEN 'Transfert entrant'
                         WHEN 'sortie' THEN 'Transfert sortant'
                     END) AS categorie,
                     COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                     CONCAT(cai.prenom, ' ', cai.nom) AS caissier
              FROM operation o
              LEFT JOIN caisse ca ON o.id_caisse = ca.id_caisse
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              LEFT JOIN caissier cai ON o.id_caissier = cai.id_caissier
              WHERE o.statut_de_validation = 'en attente'
                AND " . conditionOperationEnAttenteAValider('o') . "
                " . $filtreCaisse . "
              ORDER BY o.date_heure DESC, o.id_operation DESC";

    $req = $connexion->prepare($query);
    $req->execute();

    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Cette fonction calcule le solde validé d'une caisse à partir de ses entrées et sorties.
function obtenirSoldeCaisse($idCaisse) {
    global $connexion;

    $query = "SELECT COALESCE(SUM(
                       CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' THEN o.montant
                            WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' THEN -o.montant
                       ELSE 0 END
              ), 0) AS solde
              FROM operation o
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              WHERE o.id_caisse = ?
                AND o.statut_de_validation = 'valider'";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCaisse]);
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['solde'] ?? 0;
}

// Cette fonction retourne les statistiques globales d'une caisse.
function obtenirResumeCaisse($idCaisse) {
    global $connexion;

    $query = "SELECT COUNT(o.id_operation) AS nombre_operations,
                     (COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente'
                                  AND NOT EXISTS (
                                      SELECT 1 FROM transfert_caisse t
                                      WHERE t.id_operation_sortie = o.id_operation
                                         OR t.id_operation_entree = o.id_operation
                                         OR t.id_operation_depense = o.id_operation
                                  ) THEN 1 ELSE 0 END), 0)
                      + (SELECT COUNT(*)
                         FROM transfert_caisse t
                         INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
                         WHERE os.id_caisse = ?
                           AND os.statut_de_validation = 'en attente')) AS operations_en_attente,
                     COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_entrees,
                     COALESCE(SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END), 0) AS total_sorties,
                     (COALESCE(SUM(CASE WHEN o.statut_de_validation = 'en attente'
                                           AND NOT EXISTS (
                                               SELECT 1 FROM transfert_caisse t
                                               WHERE t.id_operation_sortie = o.id_operation
                                                  OR t.id_operation_entree = o.id_operation
                                                  OR t.id_operation_depense = o.id_operation
                                           ) THEN o.montant ELSE 0 END), 0)
                      + (SELECT COALESCE(SUM(t.montant), 0)
                         FROM transfert_caisse t
                         INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
                         WHERE os.id_caisse = ?
                           AND os.statut_de_validation = 'en attente')) AS montant_en_attente
              FROM operation o
              LEFT JOIN categorie cat ON o.id_categorie = cat.id_categorie
              WHERE o.id_caisse = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCaisse, (int) $idCaisse, (int) $idCaisse]);

    return $req->fetch(PDO::FETCH_ASSOC) ?: [
        'nombre_operations' => 0,
        'operations_en_attente' => 0,
        'total_entrees' => 0,
        'total_sorties' => 0,
        'montant_en_attente' => 0
    ];
}

// Cette fonction compte toutes les opérations liées à une catégorie.
function obtenirNombreOperationsCategorie($idCategorie) {
    global $connexion;

    $query = "SELECT COUNT(*) AS nombre_operations
              FROM operation
              WHERE id_categorie = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCategorie]);
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['nombre_operations'] ?? 0;
}

// Cette fonction compte toutes les opérations saisies par un caissier.
function obtenirNombreOperationsCaissier($idCaissier) {
    global $connexion;

    $query = "SELECT COUNT(*) AS nombre_operations
              FROM operation
              WHERE saisi_par_role = 'caissier' AND saisi_par_id = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idCaissier]);
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['nombre_operations'] ?? 0;
}

function obtenirNombreOperationsResponsable($idResponsable) {
    global $connexion;

    $query = "SELECT COUNT(*) AS nombre_operations
              FROM operation
              WHERE saisi_par_role = 'responsable' AND saisi_par_id = ?";

    $req = $connexion->prepare($query);
    $req->execute([(int) $idResponsable]);
    $result = $req->fetch(PDO::FETCH_ASSOC);

    return $result['nombre_operations'] ?? 0;
}

function obtenirNombreOperationsAdministrateur($idAdministrateur) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT COUNT(*) FROM operation
         WHERE saisi_par_role = 'administrateur' AND saisi_par_id = ?"
    );
    $req->execute([(int) $idAdministrateur]);
    return (int) $req->fetchColumn();
}

function obtenirNombreOperationsAssociees($type, $id) {
    global $connexion;

    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        throw new InvalidArgumentException('Identifiant invalide.');
    }

    $relations = [
        'caisse' => ['condition' => 'id_caisse = ?', 'parametres' => [$id]],
        'categorie' => ['condition' => 'id_categorie = ?', 'parametres' => [$id]],
        'administrateur' => [
            'condition' => "(id_admin = ? OR (saisi_par_role = ? AND saisi_par_id = ?))",
            'parametres' => [$id, 'administrateur', $id]
        ],
        'caissier' => [
            'condition' => "(id_caissier = ? OR (saisi_par_role = ? AND saisi_par_id = ?))",
            'parametres' => [$id, 'caissier', $id]
        ],
        'responsable' => [
            'condition' => "(id_responsable = ? OR (saisi_par_role = ? AND saisi_par_id = ?))",
            'parametres' => [$id, 'responsable', $id]
        ]
    ];
    if (!isset($relations[$type])) {
        throw new InvalidArgumentException('Type d’élément invalide.');
    }

    $relation = $relations[$type];
    $req = $connexion->prepare(
        'SELECT COUNT(*) FROM operation WHERE ' . $relation['condition']
    );
    $req->execute($relation['parametres']);
    return (int) $req->fetchColumn();
}

function obtenirStatistiquesOperationsUtilisateurs() {
    global $connexion;

    $statistiques = ['saisies' => [], 'associees' => []];
    $req = $connexion->query(
        "SELECT saisi_par_role AS role, saisi_par_id AS id_utilisateur, COUNT(*) AS nombre
         FROM operation
         WHERE saisi_par_role IN ('administrateur', 'caissier', 'responsable')
           AND saisi_par_id IS NOT NULL
         GROUP BY saisi_par_role, saisi_par_id"
    );
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $statistiques['saisies'][$ligne['role']][(int) $ligne['id_utilisateur']] = (int) $ligne['nombre'];
    }

    $req = $connexion->query(
        "SELECT role, id_utilisateur, COUNT(DISTINCT id_operation) AS nombre
         FROM (
             SELECT 'administrateur' AS role, id_admin AS id_utilisateur, id_operation
             FROM operation WHERE id_admin IS NOT NULL
             UNION ALL
             SELECT 'caissier' AS role, id_caissier AS id_utilisateur, id_operation
             FROM operation WHERE id_caissier IS NOT NULL
             UNION ALL
             SELECT 'responsable' AS role, id_responsable AS id_utilisateur, id_operation
             FROM operation WHERE id_responsable IS NOT NULL
             UNION ALL
             SELECT saisi_par_role AS role, saisi_par_id AS id_utilisateur, id_operation
             FROM operation
             WHERE saisi_par_role IN ('administrateur', 'caissier', 'responsable')
               AND saisi_par_id IS NOT NULL
         ) operations_associees
         GROUP BY role, id_utilisateur"
    );
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $statistiques['associees'][$ligne['role']][(int) $ligne['id_utilisateur']] = (int) $ligne['nombre'];
    }

    return $statistiques;
}

function verifierSchemaMinimum() {
    global $connexion;
    $tables = ['operation', 'caisse', 'categorie', 'transfert_caisse',
               'caisse_caissier', 'caisse_responsable'];
    foreach ($tables as $table) {
        $req = $connexion->prepare(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = ?"
        );
        $req->execute([$table]);
        if ((int) $req->fetchColumn() === 0) {
            throw new RuntimeException(
                "Le schema CaissePro est incomplet (table {$table} manquante). Executez les migrations."
            );
        }
    }
    foreach (['operation' => ['saisi_par_role', 'saisi_par_id', 'type_flux']] as $table => $colonnes) {
        foreach ($colonnes as $colonne) {
            $req = $connexion->prepare(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?"
            );
            $req->execute([$table, $colonne]);
            if ((int) $req->fetchColumn() === 0) {
                throw new RuntimeException(
                    "Le schema CaissePro est incomplet (colonne {$table}.{$colonne} manquante). Executez les migrations."
                );
            }
        }
    }
    return true;
}

class SchemaTransfertIncompatibleException extends RuntimeException {
}

function verifierSchemaTransfertCaisse() {
    global $connexion;

    $colonnesRequises = [
        'transfert_caisse' => [
            'id_transfert', 'id_operation_sortie', 'id_operation_entree',
            'id_operation_depense', 'montant', 'cle_requete'
        ],
        'operation' => [
            'id_operation', 'reference', 'motif', 'montant', 'date_heure',
            'statut_de_validation', 'date_validation', 'id_admin', 'id_caissier',
            'id_responsable', 'id_caisse', 'id_categorie', 'type_flux',
            'saisi_par_role', 'saisi_par_id'
        ],
        'caisse' => [
            'id_caisse', 'reference', 'nom', 'date_creation', 'date_fermeture',
            'etat', 'id_admin'
        ],
        'administrateur' => ['id_admin', 'prenom', 'nom', 'statut', 'etat'],
        'responsable' => ['id_responsable', 'prenom', 'nom'],
        'caissier' => ['id_caissier', 'prenom', 'nom']
    ];
    $erreurs = [];
    $colonnes = [];
    $reqColonnes = $connexion->prepare(
        "SELECT column_name, data_type, is_nullable, extra, character_maximum_length
         FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ?"
    );

    foreach ($colonnesRequises as $table => $nomsColonnes) {
        $reqColonnes->execute([$table]);
        foreach ($reqColonnes->fetchAll(PDO::FETCH_ASSOC) as $colonne) {
            $colonnes[$table][$colonne['column_name']] = $colonne;
        }
        if (empty($colonnes[$table])) {
            $erreurs[] = "table {$table} absente";
            continue;
        }
        foreach ($nomsColonnes as $nomColonne) {
            if (!isset($colonnes[$table][$nomColonne])) {
                $erreurs[] = "colonne {$table}.{$nomColonne} absente";
            }
        }
    }

    if ($erreurs) {
        throw new SchemaTransfertIncompatibleException(
            'Schéma de transfert incomplet ou incompatible : ' . implode('; ', $erreurs)
        );
    }

    foreach ([
        'id_transfert',
        'id_operation_sortie',
        'id_operation_entree',
        'id_operation_depense',
        'montant'
    ] as $nomColonne) {
        if (strtolower($colonnes['transfert_caisse'][$nomColonne]['data_type']) !== 'int') {
            $erreurs[] = "type incompatible pour transfert_caisse.{$nomColonne}";
        }
    }
    foreach ([
        'id_transfert',
        'id_operation_sortie',
        'id_operation_entree',
        'montant'
    ] as $nomColonne) {
        if ($colonnes['transfert_caisse'][$nomColonne]['is_nullable'] !== 'NO') {
            $erreurs[] = "transfert_caisse.{$nomColonne} doit être NOT NULL";
        }
    }
    if ($colonnes['transfert_caisse']['id_operation_depense']['is_nullable'] !== 'YES') {
        $erreurs[] = 'transfert_caisse.id_operation_depense doit être nullable';
    }
    if (strtolower($colonnes['transfert_caisse']['id_transfert']['extra']) === ''
        || stripos($colonnes['transfert_caisse']['id_transfert']['extra'], 'auto_increment') === false) {
        $erreurs[] = 'id_transfert doit être auto-incrémenté';
    }
    $cleRequete = $colonnes['transfert_caisse']['cle_requete'];
    if (strtolower($cleRequete['data_type']) !== 'char'
        || (int) $cleRequete['character_maximum_length'] !== 64
        || $cleRequete['is_nullable'] !== 'YES') {
        $erreurs[] = 'cle_requete doit être un CHAR(64) nullable';
    }

    $reqMoteur = $connexion->prepare(
        "SELECT engine FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?"
    );
    foreach (['transfert_caisse', 'operation', 'caisse'] as $table) {
        $reqMoteur->execute([$table]);
        if (strtolower((string) $reqMoteur->fetchColumn()) !== 'innodb') {
            $erreurs[] = "la table {$table} doit utiliser InnoDB";
        }
    }

    $reqIndexes = $connexion->prepare(
        "SELECT index_name, non_unique, column_name, seq_in_index
         FROM information_schema.statistics
         WHERE table_schema = DATABASE() AND table_name = ?
         ORDER BY index_name, seq_in_index"
    );
    $reqIndexes->execute(['transfert_caisse']);
    $indexes = [];
    foreach ($reqIndexes->fetchAll(PDO::FETCH_ASSOC) as $index) {
        $nomIndex = $index['index_name'];
        if (!isset($indexes[$nomIndex])) {
            $indexes[$nomIndex] = [
                'unique' => (int) $index['non_unique'] === 0,
                'columns' => []
            ];
        }
        $indexes[$nomIndex]['columns'][] = $index['column_name'];
    }

    $clePrimaireValide = isset($indexes['PRIMARY'])
        && $indexes['PRIMARY']['columns'] === ['id_transfert'];
    if (!$clePrimaireValide) {
        $erreurs[] = 'clé primaire de transfert_caisse absente ou incompatible';
    }
    foreach ([
        'id_operation_sortie',
        'id_operation_entree',
        'id_operation_depense',
        'cle_requete'
    ] as $nomColonne) {
        $indexUniqueValide = false;
        foreach ($indexes as $index) {
            if ($index['unique'] && $index['columns'] === [$nomColonne]) {
                $indexUniqueValide = true;
                break;
            }
        }
        if (!$indexUniqueValide) {
            $erreurs[] = "index unique requis absent pour transfert_caisse.{$nomColonne}";
        }
    }

    $reqClesEtrangeres = $connexion->prepare(
        "SELECT column_name, referenced_table_name, referenced_column_name
         FROM information_schema.key_column_usage
         WHERE constraint_schema = DATABASE()
           AND table_name = 'transfert_caisse'
           AND referenced_table_name IS NOT NULL"
    );
    $reqClesEtrangeres->execute();
    $clesEtrangeres = [];
    foreach ($reqClesEtrangeres->fetchAll(PDO::FETCH_ASSOC) as $cle) {
        $clesEtrangeres[$cle['column_name']] = [
            $cle['referenced_table_name'],
            $cle['referenced_column_name']
        ];
    }
    foreach ([
        'id_operation_sortie',
        'id_operation_entree',
        'id_operation_depense'
    ] as $nomColonne) {
        if (($clesEtrangeres[$nomColonne] ?? null) !== ['operation', 'id_operation']) {
            $erreurs[] = "clé étrangère transfert_caisse.{$nomColonne} vers operation.id_operation absente";
        }
    }

    if ($erreurs) {
        throw new SchemaTransfertIncompatibleException(
            'Schéma de transfert incomplet ou incompatible : ' . implode('; ', $erreurs)
        );
    }

    return true;
}

// Initialise le schéma technique et migre les anciens mouvements de transfert.
function initialiserSchemaAdmin() {
    global $connexion;

    if (!defined('CAISSEPRO_ALLOW_MANUAL_SCHEMA_MIGRATION')
        || CAISSEPRO_ALLOW_MANUAL_SCHEMA_MIGRATION !== true) {
        throw new RuntimeException(
            'La migration de schéma doit être exécutée manuellement avec autorisation explicite.'
        );
    }

    initialiserSchemaAuteurOperation();

    // Normalise les anciennes valeurs d'état sans supprimer les données historiques.
    $connexion->exec("UPDATE caisse SET etat = 'Supprimée'
        WHERE LOWER(TRIM(etat)) IN ('supprimee', 'supprimée', 'supprimé', 'inactive', 'inactif')");
    $connexion->exec("UPDATE caisse SET etat = 'Activée'
        WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('active', 'activé', 'activée', 'actif')");
    $connexion->exec("UPDATE categorie SET etat = 'Supprimée'
        WHERE LOWER(TRIM(etat)) IN ('supprimee', 'supprimée', 'supprimé', 'inactive', 'inactif')");
    $connexion->exec("UPDATE categorie SET etat = 'Activée'
        WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('active', 'activé', 'activée', 'actif')");

    foreach (['administrateur', 'caissier', 'responsable'] as $tableUtilisateur) {
        $connexion->exec("UPDATE `$tableUtilisateur` SET etat = 'Inactif'
            WHERE LOWER(TRIM(etat)) IN ('inactif', 'inactive', 'supprimee', 'supprimée', 'supprimé', 'désactivé', 'desactive')");
        $connexion->exec("UPDATE `$tableUtilisateur` SET etat = 'Actif'
            WHERE etat IS NULL OR TRIM(etat) = '' OR LOWER(TRIM(etat)) IN ('actif', 'active', 'activé', 'activée')");
    }

    $connexion->exec("CREATE TABLE IF NOT EXISTS caisse_caissier (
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
    ) ENGINE=InnoDB");

    $connexion->exec("CREATE TABLE IF NOT EXISTS caisse_responsable (
        id_affiliation INT(11) NOT NULL AUTO_INCREMENT,
        id_caisse INT(11) NOT NULL,
        id_responsable INT(11) NOT NULL,
        date_affiliation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id_affiliation),
        UNIQUE KEY unique_caisse_responsable (id_caisse, id_responsable),
        KEY idx_aff_responsable_caisse (id_caisse),
        CONSTRAINT fk_aff_responsable_caisse FOREIGN KEY (id_caisse)
            REFERENCES caisse(id_caisse) ON DELETE CASCADE,
        CONSTRAINT fk_aff_responsable_user FOREIGN KEY (id_responsable)
            REFERENCES responsable(id_responsable) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $connexion->exec("CREATE TABLE IF NOT EXISTS transfert_caisse (
        id_transfert INT(11) NOT NULL AUTO_INCREMENT,
        id_operation_sortie INT(11) NOT NULL,
        id_operation_entree INT(11) NOT NULL,
        id_operation_depense INT(11) DEFAULT NULL,
        montant INT(11) NOT NULL,
        PRIMARY KEY (id_transfert),
        UNIQUE KEY unique_transfert_sortie (id_operation_sortie),
        UNIQUE KEY unique_transfert_entree (id_operation_entree),
        UNIQUE KEY unique_transfert_depense (id_operation_depense),
        CONSTRAINT fk_transfert_operation_sortie FOREIGN KEY (id_operation_sortie)
            REFERENCES operation(id_operation) ON DELETE CASCADE,
        CONSTRAINT fk_transfert_operation_entree FOREIGN KEY (id_operation_entree)
            REFERENCES operation(id_operation) ON DELETE CASCADE,
        CONSTRAINT fk_transfert_operation_depense FOREIGN KEY (id_operation_depense)
            REFERENCES operation(id_operation) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $colonneFluxOperation = $connexion->query(
        "SHOW COLUMNS FROM operation LIKE 'type_flux'"
    )->fetch(PDO::FETCH_ASSOC);
    if (!$colonneFluxOperation) {
        $connexion->exec(
            "ALTER TABLE operation ADD COLUMN type_flux VARCHAR(10) NULL DEFAULT NULL AFTER id_categorie"
        );
    }

    $colonneCategorieOperation = $connexion->query(
        "SHOW COLUMNS FROM operation LIKE 'id_categorie'"
    )->fetch(PDO::FETCH_ASSOC);
    if ($colonneCategorieOperation && $colonneCategorieOperation['Null'] === 'NO') {
        $connexion->exec(
            "ALTER TABLE operation MODIFY id_categorie INT(11) NULL DEFAULT NULL"
        );
    }
    $connexion->exec(
        "UPDATE operation o
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         SET o.type_flux = cat.type_flux
         WHERE o.type_flux IS NULL AND cat.type_flux IS NOT NULL"
    );
    $connexion->exec(
        "UPDATE operation o
         INNER JOIN transfert_caisse t ON t.id_operation_sortie = o.id_operation
         SET o.type_flux = 'sortie'
         WHERE o.type_flux IS NULL OR o.type_flux <> 'sortie' OR o.id_categorie IS NOT NULL"
    );
    $connexion->exec(
        "UPDATE operation o
         INNER JOIN transfert_caisse t ON t.id_operation_entree = o.id_operation
         SET o.type_flux = 'entree'
         WHERE o.type_flux IS NULL OR o.type_flux <> 'entree' OR o.id_categorie IS NOT NULL"
    );
    $connexion->exec(
        "UPDATE operation o
         INNER JOIN categorie cat ON cat.id_categorie = o.id_categorie
         SET o.type_flux = COALESCE(o.type_flux, cat.type_flux)
         WHERE LOWER(TRIM(cat.libelle)) IN ('transfert de compte', 'transfert de comptes')"
    );
    $colonneDepenseTransfert = $connexion->query(
        "SHOW COLUMNS FROM transfert_caisse LIKE 'id_operation_depense'"
    )->fetch(PDO::FETCH_ASSOC);
    if (!$colonneDepenseTransfert) {
        $connexion->exec(
            "ALTER TABLE transfert_caisse ADD COLUMN id_operation_depense INT(11) DEFAULT NULL"
        );
    }

    $indexDepenseTransfert = $connexion->query(
        "SHOW INDEX FROM transfert_caisse WHERE Key_name = 'unique_transfert_depense'"
    )->fetch(PDO::FETCH_ASSOC);
    if (!$indexDepenseTransfert) {
        $connexion->exec(
            "ALTER TABLE transfert_caisse ADD UNIQUE KEY unique_transfert_depense (id_operation_depense)"
        );
    }

    $reqContrainteDepenseTransfert = $connexion->prepare(
        "SELECT COUNT(*) FROM information_schema.referential_constraints
         WHERE constraint_schema = DATABASE()
           AND table_name = 'transfert_caisse'
           AND constraint_name = 'fk_transfert_operation_depense'"
    );
    $reqContrainteDepenseTransfert->execute();
    if ((int) $reqContrainteDepenseTransfert->fetchColumn() === 0) {
        $connexion->exec(
            "ALTER TABLE transfert_caisse
             ADD CONSTRAINT fk_transfert_operation_depense
             FOREIGN KEY (id_operation_depense)
             REFERENCES operation(id_operation) ON DELETE CASCADE"
        );
    }

    $colonnes = $connexion->query("SHOW COLUMNS FROM responsable")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($colonnes as $colonne) {
        if (trim($colonne['Field']) === 'id_responsable' && $colonne['Field'] !== 'id_responsable') {
            $connexion->exec(
                "ALTER TABLE responsable CHANGE COLUMN `" . str_replace('`', '', $colonne['Field']) .
                "` id_responsable INT(11) NOT NULL AUTO_INCREMENT"
            );
            break;
        }
    }

    foreach (['administrateur', 'caissier', 'responsable'] as $tableUtilisateur) {
        $colonneMotDePasse = $connexion->query(
            "SHOW COLUMNS FROM `$tableUtilisateur` LIKE 'must_change_password'"
        )->fetch(PDO::FETCH_ASSOC);
        if (!$colonneMotDePasse) {
            try {
                $connexion->exec(
                    "ALTER TABLE `$tableUtilisateur`
                     ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0"
                );
            } catch (PDOException $erreur) {
                $colonneMotDePasse = $connexion->query(
                    "SHOW COLUMNS FROM `$tableUtilisateur` LIKE 'must_change_password'"
                )->fetch(PDO::FETCH_ASSOC);
                if (!$colonneMotDePasse) {
                    throw $erreur;
                }
            }
        }
    }
}

function initialiserSchemaAuteurOperation() {
    global $connexion;

    if (!defined('CAISSEPRO_ALLOW_MANUAL_SCHEMA_MIGRATION')
        || CAISSEPRO_ALLOW_MANUAL_SCHEMA_MIGRATION !== true) {
        throw new RuntimeException(
            'La migration de schéma doit être exécutée manuellement avec autorisation explicite.'
        );
    }

    $colonnes = $connexion->query("SHOW COLUMNS FROM operation")->fetchAll(PDO::FETCH_COLUMN);
    $colonnesAjoutees = false;
    if (!in_array('saisi_par_role', $colonnes, true)) {
        try {
            $connexion->exec("ALTER TABLE operation ADD COLUMN saisi_par_role VARCHAR(20) NULL");
        } catch (PDOException $erreur) {
            $colonnePresente = $connexion->query(
                "SHOW COLUMNS FROM operation LIKE 'saisi_par_role'"
            )->fetch(PDO::FETCH_ASSOC);
            if (!$colonnePresente) {
                throw $erreur;
            }
        }
        $colonnesAjoutees = true;
    }
    if (!in_array('saisi_par_id', $colonnes, true)) {
        try {
            $connexion->exec("ALTER TABLE operation ADD COLUMN saisi_par_id INT(11) NULL");
        } catch (PDOException $erreur) {
            $colonnePresente = $connexion->query(
                "SHOW COLUMNS FROM operation LIKE 'saisi_par_id'"
            )->fetch(PDO::FETCH_ASSOC);
            if (!$colonnePresente) {
                throw $erreur;
            }
        }
        $colonnesAjoutees = true;
    }

    // Ne déduit jamais un auteur à partir d'un validateur ou d'une colonne ambiguë.
}

function verifierEmailUtilisateurDisponible($email, $roleExclu = null, $idExclu = null) {
    global $connexion;

    $email = mb_strtolower(trim((string) $email), 'UTF-8');
    $tables = [
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable']
    ];

    foreach ($tables as $role => $config) {
        $sql = "SELECT COUNT(*) FROM `{$config['table']}`
                WHERE LOWER(TRIM(email)) = ?";
        $params = [$email];
        if ($roleExclu === $role && $idExclu !== null) {
            $sql .= " AND `{$config['cle']}` <> ?";
            $params[] = (int) $idExclu;
        }
        $req = $connexion->prepare($sql);
        $req->execute($params);
        if ((int) $req->fetchColumn() > 0) {
            throw new InvalidArgumentException(
                'Cette adresse e-mail est déjà utilisée par un autre compte.'
            );
        }
    }
}

// Crée un jeton CSRF de session destiné aux formulaires administrateur.
function obtenirCsrfToken() {
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf_token'];
}

// Vérifie qu'un jeton CSRF est présent et valide.
function verifierCsrfToken($token) {
    return is_string($token)
        && isset($_SESSION['admin_csrf_token'])
        && hash_equals($_SESSION['admin_csrf_token'], $token);
}

// Normalise les statuts saisis dans les formulaires.
function normaliserStatut($statut) {
    $statut = strtolower(trim((string) $statut));
    return $statut === 'inactif' ? 'Inactif' : 'Actif';
}

function validerPolitiqueMotDePasse($motDePasse) {
    if (!is_string($motDePasse) || mb_strlen($motDePasse, 'UTF-8') < 12) {
        throw new InvalidArgumentException('Le mot de passe doit contenir au moins 12 caractères.');
    }
}

function verifierConfirmationMotDePasse($nouveauMotDePasse, $confirmationMotDePasse) {
    if (!is_string($nouveauMotDePasse)
        || !is_string($confirmationMotDePasse)
        || $nouveauMotDePasse !== $confirmationMotDePasse) {
        throw new InvalidArgumentException('La confirmation du mot de passe ne correspond pas.');
    }
}

function renouvelerSessionApresChangementMotDePasse() {
    session_regenerate_id(true);
    $_SESSION['must_change_password'] = false;
    unset($_SESSION['admin_csrf_token'], $_SESSION['csrf_token']);
}

function acquerirVerrouReference($nomVerrou) {
    global $connexion;

    $req = $connexion->prepare('SELECT GET_LOCK(?, 10)');
    $req->execute([$nomVerrou]);
    if ((string) $req->fetchColumn() !== '1') {
        throw new RuntimeException('La génération des références est momentanément indisponible. Réessayez.');
    }
}

function libererVerrouReference($nomVerrou) {
    global $connexion;

    try {
        $req = $connexion->prepare('SELECT RELEASE_LOCK(?)');
        $req->execute([$nomVerrou]);
        if ((string) $req->fetchColumn() !== '1') {
            error_log('[CaissePro] Impossible de confirmer la libération du verrou de référence.');
        }
    } catch (Throwable $erreur) {
        error_log('[CaissePro] Échec de la libération du verrou de référence.');
    }
}

function calculerReferenceCaisseSuivante() {
    global $connexion;

    $premiereReference = $connexion->query(
        "SELECT reference FROM caisse ORDER BY id_caisse ASC LIMIT 1"
    )->fetchColumn();

    if ($premiereReference === false || !preg_match('/^(.*?)(\d+)$/', (string) $premiereReference, $correspondance)) {
        $prefixe = 'CSE-';
        $largeur = 3;
    } else {
        $prefixe = $correspondance[1];
        $largeur = strlen($correspondance[2]);
    }

    $req = $connexion->prepare("SELECT reference FROM caisse WHERE reference LIKE ?");
    $req->execute([$prefixe . '%']);
    $numeroMax = 0;
    foreach ($req->fetchAll(PDO::FETCH_COLUMN) as $reference) {
        if (preg_match('/^' . preg_quote($prefixe, '/') . '(\d+)$/', (string) $reference, $numero)) {
            $numeroMax = max($numeroMax, (int) $numero[1]);
        }
    }
    return $prefixe . str_pad((string) ($numeroMax + 1), $largeur, '0', STR_PAD_LEFT);
}

// Génère la référence suivante en reprenant le préfixe et le format de la première caisse.
function genererReferenceCaisse() {
    $verrou = 'caissepro-reference-caisse';
    acquerirVerrouReference($verrou);
    try {
        return calculerReferenceCaisseSuivante();
    } finally {
        libererVerrouReference($verrou);
    }
}

// Ajoute une nouvelle caisse avec une référence générée automatiquement.
function creerCaisse($nom, $idAdmin, $idCaissier = null, $idResponsable = null) {
    global $connexion;

    $nom = trim((string) $nom);
    if ($nom === '') {
        throw new InvalidArgumentException('Le nom de la caisse est obligatoire.');
    }
    $idCaissier = $idCaissier !== null && $idCaissier !== '' ? (int) $idCaissier : null;
    $idResponsable = $idResponsable !== null && $idResponsable !== '' ? (int) $idResponsable : null;
    if ($idCaissier !== null) {
        verifierUtilisateurActif('caissier', $idCaissier);
    }
    if ($idResponsable !== null) {
        verifierUtilisateurActif('responsable', $idResponsable);
    }

    $verrou = 'caissepro-reference-caisse';
    acquerirVerrouReference($verrou);
    try {
        $reference = calculerReferenceCaisseSuivante();
        $connexion->beginTransaction();
        try {
            $req = $connexion->prepare(
                "INSERT INTO caisse (reference, nom, date_creation, date_fermeture, id_admin, etat)
                 VALUES (?, ?, CURDATE(), NULL, ?, 'Activée')"
            );
            $req->execute([$reference, $nom, (int) $idAdmin]);
            $idCaisse = (int) $connexion->lastInsertId();

            if ($idCaissier !== null) {
                $req = $connexion->prepare(
                    "INSERT INTO caisse_caissier (id_caisse, id_caissier) VALUES (?, ?)"
                );
                $req->execute([$idCaisse, $idCaissier]);
            }
            if ($idResponsable !== null) {
                $req = $connexion->prepare(
                    "INSERT INTO caisse_responsable (id_caisse, id_responsable) VALUES (?, ?)"
                );
                $req->execute([$idCaisse, $idResponsable]);
            }
            $connexion->commit();
            return $idCaisse;
        } catch (Throwable $erreur) {
            if ($connexion->inTransaction()) {
                $connexion->rollBack();
            }
            throw $erreur;
        }
    } finally {
        libererVerrouReference($verrou);
    }
}

// Modifie le nom d'une caisse sans changer sa référence automatique.
function modifierCaisse($idCaisse, $nom, $idCaissier = null, $idResponsable = null) {
    global $connexion;

    $nom = trim((string) $nom);
    if ($nom === '') {
        throw new InvalidArgumentException('Le nom de la caisse est obligatoire.');
    }
    $idCaisse = filter_var($idCaisse, FILTER_VALIDATE_INT);
    if ($idCaisse === false || $idCaisse <= 0) {
        throw new InvalidArgumentException('Identifiant de caisse invalide.');
    }
    $normaliserIds = static function ($valeurs) {
        if ($valeurs === null) {
            return null;
        }
        if ($valeurs === '') {
            return [];
        }
        if (!is_array($valeurs)) {
            $valeurs = [$valeurs];
        }
        $ids = [];
        foreach ($valeurs as $valeur) {
            if (!is_int($valeur) && (!is_string($valeur) || !ctype_digit($valeur))) {
                throw new InvalidArgumentException('Une affiliation sélectionnée est invalide.');
            }
            $id = (int) $valeur;
            if ($id <= 0) {
                throw new InvalidArgumentException('Une affiliation sélectionnée est invalide.');
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    };
    $idsCaissiers = $normaliserIds($idCaissier);
    $idsResponsables = $normaliserIds($idResponsable);

    $connexion->beginTransaction();
    try {
        $req = $connexion->prepare("SELECT etat FROM caisse WHERE id_caisse = ? FOR UPDATE");
        $req->execute([$idCaisse]);
        $etatCaisse = $req->fetchColumn();
        if ($etatCaisse === false || !etatGestionActif($etatCaisse)) {
            throw new RuntimeException('Cette caisse est introuvable ou inactive.');
        }

        $req = $connexion->prepare("UPDATE caisse SET nom = ? WHERE id_caisse = ?");
        $req->execute([$nom, $idCaisse]);

        $reconcilierAffiliations = static function ($table, $colonne, $role, $idsSouhaites) use ($connexion, $idCaisse) {
            if ($idsSouhaites === null) {
                return;
            }

            $req = $connexion->prepare(
                "SELECT `$colonne` FROM `$table` WHERE id_caisse = ? FOR UPDATE"
            );
            $req->execute([$idCaisse]);
            $idsActuels = array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
            $idsActuelsIndex = array_fill_keys($idsActuels, true);

            foreach ($idsSouhaites as $idUtilisateur) {
                if (!isset($idsActuelsIndex[$idUtilisateur])) {
                    verifierUtilisateurActif($role, $idUtilisateur);
                }
            }

            foreach ($idsActuels as $idUtilisateur) {
                if (!in_array($idUtilisateur, $idsSouhaites, true)) {
                    $req = $connexion->prepare(
                        "DELETE FROM `$table` WHERE id_caisse = ? AND `$colonne` = ?"
                    );
                    $req->execute([$idCaisse, $idUtilisateur]);
                }
            }

            foreach ($idsSouhaites as $idUtilisateur) {
                if (!isset($idsActuelsIndex[$idUtilisateur])) {
                    $req = $connexion->prepare(
                        "INSERT INTO `$table` (id_caisse, `$colonne`) VALUES (?, ?)"
                    );
                    $req->execute([$idCaisse, $idUtilisateur]);
                }
            }
        };
        $reconcilierAffiliations('caisse_caissier', 'id_caissier', 'caissier', $idsCaissiers);
        $reconcilierAffiliations('caisse_responsable', 'id_responsable', 'responsable', $idsResponsables);

        $connexion->commit();
        return true;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

function verifierCaisseActive($idCaisse) {
    global $connexion;
    $req = $connexion->prepare(
        "SELECT etat FROM caisse WHERE id_caisse = ?"
    );
    $req->execute([(int) $idCaisse]);
    $etat = $req->fetchColumn();
    if ($etat === false || !etatGestionActif($etat)) {
        throw new RuntimeException('Cette caisse est introuvable ou inactive.');
    }
}

function verifierUtilisateurActif($role, $idUtilisateur, $verrouiller = false) {
    global $connexion;
    $config = [
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable']
    ];
    if (!isset($config[$role])) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }

    $table = $config[$role]['table'];
    $cle = $config[$role]['cle'];
    $req = $connexion->prepare(
        "SELECT u.statut, u.etat FROM `$table` u WHERE u.`$cle` = ?" .
        ($verrouiller ? ' FOR UPDATE' : '')
    );
    $req->execute([(int) $idUtilisateur]);
    $utilisateur = $req->fetch(PDO::FETCH_ASSOC);
    if (!$utilisateur
        || $utilisateur['statut'] !== 'Actif'
        || !etatGestionActif($utilisateur['etat'])) {
        throw new RuntimeException('Cet utilisateur est introuvable ou inactif.');
    }
}

function supprimerElementSansOperations($type, $id) {
    global $connexion;

    $elements = [
        'caisse' => ['table' => 'caisse', 'cle' => 'id_caisse'],
        'categorie' => ['table' => 'categorie', 'cle' => 'id_categorie'],
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable']
    ];
    if (!isset($elements[$type])) {
        throw new InvalidArgumentException('Type d’élément invalide.');
    }

    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        throw new InvalidArgumentException('Identifiant invalide.');
    }

    $element = $elements[$type];
    $connexion->beginTransaction();
    try {
        $colonnes = $type === 'administrateur' ? 'etat, statut' : 'etat';
        $req = $connexion->prepare(
            "SELECT $colonnes FROM `{$element['table']}` WHERE `{$element['cle']}` = ? FOR UPDATE"
        );
        $req->execute([$id]);
        $existant = $req->fetch(PDO::FETCH_ASSOC);
        if (!$existant) {
            throw new RuntimeException('Élément introuvable.');
        }

        if (in_array($type, ['caisse', 'categorie'], true)
            && !etatGestionActif($existant['etat'])) {
            throw new RuntimeException('Un élément inactif ne peut pas être supprimé.');
        }

        if ($type === 'administrateur') {
            if ($id === (int) ($_SESSION['id'] ?? 0)) {
                throw new RuntimeException('Vous ne pouvez pas supprimer votre propre compte administrateur.');
            }
            if ($existant['statut'] === 'Actif' && etatGestionActif($existant['etat'])) {
                $req = $connexion->query(
                    "SELECT id_admin FROM administrateur
                     WHERE statut = 'Actif'" . conditionEtatGestion('administrateur', 'actif') . "
                     FOR UPDATE"
                );
                $administrateursActifs = array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
                $autresActifs = array_filter(
                    $administrateursActifs,
                    static fn($idAdmin) => $idAdmin !== $id
                );
                if (!$autresActifs) {
                    throw new RuntimeException('Impossible de supprimer le dernier administrateur actif.');
                }
            }
        }

        // Les créations d’opérations verrouillent aussi l’élément associé avant insertion.
        if (obtenirNombreOperationsAssociees($type, $id) > 0) {
            throw new RuntimeException(
                'Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver.'
            );
        }

        $req = $connexion->prepare(
            "DELETE FROM `{$element['table']}` WHERE `{$element['cle']}` = ?"
        );
        $req->execute([$id]);
        if ($req->rowCount() !== 1) {
            throw new RuntimeException('La suppression de l’élément a échoué.');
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

function supprimerCaisse($idCaisse) {
    return supprimerElementSansOperations('caisse', $idCaisse);
}

function desactiverCaisse($idCaisse) {
    return modifierEtatElementGestion('caisse', $idCaisse, false);
}

function reactiverCaisse($idCaisse) {
    return modifierEtatElementGestion('caisse', $idCaisse, true);
}

// Ajoute une catégorie avec son type de flux.
function verifierLibelleCategorieDisponible($libelle) {
    $normalise = mb_strtolower(trim((string) $libelle), 'UTF-8');
    if (in_array($normalise, ['transfert de compte', 'transfert de comptes'], true)) {
        throw new InvalidArgumentException('Ce libellé est réservé aux mouvements internes.');
    }
}

function creerCategorie($libelle, $typeFlux) {
    global $connexion;

    $libelle = trim((string) $libelle);
    $typeFlux = strtolower(trim((string) $typeFlux));
    if ($libelle === '' || !in_array($typeFlux, ['entree', 'sortie'], true)) {
        throw new InvalidArgumentException('Libellé ou type de flux invalide.');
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

    $req = $connexion->prepare(
        "INSERT INTO categorie (libelle, type_flux, etat) VALUES (?, ?, 'Activée')"
    );
    $req->execute([$libelle, $typeFlux]);
    return (int) $connexion->lastInsertId();
}

// Modifie une catégorie existante.
function modifierCategorie($idCategorie, $libelle, $typeFlux) {
    global $connexion;

    $libelle = trim((string) $libelle);
    $typeFlux = strtolower(trim((string) $typeFlux));
    if ($libelle === '' || !in_array($typeFlux, ['entree', 'sortie'], true)) {
        throw new InvalidArgumentException('Libellé ou type de flux invalide.');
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

    $req = $connexion->prepare(
        "UPDATE categorie SET libelle = ?, type_flux = ? WHERE id_categorie = ?"
    );
    return $req->execute([$libelle, $typeFlux, $idCategorie]);
}

function supprimerCategorie($idCategorie) {
    return supprimerElementSansOperations('categorie', $idCategorie);
}

function desactiverCategorie($idCategorie) {
    return modifierEtatElementGestion('categorie', $idCategorie, false);
}

function reactiverCategorie($idCategorie) {
    return modifierEtatElementGestion('categorie', $idCategorie, true);
}

// Récupère un utilisateur selon son rôle et son identifiant.
function obtenirUtilisateur($role, $id) {
    global $connexion;

    $tables = [
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable']
    ];
    if (!isset($tables[$role])) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }

    $table = $tables[$role]['table'];
    $cle = $tables[$role]['cle'];
    $req = $connexion->prepare("SELECT * FROM `$table` WHERE `$cle` = ?");
    $req->execute([(int) $id]);
    return $req->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Ajoute un administrateur, un caissier ou un responsable.
function creerUtilisateur($role, $nom, $prenom, $email, $motDePasse, $statut = 'Actif') {
    global $connexion;

    $roles = [
        'administrateur' => 'administrateur',
        'caissier' => 'caissier',
        'responsable' => 'responsable'
    ];
    if (!isset($roles[$role])) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }

    $nom = trim((string) $nom);
    $prenom = trim((string) $prenom);
    $email = strtolower(trim((string) $email));
    if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Informations utilisateur ou mot de passe invalides.');
    }
    verifierEmailUtilisateurDisponible($email);
    validerPolitiqueMotDePasse($motDePasse);

    $hash = password_hash((string) $motDePasse, PASSWORD_DEFAULT);
    $table = $roles[$role];
    $req = $connexion->prepare(
        "INSERT INTO `$table`
            (nom, prenom, email, mot_de_passe, statut, etat, must_change_password)
         VALUES (?, ?, ?, ?, ?, 'Actif', 1)"
    );
    $req->execute([$nom, $prenom, $email, $hash, normaliserStatut($statut)]);
    return (int) $connexion->lastInsertId();
}

// Modifie un administrateur, un caissier ou un responsable.
function modifierUtilisateur($role, $id, $nom, $prenom, $email, $statut, $nouveauMotDePasse = '') {
    global $connexion;

    $roles = [
        'administrateur' => 'id_admin',
        'caissier' => 'id_caissier',
        'responsable' => 'id_responsable'
    ];
    if (!isset($roles[$role])) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }

    $nom = trim((string) $nom);
    $prenom = trim((string) $prenom);
    $email = strtolower(trim((string) $email));
    if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Nom, prénom ou adresse e-mail invalide.');
    }
    verifierEmailUtilisateurDisponible($email, $role, (int) $id);
    if ($role === 'administrateur'
        && (int) $id === (int) ($_SESSION['id'] ?? 0)
        && normaliserStatut($statut) === 'Inactif') {
        throw new RuntimeException('Vous ne pouvez pas désactiver votre propre compte administrateur.');
    }

    $table = $role;
    $cle = $roles[$role];
    if ($nouveauMotDePasse !== '') {
        validerPolitiqueMotDePasse($nouveauMotDePasse);
        $req = $connexion->prepare("SELECT mot_de_passe FROM `$table` WHERE `$cle` = ?");
        $req->execute([(int) $id]);
        $hashActuel = $req->fetchColumn();
        if ($hashActuel === false) {
            throw new RuntimeException('Utilisateur introuvable.');
        }
        if (password_verify((string) $nouveauMotDePasse, (string) $hashActuel)) {
            throw new InvalidArgumentException('Le nouveau mot de passe doit être différent du mot de passe actuel.');
        }
        $hash = password_hash($nouveauMotDePasse, PASSWORD_DEFAULT);
        $req = $connexion->prepare(
            "UPDATE `$table`
             SET nom = ?, prenom = ?, email = ?, statut = ?, mot_de_passe = ?, must_change_password = 1
             WHERE `$cle` = ?"
        );
        $ok = $req->execute([$nom, $prenom, $email, normaliserStatut($statut), $hash, (int) $id]);
        if ($ok && $role === 'administrateur' && (int) $id === (int) ($_SESSION['id'] ?? 0)) {
            $_SESSION['must_change_password'] = true;
        }
        return $ok;
    }

    $req = $connexion->prepare(
        "UPDATE `$table` SET nom = ?, prenom = ?, email = ?, statut = ? WHERE `$cle` = ?"
    );
    return $req->execute([$nom, $prenom, $email, normaliserStatut($statut), (int) $id]);
}

function modifierEtatElementGestion($type, $id, $actif) {
    global $connexion;

    $config = [
        'caisse' => ['table' => 'caisse', 'cle' => 'id_caisse', 'actif' => 'Activée', 'inactif' => 'Supprimée'],
        'categorie' => ['table' => 'categorie', 'cle' => 'id_categorie', 'actif' => 'Activée', 'inactif' => 'Supprimée'],
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin', 'actif' => 'Actif', 'inactif' => 'Inactif'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier', 'actif' => 'Actif', 'inactif' => 'Inactif'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable', 'actif' => 'Actif', 'inactif' => 'Inactif']
    ];
    if (!isset($config[$type])) {
        throw new InvalidArgumentException('Type d’élément invalide.');
    }
    $id = filter_var($id, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        throw new InvalidArgumentException('Identifiant invalide.');
    }

    $element = $config[$type];
    $etatCible = $actif ? $element['actif'] : $element['inactif'];
    $connexion->beginTransaction();
    try {
        $req = $connexion->prepare(
            "SELECT etat FROM `{$element['table']}` WHERE `{$element['cle']}` = ? FOR UPDATE"
        );
        $req->execute([$id]);
        $etatActuel = $req->fetchColumn();
        if ($etatActuel === false) {
            throw new RuntimeException('Élément introuvable.');
        }

        if ($type === 'administrateur' && !$actif) {
            if ($id === (int) ($_SESSION['id'] ?? 0)) {
                throw new RuntimeException('Vous ne pouvez pas désactiver votre propre compte administrateur.');
            }
            if (etatGestionActif($etatActuel)) {
                $req = $connexion->query(
                    "SELECT id_admin FROM administrateur
                     WHERE statut = 'Actif'" . conditionEtatGestion('administrateur', 'actif') . "
                     FOR UPDATE"
                );
                $administrateursActifs = array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
                $autresActifs = array_filter(
                    $administrateursActifs,
                    static fn($idAdmin) => $idAdmin !== $id
                );
                if (!$autresActifs) {
                    throw new RuntimeException('Impossible de désactiver le dernier administrateur actif.');
                }
            }
        }

        $req = $connexion->prepare(
            "UPDATE `{$element['table']}` SET etat = ? WHERE `{$element['cle']}` = ?"
        );
        $req->execute([$etatCible, $id]);
        $connexion->commit();
        return true;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

function supprimerUtilisateur($role, $id) {
    if (!in_array($role, ['administrateur', 'caissier', 'responsable'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }
    return supprimerElementSansOperations($role, $id);
}

function desactiverUtilisateur($role, $id) {
    if (!in_array($role, ['administrateur', 'caissier', 'responsable'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }
    return modifierEtatElementGestion($role, $id, false);
}

function reactiverUtilisateur($role, $id) {
    if (!in_array($role, ['administrateur', 'caissier', 'responsable'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide.');
    }
    return modifierEtatElementGestion($role, $id, true);
}

function calculerReferenceOperationSuivante() {
    global $connexion;

    $req = $connexion->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(reference, 4) AS UNSIGNED)), 1000) + 1
         FROM operation WHERE reference LIKE 'OP-%'"
    );
    $numero = (int) $req->fetchColumn();
    return 'OP-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);
}

// Génère une référence de consultation; les créations gardent le verrou jusqu'au commit.
function genererReferenceOperation() {
    $verrou = 'caissepro-reference-operation';
    acquerirVerrouReference($verrou);
    try {
        return calculerReferenceOperationSuivante();
    } finally {
        libererVerrouReference($verrou);
    }
}

function estMouvementTransfertHistorique(array $operation) {
    return !empty($operation['transfert_id'])
        && in_array($operation['transfert_direction'] ?? '', ['sortie', 'entree'], true);
}

function libelleOperationHistorique(array $operation) {
    if (estMouvementTransfertHistorique($operation)) {
        return $operation['transfert_direction'] === 'sortie'
            ? 'Transfert envoyé'
            : 'Transfert reçu';
    }
    return (string) ($operation['motif'] ?? '');
}

function categorieOperationHistorique(array $operation) {
    return estMouvementTransfertHistorique($operation)
        ? 'Transfert'
        : (string) ($operation['categorie'] ?? '');
}

function operationHistoriqueEstEntrante(array $operation) {
    return estMouvementTransfertHistorique($operation)
        ? $operation['transfert_direction'] === 'entree'
        : ($operation['type_flux'] ?? '') === 'entree';
}

function referenceTransfertHistorique(array $operation) {
    $idTransfert = $operation['transfert_id'] ?? $operation['transfert_depense_id'] ?? null;
    return $idTransfert !== null ? 'TRF-' . (int) $idTransfert : '';
}

function operationHistoriqueLieeATransfert(array $operation) {
    return !empty($operation['transfert_id'])
        || !empty($operation['transfert_depense_id']);
}

// Ajoute une opération et finance automatiquement son déficit par un transfert depuis une caisse choisie.
function creerOperation($motif, $montant, $idCaisse, $idCategorie, $idCaisseSource = null) {
    global $connexion;

    $normaliserEntier = static function ($valeur) {
        if (is_int($valeur)) {
            return $valeur;
        }
        if (!is_string($valeur) || !preg_match('/^\d+$/D', $valeur)) {
            return null;
        }
        $valeur = ltrim($valeur, '0');
        if ($valeur === '') {
            return 0;
        }
        $entier = filter_var($valeur, FILTER_VALIDATE_INT);
        return $entier === false || $entier > 2147483647 ? null : $entier;
    };

    $montant = $normaliserEntier($montant);
    $idCaisse = $normaliserEntier($idCaisse);
    $idCategorie = $normaliserEntier($idCategorie);
    if (!is_string($motif)
        || trim($motif) === ''
        || $montant === null || $montant <= 0
        || $idCaisse === null || $idCaisse <= 0
        || $idCategorie === null || $idCategorie <= 0) {
        throw new InvalidArgumentException('Le motif et un montant positif sont obligatoires.');
    }
    $motif = trim($motif);

    if ($idCaisseSource === null || $idCaisseSource === '') {
        $idCaisseSource = null;
    } else {
        $idCaisseSource = $normaliserEntier($idCaisseSource);
        if ($idCaisseSource === null || $idCaisseSource <= 0) {
            throw new InvalidArgumentException('La caisse source sélectionnée est invalide.');
        }
    }

    $role = $_SESSION['role'] ?? '';
    $idUtilisateur = (int) ($_SESSION['id'] ?? 0);
    if ($idUtilisateur <= 0) {
        throw new RuntimeException('Utilisateur non connecté.');
    }

    $idAdmin = null;
    $idCaissier = null;
    $idResponsable = null;
    if ($role === 'administrateur') {
        $idAdmin = $idUtilisateur;
    } elseif ($role === 'caissier') {
        $idCaissier = $idUtilisateur;
        $reqCaissier = $connexion->prepare(
            "SELECT COUNT(*) FROM caisse_caissier WHERE id_caisse = ? AND id_caissier = ?"
        );
        $reqCaissier->execute([$idCaisse, $idCaissier]);
        if ((int) $reqCaissier->fetchColumn() !== 1) {
            throw new RuntimeException('Vous ne pouvez saisir une opération que dans votre caisse.');
        }
    } elseif ($role === 'responsable') {
        $idResponsable = $idUtilisateur;
        $reqResponsable = $connexion->prepare(
            "SELECT COUNT(*) FROM caisse_responsable WHERE id_caisse = ? AND id_responsable = ?"
        );
        $reqResponsable->execute([$idCaisse, $idResponsable]);
        if ((int) $reqResponsable->fetchColumn() !== 1) {
            throw new RuntimeException('Cette caisse ne vous appartient pas et n’est pas sous votre supervision.');
        }
    } else {
        throw new RuntimeException('Rôle utilisateur non autorisé à saisir une opération.');
    }

    if ($role !== 'administrateur' && $idCaisseSource !== null) {
        throw new DomainException(
            'Le financement d’une opération par transfert est réservé à l’administrateur.'
        );
    }

    $verrou = 'caissepro-reference-operation';
    acquerirVerrouReference($verrou);
    try {
        $connexion->beginTransaction();
        verifierUtilisateurActif($role, $idUtilisateur, true);

        $caissesAVerrouiller = [$idCaisse];
        if ($idCaisseSource !== null) {
            $caissesAVerrouiller[] = $idCaisseSource;
        }
        $caissesAVerrouiller = array_values(array_unique($caissesAVerrouiller));
        sort($caissesAVerrouiller);
        $placeholdersCaisses = implode(', ', array_fill(0, count($caissesAVerrouiller), '?'));
        $req = $connexion->prepare(
            "SELECT c.id_caisse FROM caisse c
             WHERE c.id_caisse IN ($placeholdersCaisses)" . conditionEtatGestion('c', 'actif') . "
             ORDER BY c.id_caisse FOR UPDATE"
        );
        $req->execute($caissesAVerrouiller);
        $caissesVerrouillees = array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
        if (!in_array($idCaisse, $caissesVerrouillees, true)) {
            throw new InvalidArgumentException('La caisse sélectionnée n’existe pas ou est inactive.');
        }
        if ($idCaisseSource !== null && !in_array($idCaisseSource, $caissesVerrouillees, true)) {
            throw new InvalidArgumentException('La caisse source sélectionnée n’existe pas ou est inactive.');
        }

        $req = $connexion->prepare(
            "SELECT cat.type_flux FROM categorie cat
             WHERE cat.id_categorie = ?" . conditionEtatGestion('cat', 'actif') . "
             FOR UPDATE"
        );
        $req->execute([$idCategorie]);
        $typeFlux = $req->fetchColumn();
        if ($typeFlux === false) {
            throw new InvalidArgumentException('La catégorie sélectionnée n’existe pas ou est inactive.');
        }

        $soldeCaisse = (float) obtenirSoldeCaisse($idCaisse);
        $idOperationSortie = null;
        $idOperationEntree = null;
        $montantTransfert = null;
        if ($typeFlux === 'sortie' && $soldeCaisse < $montant) {
            if ($idCaisseSource === null || $idCaisseSource === $idCaisse) {
                if ($role !== 'administrateur') {
                    throw new RuntimeException(
                        'Solde insuffisant. Le financement de cette opération par transfert doit être effectué par un administrateur.'
                    );
                }
                throw new RuntimeException(
                    'Solde insuffisant. Sélectionnez une caisse source disposant des fonds nécessaires.'
                );
            }

            $montantTransfert = (int) ceil($montant - $soldeCaisse);
            $soldeSource = (float) obtenirSoldeCaisse($idCaisseSource);
            if ($soldeSource < $montantTransfert) {
                throw new RuntimeException(
                    'La caisse source ne dispose pas d’un solde suffisant pour couvrir cette opération.'
                );
            }

            $req = $connexion->prepare(
                "SELECT nom FROM caisse WHERE id_caisse = ?"
            );
            $req->execute([$idCaisseSource]);
            $nomSource = $req->fetchColumn();
            $req->execute([$idCaisse]);
            $nomDestination = $req->fetchColumn();

            $reqOperation = $connexion->prepare(
                "INSERT INTO operation
                        (reference, motif, montant, date_heure, statut_de_validation, date_validation,
                         saisi_par_role, saisi_par_id, id_admin, id_caissier, id_responsable, id_caisse,
                         id_categorie, type_flux)
                     VALUES (?, ?, ?, NOW(), 'en attente', NULL, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $reqOperation->execute([
                calculerReferenceOperationSuivante(),
                'Transfert sortant vers ' . $nomDestination,
                $montantTransfert,
                $role,
                $idUtilisateur,
                $idAdmin,
                $idCaissier,
                $idResponsable,
                $idCaisseSource,
                null,
                'sortie'
            ]);
            $idOperationSortie = (int) $connexion->lastInsertId();

            $reqOperation->execute([
                calculerReferenceOperationSuivante(),
                'Transfert entrant depuis ' . $nomSource,
                $montantTransfert,
                $role,
                $idUtilisateur,
                $idAdmin,
                $idCaissier,
                $idResponsable,
                $idCaisse,
                null,
                'entree'
            ]);
            $idOperationEntree = (int) $connexion->lastInsertId();
        }

        $req = $connexion->prepare(
            "INSERT INTO operation
                (reference, motif, montant, date_heure, statut_de_validation, date_validation,
                 saisi_par_role, saisi_par_id, id_admin, id_caissier, id_responsable, id_caisse,
                 id_categorie, type_flux)
             VALUES (?, ?, ?, NOW(), 'en attente', NULL, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $req->execute([
            calculerReferenceOperationSuivante(),
            $motif,
            $montant,
            $role,
            $idUtilisateur,
            $idAdmin,
            $idCaissier,
            $idResponsable,
            $idCaisse,
            $idCategorie,
            $typeFlux
        ]);
        $idOperation = (int) $connexion->lastInsertId();

        if ($idOperationSortie !== null) {
            $reqTransfert = $connexion->prepare(
                "INSERT INTO transfert_caisse
                    (id_operation_sortie, id_operation_entree, id_operation_depense, montant)
                 VALUES (?, ?, ?, ?)"
            );
            $reqTransfert->execute([
                $idOperationSortie,
                $idOperationEntree,
                $idOperation,
                $montantTransfert
            ]);
        }

        $connexion->commit();
        return $idOperation;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    } finally {
        libererVerrouReference($verrou);
    }
}

function creerTransfertCaisse($idCaisseSource, $idCaisseDestination, $montant, $cleRequete) {
    global $connexion;

    if (!is_string($cleRequete) || !preg_match('/\A[a-f0-9]{64}\z/i', $cleRequete)) {
        throw new InvalidArgumentException('La clé de la demande de transfert est invalide.');
    }
    $cleRequete = strtolower($cleRequete);
    verifierSchemaTransfertCaisse();

    $normaliserEntier = static function ($valeur) {
        if (is_int($valeur)) {
            return $valeur;
        }
        if (!is_string($valeur) || !preg_match('/^\d+$/D', $valeur)) {
            return null;
        }
        $valeur = ltrim($valeur, '0');
        if ($valeur === '') {
            return 0;
        }
        $entier = filter_var($valeur, FILTER_VALIDATE_INT);
        return $entier === false || $entier > 2147483647 ? null : $entier;
    };

    $idCaisseSource = $normaliserEntier($idCaisseSource);
    $idCaisseDestination = $normaliserEntier($idCaisseDestination);
    $montant = $normaliserEntier($montant);
    if ($idCaisseSource === null || $idCaisseSource <= 0
        || $idCaisseDestination === null || $idCaisseDestination <= 0
        || $idCaisseSource === $idCaisseDestination
        || $montant === null || $montant <= 0) {
        throw new InvalidArgumentException('Sélectionnez deux caisses différentes et un montant positif.');
    }

    $role = $_SESSION['role'] ?? '';
    $idUtilisateur = (int) ($_SESSION['id'] ?? 0);
    if ($idUtilisateur <= 0 || $role !== 'administrateur') {
        throw new DomainException('Utilisateur non autorisé à demander un transfert.');
    }

    $idAdmin = $idUtilisateur;
    $idCaissier = null;
    $idResponsable = null;

    $verrou = 'caissepro-reference-operation';
    acquerirVerrouReference($verrou);
    try {
        $connexion->beginTransaction();
        verifierUtilisateurActif($role, $idUtilisateur, true);

        $req = $connexion->prepare(
            'SELECT id_transfert FROM transfert_caisse WHERE cle_requete = ? FOR UPDATE'
        );
        $req->execute([$cleRequete]);
        $idTransfertExistant = $req->fetchColumn();
        if ($idTransfertExistant !== false) {
            $connexion->commit();
            return (int) $idTransfertExistant;
        }

        $idsCaisses = [$idCaisseSource, $idCaisseDestination];
        sort($idsCaisses);
        $req = $connexion->prepare(
            "SELECT c.id_caisse FROM caisse c
             WHERE c.id_caisse IN (?, ?)" . conditionEtatGestion('c', 'actif') . "
             ORDER BY c.id_caisse FOR UPDATE"
        );
        $req->execute($idsCaisses);
        if (count($req->fetchAll(PDO::FETCH_COLUMN)) !== 2) {
            throw new InvalidArgumentException('Les deux caisses doivent exister et être actives.');
        }

        if ($role !== 'administrateur') {
            $tableAffiliation = $role === 'caissier' ? 'caisse_caissier' : 'caisse_responsable';
            $colonneUtilisateur = $role === 'caissier' ? 'id_caissier' : 'id_responsable';
            $req = $connexion->prepare(
                "SELECT COUNT(*) FROM `$tableAffiliation`
                 WHERE id_caisse IN (?, ?) AND `$colonneUtilisateur` = ?"
            );
            $req->execute([$idCaisseSource, $idCaisseDestination, $idUtilisateur]);
            if ((int) $req->fetchColumn() !== 2) {
                throw new DomainException('Vous devez être affilié aux deux caisses pour demander ce transfert.');
            }
        }

        if ((float) obtenirSoldeCaisse($idCaisseSource) < $montant) {
            throw new RuntimeException('Le solde de la caisse source est insuffisant.');
        }

        $req = $connexion->prepare("SELECT nom FROM caisse WHERE id_caisse = ?");
        $req->execute([$idCaisseSource]);
        $nomSource = $req->fetchColumn();
        $req->execute([$idCaisseDestination]);
        $nomDestination = $req->fetchColumn();

        $reqOperation = $connexion->prepare(
            "INSERT INTO operation
                (reference, motif, montant, date_heure, statut_de_validation, date_validation,
                 saisi_par_role, saisi_par_id, id_admin, id_caissier, id_responsable,
                 id_caisse, id_categorie, type_flux)
             VALUES (?, ?, ?, NOW(), 'en attente', NULL, ?, ?, ?, ?, ?, ?, NULL, ?)"
        );
        $reqOperation->execute([
            calculerReferenceOperationSuivante(),
            'Transfert sortant vers ' . $nomDestination,
            $montant,
            $role,
            $idUtilisateur,
            $idAdmin,
            $idCaissier,
            $idResponsable,
            $idCaisseSource,
            'sortie'
        ]);
        $idOperationSortie = (int) $connexion->lastInsertId();

        $reqOperation->execute([
            calculerReferenceOperationSuivante(),
            'Transfert entrant depuis ' . $nomSource,
            $montant,
            $role,
            $idUtilisateur,
            $idAdmin,
            $idCaissier,
            $idResponsable,
            $idCaisseDestination,
            'entree'
        ]);
        $idOperationEntree = (int) $connexion->lastInsertId();

        $reqTransfert = $connexion->prepare(
            "INSERT INTO transfert_caisse
                (id_operation_sortie, id_operation_entree, id_operation_depense, montant, cle_requete)
             VALUES (?, ?, NULL, ?, ?)"
        );
        $reqTransfert->execute([
            $idOperationSortie,
            $idOperationEntree,
            $montant,
            $cleRequete
        ]);
        $idTransfert = (int) $connexion->lastInsertId();

        $connexion->commit();
        return $idTransfert;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    } finally {
        libererVerrouReference($verrou);
    }
}

function obtenirTransfertCaisseAssocie($idOperation) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT t.id_transfert, t.id_operation_sortie, t.id_operation_entree,
                t.id_operation_depense, t.montant,
                os.id_caisse AS caisse_source,
                oe.id_caisse AS caisse_destination,
                os.statut_de_validation AS statut_sortie,
                oe.statut_de_validation AS statut_entree
         FROM transfert_caisse t
         INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
         INNER JOIN operation oe ON oe.id_operation = t.id_operation_entree
         WHERE t.id_operation_sortie = ?
            OR t.id_operation_entree = ?
            OR t.id_operation_depense = ?
         FOR UPDATE"
    );
    $req->execute([(int) $idOperation, (int) $idOperation, (int) $idOperation]);
    $transfert = $req->fetch(PDO::FETCH_ASSOC);
    if (!$transfert) {
        return null;
    }

    $transfert['statut_depense'] = null;
    $transfert['montant_depense'] = null;
    $transfert['type_flux_depense'] = null;
    if ($transfert['id_operation_depense'] !== null) {
        $req = $connexion->prepare(
            "SELECT o.statut_de_validation, o.montant, COALESCE(o.type_flux, c.type_flux) AS type_flux
             FROM operation o
             LEFT JOIN categorie c ON c.id_categorie = o.id_categorie
             WHERE o.id_operation = ?
             FOR UPDATE"
        );
        $req->execute([(int) $transfert['id_operation_depense']]);
        $depense = $req->fetch(PDO::FETCH_ASSOC);
        if (!$depense) {
            throw new RuntimeException('La dépense associée au transfert est introuvable.');
        }
        $transfert['statut_depense'] = $depense['statut_de_validation'];
        $transfert['montant_depense'] = $depense['montant'];
        $transfert['type_flux_depense'] = $depense['type_flux'];
    }
    return $transfert;
}

function obtenirHistoriqueTransfertsCaisse($role, $idUtilisateur, array $filtres = [], $page = 1, $parPage = 10) {
    global $connexion;

    $role = (string) $role;
    $idUtilisateur = (int) $idUtilisateur;
    if ($idUtilisateur <= 0 || !in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Le rôle ou l’utilisateur est invalide pour consulter les transferts.');
    }

    $recherche = $filtres['recherche'] ?? '';
    if (!is_string($recherche)) {
        throw new InvalidArgumentException('Le texte de recherche est invalide.');
    }
    $recherche = trim(mb_substr($recherche, 0, 100));

    $statut = $filtres['statut'] ?? '';
    if (!is_string($statut) || !in_array($statut, ['', 'en attente', 'valider', 'rejeter'], true)) {
        throw new InvalidArgumentException('Le statut de transfert sélectionné est invalide.');
    }

    $validerDate = static function ($date) {
        if ($date === '') {
            return true;
        }
        if (!is_string($date)) {
            return false;
        }
        $dateFormatee = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $erreurs = DateTimeImmutable::getLastErrors();
        return $dateFormatee !== false
            && $dateFormatee->format('Y-m-d') === $date
            && ($erreurs === false || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0));
    };
    $dateTransfert = $filtres['date_transfert'] ?? '';
    if (!$validerDate($dateTransfert)) {
        throw new InvalidArgumentException('La date sélectionnée est invalide.');
    }

    $page = is_scalar($page) ? filter_var($page, FILTER_VALIDATE_INT) : false;
    $page = max(1, $page === false ? 1 : $page);
    $parPage = max(1, min(50, (int) $parPage));

    $from = " FROM transfert_caisse t
              INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
              INNER JOIN operation oe ON oe.id_operation = t.id_operation_entree
              LEFT JOIN operation od ON od.id_operation = t.id_operation_depense
              LEFT JOIN caisse cs ON cs.id_caisse = os.id_caisse
              LEFT JOIN caisse cd ON cd.id_caisse = oe.id_caisse
              LEFT JOIN administrateur demandeur_admin
                ON os.saisi_par_role = 'administrateur' AND demandeur_admin.id_admin = os.saisi_par_id
              LEFT JOIN caissier demandeur_caissier
                ON os.saisi_par_role = 'caissier' AND demandeur_caissier.id_caissier = os.saisi_par_id
              LEFT JOIN responsable demandeur_responsable
                ON os.saisi_par_role = 'responsable' AND demandeur_responsable.id_responsable = os.saisi_par_id
              LEFT JOIN administrateur validateur_admin ON validateur_admin.id_admin = os.id_admin
              LEFT JOIN responsable validateur_responsable ON validateur_responsable.id_responsable = os.id_responsable";
    $conditions = ["1 = 1"];
    $parametres = [];

    if ($role !== 'administrateur') {
        $tableAffiliation = $role === 'caissier' ? 'caisse_caissier' : 'caisse_responsable';
        $colonneUtilisateur = $role === 'caissier' ? 'id_caissier' : 'id_responsable';
        $conditions[] = "(os.id_caisse IN (
                            SELECT id_caisse FROM `$tableAffiliation` WHERE `$colonneUtilisateur` = ?
                         )
                         OR oe.id_caisse IN (
                            SELECT id_caisse FROM `$tableAffiliation` WHERE `$colonneUtilisateur` = ?
                         ))";
        $parametres[] = $idUtilisateur;
        $parametres[] = $idUtilisateur;
    }
    if ($statut !== '') {
        $conditions[] = 'os.statut_de_validation = ?';
        $parametres[] = $statut;
    }
    if ($dateTransfert !== '') {
        $debutJournee = $dateTransfert . ' 00:00:00';
        $finJourneeExclusive = DateTimeImmutable::createFromFormat('!Y-m-d', $dateTransfert)
            ->modify('+1 day')
            ->format('Y-m-d') . ' 00:00:00';
        $conditions[] = 'os.date_heure >= ?';
        $parametres[] = $debutJournee;
        $conditions[] = 'os.date_heure < ?';
        $parametres[] = $finJourneeExclusive;
    }
    if ($recherche !== '') {
        $conditions[] = "(os.reference LIKE ?
                         OR cs.nom LIKE ? OR cd.nom LIKE ?
                         OR od.motif LIKE ? OR os.motif LIKE ?
                         OR demandeur_admin.nom LIKE ? OR demandeur_admin.prenom LIKE ?
                         OR demandeur_caissier.nom LIKE ? OR demandeur_caissier.prenom LIKE ?
                         OR demandeur_responsable.nom LIKE ? OR demandeur_responsable.prenom LIKE ?
                         OR validateur_admin.nom LIKE ? OR validateur_admin.prenom LIKE ?
                         OR validateur_responsable.nom LIKE ? OR validateur_responsable.prenom LIKE ?)";
        $terme = '%' . $recherche . '%';
        for ($index = 0; $index < 15; $index++) {
            $parametres[] = $terme;
        }
    }

    $where = ' WHERE ' . implode(' AND ', $conditions);
    $req = $connexion->prepare('SELECT COUNT(*)' . $from . $where);
    $req->execute($parametres);
    $total = (int) $req->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $parPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $parPage;

    $sql = "SELECT t.id_transfert, os.reference AS reference_transfert,
                   os.id_caisse AS id_caisse_source,
                   oe.id_caisse AS id_caisse_destination,
                   cs.nom AS caisse_source, cd.nom AS caisse_destination,
                   t.montant, os.date_heure,
                   COALESCE(NULLIF(od.motif, ''), os.motif) AS motif,
                   os.statut_de_validation AS statut,
                   COALESCE(CONCAT(demandeur_admin.prenom, ' ', demandeur_admin.nom),
                            CONCAT(demandeur_caissier.prenom, ' ', demandeur_caissier.nom),
                            CONCAT(demandeur_responsable.prenom, ' ', demandeur_responsable.nom)) AS demandeur,
                   CASE
                     WHEN os.statut_de_validation = 'en attente' THEN NULL
                     WHEN os.saisi_par_role = 'administrateur' AND os.id_responsable IS NOT NULL
                       THEN CONCAT(validateur_responsable.prenom, ' ', validateur_responsable.nom)
                     WHEN os.saisi_par_role = 'responsable' AND os.id_admin IS NOT NULL
                       THEN CONCAT(validateur_admin.prenom, ' ', validateur_admin.nom)
                     WHEN os.id_admin IS NOT NULL
                       THEN CONCAT(validateur_admin.prenom, ' ', validateur_admin.nom)
                     WHEN os.id_responsable IS NOT NULL
                       THEN CONCAT(validateur_responsable.prenom, ' ', validateur_responsable.nom)
                     ELSE NULL
                   END AS validateur" . $from . $where . "
            ORDER BY os.date_heure DESC, os.id_operation DESC
            LIMIT " . (int) $parPage . " OFFSET " . (int) $offset;
    $req = $connexion->prepare($sql);
    $req->execute($parametres);

    return [
        'transferts' => $req->fetchAll(PDO::FETCH_ASSOC),
        'total' => $total,
        'page' => $page,
        'total_pages' => $totalPages,
        'par_page' => $parPage
    ];
}

function appliquerStatutTransfertCaisse(array $transfert, $statut, $roleValidateur, $idValidateur) {
    global $connexion;

    $colonnesValidateur = [
        'administrateur' => 'id_admin',
        'responsable' => 'id_responsable'
    ];
    if (!isset($colonnesValidateur[$roleValidateur]) || !in_array($statut, ['valider', 'rejeter'], true)) {
        throw new InvalidArgumentException('Le statut ou le rôle de validation du transfert est invalide.');
    }

    $idsOperations = [
        (int) $transfert['id_operation_sortie'],
        (int) $transfert['id_operation_entree']
    ];
    $statutsOperations = [
        $transfert['statut_sortie'],
        $transfert['statut_entree']
    ];
    if ($transfert['id_operation_depense'] !== null) {
        $idsOperations[] = (int) $transfert['id_operation_depense'];
        $statutsOperations[] = $transfert['statut_depense'];
    }

    foreach ($statutsOperations as $statutOperation) {
        if ($statutOperation !== 'en attente') {
            throw new RuntimeException('Le transfert et les opérations associées ont déjà été traités.');
        }
    }

    if ($statut === 'valider') {
        $caissesTransfert = [
            (int) $transfert['caisse_source'],
            (int) $transfert['caisse_destination']
        ];
        sort($caissesTransfert);
        $req = $connexion->prepare(
            "SELECT id_caisse FROM caisse WHERE id_caisse IN (?, ?) ORDER BY id_caisse FOR UPDATE"
        );
        $req->execute($caissesTransfert);
        if (count($req->fetchAll(PDO::FETCH_COLUMN)) !== count(array_unique($caissesTransfert))) {
            throw new RuntimeException('Une caisse du transfert n’existe plus.');
        }

        $soldeSource = (float) obtenirSoldeCaisse((int) $transfert['caisse_source']);
        if ($soldeSource < (int) $transfert['montant']) {
            throw new RuntimeException('Validation impossible : le solde de la caisse source est insuffisant.');
        }

        if ($transfert['id_operation_depense'] !== null) {
            if ($transfert['type_flux_depense'] !== 'sortie') {
                throw new RuntimeException('La dépense associée au transfert doit être une sortie.');
            }
            $soldeDestination = (float) obtenirSoldeCaisse((int) $transfert['caisse_destination']);
            if ($soldeDestination + (int) $transfert['montant'] < (int) $transfert['montant_depense']) {
                throw new RuntimeException('Le transfert ne couvre pas le montant de la dépense associée.');
            }
        }
    }

    $placeholders = implode(', ', array_fill(0, count($idsOperations), '?'));
    $colonneValidateur = $colonnesValidateur[$roleValidateur];
    $req = $connexion->prepare(
        "UPDATE operation
         SET statut_de_validation = ?, date_validation = NOW(), `$colonneValidateur` = ?
         WHERE id_operation IN ($placeholders) AND statut_de_validation = 'en attente'"
    );
    $req->execute(array_merge([$statut, (int) $idValidateur], $idsOperations));
    if ($req->rowCount() !== count($idsOperations)) {
        throw new RuntimeException('Le transfert et ses opérations n’ont pas pu être traités intégralement.');
    }
}

// Valide une opération encore en attente.
function validerOperation($idOperation, $idAdmin) {
    global $connexion;

    $connexion->beginTransaction();
    try {
        $req = $connexion->prepare(
            "SELECT statut_de_validation FROM operation WHERE id_operation = ? FOR UPDATE"
        );
        $req->execute([(int) $idOperation]);
        $statut = $req->fetchColumn();
        if ($statut === false) {
            throw new RuntimeException('Opération introuvable.');
        }
        if ($statut !== 'en attente') {
            throw new RuntimeException('Cette opération a déjà été traitée.');
        }

        $transfert = obtenirTransfertCaisseAssocie($idOperation);

        if ($transfert) {
            if ((int) $transfert['id_operation_depense'] === (int) $idOperation) {
                throw new RuntimeException('La dépense associée ne peut être validée avant le transfert.');
            }
            appliquerStatutTransfertCaisse($transfert, 'valider', 'administrateur', $idAdmin);
            $connexion->commit();
            return true;
        }

        $req = $connexion->prepare(
            "SELECT o.id_caisse, o.montant, COALESCE(o.type_flux, c.type_flux) AS type_flux
             FROM operation o
             LEFT JOIN categorie c ON c.id_categorie = o.id_categorie
             WHERE o.id_operation = ?"
        );
        $req->execute([(int) $idOperation]);
        $operation = $req->fetch(PDO::FETCH_ASSOC);
        if (!$operation) {
            throw new RuntimeException('Opération introuvable.');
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
             SET statut_de_validation = 'valider', date_validation = NOW(), id_admin = ?
             WHERE id_operation = ? AND statut_de_validation = 'en attente'"
        );
        $req->execute([(int) $idAdmin, (int) $idOperation]);
        $connexion->commit();
        return true;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

// Rejette une opération encore en attente.
function rejeterOperation($idOperation, $idAdmin) {
    global $connexion;

    $connexion->beginTransaction();
    try {
        $req = $connexion->prepare(
            "SELECT statut_de_validation FROM operation WHERE id_operation = ? FOR UPDATE"
        );
        $req->execute([(int) $idOperation]);
        $statut = $req->fetchColumn();
        if ($statut === false) {
            throw new RuntimeException('Opération introuvable.');
        }
        if ($statut !== 'en attente') {
            throw new RuntimeException('Cette opération a déjà été traitée.');
        }

        $transfert = obtenirTransfertCaisseAssocie($idOperation);

        if ($transfert) {
            appliquerStatutTransfertCaisse($transfert, 'rejeter', 'administrateur', $idAdmin);
            $connexion->commit();
            return true;
        }

        $req = $connexion->prepare(
            "UPDATE operation
             SET statut_de_validation = 'rejeter', date_validation = NOW(), id_admin = ?
             WHERE id_operation = ? AND statut_de_validation = 'en attente'"
        );
        $req->execute([(int) $idAdmin, (int) $idOperation]);
        $connexion->commit();
        return true;
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }
}

// Modifie le nom, le prénom et l'e-mail du profil administrateur connecté.
function modifierProfilAdministrateur($idAdmin, $nom, $prenom, $email) {
    global $connexion;

    $nom = trim((string) $nom);
    $prenom = trim((string) $prenom);
    $email = strtolower(trim((string) $email));
    if ($nom === '' || $prenom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Nom, prénom ou adresse e-mail invalide.');
    }
    verifierEmailUtilisateurDisponible($email, 'administrateur', (int) $idAdmin);

    $req = $connexion->prepare(
        "UPDATE administrateur SET nom = ?, prenom = ?, email = ? WHERE id_admin = ?"
    );
    $ok = $req->execute([$nom, $prenom, $email, (int) $idAdmin]);
    if ($ok) {
        $_SESSION['nom'] = $nom;
        $_SESSION['prenom'] = $prenom;
        $_SESSION['email'] = $email;
    }
    return $ok;
}

// Vérifie l'ancien mot de passe puis remplace celui du profil administrateur connecté.
function modifierMotDePasseAdministrateur($idAdmin, $ancienMotDePasse, $nouveauMotDePasse) {
    global $connexion;

    $req = $connexion->prepare("SELECT mot_de_passe FROM administrateur WHERE id_admin = ?");
    $req->execute([(int) $idAdmin]);
    $hash = $req->fetchColumn();
    if ($hash === false) {
        throw new RuntimeException('Compte administrateur introuvable.');
    }
    if (!password_verify((string) $ancienMotDePasse, (string) $hash)) {
        throw new RuntimeException('Le mot de passe actuel est incorrect.');
    }
    validerPolitiqueMotDePasse($nouveauMotDePasse);
    if (password_verify((string) $nouveauMotDePasse, (string) $hash)) {
        throw new InvalidArgumentException('Le nouveau mot de passe doit être différent du mot de passe actuel.');
    }

    $nouveauHash = password_hash((string) $nouveauMotDePasse, PASSWORD_DEFAULT);
    $req = $connexion->prepare(
        "UPDATE administrateur
         SET mot_de_passe = ?, must_change_password = 0
         WHERE id_admin = ?"
    );
    $ok = $req->execute([$nouveauHash, (int) $idAdmin]);
    if ($ok) {
        renouvelerSessionApresChangementMotDePasse();
    }
    return $ok;
}

function caisseproTypesPreferencesNotification($role) {
    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour les préférences de notification.');
    }

    return [
        'operation_soumise' => 1,
        'operation_validee' => 1,
        'operation_rejetee' => 1,
        'transfert_valide' => 1,
        'transfert_rejete' => 1,
        'compte' => 1,
        'evenement_admin' => $role === 'administrateur' ? 1 : 0,
        'caisse' => 1,
        'equipe' => 1,
        'categorie' => 1,
        'solde_negatif' => 1
    ];
}

function caisseproFormatsDateUtilisateur($role) {
    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour le format de date.');
    }

    return $role === 'caissier'
        ? ['court', 'iso']
        : ['court', 'jj/mm/aaaa', 'iso'];
}

function caisseproTableDisponible($nomTable) {
    global $connexion;
    static $tablesDisponibles = [];

    if (!array_key_exists($nomTable, $tablesDisponibles)) {
        $req = $connexion->prepare(
            "SELECT 1
             FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = ?
             LIMIT 1"
        );
        $req->execute([$nomTable]);
        $tablesDisponibles[$nomTable] = $req->fetchColumn() !== false;
    }

    return $tablesDisponibles[$nomTable];
}

function caisseproSignalerMigrationManquante($nomTable, $nomMigration) {
    static $migrationsSignalees = [];

    if (!isset($migrationsSignalees[$nomTable])) {
        error_log(
            '[CaissePro] Table ' . $nomTable . ' absente; appliquer '
            . $nomMigration . ' pour activer la persistance correspondante.'
        );
        $migrationsSignalees[$nomTable] = true;
    }
}

function caisseproVerifierProprietairePreference($role, $idUtilisateur) {
    $idSession = filter_var($_SESSION['id'] ?? null, FILTER_VALIDATE_INT);
    if (($_SESSION['role'] ?? null) !== $role || $idSession !== $idUtilisateur) {
        throw new DomainException('Accès refusé aux préférences d’un autre utilisateur.');
    }
}

function obtenirFormatDateUtilisateur($role, $idUtilisateur) {
    global $connexion;

    $formatsAutorises = caisseproFormatsDateUtilisateur($role);
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0) {
        throw new InvalidArgumentException('Identifiant utilisateur invalide.');
    }
    caisseproVerifierProprietairePreference($role, $idUtilisateur);

    if (!caisseproTableDisponible('caissepro_preference_generale')) {
        caisseproSignalerMigrationManquante(
            'caissepro_preference_generale',
            'migration_preferences_generales.sql'
        );
        return 'court';
    }

    $req = $connexion->prepare(
        "SELECT format_date
         FROM caissepro_preference_generale
         WHERE role_utilisateur = ? AND id_utilisateur = ?"
    );
    $req->execute([$role, $idUtilisateur]);
    $formatDate = $req->fetchColumn();

    return $formatDate !== false && in_array($formatDate, $formatsAutorises, true)
        ? $formatDate
        : 'court';
}

function modifierFormatDateUtilisateur($role, $idUtilisateur, $formatDate) {
    global $connexion;

    $formatsAutorises = caisseproFormatsDateUtilisateur($role);
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0
        || !is_string($formatDate)
        || !in_array($formatDate, $formatsAutorises, true)) {
        throw new InvalidArgumentException('Le format de date sélectionné est invalide.');
    }
    caisseproVerifierProprietairePreference($role, $idUtilisateur);

    if (!caisseproTableDisponible('caissepro_preference_generale')) {
        caisseproSignalerMigrationManquante(
            'caissepro_preference_generale',
            'migration_preferences_generales.sql'
        );
        throw new RuntimeException(
            'Le format de date ne peut pas être enregistré. Appliquez migration_preferences_generales.sql.'
        );
    }

    $req = $connexion->prepare(
        "INSERT INTO caissepro_preference_generale
            (role_utilisateur, id_utilisateur, format_date)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE format_date = VALUES(format_date)"
    );
    return $req->execute([$role, $idUtilisateur, $formatDate]);
}

function formaterDateCaissepro($valeur, $formatDate = 'court', $avecHeure = false) {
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
        'iso' => 'Y-m-d'
    ];
    $format = $formats[$formatDate] ?? $formats['court'];
    if ($avecHeure) {
        $format .= ' H:i';
    }
    return date($format, $horodatage);
}

function obtenirLibellesPreferencesNotification($role) {
    $libellesCommuns = [
        'operation_validee' => 'Recevoir une notification lorsqu’une opération me concernant est validée.',
        'operation_rejetee' => 'Recevoir une notification lorsqu’une opération me concernant est rejetée.',
        'transfert_valide' => 'Recevoir une notification lorsqu’un transfert concernant mon périmètre est validé.',
        'transfert_rejete' => 'Recevoir une notification lorsqu’un transfert concernant mon périmètre est rejeté.',
        'evenement_admin' => 'Recevoir les notifications importantes concernant mon périmètre.',
        'caisse' => 'Recevoir les notifications concernant les caisses de mon périmètre.',
        'equipe' => 'Recevoir les notifications concernant les affiliations de mon équipe.',
        'categorie' => 'Recevoir les notifications concernant les catégories utilisées par mon périmètre.',
        'solde_negatif' => 'Alerter lorsqu’un solde de caisse de mon périmètre devient négatif.'
    ];
    if ($role === 'administrateur') {
        return [
            'operation_soumise' => 'Recevoir une notification pour chaque opération soumise à validation.',
            'operation_validee' => 'Recevoir une notification lorsqu’une opération est validée.',
            'operation_rejetee' => 'Recevoir une notification lorsqu’une opération est rejetée.',
            'transfert_valide' => 'Recevoir une notification lorsqu’un transfert est validé.',
            'transfert_rejete' => 'Recevoir une notification lorsqu’un transfert est rejeté.',
            'evenement_admin' => 'Recevoir les événements administratifs importants.',
            'caisse' => 'Recevoir les notifications concernant les caisses.',
            'equipe' => 'Recevoir les notifications concernant les affiliations des équipes.',
            'categorie' => 'Recevoir les notifications concernant les catégories.',
            'solde_negatif' => 'Alerter lorsqu’un solde de caisse devient négatif.'
        ];
    }
    if ($role === 'responsable') {
        return ['operation_soumise' => 'Recevoir les opérations soumises à validation dans mon périmètre.']
            + $libellesCommuns;
    }
    if ($role === 'caissier') {
        return ['operation_soumise' => 'Recevoir une confirmation lorsque je soumets une opération.']
            + $libellesCommuns;
    }
    throw new InvalidArgumentException('Rôle utilisateur invalide pour les préférences de notification.');
}

function rendreCentreNotifications($role, $csrfToken) {
    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour le centre de notifications.');
    }
    $identifiant = 'centre-notifications-' . $role;
    ?>
    <div
      class="notification-center"
      data-notification-center
      data-endpoint="index.php?page=dashboard"
      data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
    >
      <button
        type="button"
        class="notification-center-toggle"
        aria-label="Ouvrir les notifications"
        aria-expanded="false"
        aria-controls="<?= htmlspecialchars($identifiant, ENT_QUOTES, 'UTF-8') ?>"
        data-notification-toggle
      >
        <i class="fa-solid fa-bell" aria-hidden="true"></i>
        <span class="notification-center-count" data-notification-count hidden>0</span>
      </button>
      <section
        class="notification-center-panel"
        id="<?= htmlspecialchars($identifiant, ENT_QUOTES, 'UTF-8') ?>"
        aria-label="Notifications récentes"
        data-notification-panel
        hidden
      >
        <header class="notification-center-header">
          <h3>Notifications</h3>
          <button type="button" class="notification-mark-all" data-notification-mark-all>Tout marquer comme lu</button>
        </header>
        <p class="notification-center-error" role="alert" data-notification-error hidden></p>
        <div class="notification-center-list" aria-live="polite" data-notification-list>
          <p class="notification-center-empty">Chargement des notifications…</p>
        </div>
        <a class="notification-center-history-link" href="index.php?page=historique_notifications">
          Consulter l’historique
        </a>
      </section>
    </div>
    <?php
}

function rendreSectionPreferencesNotifications($role, array $preferences, $csrfToken) {
    $libelles = obtenirLibellesPreferencesNotification($role);
    $notifications = $preferences['notifications'] ?? caisseproTypesPreferencesNotification($role);
    $notificationDisponible = caisseproTableDisponible('caissepro_notification_preference');
    if (!$notificationDisponible) {
        ?>
        <section class="carte-param" aria-labelledby="titre-notifications">
          <h3 class="param-titre" id="titre-notifications"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Notifications</h3>
          <p class="modal-alerte">Les préférences de notification ne sont pas encore persistantes. Appliquez <strong>migration_notifications.sql</strong>, puis rechargez cette page.</p>
        </section>
        <?php
        return;
    }
    ?>
    <section class="carte-param" aria-labelledby="titre-notifications">
      <h3 class="param-titre" id="titre-notifications"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Notifications</h3>
      <form action="" method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="modifier_preferences">
        <input type="hidden" name="notif_fields_present" value="1">
        <input type="hidden" name="format_date" value="<?= htmlspecialchars($preferences['format_date'] ?? 'court', ENT_QUOTES, 'UTF-8') ?>">
        <p class="option-notif-fixe">Les alertes essentielles concernant la sécurité et l’état de votre compte sont toujours activées.</p>
        <?php foreach ($libelles as $type => $libelle): ?>
          <label class="option-notif" for="notif-<?= htmlspecialchars($role . '-' . $type, ENT_QUOTES, 'UTF-8') ?>">
            <input
              type="checkbox"
              id="notif-<?= htmlspecialchars($role . '-' . $type, ENT_QUOTES, 'UTF-8') ?>"
              name="notifications[<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>]"
              value="1"
              <?= (int) ($notifications[$type] ?? 0) === 1 ? 'checked' : '' ?>
            >
            <span><?= htmlspecialchars($libelle, ENT_QUOTES, 'UTF-8') ?></span>
          </label>
        <?php endforeach; ?>
        <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
      </form>
    </section>
    <?php
}

function obtenirPreferencesNotifications($role, $idUtilisateur) {
    global $connexion;

    $preferences = caisseproTypesPreferencesNotification($role);
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0) {
        throw new InvalidArgumentException('Identifiant utilisateur invalide.');
    }
    caisseproVerifierProprietairePreference($role, $idUtilisateur);

    if (!caisseproTableDisponible('caissepro_notification_preference')) {
        caisseproSignalerMigrationManquante(
            'caissepro_notification_preference',
            'migration_notifications.sql'
        );
        return $preferences;
    }

    $req = $connexion->prepare(
        "SELECT type_evenement, active
         FROM caissepro_notification_preference
         WHERE role_utilisateur = ? AND id_utilisateur = ?"
    );
    $req->execute([$role, $idUtilisateur]);
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        if (array_key_exists($ligne['type_evenement'], $preferences)) {
            $preferences[$ligne['type_evenement']] = (int) $ligne['active'] === 1 ? 1 : 0;
        }
    }
    $preferences['compte'] = 1;

    return $preferences;
}

function modifierPreferencesNotifications($role, $idUtilisateur, array $preferences) {
    global $connexion;

    $typesAutorises = caisseproTypesPreferencesNotification($role);
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0) {
        throw new InvalidArgumentException('Identifiant utilisateur invalide.');
    }
    caisseproVerifierProprietairePreference($role, $idUtilisateur);
    if (!caisseproTableDisponible('caissepro_notification_preference')) {
        caisseproSignalerMigrationManquante(
            'caissepro_notification_preference',
            'migration_notifications.sql'
        );
        throw new RuntimeException(
            'Les préférences de notification ne peuvent pas être enregistrées. Appliquez migration_notifications.sql.'
        );
    }
    foreach ($preferences as $type => $active) {
        if (!array_key_exists($type, $typesAutorises)) {
            throw new InvalidArgumentException('Type de préférence de notification non autorisé.');
        }
        if (!in_array($active, [true, false, 1, 0, '1', '0'], true)) {
            throw new InvalidArgumentException('Valeur de préférence de notification invalide.');
        }
    }

    $preferences = array_merge(obtenirPreferencesNotifications($role, $idUtilisateur), $preferences);
    $preferences['compte'] = 1;
    $transactionPossedee = !$connexion->inTransaction();
    if ($transactionPossedee) {
        $connexion->beginTransaction();
    }
    try {
        $req = $connexion->prepare(
            "INSERT INTO caissepro_notification_preference
                (role_utilisateur, id_utilisateur, type_evenement, active)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE active = VALUES(active)"
        );
        foreach ($typesAutorises as $type => $valeurParDefaut) {
            $req->execute([$role, $idUtilisateur, $type, (int) $preferences[$type]]);
        }
        if ($transactionPossedee) {
            $connexion->commit();
        }
    } catch (Throwable $erreur) {
        if ($transactionPossedee && $connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }

    return true;
}

function modifierPreferencesUtilisateur($role, $idUtilisateur, $formatDate, array $notifications) {
    global $connexion;

    $transactionPossedee = !$connexion->inTransaction();
    if ($transactionPossedee) {
        $connexion->beginTransaction();
    }
    try {
        modifierFormatDateUtilisateur($role, $idUtilisateur, $formatDate);
        modifierPreferencesNotifications($role, $idUtilisateur, $notifications);
        if ($transactionPossedee) {
            $connexion->commit();
        }
    } catch (Throwable $erreur) {
        if ($transactionPossedee && $connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }

    return true;
}

function caisseproOperationAccessibleNotification($role, $idUtilisateur, $idOperation) {
    global $connexion;

    if ($role === 'administrateur') {
        $req = $connexion->prepare("SELECT reference FROM operation WHERE id_operation = ?");
        $req->execute([(int) $idOperation]);
        $reference = $req->fetchColumn();
        return $reference === false ? null : (string) $reference;
    }

    if ($role === 'responsable') {
        $req = $connexion->prepare(
            "SELECT o.reference
             FROM operation o
             INNER JOIN caisse_responsable cr ON cr.id_caisse = o.id_caisse
             WHERE o.id_operation = ? AND cr.id_responsable = ?
             LIMIT 1"
        );
    } elseif ($role === 'caissier') {
        $req = $connexion->prepare(
            "SELECT o.reference
             FROM operation o
             INNER JOIN caisse_caissier cc ON cc.id_caisse = o.id_caisse
             WHERE o.id_operation = ? AND cc.id_caissier = ?
             LIMIT 1"
        );
    } else {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour les notifications.');
    }
    $req->execute([(int) $idOperation, (int) $idUtilisateur]);
    $reference = $req->fetchColumn();
    return $reference === false ? null : (string) $reference;
}

function caisseproUrlNotification($role, $idUtilisateur, array $notification) {
    if ($notification['id_operation'] !== null) {
        $reference = caisseproOperationAccessibleNotification(
            $role,
            $idUtilisateur,
            (int) $notification['id_operation']
        );
        if ($reference !== null) {
            return ['url' => 'index.php?page=operation&recherche=' . rawurlencode($reference), 'label' => 'Voir l’opération'];
        }
    }

    if ($notification['id_transfert'] !== null && $role === 'administrateur') {
        return ['url' => 'index.php?page=transfert', 'label' => 'Voir les transferts'];
    }
    if ($notification['id_caisse'] !== null) {
        return ['url' => 'index.php?page=caisse', 'label' => 'Voir les caisses'];
    }
    if ($notification['id_categorie'] !== null) {
        return ['url' => 'index.php?page=categorie', 'label' => 'Voir les catégories'];
    }
    if ($notification['id_utilisateur_cible'] !== null) {
        if ($notification['role_utilisateur_cible'] === $role
            && (int) $notification['id_utilisateur_cible'] === (int) $idUtilisateur) {
            return ['url' => 'index.php?page=parametre', 'label' => 'Voir mon compte'];
        }
        if ($role === 'administrateur') {
            return ['url' => 'index.php?page=utilisateur', 'label' => 'Voir les utilisateurs'];
        }
        if ($role === 'responsable') {
            return ['url' => 'index.php?page=mescaissiers', 'label' => 'Voir mon équipe'];
        }
    }
    if ($notification['type_evenement'] === 'caisse') {
        return ['url' => 'index.php?page=caisse', 'label' => 'Voir les caisses'];
    }
    if ($notification['type_evenement'] === 'categorie') {
        return ['url' => 'index.php?page=categorie', 'label' => 'Voir les catégories'];
    }
    return null;
}

function obtenirNotificationsUtilisateur($role, $idUtilisateur) {
    global $connexion;

    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour les notifications.');
    }
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0) {
        throw new InvalidArgumentException('Identifiant utilisateur invalide.');
    }

    $formatDate = obtenirFormatDateUtilisateur($role, $idUtilisateur);
    $parametres = [$role, $idUtilisateur];
    $where = "n.role_destinataire = ? AND n.id_destinataire = ?";

    $req = $connexion->prepare(
        "SELECT COUNT(*)
         FROM caissepro_notification n
         WHERE $where AND n.date_lecture IS NULL"
    );
    $req->execute($parametres);
    $nombreNonLues = (int) $req->fetchColumn();

    $req = $connexion->prepare(
        "SELECT n.id_notification, n.titre, n.message, n.date_creation,
                n.date_lecture, n.date_toast, n.id_operation, n.id_transfert, n.auteur_nom,
                n.type_evenement,
                n.id_caisse, n.id_categorie, n.role_utilisateur_cible,
                n.id_utilisateur_cible
         FROM caissepro_notification n
         WHERE $where
         ORDER BY n.date_creation DESC, n.id_notification DESC
         LIMIT 20"
    );
    $req->execute($parametres);
    $notifications = [];
    $titresAvecToastInitial = [
        'Bienvenue sur CaissePro',
        'Mise à jour de votre compte',
        'Activité de votre compte'
    ];
    $reqMarquerToast = $connexion->prepare(
        "UPDATE caissepro_notification
         SET date_toast = CURRENT_TIMESTAMP
         WHERE id_notification = ?
           AND role_destinataire = ?
           AND id_destinataire = ?
           AND date_lecture IS NULL
           AND date_toast IS NULL"
    );
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $lien = caisseproUrlNotification($role, $idUtilisateur, $ligne);
        $message = (string) $ligne['message'];
        if ($ligne['type_evenement'] === 'evenement_admin') {
            $message = str_replace(
                [
                    ' a fait l’objet de l’action « desactiver_caisse ».',
                    ' a fait l’objet de l’action « reactiver_caisse ».'
                ],
                [
                    ' a été désactivée.',
                    ' a été réactivée.'
                ],
                $message
            );
        }
        $toastUneFois = $ligne['type_evenement'] === 'compte'
            && in_array($ligne['titre'], $titresAvecToastInitial, true);
        $toast = false;
        if ($toastUneFois && $ligne['date_lecture'] === null && $ligne['date_toast'] === null) {
            $reqMarquerToast->execute([
                (int) $ligne['id_notification'],
                $role,
                $idUtilisateur
            ]);
            $toast = $reqMarquerToast->rowCount() > 0;
        }
        $notifications[] = [
            'id' => (int) $ligne['id_notification'],
            'title' => (string) $ligne['titre'],
            'message' => $message,
            'type' => (string) $ligne['type_evenement'],
            'toast_once' => $toastUneFois,
            'toast' => $toast,
            'toast_message' => $ligne['titre'] === 'Bienvenue sur CaissePro'
                ? 'Bienvenue sur CaissePro !'
                : null,
            'date' => formaterDateCaissepro($ligne['date_creation'], $formatDate, true),
            'read' => $ligne['date_lecture'] !== null,
            'author' => (string) ($ligne['auteur_nom'] ?? ''),
            'url' => $lien['url'] ?? null,
            'link_label' => $lien['label'] ?? null
        ];
    }

    return [
        'unread_count' => $nombreNonLues,
        'notifications' => $notifications
    ];
}

function obtenirHistoriqueNotificationsUtilisateur($role, $idUtilisateur, $page) {
    global $connexion;

    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour l’historique des notifications.');
    }
    $idUtilisateur = filter_var($idUtilisateur, FILTER_VALIDATE_INT);
    if ($idUtilisateur === false || $idUtilisateur <= 0) {
        throw new InvalidArgumentException('Identifiant utilisateur invalide.');
    }
    $page = filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($page === false) {
        throw new InvalidArgumentException('La page d’historique demandée est invalide.');
    }

    $formatDate = obtenirFormatDateUtilisateur($role, $idUtilisateur);
    $parPage = 20;
    $req = $connexion->prepare(
        "SELECT COUNT(*)
         FROM caissepro_notification
         WHERE role_destinataire = ? AND id_destinataire = ?"
    );
    $req->execute([$role, $idUtilisateur]);
    $nombreTotal = (int) $req->fetchColumn();
    $nombrePages = max(1, (int) ceil($nombreTotal / $parPage));
    $page = min((int) $page, $nombrePages);
    $decalage = ($page - 1) * $parPage;

    $req = $connexion->prepare(
        "SELECT id_notification, titre, message, type_evenement, date_creation, date_lecture
         FROM caissepro_notification
         WHERE role_destinataire = :role AND id_destinataire = :id
         ORDER BY date_creation DESC, id_notification DESC
         LIMIT :limite OFFSET :decalage"
    );
    $req->bindValue(':role', $role, PDO::PARAM_STR);
    $req->bindValue(':id', (int) $idUtilisateur, PDO::PARAM_INT);
    $req->bindValue(':limite', $parPage, PDO::PARAM_INT);
    $req->bindValue(':decalage', $decalage, PDO::PARAM_INT);
    $req->execute();

    $notifications = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $notifications[] = [
            'id' => (int) $ligne['id_notification'],
            'title' => (string) $ligne['titre'],
            'message' => (string) $ligne['message'],
            'type' => (string) $ligne['type_evenement'],
            'created_at' => formaterDateCaissepro($ligne['date_creation'], $formatDate, true),
            'read_at' => $ligne['date_lecture'] === null
                ? null
                : formaterDateCaissepro($ligne['date_lecture'], $formatDate, true),
            'read' => $ligne['date_lecture'] !== null
        ];
    }

    return [
        'notifications' => $notifications,
        'total_count' => $nombreTotal,
        'page' => $page,
        'total_pages' => $nombrePages,
        'page_size' => $parPage
    ];
}

function marquerNotificationCommeLue($role, $idUtilisateur, $idNotification) {
    global $connexion;

    $idNotification = filter_var($idNotification, FILTER_VALIDATE_INT);
    if ($idNotification === false || $idNotification <= 0) {
        throw new InvalidArgumentException('Identifiant de notification invalide.');
    }
    $req = $connexion->prepare(
        "UPDATE caissepro_notification
         SET date_lecture = COALESCE(date_lecture, NOW())
         WHERE id_notification = ? AND role_destinataire = ? AND id_destinataire = ?"
    );
    $req->execute([(int) $idNotification, $role, (int) $idUtilisateur]);
    if ($req->rowCount() === 0) {
        $req = $connexion->prepare(
            "SELECT 1
             FROM caissepro_notification
             WHERE id_notification = ? AND role_destinataire = ? AND id_destinataire = ?"
        );
        $req->execute([(int) $idNotification, $role, (int) $idUtilisateur]);
        if (!$req->fetchColumn()) {
            throw new RuntimeException('Notification introuvable.');
        }
    }
}

function marquerToutesNotificationsCommeLues($role, $idUtilisateur) {
    global $connexion;

    $req = $connexion->prepare(
        "UPDATE caissepro_notification
         SET date_lecture = NOW()
         WHERE role_destinataire = ? AND id_destinataire = ? AND date_lecture IS NULL"
    );
    $req->execute([$role, (int) $idUtilisateur]);
}

function repondreApiNotificationsAjax($role, $idUtilisateur) {
    $action = $_POST['action'] ?? '';
    $actions = [
        'charger_notifications',
        'charger_historique_notifications',
        'marquer_notification_lue',
        'marquer_toutes_notifications_lues'
    ];
    if (!in_array($action, $actions, true)) {
        return false;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST'
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest'
        || ($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Accès non autorisé.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!caisseproTableDisponible('caissepro_notification')) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Le stockage des notifications n’est pas encore disponible.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        if ($action === 'charger_notifications') {
            $donnees = obtenirNotificationsUtilisateur($role, $idUtilisateur);
        } elseif ($action === 'charger_historique_notifications') {
            $donnees = obtenirHistoriqueNotificationsUtilisateur(
                $role,
                $idUtilisateur,
                $_POST['historique_page'] ?? 1
            );
        } elseif ($action === 'marquer_notification_lue') {
            marquerNotificationCommeLue($role, $idUtilisateur, $_POST['id_notification'] ?? 0);
            $donnees = obtenirNotificationsUtilisateur($role, $idUtilisateur);
        } else {
            marquerToutesNotificationsCommeLues($role, $idUtilisateur);
            $donnees = obtenirNotificationsUtilisateur($role, $idUtilisateur);
        }
        http_response_code(200);
        $reponse = ['success' => true] + $donnees;
    } catch (PDOException $erreur) {
        error_log('[CaissePro] Échec de l’API notifications : ' . $erreur->getMessage());
        http_response_code(500);
        $reponse = ['success' => false, 'message' => 'Les notifications ne sont pas disponibles pour le moment.'];
    } catch (InvalidArgumentException | RuntimeException $erreur) {
        http_response_code(422);
        $reponse = ['success' => false, 'message' => $erreur->getMessage()];
    } catch (Throwable $erreur) {
        error_log('[CaissePro] Erreur inattendue de l’API notifications : '
            . get_class($erreur) . ' - ' . $erreur->getMessage());
        http_response_code(500);
        $reponse = ['success' => false, 'message' => 'Une erreur est survenue pendant le traitement des notifications.'];
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function caisseproNotificationPreferenceActive($role, $idUtilisateur, $typeEvenement) {
    global $connexion;

    $preferences = caisseproTypesPreferencesNotification($role);
    if (!array_key_exists($typeEvenement, $preferences)) {
        throw new InvalidArgumentException('Type de notification invalide.');
    }
    if ($typeEvenement === 'compte') {
        return true;
    }
    if (!caisseproTableDisponible('caissepro_notification_preference')) {
        return (int) $preferences[$typeEvenement] === 1;
    }
    $req = $connexion->prepare(
        "SELECT active FROM caissepro_notification_preference
         WHERE role_utilisateur = ? AND id_utilisateur = ? AND type_evenement = ?"
    );
    $req->execute([$role, (int) $idUtilisateur, $typeEvenement]);
    $active = $req->fetchColumn();
    return $active === false
        ? (int) $preferences[$typeEvenement] === 1
        : (int) $active === 1;
}

function caisseproInsererNotification($role, $idUtilisateur, $typeEvenement, $titre, $message, $cleEvenement, $idOperation = null, $idTransfert = null, array $metadonnees = []) {
    global $connexion;

    if (!caisseproTableDisponible('caissepro_notification')
        || !caisseproTableDisponible('caissepro_notification_preference')) {
        error_log(
            '[CaissePro] Notification non insérée : table de persistance indisponible; destinataire='
            . $role . ':' . (int) $idUtilisateur . '; type=' . $typeEvenement
            . '; clé=' . $cleEvenement
        );
        return false;
    }
    if (!caisseproNotificationPreferenceActive($role, $idUtilisateur, $typeEvenement)) {
        return false;
    }
    if (mb_strlen($titre, 'UTF-8') > 160
        || mb_strlen($message, 'UTF-8') > 500
        || strlen($cleEvenement) > 120) {
        throw new InvalidArgumentException('Le contenu de la notification dépasse la taille autorisée.');
    }

    $req = $connexion->prepare(
        "INSERT INTO caissepro_notification
            (role_destinataire, id_destinataire, type_evenement, titre, message,
             id_operation, id_transfert, auteur_role, auteur_id, auteur_nom,
             id_caisse, id_categorie, role_utilisateur_cible, id_utilisateur_cible, cle_evenement)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE id_notification = id_notification"
    );
    $req->execute([
        $role,
        (int) $idUtilisateur,
        $typeEvenement,
        $titre,
        $message,
        $idOperation !== null ? (int) $idOperation : null,
        $idTransfert !== null ? (int) $idTransfert : null,
        in_array($metadonnees['auteur_role'] ?? null, ['administrateur', 'responsable', 'caissier'], true)
            ? $metadonnees['auteur_role']
            : null,
        !empty($metadonnees['auteur_id']) ? (int) $metadonnees['auteur_id'] : null,
        isset($metadonnees['auteur_nom']) ? mb_substr((string) $metadonnees['auteur_nom'], 0, 160, 'UTF-8') : null,
        !empty($metadonnees['id_caisse']) ? (int) $metadonnees['id_caisse'] : null,
        !empty($metadonnees['id_categorie']) ? (int) $metadonnees['id_categorie'] : null,
        in_array($metadonnees['role_utilisateur_cible'] ?? null, ['administrateur', 'responsable', 'caissier'], true)
            ? $metadonnees['role_utilisateur_cible']
            : null,
        !empty($metadonnees['id_utilisateur_cible']) ? (int) $metadonnees['id_utilisateur_cible'] : null,
        $cleEvenement
    ]);
    return $req->rowCount() > 0;
}

function caisseproExecuterNotificationsApresSucces($contexte, callable $traitement) {
    global $connexion;

    $transactionPossedee = !$connexion->inTransaction();
    static $numeroSavepoint = 0;
    $savepoint = null;
    if ($transactionPossedee) {
        $connexion->beginTransaction();
    } else {
        $savepoint = 'caissepro_notifications_' . (++$numeroSavepoint);
        $connexion->exec('SAVEPOINT ' . $savepoint);
    }
    try {
        $traitement();
        if ($transactionPossedee) {
            $connexion->commit();
        } else {
            $connexion->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
        return true;
    } catch (PDOException $erreur) {
        if ($transactionPossedee && $connexion->inTransaction()) {
            $connexion->rollBack();
        } elseif ($savepoint !== null && $connexion->inTransaction()) {
            $connexion->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $connexion->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
        error_log('[CaissePro] Notifications non enregistrées (' . $contexte . ') : ' . $erreur->getMessage());
        return false;
    } catch (Throwable $erreur) {
        if ($transactionPossedee && $connexion->inTransaction()) {
            $connexion->rollBack();
        } elseif ($savepoint !== null && $connexion->inTransaction()) {
            $connexion->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            $connexion->exec('RELEASE SAVEPOINT ' . $savepoint);
        }
        throw $erreur;
    }
}

function caisseproAjouterDestinataireNotification(array &$destinataires, $role, $idUtilisateur, $idOperation = null, $idCaisse = null) {
    $idUtilisateur = (int) $idUtilisateur;
    if ($idUtilisateur <= 0) {
        return;
    }
    $cle = $role . ':' . $idUtilisateur;
    if (!isset($destinataires[$cle])) {
        $destinataires[$cle] = [
            'role' => $role,
            'id' => $idUtilisateur,
            'operation' => $idOperation !== null ? (int) $idOperation : null,
            'caisse' => $idCaisse !== null ? (int) $idCaisse : null
        ];
    } elseif ($destinataires[$cle]['operation'] === null && $idOperation !== null) {
        $destinataires[$cle]['operation'] = (int) $idOperation;
    }
    if (isset($destinataires[$cle]) && $destinataires[$cle]['caisse'] === null && $idCaisse !== null) {
        $destinataires[$cle]['caisse'] = (int) $idCaisse;
    }
}

function caisseproObtenirAdministrateursActifs() {
    global $connexion;

    $req = $connexion->query(
        "SELECT id_admin FROM administrateur
         WHERE statut = 'Actif' AND etat = 'Actif'"
    );
    return array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
}

function caisseproObtenirUtilisateursActifsCaisse($role, $idCaisse) {
    global $connexion;

    if ($role === 'responsable') {
        $req = $connexion->prepare(
            "SELECT DISTINCT r.id_responsable
             FROM caisse_responsable cr
             INNER JOIN responsable r ON r.id_responsable = cr.id_responsable
             WHERE cr.id_caisse = ? AND r.statut = 'Actif' AND r.etat = 'Actif'"
        );
    } elseif ($role === 'caissier') {
        $req = $connexion->prepare(
            "SELECT DISTINCT c.id_caissier
             FROM caisse_caissier cc
             INNER JOIN caissier c ON c.id_caissier = cc.id_caissier
             WHERE cc.id_caisse = ? AND c.statut = 'Actif' AND c.etat = 'Actif'"
        );
    } else {
        throw new InvalidArgumentException('Rôle invalide pour la recherche des affiliés.');
    }
    $req->execute([(int) $idCaisse]);
    return array_map('intval', $req->fetchAll(PDO::FETCH_COLUMN));
}

function caisseproNomUtilisateurNotification($role, $idUtilisateur) {
    global $connexion;

    $tables = [
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier']
    ];
    if (!isset($tables[$role])) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour l’auteur de notification.');
    }
    $table = $tables[$role]['table'];
    $cle = $tables[$role]['cle'];
    $req = $connexion->prepare("SELECT CONCAT(prenom, ' ', nom) FROM `$table` WHERE `$cle` = ?");
    $req->execute([(int) $idUtilisateur]);
    $nom = $req->fetchColumn();
    return $nom === false ? '' : trim((string) $nom);
}

function caisseproMetadonneesAuteurNotification($role, $idUtilisateur, array $metadonnees = []) {
    if (!in_array($role, ['administrateur', 'responsable', 'caissier'], true)) {
        throw new InvalidArgumentException('Rôle utilisateur invalide pour l’auteur de notification.');
    }
    $metadonnees['auteur_role'] = $role;
    $metadonnees['auteur_id'] = (int) $idUtilisateur;
    if (!isset($metadonnees['auteur_nom'])) {
        $metadonnees['auteur_nom'] = caisseproNomUtilisateurNotification($role, $idUtilisateur);
    }
    return $metadonnees;
}

function caisseproEnvoyerNotificationsDestinataires(
    array $destinataires,
    $type,
    $titre,
    $message,
    $cleEvenement,
    $roleAuteur,
    $idAuteur,
    array $metadonnees = [],
    $idTransfert = null,
    $contexte = 'événement'
) {
    if (!$destinataires) {
        error_log(
            '[CaissePro] Notification sans destinataire; contexte=' . $contexte
            . '; type=' . $type . '; clé=' . $cleEvenement
        );
        return false;
    }

    $metadonnees = caisseproMetadonneesAuteurNotification($roleAuteur, $idAuteur, $metadonnees);
    $nombreInserees = 0;
    $destinatairesSansInsertion = [];
    $transactionReussie = caisseproExecuterNotificationsApresSucces($contexte, static function () use (
        $destinataires,
        $type,
        $titre,
        $message,
        $cleEvenement,
        $metadonnees,
        $idTransfert,
        $contexte,
        &$nombreInserees,
        &$destinatairesSansInsertion
    ) {
        foreach ($destinataires as $destinataire) {
            $messageDestinataire = is_callable($message)
                ? $message($destinataire)
                : $message;
            $metadonneesDestinataire = $metadonnees;
            if (!empty($destinataire['caisse'])) {
                $metadonneesDestinataire['id_caisse'] = (int) $destinataire['caisse'];
            }
            try {
                $inseree = caisseproInsererNotification(
                    $destinataire['role'],
                    $destinataire['id'],
                    $type,
                    $titre,
                    $messageDestinataire,
                    $cleEvenement,
                    $destinataire['operation'] ?? null,
                    $idTransfert,
                    $metadonneesDestinataire
                );
            } catch (Throwable $erreur) {
                error_log(
                    '[CaissePro] Échec d’insertion de notification; contexte=' . $contexte
                    . '; destinataire=' . $destinataire['role'] . ':' . (int) $destinataire['id']
                    . '; type=' . $type . '; clé=' . $cleEvenement . '; '
                    . get_class($erreur) . ': ' . $erreur->getMessage()
                );
                throw $erreur;
            }
            if ($inseree) {
                $nombreInserees++;
            } else {
                $destinatairesSansInsertion[] =
                    $destinataire['role'] . ':' . (int) $destinataire['id'];
            }
        }
    });

    if (!$transactionReussie) {
        return false;
    }
    if ($destinatairesSansInsertion) {
        error_log(
            '[CaissePro] Notifications non créées pour certains destinataires; contexte=' . $contexte
            . '; type=' . $type . '; clé=' . $cleEvenement
            . '; destinataires=' . implode(',', $destinatairesSansInsertion)
        );
    }
    if ($nombreInserees === 0) {
        error_log(
            '[CaissePro] Aucune notification persistée; contexte=' . $contexte
            . '; type=' . $type . '; clé=' . $cleEvenement
            . '; destinataires=' . implode(',', array_map(
                static fn($destinataire) => $destinataire['role'] . ':' . (int) $destinataire['id'],
                $destinataires
            ))
        );
        return false;
    }
    return true;
}

function notifierOperationSoumise($idOperation, $roleAuteur, $idAuteur) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT o.id_caisse, o.reference, c.nom AS nom_caisse
         FROM operation o
         INNER JOIN caisse c ON c.id_caisse = o.id_caisse
         WHERE o.id_operation = ?"
    );
    $req->execute([(int) $idOperation]);
    $operation = $req->fetch(PDO::FETCH_ASSOC);
    if (!$operation) {
        return true;
    }

    $destinataires = [];
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        if ($roleAuteur !== 'administrateur' || $idAdmin !== (int) $idAuteur) {
            caisseproAjouterDestinataireNotification($destinataires, 'administrateur', $idAdmin, (int) $idOperation);
        }
    }
    foreach (['responsable', 'caissier'] as $role) {
        foreach (caisseproObtenirUtilisateursActifsCaisse($role, (int) $operation['id_caisse']) as $idConcerne) {
            caisseproAjouterDestinataireNotification(
                $destinataires,
                $role,
                $idConcerne,
                (int) $idOperation,
                (int) $operation['id_caisse']
            );
        }
    }
    if (in_array($roleAuteur, ['responsable', 'caissier'], true)) {
        caisseproAjouterDestinataireNotification(
            $destinataires,
            $roleAuteur,
            $idAuteur,
            (int) $idOperation,
            (int) $operation['id_caisse']
        );
    }

    $nomAuteur = caisseproNomUtilisateurNotification($roleAuteur, $idAuteur);
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'operation_soumise',
        'Opération soumise à validation',
        ($nomAuteur !== '' ? $nomAuteur : 'Un utilisateur') . ' a soumis l’opération '
            . $operation['reference'] . ' pour la caisse « ' . $operation['nom_caisse'] . ' ».',
        'operation_soumise:' . (int) $idOperation,
        $roleAuteur,
        $idAuteur,
        ['id_caisse' => (int) $operation['id_caisse']],
        null,
        'opération soumise'
    );
}

function notifierTransfertSoumis($idTransfert, $roleAuteur, $idAuteur) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT t.id_transfert, t.id_operation_sortie, t.id_operation_entree,
                os.id_caisse AS id_caisse_source, oe.id_caisse AS id_caisse_destination,
                cs.nom AS nom_caisse_source, cd.nom AS nom_caisse_destination
         FROM transfert_caisse t
         INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
         INNER JOIN operation oe ON oe.id_operation = t.id_operation_entree
         INNER JOIN caisse cs ON cs.id_caisse = os.id_caisse
         INNER JOIN caisse cd ON cd.id_caisse = oe.id_caisse
         WHERE t.id_transfert = ?"
    );
    $req->execute([(int) $idTransfert]);
    $transfert = $req->fetch(PDO::FETCH_ASSOC);
    if (!$transfert) {
        return true;
    }

    $destinataires = [];
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        if ($roleAuteur === 'administrateur' && $idAdmin === (int) $idAuteur) {
            continue;
        }
        caisseproAjouterDestinataireNotification(
            $destinataires,
            'administrateur',
            $idAdmin,
            (int) $transfert['id_operation_sortie']
        );
    }
    foreach (['id_caisse_source', 'id_caisse_destination'] as $caisseCle) {
        $idOperation = $caisseCle === 'id_caisse_source'
            ? (int) $transfert['id_operation_sortie']
            : (int) $transfert['id_operation_entree'];
        foreach (['responsable', 'caissier'] as $role) {
            foreach (caisseproObtenirUtilisateursActifsCaisse($role, (int) $transfert[$caisseCle]) as $idUtilisateur) {
                caisseproAjouterDestinataireNotification(
                    $destinataires,
                    $role,
                    $idUtilisateur,
                    $idOperation,
                    (int) $transfert[$caisseCle]
                );
            }
        }
    }

    $cleEvenement = 'transfert_soumis:' . (int) $idTransfert;
    $nomAuteur = caisseproNomUtilisateurNotification($roleAuteur, $idAuteur);
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'operation_soumise',
        'Transfert soumis à validation',
        ($nomAuteur !== '' ? $nomAuteur : 'Un utilisateur') . ' a soumis un transfert de « '
            . $transfert['nom_caisse_source'] . ' » vers « '
            . $transfert['nom_caisse_destination'] . ' ».',
        $cleEvenement,
        $roleAuteur,
        $idAuteur,
        [],
        (int) $transfert['id_transfert'],
        'transfert soumis'
    );
}

function notifierResultatTransfert($idTransfert, $statut, $roleActeur, $idActeur) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT t.id_transfert, t.id_operation_sortie, t.id_operation_entree,
                os.id_caisse AS id_caisse_source, oe.id_caisse AS id_caisse_destination,
                cs.nom AS nom_caisse_source, cd.nom AS nom_caisse_destination
         FROM transfert_caisse t
         INNER JOIN operation os ON os.id_operation = t.id_operation_sortie
         INNER JOIN operation oe ON oe.id_operation = t.id_operation_entree
         INNER JOIN caisse cs ON cs.id_caisse = os.id_caisse
         INNER JOIN caisse cd ON cd.id_caisse = oe.id_caisse
         WHERE t.id_transfert = ?"
    );
    $req->execute([(int) $idTransfert]);
    $transfert = $req->fetch(PDO::FETCH_ASSOC);
    if (!$transfert || !in_array($statut, ['valider', 'rejeter'], true)) {
        return true;
    }

    $destinataires = [];
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        if ($roleActeur !== 'administrateur' || $idAdmin !== (int) $idActeur) {
            caisseproAjouterDestinataireNotification(
                $destinataires,
                'administrateur',
                $idAdmin,
                (int) $transfert['id_operation_sortie']
            );
        }
    }
    foreach (['id_caisse_source', 'id_caisse_destination'] as $caisseCle) {
        $idOperation = $caisseCle === 'id_caisse_source'
            ? (int) $transfert['id_operation_sortie']
            : (int) $transfert['id_operation_entree'];
        foreach (['responsable', 'caissier'] as $role) {
            foreach (caisseproObtenirUtilisateursActifsCaisse($role, (int) $transfert[$caisseCle]) as $idUtilisateur) {
                caisseproAjouterDestinataireNotification(
                    $destinataires,
                    $role,
                    $idUtilisateur,
                    $idOperation,
                    (int) $transfert[$caisseCle]
                );
            }
        }
    }

    $typeNotification = $statut === 'valider' ? 'transfert_valide' : 'transfert_rejete';
    $titre = $statut === 'valider' ? 'Transfert validé' : 'Transfert rejeté';
    $nomActeur = caisseproNomUtilisateurNotification($roleActeur, $idActeur);
    $message = ($nomActeur !== '' ? $nomActeur : 'Un utilisateur') . ' a '
        . ($statut === 'valider' ? 'validé' : 'rejeté')
        . ' le transfert de « ' . $transfert['nom_caisse_source'] . ' » vers « '
        . $transfert['nom_caisse_destination'] . ' ».';
    $cleEvenement = 'transfert:' . (int) $idTransfert . ':' . $statut;

    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        $typeNotification,
        $titre,
        $message,
        $cleEvenement,
        $roleActeur,
        $idActeur,
        [],
        (int) $transfert['id_transfert'],
        'transfert traité'
    );
}

function notifierResultatOperation($idOperation, $statut, $roleActeur, $idActeur) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT o.reference, o.id_caisse, c.nom AS nom_caisse,
                o.saisi_par_role, o.saisi_par_id, t.id_transfert
         FROM operation o
         INNER JOIN caisse c ON c.id_caisse = o.id_caisse
         LEFT JOIN transfert_caisse t
           ON t.id_operation_sortie = o.id_operation
           OR t.id_operation_entree = o.id_operation
           OR t.id_operation_depense = o.id_operation
         WHERE o.id_operation = ?"
    );
    $req->execute([(int) $idOperation]);
    $operation = $req->fetch(PDO::FETCH_ASSOC);
    if (!$operation || !in_array($statut, ['valider', 'rejeter'], true)) {
        return true;
    }
    if ($operation['id_transfert'] !== null) {
        return notifierResultatTransfert((int) $operation['id_transfert'], $statut, $roleActeur, $idActeur);
    }

    $destinataires = [];
    if (in_array($operation['saisi_par_role'], ['administrateur', 'responsable', 'caissier'], true)) {
        caisseproAjouterDestinataireNotification(
            $destinataires,
            $operation['saisi_par_role'],
            (int) $operation['saisi_par_id'],
            (int) $idOperation
        );
    }
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        if ($roleActeur !== 'administrateur' || $idAdmin !== (int) $idActeur) {
            caisseproAjouterDestinataireNotification($destinataires, 'administrateur', $idAdmin, (int) $idOperation);
        }
        foreach (['responsable', 'caissier'] as $roleConcerne) {
            foreach (caisseproObtenirUtilisateursActifsCaisse($roleConcerne, (int) $operation['id_caisse']) as $idConcerne) {
                if ($roleConcerne === $roleActeur && $idConcerne === (int) $idActeur) {
                    continue;
                }
                caisseproAjouterDestinataireNotification(
                    $destinataires,
                    $roleConcerne,
                    $idConcerne,
                    (int) $idOperation,
                    (int) $operation['id_caisse']
                );
            }
        }
    }

    $typeNotification = $statut === 'valider' ? 'operation_validee' : 'operation_rejetee';
    $titre = $statut === 'valider' ? 'Opération validée' : 'Opération rejetée';
    $nomActeur = caisseproNomUtilisateurNotification($roleActeur, $idActeur);
    $message = ($nomActeur !== '' ? $nomActeur : 'Un utilisateur') . ' a '
        . ($statut === 'valider' ? 'validé' : 'rejeté')
        . ' l’opération ' . $operation['reference'] . ' pour la caisse « '
        . $operation['nom_caisse'] . ' ».';
    $cleEvenement = 'operation_' . $statut . ':' . (int) $idOperation;
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        $typeNotification,
        $titre,
        $message,
        $cleEvenement,
        $roleActeur,
        $idActeur,
        ['id_caisse' => (int) $operation['id_caisse']],
        null,
        'opération traitée'
    );
}

function notifierCompteUtilisateur($role, $idUtilisateur, $message) {
    $cleEvenement = 'compte:' . bin2hex(random_bytes(24));
    return caisseproExecuterNotificationsApresSucces('compte utilisateur', static function () use ($role, $idUtilisateur, $message, $cleEvenement) {
        caisseproInsererNotification(
            $role,
            (int) $idUtilisateur,
            'compte',
            'Activité de votre compte',
            $message,
            $cleEvenement
        );
    });
}

function notifierEvenementAdministratif($idActeur, $message) {
    $destinataires = array_filter(
        caisseproObtenirAdministrateursActifs(),
        static fn($idAdmin) => $idAdmin !== (int) $idActeur
    );
    $cleEvenement = 'admin:' . bin2hex(random_bytes(24));
    return caisseproExecuterNotificationsApresSucces('événement administratif', static function () use ($destinataires, $message, $cleEvenement) {
        foreach ($destinataires as $idAdmin) {
            caisseproInsererNotification(
                'administrateur',
                $idAdmin,
                'evenement_admin',
                'Événement administratif important',
                $message,
                $cleEvenement
            );
        }
    });
}

function notifierEvenementCaisse($idCaisse, $message) {
    $destinataires = [];
    foreach (['responsable', 'caissier'] as $role) {
        foreach (caisseproObtenirUtilisateursActifsCaisse($role, $idCaisse) as $idUtilisateur) {
            caisseproAjouterDestinataireNotification($destinataires, $role, $idUtilisateur);
        }
    }
    $cleEvenement = 'caisse:' . bin2hex(random_bytes(24));
    return caisseproExecuterNotificationsApresSucces('événement de caisse', static function () use ($destinataires, $message, $cleEvenement) {
        foreach ($destinataires as $destinataire) {
            caisseproInsererNotification(
                $destinataire['role'],
                $destinataire['id'],
                'evenement_admin',
                'Événement concernant votre caisse',
                $message,
                $cleEvenement
            );
        }
    });
}

function notifierSoldeCaisseDevenuNegatif($idCaisse, $idOperation, $roleActeur, $idActeur) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT nom FROM caisse WHERE id_caisse = ?"
    );
    $req->execute([(int) $idCaisse]);
    $nomCaisse = $req->fetchColumn();
    if ($nomCaisse === false) {
        return true;
    }

    $destinataires = [];
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        caisseproAjouterDestinataireNotification($destinataires, 'administrateur', $idAdmin, $idOperation);
    }
    foreach (['responsable', 'caissier'] as $role) {
        foreach (caisseproObtenirUtilisateursActifsCaisse($role, $idCaisse) as $idUtilisateur) {
            caisseproAjouterDestinataireNotification($destinataires, $role, $idUtilisateur, $idOperation);
        }
    }

    $cleEvenement = 'solde_negatif:' . (int) $idOperation . ':' . (int) $idCaisse;
    $nomActeur = caisseproNomUtilisateurNotification($roleActeur, $idActeur);
    $message = 'Le solde de la caisse « ' . $nomCaisse . ' » est devenu négatif après une validation'
        . ($nomActeur !== '' ? ' effectuée par ' . $nomActeur : '') . '.';
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'solde_negatif',
        'Solde de caisse négatif',
        $message,
        $cleEvenement,
        $roleActeur,
        $idActeur,
        ['id_caisse' => (int) $idCaisse],
        null,
        'solde de caisse négatif'
    );
}

function notifierSoldesDevenusNegatifsApresValidation($idOperation, $roleActeur, $idActeur) {
    global $connexion;

    $transfert = obtenirTransfertCaisseAssocie((int) $idOperation);
    $idsOperations = [(int) $idOperation];
    if ($transfert) {
        $idsOperations = [
            (int) $transfert['id_operation_sortie'],
            (int) $transfert['id_operation_entree']
        ];
        if ($transfert['id_operation_depense'] !== null) {
            $idsOperations[] = (int) $transfert['id_operation_depense'];
        }
    }
    $idsOperations = array_values(array_unique($idsOperations));
    $placeholders = implode(', ', array_fill(0, count($idsOperations), '?'));
    $req = $connexion->prepare(
        "SELECT o.id_operation, o.id_caisse, o.montant,
                COALESCE(o.type_flux, cat.type_flux) AS type_flux
         FROM operation o
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE o.id_operation IN ($placeholders)
           AND o.statut_de_validation = 'valider'"
    );
    $req->execute($idsOperations);

    $mouvementsParCaisse = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $operation) {
        $idCaisse = (int) $operation['id_caisse'];
        $typeFlux = $operation['type_flux'];
        if (!in_array($typeFlux, ['entree', 'sortie'], true)) {
            continue;
        }
        if (!isset($mouvementsParCaisse[$idCaisse])) {
            $mouvementsParCaisse[$idCaisse] = [
                'variation' => 0,
                'id_operation' => (int) $operation['id_operation']
            ];
        } elseif ((int) $operation['id_operation'] < $mouvementsParCaisse[$idCaisse]['id_operation']) {
            $mouvementsParCaisse[$idCaisse]['id_operation'] = (int) $operation['id_operation'];
        }
        $mouvementsParCaisse[$idCaisse]['variation'] += $typeFlux === 'entree'
            ? (float) $operation['montant']
            : -(float) $operation['montant'];
    }

    $notificationsReussies = true;
    foreach ($mouvementsParCaisse as $idCaisse => $mouvement) {
        $soldeApres = (float) obtenirSoldeCaisse($idCaisse);
        $soldeAvant = $soldeApres - $mouvement['variation'];
        if ($soldeAvant >= 0 && $soldeApres < 0) {
            $notificationsReussies = notifierSoldeCaisseDevenuNegatif(
                $idCaisse,
                $mouvement['id_operation'],
                $roleActeur,
                $idActeur
            ) && $notificationsReussies;
        }
    }
    return $notificationsReussies;
}

function caisseproCapturerCaisseNotification($idCaisse) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT id_caisse, nom, etat FROM caisse WHERE id_caisse = ?"
    );
    $req->execute([(int) $idCaisse]);
    $caisse = $req->fetch(PDO::FETCH_ASSOC);
    if (!$caisse) {
        return null;
    }
    $caisse['membres'] = [];
    foreach (['responsable', 'caissier'] as $role) {
        foreach (obtenirAffiliationsCaisse($role, (int) $idCaisse) as $membre) {
            $caisse['membres'][] = [
                'role' => $role,
                'id' => (int) $membre['id_utilisateur'],
                'nom' => trim((string) $membre['prenom'] . ' ' . (string) $membre['nom'])
            ];
        }
    }
    return $caisse;
}

function caisseproCapturerUtilisateurNotification($role, $idUtilisateur) {
    global $connexion;

    $tables = [
        'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
        'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable'],
        'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier']
    ];
    if (!isset($tables[$role]) || (int) $idUtilisateur <= 0) {
        return null;
    }
    $table = $tables[$role]['table'];
    $cle = $tables[$role]['cle'];
    $req = $connexion->prepare(
        "SELECT `$cle` AS id, nom, prenom, email, statut, etat,
                SHA2(mot_de_passe, 256) AS password_signature
         FROM `$table` WHERE `$cle` = ?"
    );
    $req->execute([(int) $idUtilisateur]);
    $utilisateur = $req->fetch(PDO::FETCH_ASSOC);
    if (!$utilisateur) {
        return null;
    }

    $utilisateur['role'] = $role;
    $utilisateur['caisses'] = [];
    if ($role === 'responsable' || $role === 'caissier') {
        $tableAffiliation = $role === 'responsable' ? 'caisse_responsable' : 'caisse_caissier';
        $colonne = $role === 'responsable' ? 'id_responsable' : 'id_caissier';
        $req = $connexion->prepare(
            "SELECT id_caisse FROM `$tableAffiliation` WHERE `$colonne` = ?"
        );
        $req->execute([(int) $idUtilisateur]);
        foreach ($req->fetchAll(PDO::FETCH_COLUMN) as $idCaisse) {
            $caisse = caisseproCapturerCaisseNotification((int) $idCaisse);
            if ($caisse !== null) {
                $utilisateur['caisses'][(int) $idCaisse] = $caisse;
            }
        }
    }
    return $utilisateur;
}

function caisseproCapturerContexteActionNotification($action, array $donnees) {
    global $connexion;

    $contexte = [];
    $idCaisse = (int) ($donnees['id_caisse'] ?? 0);
    $idCategorie = (int) ($donnees['id_categorie'] ?? 0);
    $idUtilisateur = (int) ($donnees['id'] ?? $donnees['id_caissier'] ?? $_SESSION['id'] ?? 0);
    $roleUtilisateur = (string) ($donnees['role'] ?? $_SESSION['role'] ?? 'caissier');

    if (in_array($action, [
        'modifier_caisse', 'supprimer_caisse', 'desactiver_caisse',
        'reactiver_caisse', 'affilier_utilisateur_caisse',
        'supprimer_affiliation_caisse'
    ], true)) {
        $contexte['caisse_avant'] = caisseproCapturerCaisseNotification($idCaisse);
    } elseif ($action === 'mettre_a_jour_affiliations_caissier') {
        $contexte['utilisateur_avant'] = caisseproCapturerUtilisateurNotification('caissier', $idUtilisateur);
    }

    if (in_array($action, [
        'modifier_utilisateur', 'supprimer_utilisateur',
        'desactiver_utilisateur', 'reactiver_utilisateur'
    ], true)) {
        $contexte['utilisateur_avant'] = caisseproCapturerUtilisateurNotification($roleUtilisateur, $idUtilisateur);
    }
    if (in_array($action, ['modifier_profil', 'modifier_mot_de_passe'], true)) {
        $contexte['utilisateur_avant'] = caisseproCapturerUtilisateurNotification($roleUtilisateur, $idUtilisateur);
    }

    if (in_array($action, [
        'modifier_categorie', 'supprimer_categorie',
        'desactiver_categorie', 'reactiver_categorie'
    ], true) && $idCategorie > 0) {
        $req = $connexion->prepare(
            "SELECT id_categorie, libelle, type_flux, etat
             FROM categorie WHERE id_categorie = ?"
        );
        $req->execute([$idCategorie]);
        $contexte['categorie_avant'] = $req->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    return $contexte;
}

function caisseproCleContexteNotificationAvantRequise($action) {
    if (in_array($action, [
        'modifier_caisse',
        'supprimer_caisse',
        'desactiver_caisse',
        'reactiver_caisse',
        'affilier_utilisateur_caisse',
        'supprimer_affiliation_caisse'
    ], true)) {
        return 'caisse_avant';
    }
    if (in_array($action, [
        'mettre_a_jour_affiliations_caissier',
        'modifier_utilisateur',
        'supprimer_utilisateur',
        'desactiver_utilisateur',
        'reactiver_utilisateur'
    ], true)) {
        return 'utilisateur_avant';
    }
    return null;
}

function caisseproDestinatairesDepuisCaisse(array $caisse, array &$destinataires, $idOperation = null, $garderReferenceCaisse = true) {
    foreach ($caisse['membres'] ?? [] as $membre) {
        caisseproAjouterDestinataireNotification(
            $destinataires,
            $membre['role'],
            $membre['id'],
            $idOperation,
            $garderReferenceCaisse ? (int) $caisse['id_caisse'] : null
        );
    }
}

function caisseproDestinatairesCategoriesActifs() {
    global $connexion;

    $destinataires = [];
    $req = $connexion->query(
        "SELECT DISTINCT 'responsable' AS role, r.id_responsable AS id
         FROM responsable r
         INNER JOIN caisse_responsable cr ON cr.id_responsable = r.id_responsable
         INNER JOIN caisse c ON c.id_caisse = cr.id_caisse
         WHERE r.statut = 'Actif' AND r.etat = 'Actif'"
            . conditionEtatGestion('c', 'actif') . "
         UNION
         SELECT DISTINCT 'caissier' AS role, ca.id_caissier AS id
         FROM caissier ca
         INNER JOIN caisse_caissier cc ON cc.id_caissier = ca.id_caissier
         INNER JOIN caisse c ON c.id_caisse = cc.id_caisse
         WHERE ca.statut = 'Actif' AND ca.etat = 'Actif'"
            . conditionEtatGestion('c', 'actif')
    );
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        caisseproAjouterDestinataireNotification(
            $destinataires,
            $ligne['role'],
            (int) $ligne['id']
        );
    }
    return $destinataires;
}

function caisseproCleEvenementNotification($type, $action, $idObjet, $empreinte = '') {
    return substr(
        $type . ':' . $action . ':' . (int) $idObjet . ':' . hash('sha256', (string) $empreinte),
        0,
        120
    );
}

function caisseproCleOccurrenceNotification($cleBase, $occurrence = null) {
    if ($occurrence === null) {
        $occurrence = bin2hex(random_bytes(16));
    }
    $suffixe = ':' . $occurrence;
    return substr((string) $cleBase, 0, 120 - strlen($suffixe)) . $suffixe;
}

function caisseproNotifierUtilisateurCible(
    $roleCible,
    $idCible,
    $titre,
    $message,
    $roleAuteur,
    $idAuteur,
    $cleEvenement,
    array $metadonnees = [],
    $occurrence = null
) {
    $destinataires = [];
    caisseproAjouterDestinataireNotification($destinataires, $roleCible, $idCible);
    $metadonnees['role_utilisateur_cible'] = $roleCible;
    $metadonnees['id_utilisateur_cible'] = (int) $idCible;
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'compte',
        $titre,
        $message,
        caisseproCleOccurrenceNotification($cleEvenement, $occurrence),
        $roleAuteur,
        $idAuteur,
        $metadonnees,
        null,
        'compte utilisateur'
    );
}

function caisseproNotifierAdministrateursEvenement(
    $roleAuteur,
    $idAuteur,
    $message,
    $cleEvenement,
    array $metadonnees = [],
    $occurrence = null
) {
    $destinataires = [];
    foreach (caisseproObtenirAdministrateursActifs() as $idAdmin) {
        if ($roleAuteur === 'administrateur' && (int) $idAdmin === (int) $idAuteur) {
            continue;
        }
        caisseproAjouterDestinataireNotification($destinataires, 'administrateur', $idAdmin);
    }
    if (!$destinataires) {
        error_log(
            '[CaissePro] Événement administratif sans destinataire autre que l’auteur; clé='
            . $cleEvenement
        );
        return false;
    }
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'evenement_admin',
        'Événement administratif important',
        $message,
        $occurrence === null
            ? $cleEvenement
            : caisseproCleOccurrenceNotification($cleEvenement, $occurrence),
        $roleAuteur,
        $idAuteur,
        $metadonnees,
        null,
        'événement administratif'
    );
}

function caisseproMembresCaisseParCle(?array $caisse) {
    $membres = [];
    foreach ($caisse['membres'] ?? [] as $membre) {
        $membres[$membre['role'] . ':' . (int) $membre['id']] = $membre;
    }
    return $membres;
}

function caisseproNotifierAffiliationsModifiees(
    array $avant,
    ?array $apres,
    $roleAuteur,
    $idAuteur,
    $cleBase,
    $occurrence = null
) {
    if ($occurrence === null) {
        $occurrence = bin2hex(random_bytes(16));
    }
    $anciensMembres = caisseproMembresCaisseParCle($avant);
    $nouveauxMembres = caisseproMembresCaisseParCle($apres);
    $cles = array_unique(array_merge(array_keys($anciensMembres), array_keys($nouveauxMembres)));
    $destinataires = [];
    $messagesCibles = [];
    $modificationCaissiers = false;
    $nomAuteur = caisseproNomUtilisateurNotification($roleAuteur, $idAuteur);
    $nomAuteur = $nomAuteur !== '' ? $nomAuteur : 'Un administrateur';
    $idCaisse = (int) ($avant['id_caisse'] ?? $apres['id_caisse'] ?? 0);
    $nomCaisse = (string) ($avant['nom'] ?? $apres['nom'] ?? 'caisse');

    foreach ($cles as $cleMembre) {
        $ajoute = !isset($anciensMembres[$cleMembre]) && isset($nouveauxMembres[$cleMembre]);
        $retire = isset($anciensMembres[$cleMembre]) && !isset($nouveauxMembres[$cleMembre]);
        if (!$ajoute && !$retire) {
            continue;
        }
        $membre = $ajoute ? $nouveauxMembres[$cleMembre] : $anciensMembres[$cleMembre];
        caisseproAjouterDestinataireNotification(
            $destinataires,
            $membre['role'],
            $membre['id'],
            null,
            isset($nouveauxMembres[$cleMembre]) ? $idCaisse : null
        );
        $messagesCibles[$cleMembre] = $ajoute
            ? $nomAuteur . ' vous a affilié à la caisse « ' . $nomCaisse . ' ».'
            : $nomAuteur . ' a supprimé votre affiliation à la caisse « ' . $nomCaisse . ' ».';
        if ($membre['role'] === 'caissier') {
            $modificationCaissiers = true;
        }
    }

    if (!$messagesCibles) {
        return true;
    }

    if ($modificationCaissiers) {
        foreach ([$anciensMembres, $nouveauxMembres] as $membres) {
            foreach ($membres as $membreResponsable) {
                if ($membreResponsable['role'] !== 'responsable') {
                    continue;
                }
                $cleResponsable = 'responsable:' . (int) $membreResponsable['id'];
                caisseproAjouterDestinataireNotification(
                    $destinataires,
                    'responsable',
                    $membreResponsable['id'],
                    null,
                    isset($nouveauxMembres[$cleResponsable]) ? $idCaisse : null
                );
            }
        }
    }

    $messageResponsable = $nomAuteur
        . ' a modifié les affiliations des caissiers à la caisse « ' . $nomCaisse . ' ».';
    $message = static function ($destinataire) use (
        $messagesCibles,
        $messageResponsable,
        $modificationCaissiers
    ) {
        $cleDestinataire = $destinataire['role'] . ':' . (int) $destinataire['id'];
        if (isset($messagesCibles[$cleDestinataire])) {
            return $messagesCibles[$cleDestinataire]
                . ($destinataire['role'] === 'responsable' && $modificationCaissiers
                    ? ' ' . $messageResponsable
                    : '');
        }
        return $messageResponsable;
    };
    $cleEvenement = caisseproCleOccurrenceNotification(
        $cleBase . ':affiliations',
        $occurrence
    );

    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'equipe',
        'Affiliations de caisse mises à jour',
        $message,
        $cleEvenement,
        $roleAuteur,
        $idAuteur,
        [],
        null,
        'affiliation de caisse'
    );
}

function caisseproNotifierResponsablesCompteCaissierModifie(
    array $caissier,
    $roleAuteur,
    $idAuteur,
    $empreinteModification,
    $occurrence = null
) {
    if ($occurrence === null) {
        $occurrence = bin2hex(random_bytes(16));
    }
    $reussite = true;
    $nombreDestinataires = 0;
    $nomCaissier = trim((string) ($caissier['prenom'] ?? '') . ' ' . (string) ($caissier['nom'] ?? ''));
    $nomAuteur = caisseproNomUtilisateurNotification($roleAuteur, $idAuteur);
    $nomAuteur = $nomAuteur !== '' ? $nomAuteur : 'Un administrateur';

    foreach ($caissier['caisses'] ?? [] as $caisse) {
        $idCaisse = (int) ($caisse['id_caisse'] ?? 0);
        if ($idCaisse <= 0) {
            continue;
        }

        $destinataires = [];
        foreach (caisseproObtenirUtilisateursActifsCaisse('responsable', $idCaisse) as $idResponsable) {
            caisseproAjouterDestinataireNotification(
                $destinataires,
                'responsable',
                $idResponsable,
                null,
                $idCaisse
            );
        }
        if (!$destinataires) {
            continue;
        }

        $nombreDestinataires += count($destinataires);
        $reussite = caisseproEnvoyerNotificationsDestinataires(
            $destinataires,
            'equipe',
            'Informations d’un caissier mises à jour',
            $nomAuteur . ' a mis à jour les informations du compte de '
                . ($nomCaissier !== '' ? $nomCaissier : 'un caissier')
                . ' affilié à la caisse « ' . (string) ($caisse['nom'] ?? 'caisse') . ' ».',
            caisseproCleOccurrenceNotification(
                caisseproCleEvenementNotification(
                    'equipe',
                    'compte_caissier_modifie',
                    (int) ($caissier['id'] ?? 0),
                    $empreinteModification . ':' . $idCaisse
                ),
                $occurrence
            ),
            $roleAuteur,
            $idAuteur,
            [
                'id_caisse' => $idCaisse,
                'role_utilisateur_cible' => 'caissier',
                'id_utilisateur_cible' => (int) ($caissier['id'] ?? 0)
            ],
            null,
            'mise à jour de compte caissier'
        ) && $reussite;
    }

    if ($nombreDestinataires === 0) {
        error_log(
            '[CaissePro] Aucun responsable destinataire pour la modification du compte du caissier '
            . (int) ($caissier['id'] ?? 0)
        );
        return false;
    }
    return $reussite;
}

function caisseproNotifierEvenementCaisse(
    array $destinataires,
    $titre,
    $message,
    $roleAuteur,
    $idAuteur,
    $idCaisse,
    $cleEvenement,
    $contexte,
    $occurrence = null
) {
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'caisse',
        $titre,
        $message,
        caisseproCleOccurrenceNotification($cleEvenement, $occurrence),
        $roleAuteur,
        $idAuteur,
        $idCaisse ? ['id_caisse' => (int) $idCaisse] : [],
        null,
        $contexte
    );
}

function caisseproNotifierEvenementCategorie(
    $idCategorie,
    $titre,
    $message,
    $roleAuteur,
    $idAuteur,
    $cleEvenement
) {
    $destinataires = caisseproDestinatairesCategoriesActifs();
    foreach (array_keys($destinataires) as $cleDestinataire) {
        if ($destinataires[$cleDestinataire]['role'] === $roleAuteur
            && (int) $destinataires[$cleDestinataire]['id'] === (int) $idAuteur) {
            unset($destinataires[$cleDestinataire]);
        }
    }
    return caisseproEnvoyerNotificationsDestinataires(
        $destinataires,
        'categorie',
        $titre,
        $message,
        $cleEvenement,
        $roleAuteur,
        $idAuteur,
        $idCategorie ? ['id_categorie' => (int) $idCategorie] : [],
        null,
        'événement de catégorie'
    );
}

function caisseproNotifierEvenementGestion($role, $idUtilisateur, $action, array $contexte) {
    global $connexion;

    $avantCaisse = $contexte['caisse_avant'] ?? null;
    $avantUtilisateur = $contexte['utilisateur_avant'] ?? null;
    $idCible = (int) ($contexte['id_utilisateur_cible'] ?? 0);
    $roleCible = (string) ($contexte['role_cible'] ?? '');
    $idCaisse = (int) ($contexte['id_caisse'] ?? 0);
    $idCaisseCree = (int) ($contexte['id_caisse_cree'] ?? 0);
    $idCategorie = (int) ($contexte['id_categorie'] ?? $contexte['id_categorie_creee'] ?? 0);
    $nomAuteur = caisseproNomUtilisateurNotification($role, $idUtilisateur);
    $nomAuteur = $nomAuteur !== '' ? $nomAuteur : 'Un utilisateur';
    $reussite = true;

    if ($action === 'creer_utilisateur' && $idCible > 0 && $roleCible !== '') {
        $occurrence = bin2hex(random_bytes(16));
        $utilisateurCree = caisseproCapturerUtilisateurNotification($roleCible, $idCible);
        $messageBienvenue = $utilisateurCree
            && $utilisateurCree['statut'] === 'Actif'
            && $utilisateurCree['etat'] === 'Actif'
                ? $nomAuteur . ' a créé votre compte CaissePro. Vous pouvez vous connecter pour commencer.'
                : $nomAuteur . ' a créé votre compte CaissePro. Il sera accessible après son activation.';
        $reussite = caisseproNotifierUtilisateurCible(
            $roleCible,
            $idCible,
            'Bienvenue sur CaissePro',
            $messageBienvenue,
            $role,
            $idUtilisateur,
            'compte:creation:' . $roleCible . ':' . $idCible,
            ['role_utilisateur_cible' => $roleCible, 'id_utilisateur_cible' => $idCible],
            $occurrence
        );
        $reussite = caisseproNotifierAdministrateursEvenement(
            $role,
            $idUtilisateur,
            'Un compte ' . $roleCible . ' a été créé.',
            'admin:creation_compte:' . $roleCible . ':' . $idCible,
            ['role_utilisateur_cible' => $roleCible, 'id_utilisateur_cible' => $idCible],
            $occurrence
        ) && $reussite;
        return $reussite;
    }

    if (in_array($action, [
        'modifier_utilisateur', 'supprimer_utilisateur',
        'desactiver_utilisateur', 'reactiver_utilisateur'
    ], true) && $idCible > 0 && $roleCible !== '') {
        $occurrence = bin2hex(random_bytes(16));
        $apresUtilisateur = caisseproCapturerUtilisateurNotification($roleCible, $idCible);
        $empreinteActuelle = $apresUtilisateur
            ? implode('|', [
                $apresUtilisateur['nom'],
                $apresUtilisateur['prenom'],
                $apresUtilisateur['email'],
                $apresUtilisateur['statut'],
                $apresUtilisateur['etat'],
                $apresUtilisateur['password_signature']
            ])
            : 'supprime';
        $avantEmpreinte = $avantUtilisateur
            ? implode('|', [
                $avantUtilisateur['nom'],
                $avantUtilisateur['prenom'],
                $avantUtilisateur['email'],
                $avantUtilisateur['statut'],
                $avantUtilisateur['etat'],
                $avantUtilisateur['password_signature']
            ])
            : '';
        if ($action === 'modifier_utilisateur' && $avantEmpreinte === $empreinteActuelle) {
            return true;
        }
        if (in_array($action, ['desactiver_utilisateur', 'reactiver_utilisateur'], true)
            && $avantUtilisateur && $apresUtilisateur
            && (string) $avantUtilisateur['etat'] === (string) $apresUtilisateur['etat']) {
            return true;
        }
        $etatCompteModifie = $avantUtilisateur && $apresUtilisateur
            && (
                (string) $avantUtilisateur['statut'] !== (string) $apresUtilisateur['statut']
                || (string) $avantUtilisateur['etat'] !== (string) $apresUtilisateur['etat']
            );

        if ($action === 'supprimer_utilisateur') {
            $messageCible = $nomAuteur . ' a supprimé votre compte CaissePro. Cet avis est conservé dans l’historique.';
        } elseif ($action === 'desactiver_utilisateur') {
            $messageCible = $nomAuteur . ' a désactivé votre compte CaissePro.';
        } elseif ($action === 'reactiver_utilisateur') {
            $messageCible = $nomAuteur . ' a réactivé votre compte CaissePro.';
        } elseif ($action === 'modifier_utilisateur' && $etatCompteModifie) {
            $compteActif = $apresUtilisateur
                && $apresUtilisateur['statut'] === 'Actif'
                && etatGestionActif($apresUtilisateur['etat']);
            $messageCible = $nomAuteur . ' a '
                . ($compteActif ? 'réactivé' : 'désactivé')
                . ' votre compte CaissePro.';
        } elseif ($action === 'modifier_utilisateur') {
            $messageCible = 'Votre compte a été mis à jour.';
        } else {
            $messageCible = $nomAuteur . ' a modifié votre compte CaissePro.';
        }
        $cleCompte = caisseproCleEvenementNotification(
            'compte',
            $action,
            $idCible,
            $empreinteActuelle . '|' . $avantEmpreinte
        );
        $reussite = caisseproNotifierUtilisateurCible(
            $roleCible,
            $idCible,
            'Mise à jour de votre compte',
            $messageCible,
            $role,
            $idUtilisateur,
            $cleCompte,
            ['role_utilisateur_cible' => $roleCible, 'id_utilisateur_cible' => $idCible],
            $occurrence
        );

        if ($avantUtilisateur && (
            in_array($action, ['supprimer_utilisateur', 'desactiver_utilisateur', 'reactiver_utilisateur'], true)
            || ($action === 'modifier_utilisateur' && $etatCompteModifie)
        )) {
            foreach ($avantUtilisateur['caisses'] as $caisseAvant) {
                $destinataires = [];
                foreach ($caisseAvant['membres'] as $membre) {
                    if ($membre['role'] !== $roleCible || (int) $membre['id'] !== $idCible) {
                        caisseproAjouterDestinataireNotification(
                            $destinataires,
                            $membre['role'],
                            $membre['id'],
                            null,
                            (int) $caisseAvant['id_caisse']
                        );
                    }
                }
                $etatMessage = $action === 'supprimer_utilisateur'
                    ? 'supprimé'
                    : ($action === 'desactiver_utilisateur'
                        || ($action === 'modifier_utilisateur' && $apresUtilisateur
                            && ($apresUtilisateur['statut'] !== 'Actif' || $apresUtilisateur['etat'] !== 'Actif'))
                        ? 'désactivé'
                        : 'réactivé');
                $reussite = caisseproEnvoyerNotificationsDestinataires(
                    $destinataires,
                    'equipe',
                    'Compte d’un membre mis à jour',
                    $nomAuteur . ' a '
                        . $etatMessage
                        . ' le compte de ' . trim($avantUtilisateur['prenom'] . ' ' . $avantUtilisateur['nom'])
                        . ' affilié à la caisse « ' . $caisseAvant['nom'] . ' ».',
                    caisseproCleOccurrenceNotification(
                        'equipe:' . $action . ':' . $roleCible . ':' . $idCible . ':' . (int) $caisseAvant['id_caisse'],
                        $occurrence
                    ),
                    $role,
                    $idUtilisateur,
                    ['id_caisse' => (int) $caisseAvant['id_caisse']],
                    null,
                    'changement de compte affilié'
                ) && $reussite;
            }
        }

        if ($action === 'modifier_utilisateur' && $roleCible === 'caissier'
            && !$etatCompteModifie && $apresUtilisateur) {
            $reussite = caisseproNotifierResponsablesCompteCaissierModifie(
                $apresUtilisateur,
                $role,
                $idUtilisateur,
                $avantEmpreinte . '>' . $empreinteActuelle,
                $occurrence
            ) && $reussite;
        }

        $actionCompte = [
            'modifier_utilisateur' => 'modifié',
            'supprimer_utilisateur' => 'supprimé',
            'desactiver_utilisateur' => 'désactivé',
            'reactiver_utilisateur' => 'réactivé'
        ][$action];
        $reussite = caisseproNotifierAdministrateursEvenement(
            $role,
            $idUtilisateur,
            'Le compte ' . $roleCible . ' de ' . trim(($avantUtilisateur['prenom'] ?? '') . ' ' . ($avantUtilisateur['nom'] ?? '')) . ' a été '
                . $actionCompte . '.',
            'admin:' . $action . ':' . $roleCible . ':' . $idCible . ':' . substr(hash('sha256', $empreinteActuelle), 0, 16),
            ['role_utilisateur_cible' => $roleCible, 'id_utilisateur_cible' => $idCible],
            $occurrence
        ) && $reussite;
        return $reussite;
    }

    if (in_array($action, [
        'creer_caisse', 'modifier_caisse', 'supprimer_caisse',
        'desactiver_caisse', 'reactiver_caisse',
        'affilier_utilisateur_caisse', 'supprimer_affiliation_caisse',
        'mettre_a_jour_affiliations_caissier'
    ], true)) {
        $occurrence = bin2hex(random_bytes(16));
        if ($action === 'mettre_a_jour_affiliations_caissier') {
            $idCible = (int) ($contexte['id_utilisateur_cible'] ?? 0);
            $roleCible = 'caissier';
            $avantUtilisateur = $contexte['utilisateur_avant'] ?? null;
            $apresUtilisateur = caisseproCapturerUtilisateurNotification('caissier', $idCible);
            $anciensIds = array_keys($avantUtilisateur['caisses'] ?? []);
            $nouveauxIds = array_keys($apresUtilisateur['caisses'] ?? []);
            $anciensIdsTries = array_map('intval', $anciensIds);
            $nouveauxIdsTries = array_map('intval', $nouveauxIds);
            sort($anciensIdsTries, SORT_NUMERIC);
            sort($nouveauxIdsTries, SORT_NUMERIC);
            foreach (array_unique(array_merge($anciensIds, $nouveauxIds)) as $caisseId) {
                $avant = $avantUtilisateur['caisses'][$caisseId] ?? null;
                $apres = $apresUtilisateur['caisses'][$caisseId] ?? null;
                if ($avant && $apres) {
                    $reussite = caisseproNotifierAffiliationsModifiees(
                        $avant,
                        $apres,
                        $role,
                        $idUtilisateur,
                        'equipe:caisse:' . (int) $caisseId,
                        $occurrence
                    ) && $reussite;
                } elseif ($apres) {
                    $avantVide = $apres;
                    $avantVide['membres'] = array_values(array_filter(
                        $apres['membres'],
                        static fn($membre) => $membre['role'] !== 'caissier' || (int) $membre['id'] !== $idCible
                    ));
                    $reussite = caisseproNotifierAffiliationsModifiees(
                        $avantVide,
                        $apres,
                        $role,
                        $idUtilisateur,
                        'equipe:caisse:' . (int) $caisseId,
                        $occurrence
                    ) && $reussite;
                } elseif ($avant) {
                    $apresVide = $avant;
                    $apresVide['membres'] = array_values(array_filter(
                        $avant['membres'],
                        static fn($membre) => $membre['role'] !== 'caissier' || (int) $membre['id'] !== $idCible
                    ));
                    $reussite = caisseproNotifierAffiliationsModifiees(
                        $avant,
                        $apresVide,
                        $role,
                        $idUtilisateur,
                        'equipe:caisse:' . (int) $caisseId,
                        $occurrence
                    ) && $reussite;
                }
            }
            if ($anciensIdsTries !== $nouveauxIdsTries && $avantUtilisateur) {
                $reussite = caisseproNotifierAdministrateursEvenement(
                    $role,
                    $idUtilisateur,
                    'Les caisses attribuées à '
                        . trim($avantUtilisateur['prenom'] . ' ' . $avantUtilisateur['nom'])
                        . ' ont été mises à jour.',
                    'admin:equipe:caissier:' . $idCible . ':'
                        . substr(hash('sha256', implode(',', $anciensIdsTries) . '>' . implode(',', $nouveauxIdsTries)), 0, 16),
                    ['role_utilisateur_cible' => 'caissier', 'id_utilisateur_cible' => $idCible],
                    $occurrence
                ) && $reussite;
            }
            return $reussite;
        }

        $apresCaisse = $idCaisseCree > 0
            ? caisseproCapturerCaisseNotification($idCaisseCree)
            : caisseproCapturerCaisseNotification($idCaisse);
        $idNotificationCaisse = $idCaisseCree > 0 ? $idCaisseCree : $idCaisse;

        if (in_array($action, [
            'creer_caisse',
            'modifier_caisse',
            'desactiver_caisse',
            'reactiver_caisse'
        ], true)) {
            if ($action === 'creer_caisse' && $apresCaisse) {
                $destinataires = [];
                caisseproDestinatairesDepuisCaisse($apresCaisse, $destinataires);
                $reussite = caisseproNotifierEvenementCaisse(
                    $destinataires,
                    'Nouvelle caisse créée',
                    $nomAuteur . ' a créé la caisse « ' . $apresCaisse['nom'] . ' » et vous y a affilié.',
                    $role,
                    $idUtilisateur,
                    $idNotificationCaisse,
                    'caisse:creation:' . $idNotificationCaisse,
                    'création de caisse',
                    $occurrence
                );
            } elseif ($action === 'modifier_caisse' && $avantCaisse && $apresCaisse
                && (string) $avantCaisse['nom'] !== (string) $apresCaisse['nom']) {
                $destinataires = [];
                caisseproDestinatairesDepuisCaisse($avantCaisse, $destinataires, null, false);
                caisseproDestinatairesDepuisCaisse($apresCaisse, $destinataires);
                $reussite = caisseproNotifierEvenementCaisse(
                    $destinataires,
                    'Caisse mise à jour',
                    $nomAuteur . ' a renommé la caisse « ' . $avantCaisse['nom'] . ' » en « '
                        . $apresCaisse['nom'] . ' ».',
                    $role,
                    $idUtilisateur,
                    null,
                    'caisse:modification:' . $idNotificationCaisse . ':' . substr(hash('sha256', $apresCaisse['nom']), 0, 16),
                    'modification de caisse',
                    $occurrence
                );
            } elseif (in_array($action, ['desactiver_caisse', 'reactiver_caisse'], true)
                && $avantCaisse && $apresCaisse
                && (string) $avantCaisse['etat'] !== (string) $apresCaisse['etat']) {
                $destinataires = [];
                caisseproDestinatairesDepuisCaisse($avantCaisse, $destinataires, null, false);
                $destinatairesActuels = [];
                caisseproDestinatairesDepuisCaisse($apresCaisse, $destinatairesActuels);
                $destinataires += $destinatairesActuels;
                $active = $action === 'reactiver_caisse';
                $reussite = caisseproNotifierEvenementCaisse(
                    $destinataires,
                    $active ? 'Caisse réactivée' : 'Caisse désactivée',
                    $nomAuteur . ' a ' . ($active ? 'réactivé' : 'désactivé')
                        . ' la caisse « ' . $apresCaisse['nom'] . ' ».',
                    $role,
                    $idUtilisateur,
                    $idNotificationCaisse,
                    'caisse:etat:' . $idNotificationCaisse . ':' . $apresCaisse['etat'],
                    'changement d’état de caisse',
                    $occurrence
                );
            } elseif ($action === 'supprimer_caisse' && $avantCaisse) {
                $destinataires = [];
                caisseproDestinatairesDepuisCaisse($avantCaisse, $destinataires, null, false);
                $reussite = caisseproNotifierEvenementCaisse(
                    $destinataires,
                    'Caisse supprimée',
                    $nomAuteur . ' a supprimé la caisse « ' . $avantCaisse['nom'] . ' ». Son historique métier est conservé.',
                    $role,
                    $idUtilisateur,
                    null,
                    'caisse:suppression:' . (int) $avantCaisse['id_caisse'],
                    'suppression de caisse',
                    $occurrence
                );
            }
        }

        if (in_array($action, ['modifier_caisse', 'affilier_utilisateur_caisse', 'supprimer_affiliation_caisse'], true)
            && $avantCaisse && $apresCaisse) {
            $reussite = caisseproNotifierAffiliationsModifiees(
                $avantCaisse,
                $apresCaisse,
                $role,
                $idUtilisateur,
                'equipe:caisse:' . (int) $avantCaisse['id_caisse'],
                $occurrence
            ) && $reussite;
        }
        if (in_array($action, ['affilier_utilisateur_caisse', 'supprimer_affiliation_caisse'], true)
            && $avantCaisse && $apresCaisse
            && array_keys(caisseproMembresCaisseParCle($avantCaisse))
                !== array_keys(caisseproMembresCaisseParCle($apresCaisse))) {
            $anciensMembres = caisseproMembresCaisseParCle($avantCaisse);
            $nouveauxMembres = caisseproMembresCaisseParCle($apresCaisse);
            $idMembreCible = (int) ($contexte['id_utilisateur_cible'] ?? 0);
            $roleMembreCible = (string) ($contexte['role_cible'] ?? '');
            $membre = $anciensMembres[$roleMembreCible . ':' . $idMembreCible]
                ?? $nouveauxMembres[$roleMembreCible . ':' . $idMembreCible]
                ?? null;
            $empreinteAffiliation = implode(',', array_keys($anciensMembres))
                . '>' . implode(',', array_keys($nouveauxMembres));
            $reussite = caisseproNotifierAdministrateursEvenement(
                $role,
                $idUtilisateur,
                'L’affiliation de ' . ($membre['nom'] ?? 'un utilisateur')
                    . ' à la caisse « ' . $avantCaisse['nom'] . ' » a été '
                    . ($action === 'affilier_utilisateur_caisse' ? 'ajoutée.' : 'supprimée.'),
                'admin:equipe:caisse:' . (int) $avantCaisse['id_caisse'] . ':'
                    . substr(hash('sha256', $empreinteAffiliation), 0, 16),
                [
                    'id_caisse' => (int) $avantCaisse['id_caisse'],
                    'role_utilisateur_cible' => $roleMembreCible,
                    'id_utilisateur_cible' => $idMembreCible
                ],
                $occurrence
            ) && $reussite;
        }

        $caisseModifiee = $action !== 'modifier_caisse'
            || ($avantCaisse && $apresCaisse && (
                (string) $avantCaisse['nom'] !== (string) $apresCaisse['nom']
                || array_keys(caisseproMembresCaisseParCle($avantCaisse))
                    !== array_keys(caisseproMembresCaisseParCle($apresCaisse))
            ));
        $etatCaisseModifie = !in_array($action, ['desactiver_caisse', 'reactiver_caisse'], true)
            || ($avantCaisse && $apresCaisse && (string) $avantCaisse['etat'] !== (string) $apresCaisse['etat']);
        if (in_array($action, ['creer_caisse', 'modifier_caisse', 'supprimer_caisse', 'desactiver_caisse', 'reactiver_caisse'], true)
            && $caisseModifiee && $etatCaisseModifie) {
            $nomCaisse = (string) ($apresCaisse['nom'] ?? $avantCaisse['nom'] ?? 'caisse');
            $empreinteCaisse = json_encode($apresCaisse ?: $avantCaisse, JSON_UNESCAPED_UNICODE);
            if ($action === 'desactiver_caisse') {
                $messageEvenementCaisse = 'La caisse « ' . $nomCaisse . ' » a été désactivée.';
            } elseif ($action === 'reactiver_caisse') {
                $messageEvenementCaisse = 'La caisse « ' . $nomCaisse . ' » a été réactivée.';
            } else {
                $messageEvenementCaisse = 'La caisse « ' . $nomCaisse
                    . ' » a fait l’objet de l’action « ' . $action . ' ».';
            }
            $reussite = caisseproNotifierAdministrateursEvenement(
                $role,
                $idUtilisateur,
                $messageEvenementCaisse,
                'admin:caisse:' . $action . ':' . $idNotificationCaisse . ':'
                    . substr(hash('sha256', (string) $empreinteCaisse), 0, 16),
                $apresCaisse ? ['id_caisse' => $idNotificationCaisse] : [],
                $occurrence
            ) && $reussite;
        }
        return $reussite;
    }

    if (in_array($action, [
        'creer_categorie', 'modifier_categorie', 'supprimer_categorie',
        'desactiver_categorie', 'reactiver_categorie'
    ], true)) {
        $avantCategorie = $contexte['categorie_avant'] ?? null;
        $apresCategorie = null;
        if ($idCategorie > 0) {
            $req = $connexion->prepare(
                "SELECT id_categorie, libelle, type_flux, etat
                 FROM categorie WHERE id_categorie = ?"
            );
            $req->execute([$idCategorie]);
            $apresCategorie = $req->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $libelle = (string) ($apresCategorie['libelle'] ?? $avantCategorie['libelle'] ?? 'catégorie');
        $changement = $action === 'creer_categorie'
            || $action === 'supprimer_categorie'
            || ($avantCategorie && $apresCategorie && (
                $avantCategorie['libelle'] !== $apresCategorie['libelle']
                || $avantCategorie['type_flux'] !== $apresCategorie['type_flux']
                || $avantCategorie['etat'] !== $apresCategorie['etat']
            ));
        if (!$changement) {
            return true;
        }
        $verbe = [
            'creer_categorie' => 'a créé',
            'modifier_categorie' => 'a modifié',
            'supprimer_categorie' => 'a supprimé',
            'desactiver_categorie' => 'a désactivé',
            'reactiver_categorie' => 'a réactivé'
        ][$action];
        $empreinte = json_encode($apresCategorie ?: $avantCategorie, JSON_UNESCAPED_UNICODE);
        $titreCategorie = [
            'desactiver_categorie' => 'Catégorie désactivée',
            'reactiver_categorie' => 'Catégorie réactivée',
            'supprimer_categorie' => 'Catégorie supprimée'
        ][$action] ?? 'Catégorie mise à jour';
        $messageCategorie = $nomAuteur . ' ' . $verbe . ' la catégorie « ' . $libelle . ' »';
        if ($action === 'desactiver_categorie') {
            $messageCategorie .= '. Elle n’est plus disponible pour les opérations.';
        } elseif ($action === 'reactiver_categorie') {
            $messageCategorie .= '. Elle est de nouveau disponible pour les opérations.';
        }
        if ($apresCategorie) {
            $messageCategorie .= ' (' . $apresCategorie['type_flux'] . ').';
        } else {
            $messageCategorie .= '.';
        }
        $cleCategorie = caisseproCleEvenementNotification(
            'categorie',
            $action,
            $idCategorie ?: (int) ($avantCategorie['id_categorie'] ?? 0),
            $empreinte . ':' . bin2hex(random_bytes(16))
        );
        $reussite = caisseproNotifierEvenementCategorie(
            $apresCategorie ? $idCategorie : 0,
            $titreCategorie,
            $messageCategorie,
            $role,
            $idUtilisateur,
            $cleCategorie
        );
        $reussite = caisseproNotifierAdministrateursEvenement(
            $role,
            $idUtilisateur,
            $nomAuteur . ' ' . $verbe . ' la catégorie « ' . $libelle . ' ».',
            substr('admin:' . $cleCategorie, 0, 120),
            $apresCategorie ? ['id_categorie' => $idCategorie] : []
        ) && $reussite;
        return $reussite;
    }

    return true;
}

function notifierActionCaisseproReussie($role, $idUtilisateur, $action, array $contexte = []) {
    if ($action === 'creer_operation') {
        return !empty($contexte['id_operation'])
            ? notifierOperationSoumise((int) $contexte['id_operation'], $role, $idUtilisateur)
            : true;
    }
    if ($action === 'creer_transfert_caisse') {
        return !empty($contexte['id_transfert'])
            ? notifierTransfertSoumis(
                (int) $contexte['id_transfert'],
                $role,
                $idUtilisateur
            )
            : true;
    }
    if (in_array($action, ['valider_operation', 'rejeter_operation'], true)) {
        $notificationsReussies = notifierResultatOperation(
            (int) ($contexte['id_operation'] ?? 0),
            $action === 'valider_operation' ? 'valider' : 'rejeter',
            $role,
            $idUtilisateur
        );
        if ($action === 'valider_operation') {
            $notificationsReussies = notifierSoldesDevenusNegatifsApresValidation(
                (int) ($contexte['id_operation'] ?? 0),
                $role,
                $idUtilisateur
            ) && $notificationsReussies;
        }
        return $notificationsReussies;
    }
    if (in_array($action, ['modifier_profil', 'modifier_mot_de_passe'], true)) {
        $avant = $contexte['utilisateur_avant'] ?? null;
        $apres = caisseproCapturerUtilisateurNotification($role, $idUtilisateur);
        $empreinteUtilisateur = static function ($utilisateur) {
            return $utilisateur
                ? implode('|', [
                    $utilisateur['nom'],
                    $utilisateur['prenom'],
                    $utilisateur['email'],
                    $utilisateur['password_signature']
                ])
                : '';
        };
        $empreinteAvant = $empreinteUtilisateur($avant);
        $empreinteApres = $empreinteUtilisateur($apres);
        if ($avant && $empreinteAvant === $empreinteApres) {
            return true;
        }
        $notificationsReussies = caisseproNotifierUtilisateurCible(
            $role,
            $idUtilisateur,
            'Activité de votre compte',
            $action === 'modifier_mot_de_passe'
                ? 'Le mot de passe de votre compte vient d’être modifié.'
                : 'Les informations de votre compte viennent d’être modifiées.',
            $role,
            $idUtilisateur,
            caisseproCleEvenementNotification(
                'compte',
                $action,
                $idUtilisateur,
                $empreinteAvant . '>' . $empreinteApres
            ),
            ['role_utilisateur_cible' => $role, 'id_utilisateur_cible' => (int) $idUtilisateur]
        );
        if ($action === 'modifier_profil' && $role === 'caissier' && $apres) {
            $notificationsReussies = caisseproNotifierResponsablesCompteCaissierModifie(
                $apres,
                $role,
                $idUtilisateur,
                $empreinteAvant . '>' . $empreinteApres
            ) && $notificationsReussies;
        }
        return $notificationsReussies;
    }
    return caisseproNotifierEvenementGestion($role, $idUtilisateur, $action, $contexte);
}

function obtenirPreferencesAdministrateur($idAdmin) {
    $preferences = [
        'format_date' => obtenirFormatDateUtilisateur('administrateur', $idAdmin)
    ];
    $preferences['notifications'] = obtenirPreferencesNotifications('administrateur', $idAdmin);
    $preferences['notif_attente'] = $preferences['notifications']['operation_soumise'];
    $preferences['notif_negatif'] = $preferences['notifications']['solde_negatif'];
    return $preferences;
}

function modifierPreferencesAdministrateur($idAdmin, $formatDate, $notifAttente, $notifNegatif, array $notifications = []) {
    $notifications = array_merge(obtenirPreferencesNotifications('administrateur', $idAdmin), $notifications);
    $notifications['operation_soumise'] = $notifAttente ? 1 : 0;
    $notifications['solde_negatif'] = $notifNegatif ? 1 : 0;
    return modifierPreferencesUtilisateur('administrateur', $idAdmin, $formatDate, $notifications);
}

// Compte les opérations validées pour une catégorie.
function obtenirNombreOperationsValideesCategorie($idCategorie) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT COUNT(*) FROM operation
         WHERE id_categorie = ? AND statut_de_validation = 'valider'"
    );
    $req->execute([(int) $idCategorie]);
    return (int) $req->fetchColumn();
}

// Compte les opérations validées pour une caisse.
function obtenirNombreOperationsValideesCaisse($idCaisse) {
    global $connexion;

    $req = $connexion->prepare(
        "SELECT COUNT(*) FROM operation
         WHERE id_caisse = ? AND statut_de_validation = 'valider'"
    );
    $req->execute([(int) $idCaisse]);
    return (int) $req->fetchColumn();
}

// Récupère les flux journaliers des sept derniers jours.
function obtenirFluxSeptDerniersJours() {
    global $connexion;

    $req = $connexion->query(
        "SELECT DATE(o.date_heure) AS jour,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'entree' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END) AS entrees,
                SUM(CASE WHEN COALESCE(o.type_flux, cat.type_flux) = 'sortie' AND o.statut_de_validation = 'valider' THEN o.montant ELSE 0 END) AS sorties
         FROM operation o
         INNER JOIN caisse caisse_operation ON caisse_operation.id_caisse = o.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         WHERE o.date_heure >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)"
         . conditionEtatGestion('caisse_operation', 'actif') . "
         GROUP BY DATE(o.date_heure)
         ORDER BY jour ASC"
    );
    $valeurs = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $valeurs[$ligne['jour']] = $ligne;
    }
    return $valeurs;
}

// Récupère les opérations les plus récentes, limitées à un nombre donné.
function obtenirOperationsRecentes($limite = 10) {
    global $connexion;

    $limite = max(1, (int) $limite);
    $req = $connexion->prepare(
        "SELECT o.*,
                ca.nom AS caisse,
                COALESCE(cat.libelle, CASE o.type_flux
                    WHEN 'entree' THEN 'Transfert entrant'
                    WHEN 'sortie' THEN 'Transfert sortant'
                END) AS categorie,
                COALESCE(o.type_flux, cat.type_flux) AS type_flux,
                COALESCE(CONCAT(auteur_admin.prenom, ' ', auteur_admin.nom),
                         CONCAT(auteur_caissier.prenom, ' ', auteur_caissier.nom),
                         CONCAT(auteur_responsable.prenom, ' ', auteur_responsable.nom)) AS auteur
         FROM operation o
         LEFT JOIN caisse ca ON ca.id_caisse = o.id_caisse
         LEFT JOIN categorie cat ON cat.id_categorie = o.id_categorie
         LEFT JOIN caissier cai ON cai.id_caissier = o.id_caissier
         LEFT JOIN responsable res ON res.id_responsable = o.id_responsable
         LEFT JOIN administrateur adm ON adm.id_admin = o.id_admin
         LEFT JOIN administrateur auteur_admin
           ON o.saisi_par_role = 'administrateur' AND auteur_admin.id_admin = o.saisi_par_id
         LEFT JOIN caissier auteur_caissier
           ON o.saisi_par_role = 'caissier' AND auteur_caissier.id_caissier = o.saisi_par_id
         LEFT JOIN responsable auteur_responsable
           ON o.saisi_par_role = 'responsable' AND auteur_responsable.id_responsable = o.saisi_par_id
         WHERE NOT EXISTS (
             SELECT 1 FROM transfert_caisse t
             WHERE t.id_operation_entree = o.id_operation
         )
         ORDER BY o.date_heure DESC, o.id_operation DESC
         LIMIT " . $limite
    );
    $req->execute();
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

// Ajoute une affiliation unique entre une caisse et un utilisateur selon son rôle.
function ajouterAffiliationCaisse($role, $idCaisse, $idUtilisateur) {
    global $connexion;

    $tables = [
        'caissier' => ['table' => 'caisse_caissier', 'colonne' => 'id_caissier'],
        'responsable' => ['table' => 'caisse_responsable', 'colonne' => 'id_responsable']
    ];
    if (!isset($tables[$role])) {
        throw new InvalidArgumentException('Rôle d’affiliation invalide.');
    }
    verifierCaisseActive($idCaisse);
    verifierUtilisateurActif($role, $idUtilisateur);

    $table = $tables[$role]['table'];
    $colonne = $tables[$role]['colonne'];
    $req = $connexion->prepare(
        "INSERT IGNORE INTO `$table` (id_caisse, `$colonne`) VALUES (?, ?)"
    );
    $req->execute([(int) $idCaisse, (int) $idUtilisateur]);
    if ($req->rowCount() === 0) {
        throw new RuntimeException('Cet utilisateur est déjà affilié à cette caisse.');
    }
    return true;
}

// Supprime une affiliation caisse/utilisateur.
function supprimerAffiliationCaisse($role, $idCaisse, $idUtilisateur) {
    global $connexion;

    $tables = [
        'caissier' => ['table' => 'caisse_caissier', 'colonne' => 'id_caissier'],
        'responsable' => ['table' => 'caisse_responsable', 'colonne' => 'id_responsable']
    ];
    if (!isset($tables[$role])) {
        throw new InvalidArgumentException('Rôle d’affiliation invalide.');
    }

    verifierCaisseActive($idCaisse);
    $table = $tables[$role]['table'];
    $colonne = $tables[$role]['colonne'];
    $req = $connexion->prepare("DELETE FROM `$table` WHERE id_caisse = ? AND `$colonne` = ?");
    if (!$req->execute([(int) $idCaisse, (int) $idUtilisateur]) || $req->rowCount() === 0) {
        throw new RuntimeException('Cette affiliation n’existe plus ou a déjà été supprimée.');
    }
    return true;
}

// Liste les affiliations d'une caisse pour un rôle donné.
function obtenirAffiliationsCaisse($role, $idCaisse) {
    global $connexion;

    if ($role === 'caissier') {
        $req = $connexion->prepare(
            "SELECT a.id_affiliation, a.id_caissier AS id_utilisateur, u.nom, u.prenom, u.email, u.statut, u.etat
             FROM caisse_caissier a
             INNER JOIN caissier u ON u.id_caissier = a.id_caissier
             WHERE a.id_caisse = ? ORDER BY u.nom, u.prenom"
        );
    } elseif ($role === 'responsable') {
        $req = $connexion->prepare(
            "SELECT a.id_affiliation, a.id_responsable AS id_utilisateur, u.nom, u.prenom, u.email, u.statut, u.etat
             FROM caisse_responsable a
             INNER JOIN responsable u ON u.id_responsable = a.id_responsable
             WHERE a.id_caisse = ? ORDER BY u.nom, u.prenom"
        );
    } else {
        throw new InvalidArgumentException('Rôle d’affiliation invalide.');
    }

    $req->execute([(int) $idCaisse]);
    return $req->fetchAll(PDO::FETCH_ASSOC);
}

function obtenirCaissesAffilieesCaissiers() {
    global $connexion;

    $req = $connexion->query(
        "SELECT id_caissier, id_caisse
         FROM caisse_caissier
         ORDER BY id_caissier, id_caisse"
    );
    $affiliations = [];
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $affiliation) {
        $affiliations[(int) $affiliation['id_caissier']][] = (int) $affiliation['id_caisse'];
    }
    return $affiliations;
}

function mettreAJourAffiliationsCaissier($idCaissier, $idCaisses) {
    global $connexion;

    $idCaissier = filter_var($idCaissier, FILTER_VALIDATE_INT);
    if ($idCaissier === false || $idCaissier <= 0 || !is_array($idCaisses)) {
        throw new InvalidArgumentException('Le caissier ou la liste des caisses est invalide.');
    }

    $idsCaisses = [];
    foreach ($idCaisses as $idCaisse) {
        if ((!is_int($idCaisse) && (!is_string($idCaisse) || !ctype_digit($idCaisse)))
            || (int) $idCaisse <= 0) {
            throw new InvalidArgumentException('Une caisse sélectionnée est invalide.');
        }
        $idsCaisses[] = (int) $idCaisse;
    }
    $idsCaisses = array_values(array_unique($idsCaisses));

    $connexion->beginTransaction();
    try {
        $req = $connexion->prepare("SELECT id_caissier FROM caissier WHERE id_caissier = ? FOR UPDATE");
        $req->execute([$idCaissier]);
        if ($req->fetchColumn() === false) {
            throw new InvalidArgumentException('Le caissier sélectionné n’existe pas.');
        }
        verifierUtilisateurActif('caissier', $idCaissier);

        if ($idsCaisses) {
            $placeholders = implode(',', array_fill(0, count($idsCaisses), '?'));
            $req = $connexion->prepare(
                "SELECT id_caisse FROM caisse
                 WHERE id_caisse IN ($placeholders)" . conditionEtatGestion('caisse', 'actif') . "
                 FOR UPDATE"
            );
            $req->execute($idsCaisses);
            if (count($req->fetchAll(PDO::FETCH_COLUMN)) !== count($idsCaisses)) {
                throw new InvalidArgumentException('Une caisse sélectionnée est introuvable ou inactive.');
            }

            $req = $connexion->prepare(
                "DELETE FROM caisse_caissier
                 WHERE id_caissier = ?
                   AND id_caisse IN (
                       SELECT id_caisse FROM caisse WHERE 1 = 1" . conditionEtatGestion('caisse', 'actif') . "
                   )
                   AND id_caisse NOT IN ($placeholders)"
            );
            $req->execute(array_merge([$idCaissier], $idsCaisses));

            $req = $connexion->prepare(
                "INSERT IGNORE INTO caisse_caissier (id_caisse, id_caissier) VALUES (?, ?)"
            );
            foreach ($idsCaisses as $idCaisse) {
                $req->execute([$idCaisse, $idCaissier]);
            }
        } else {
            $req = $connexion->prepare(
                "DELETE FROM caisse_caissier
                 WHERE id_caissier = ?
                   AND id_caisse IN (
                       SELECT id_caisse FROM caisse WHERE 1 = 1" . conditionEtatGestion('caisse', 'actif') . "
                   )"
            );
            $req->execute([$idCaissier]);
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