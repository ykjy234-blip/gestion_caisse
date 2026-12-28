<?php
// Interrompt l'accès aux pages protégées si aucune session authentifiée n'est active.
$requeteAjaxJson = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

function repondreJsonSessionCaissepro($code, $message) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['auth']) || $_SESSION['auth'] !== true) {
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(
            401,
            'Votre session a expiré. Veuillez vous reconnecter.'
        );
    }
    header('Location: ' . caisseproRootUrl());
    exit;
}

$now = time();
$sessionStartedAt = (int) ($_SESSION['session_started_at'] ?? $now);
$lastActivity = (int) ($_SESSION['last_activity'] ?? $now);
$sessionExpired = $now - $lastActivity > 1800
    || $now - $sessionStartedAt > 28800;

if ($sessionExpired) {
    $_SESSION = [];
    session_regenerate_id(true);
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(
            401,
            'Votre session a expiré. Veuillez vous reconnecter.'
        );
    }
    $_SESSION['session_expired_message'] = 'Votre session a été déconnectée, veuillez vous reconnecter.';
    header('Location: ' . caisseproRootUrl());
    exit;
}

$_SESSION['session_started_at'] = $sessionStartedAt;
$_SESSION['last_activity'] = $now;

// Charge la configuration et la connexion à la base utilisée pour vérifier l'utilisateur courant.
require_once __DIR__ . '/../db/config.php';

// Associe chaque rôle à sa table et à sa clé primaire afin de préparer une vérification sécurisée.
$tablesUtilisateur = [
    'administrateur' => ['table' => 'administrateur', 'cle' => 'id_admin'],
    'caissier' => ['table' => 'caissier', 'cle' => 'id_caissier'],
    'responsable' => ['table' => 'responsable', 'cle' => 'id_responsable']
];
$roleUtilisateur = $_SESSION['role'] ?? '';
if (!isset($tablesUtilisateur[$roleUtilisateur])) {
    $_SESSION['auth'] = false;
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(
            403,
            'Votre rôle ne permet pas cette action.'
        );
    }
    header('Location: ' . caisseproRootUrl());
    exit;
}

$tableUtilisateur = $tablesUtilisateur[$roleUtilisateur]['table'];
$cleUtilisateur = $tablesUtilisateur[$roleUtilisateur]['cle'];
// Vérifie en base le statut et l'état du compte connecté après chaque chargement protégé.
$reqUtilisateur = $connexion->prepare(
    "SELECT *
     FROM `$tableUtilisateur`
     WHERE `$cleUtilisateur` = ?"
);
$reqUtilisateur->execute([(int) ($_SESSION['id'] ?? 0)]);
$utilisateurConnecte = $reqUtilisateur->fetch(PDO::FETCH_ASSOC);
$etatUtilisateur = mb_strtolower(trim((string) ($utilisateurConnecte['etat'] ?? 'actif')));
if (!$utilisateurConnecte
    || $utilisateurConnecte['statut'] !== 'Actif'
    || !in_array($etatUtilisateur, ['actif', 'active', 'activé', 'activée'], true)) {
    $_SESSION = [];
    session_regenerate_id(true);
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(
            403,
            'Votre compte est inactif. Veuillez contacter votre administrateur.'
        );
    }
    $_SESSION['message_erreur'] = 'Votre compte est inactif. Veuillez contacter votre administrateur.';
    header('Location: ' . caisseproRootUrl());
    exit;
}

$_SESSION['nom'] = $utilisateurConnecte['nom'];
$_SESSION['prenom'] = $utilisateurConnecte['prenom'];
$_SESSION['email'] = $utilisateurConnecte['email'];
$_SESSION['must_change_password'] = (int) ($utilisateurConnecte['must_change_password'] ?? 0) === 1;

if (!empty($_SESSION['must_change_password'])) {
    $pageDemandee = $_GET['page'] ?? '';
    $actionDemandee = $_POST['action'] ?? '';
    $accesAutorise = is_string($pageDemandee)
        && $pageDemandee === 'parametre'
        && (
            ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            || (
                ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                && is_string($actionDemandee)
                && $actionDemandee === 'modifier_mot_de_passe'
            )
        );

    if (!$accesAutorise) {
        if ($requeteAjaxJson) {
            repondreJsonSessionCaissepro(
                403,
                'Veuillez d’abord modifier votre mot de passe.'
            );
        }
        header('Location: ' . caisseproUrl('pages/' . $roleUtilisateur . '/index.php?page=parametre'));
        exit;
    }
}
