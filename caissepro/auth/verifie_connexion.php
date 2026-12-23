<?php
// Interrompt l'accès aux pages protégées si aucune session authentifiée n'est active.
$requeteAjaxTransfert = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && ($_GET['page'] ?? '') === 'transfert'
    && ($_POST['action'] ?? '') === 'creer_transfert_caisse'
    && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

if (!isset($_SESSION['auth']) || $_SESSION['auth'] !== true) {
    if ($requeteAjaxTransfert) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Votre session a expiré. Veuillez vous reconnecter.'], JSON_UNESCAPED_UNICODE);
        exit;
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
    if ($requeteAjaxTransfert) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Votre session a expiré. Veuillez vous reconnecter.'], JSON_UNESCAPED_UNICODE);
        exit;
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
    if ($requeteAjaxTransfert) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Votre rôle ne permet pas cette action.'], JSON_UNESCAPED_UNICODE);
        exit;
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
    if ($requeteAjaxTransfert) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Votre compte a été désactivé. Veuillez contacter un administrateur.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $_SESSION['message_erreur'] = 'Votre compte a été désactivé. Veuillez contacter un administrateur.';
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
        if ($requeteAjaxTransfert) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Veuillez d’abord modifier votre mot de passe.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . caisseproUrl('pages/' . $roleUtilisateur . '/index.php?page=parametre'));
        exit;
    }
}
