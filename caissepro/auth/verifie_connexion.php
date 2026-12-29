<?php
// Interrompt l'accès aux pages protégées si aucune session authentifiée n'est active.
$requeteAjaxJson = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

function repondreJsonSessionCaissepro($code, $message, $codeEvenement = null, $urlRedirection = null) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $reponse = ['success' => false, 'message' => $message];
    if ($codeEvenement === 'account_disabled') {
        $reponse['code'] = $codeEvenement;
        $reponse['redirect_url'] = is_string($urlRedirection) && $urlRedirection !== ''
            ? $urlRedirection
            : '/';
    }
    echo json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function repondrePageCompteDesactiveCaissepro($message, $destination = '/', $baseUrl = '/caissepro') {
    $destinationHtml = htmlspecialchars($destination, ENT_QUOTES, 'UTF-8');
    $baseUrl = rtrim($baseUrl, '/');
    $destinationJs = json_encode(
        $destination,
        JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
    $styleUrl = htmlspecialchars($baseUrl . '/asset/css/style.css', ENT_QUOTES, 'UTF-8');
    $interfaceUrl = htmlspecialchars($baseUrl . '/asset/css/interface.css', ENT_QUOTES, 'UTF-8');
    $animationsUrl = htmlspecialchars($baseUrl . '/asset/css/animations.css', ENT_QUOTES, 'UTF-8');
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    ?>
    <!doctype html>
    <html lang="fr">
      <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta http-equiv="refresh" content="4;url=<?= $destinationHtml ?>">
        <title>Compte désactivé - CaissePro</title>
        <link rel="stylesheet" href="<?= $styleUrl ?>">
        <link rel="stylesheet" href="<?= $interfaceUrl ?>">
        <link rel="stylesheet" href="<?= $animationsUrl ?>">
      </head>
      <body>
        <main>
          <div class="notification-toast-region" role="status" aria-live="assertive">
            <article class="notification-toast">
              <div class="notification-toast-header">
                <span class="notification-toast-icon" aria-hidden="true">!</span>
                <h2>Compte désactivé</h2>
              </div>
              <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
            </article>
          </div>
          <p>Votre accès à CaissePro est interrompu.</p>
          <p><a href="<?= $destinationHtml ?>">Continuer vers la connexion</a></p>
        </main>
        <script>
          window.setTimeout(function () {
            window.location.replace(<?= $destinationJs ?>);
          }, 4000);
        </script>
      </body>
    </html>
    <?php
    exit;
}

$messageCompteDesactive = 'Votre compte vient d’être désactivé par l’administrateur. Vous allez être déconnecté.';
$expirationNoticeCompteDesactive = (int) ($_SESSION['caissepro_compte_desactive_jusqua'] ?? 0);
if ((!isset($_SESSION['auth']) || $_SESSION['auth'] !== true)
    && $expirationNoticeCompteDesactive >= time()) {
    $destination = (string) ($_SESSION['caissepro_compte_desactive_url'] ?? '/');
    $baseUrl = (string) ($_SESSION['caissepro_compte_desactive_base_url'] ?? '/caissepro');
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(403, $messageCompteDesactive, 'account_disabled', $destination);
    }
    repondrePageCompteDesactiveCaissepro($messageCompteDesactive, $destination, $baseUrl);
}
if ($expirationNoticeCompteDesactive > 0 && $expirationNoticeCompteDesactive < time()) {
    unset($_SESSION['caissepro_compte_desactive_jusqua']);
    unset($_SESSION['caissepro_compte_desactive_url']);
    unset($_SESSION['caissepro_compte_desactive_base_url']);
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
if (!$utilisateurConnecte) {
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
$etatUtilisateur = mb_strtolower(trim((string) ($utilisateurConnecte['etat'] ?? 'actif')));
if ($utilisateurConnecte['statut'] !== 'Actif'
    || !in_array($etatUtilisateur, ['actif', 'active', 'activé', 'activée'], true)) {
    $destination = caisseproRootUrl();
    $baseUrl = caisseproUrl('');
    $_SESSION = [];
    $_SESSION['caissepro_compte_desactive_jusqua'] = time() + 30;
    $_SESSION['caissepro_compte_desactive_url'] = $destination;
    $_SESSION['caissepro_compte_desactive_base_url'] = $baseUrl;
    session_regenerate_id(true);
    if ($requeteAjaxJson) {
        repondreJsonSessionCaissepro(403, $messageCompteDesactive, 'account_disabled', $destination);
    }
    repondrePageCompteDesactiveCaissepro($messageCompteDesactive, $destination, $baseUrl);
}

$_SESSION['nom'] = $utilisateurConnecte['nom'];
$_SESSION['prenom'] = $utilisateurConnecte['prenom'];
$_SESSION['email'] = $utilisateurConnecte['email'];
$_SESSION['must_change_password'] = (int) ($utilisateurConnecte['must_change_password'] ?? 0) === 1;

if (!empty($_SESSION['must_change_password'])) {
    $pageDemandee = $_GET['page'] ?? '';
    $actionDemandee = $_POST['action'] ?? '';
    $accesNotificationsAutorise = $requeteAjaxJson
        && is_string($pageDemandee)
        && $pageDemandee === 'dashboard'
        && in_array($actionDemandee, [
            'charger_notifications',
            'charger_historique_notifications',
            'marquer_notification_lue',
            'marquer_toutes_notifications_lues'
        ], true);
    $accesAutorise = $accesNotificationsAutorise
            || (
                is_string($pageDemandee)
                && $pageDemandee === 'parametre'
                && (
                    ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
                    || (
                        ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                        && is_string($actionDemandee)
                        && $actionDemandee === 'modifier_mot_de_passe'
                    )
                )
            );

    if (!$accesAutorise) {
        if ($requeteAjaxJson) {
            repondreJsonSessionCaissepro(
                403,
                'Veuillez d’abord modifier votre mot de passe.'
            );
        }
        $destinationParametres = $roleUtilisateur === 'administrateur'
            ? caisseproUrl('pages/admin/index.php?page=parametre')
            : caisseproUrl('pages/' . $roleUtilisateur . '/index.php?page=parametre');
        header('Location: ' . $destinationParametres);
        exit;
    }
}
