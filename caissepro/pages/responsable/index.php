<?php
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
$httpsActif = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string) $_SERVER['REQUEST_SCHEME']) === 'https');
$csp = "default-src 'self'; base-uri 'self'; object-src 'none'; frame-src 'none'; "
    . "frame-ancestors 'self'; form-action 'self'; "
    . "script-src 'self'; "
    . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; "
    . "font-src 'self' https://cdnjs.cloudflare.com data:; "
    . "img-src 'self' data:; connect-src 'self'";
if ($httpsActif) {
    header('Strict-Transport-Security: max-age=31536000');
    $csp .= "; upgrade-insecure-requests";
}
header('Content-Security-Policy: ' . $csp);

// Configure le cookie de session avant son initialisation par db/config.php.
$secureSession = $httpsActif;
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $secureSession,
    'httponly' => true,
    'samesite' => 'Lax'
]);

// Charge la configuration protégée et les fonctions propres au responsable.
require(__DIR__ . '/../../db/config.php');
require(__DIR__ . '/../../auth/verifie_connexion.php');
require(__DIR__ . '/../../fonction/responsable-fonction.php');

if (($_SESSION['role'] ?? '') !== 'responsable') {
    header('Location: ' . caisseproRootUrl());
    exit;
}

if (($_GET['page'] ?? '') === 'transfert') {
    http_response_code(403);
    exit('La gestion des transferts est réservée à l’administrateur.');
}

verifierSchemaMinimum();
$preferencesResponsable = obtenirPreferencesResponsable((int) $_SESSION['id']);
require(__DIR__ . '/../../fonction/traitement-responsable.php');

if (empty($_SESSION['logout_csrf_token'])) {
    $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$initiale = mb_strtoupper(mb_substr($_SESSION['prenom'] ?? $_SESSION['nom'] ?? '?', 0, 1));

$page = $_GET['page'] ?? 'dashboard';

          switch ($page) {
          case 'dashboard':
              $fichier = __DIR__ . '/dashboard.php';
              break;
          case 'caisse':
              $fichier = __DIR__ . '/caisse.php';
              break;
          case 'operation':
              $fichier = __DIR__ . '/operation.php';
              break;
          case 'categorie':
              $fichier = __DIR__ . '/categorie.php';
              break;
          case 'mescaissiers':
              $fichier = __DIR__ . '/mes_caissier.php';
              break;
          case 'parametre':
              $fichier = __DIR__ . '/parametre.php';
              break;
          case 'historique_notifications':
              define('CAISSEPRO_HISTORIQUE_NOTIFICATIONS', true);
              $fichier = __DIR__ . '/../historique_notifications.php';
              break;
          default:
              $page = 'dashboard';
              $fichier = __DIR__ . '/dashboard.php';
              break;
      }
?>


<!Doctype html>
<html lang="fr">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Tableau de bord CaissePro</title>
    <link rel="stylesheet" href="<?= caisseproUrl('asset/css/style.css') ?>" />
    <link rel="stylesheet" href="<?= caisseproUrl('asset/css/interface.css') ?>?v=<?= filemtime(__DIR__ . '/../../asset/css/interface.css') ?>" />
    <link rel="stylesheet" href="<?= caisseproUrl('asset/css/animations.css') ?>?v=<?= filemtime(__DIR__ . '/../../asset/css/animations.css') ?>" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
  </head>
  <body>
    <div class="routeur-bloc">
      <div class="logo-container">
        <img src="<?= caisseproUrl('asset/img/caisseprologo.png') ?>" class="logo" aria-hidden="true" alt="Logo CaissePro">
        <h3>CaissePro</h3>
      </div>
      <nav aria-label="Navigation principale">
        <ul>
          <li><a href="index.php?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>"><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Tableau de bord</a></li>
          <li><a href="index.php?page=operation" class="<?= $page === 'operation' ? 'active' : '' ?>"><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> Opérations</a></li>
          <li><a href="index.php?page=caisse" class="<?= $page === 'caisse' ? 'active' : '' ?>"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Caisses</a></li>
          <li><a href="index.php?page=mescaissiers" class="<?= $page === 'mescaissiers' ? 'active' : '' ?>"><i class="fa-solid fa-users" aria-hidden="true"></i> Mes caissiers</a></li>
          <li><a href="index.php?page=categorie" class="<?= $page === 'categorie' ? 'active' : '' ?>"><i class="fa-solid fa-tags" aria-hidden="true"></i> Catégories</a></li>
        </ul>
      </nav>
<div class="account-section">
  <input type="checkbox" id="account-check" class="account-check" />
  <label for="account-check" class="account-toggle">
    <span class="account-avatar" aria-hidden="true"><?= htmlspecialchars($initiale) ?></span>
    <span class="account-info">
      <span class="account-type"><?= htmlspecialchars($_SESSION['nom'] . ' ' . $_SESSION['prenom']) ?></span>
      <span class="account-email"><?= htmlspecialchars($_SESSION['email']) ?></span>
    </span>
  </label>
  <div class="account-menu" id="account-menu">
    <a href="index.php?page=parametre"><i class="fa-solid fa-gear" aria-hidden="true"></i> Paramètres</a>
    <form action="<?= caisseproUrl('auth/deconnexion.php') ?>" method="post">
      <input type="hidden" name="csrf_token"
             value="<?= htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8') ?>" />
      <button type="submit" class="btn-deconnexion"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Se déconnecter</button>
    </form>
  </div>
</div>
    </div>
    <main class="main-content">
      <?php if (!empty($_SESSION['must_change_password'])): ?>
        <p class="modal-alerte" role="alert">
          <strong>Action requise :</strong> modifiez votre mot de passe temporaire pour sécuriser votre compte.
          <a href="index.php?page=parametre#titre-mdp">Modifier mon mot de passe</a>
        </p>
      <?php endif; ?>
      <?php if (!empty($_SESSION['message_succes'])): ?><p class="modal-info caissepro-flash is-success"><?= htmlspecialchars($_SESSION['message_succes']) ?></p><?php unset($_SESSION['message_succes']); ?><?php endif; ?>
      <?php if (!empty($_SESSION['message_erreur'])): ?><p class="modal-alerte caissepro-flash is-error"><?= htmlspecialchars($_SESSION['message_erreur']) ?></p><?php unset($_SESSION['message_erreur']); ?><?php endif; ?>
      <?php require $fichier;?>
    </main>
    <script src="<?= caisseproUrl('asset/js/visibilite_password.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/notifications.js') ?>?v=<?= filemtime(__DIR__ . '/../../asset/js/notifications.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/interactions.js') ?>?v=<?= filemtime(__DIR__ . '/../../asset/js/interactions.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/animations.js') ?>?v=<?= filemtime(__DIR__ . '/../../asset/js/animations.js') ?>"></script>
    <?php if ($page === 'historique_notifications'): ?><script src="<?= caisseproUrl('asset/js/historique-notifications.js') ?>?v=<?= filemtime(__DIR__ . '/../../asset/js/historique-notifications.js') ?>"></script><?php endif; ?>
    <?php if ($page === 'mescaissiers'): ?><script src="<?= caisseproUrl('asset/js/modal-caissiers.js') ?>?v=<?= filemtime(__DIR__ . '/../../asset/js/modal-caissiers.js') ?>"></script><?php endif; ?>
  </body>
</html> 

