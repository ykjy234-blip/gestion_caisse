<?php
// Définit les protections HTTP avant tout contenu généré par l'application.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
$httpsActif = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string) $_SERVER['REQUEST_SCHEME']) === 'https');
$csp = "default-src 'self'; base-uri 'self'; object-src 'none'; frame-src 'none'; "
    . "frame-ancestors 'self'; form-action 'self'; "
    . "script-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; "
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

// Charge la connexion MySQL et initialise les outils de routage public.
require(__DIR__. '/caissepro/db/config.php');
// Charge la logique de connexion avant l'affichage du formulaire.
require(__DIR__ . '/caissepro/auth/connexion.php');
$soumissionConnexionSansRedirection = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && isset($_POST['valider']);

// Génère un jeton unique utilisé pour protéger la soumission du formulaire de connexion.
if (empty($_SESSION['login_csrf_token'])) {
    $_SESSION['login_csrf_token'] = bin2hex(random_bytes(32));
}
// Encapsule l'échappement HTML afin d'afficher les données dynamiques sans injection de balises.
function e($valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="fr">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Connexion CaissePro</title>
    <link rel="stylesheet" href="connexion.css" />
    <link rel="stylesheet" href="<?= caisseproUrl('asset/css/animations.css') ?>?v=<?= filemtime(__DIR__ . '/caissepro/asset/css/animations.css') ?>" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  </head>
  <body>
    <div class="main-bloc main-content"<?= $soumissionConnexionSansRedirection ? ' data-cpro-skip-reveal' : '' ?>>
      <div class="hero">
        <div class="logo-container">
          <img src="<?= caisseproUrl('asset/img/caisseprologo.png') ?>" class="logo" aria-hidden="true">
          <h3>CaissePro</h3>
        </div>
        <div class="hero-text">
          <h1>Suivez chaque caisse, chaque opération.</h1>
          <p>
            Saisie des entrées et sorties, validation par l’administrateur,
            soldes à jour par caisse.
          </p>
        </div>
      </div>
          <div class="form-container">
        <form id="form-connexion" action="" method="post">
          <input type="hidden" name="csrf_token" value="<?= e($_SESSION['login_csrf_token']) ?>">
          <div class="titre-form">
            <h1>Connexion</h1>
            <p>Accédez à votre espace de gestion.</p>
            <?php if (isset($erreur_msg)) : ?>
            <p class="caissepro-flash is-error" role="alert" aria-live="assertive"><?= e($erreur_msg) ?></p>
            <?php endif; ?>
          </div>
          <div class="champ">
            <label for="email">Email</label>
            <input
              type="email"
              id="email"
              name="email"
              placeholder="Entrez votre email"
              value="<?= e($_POST['email'] ?? '') ?>"
              autocomplete="username"
              required
            />
          </div>  
        <div class="champ">
                <label for="password">Mot de passe</label>
                <div class="champ-password">
                  <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Entrez votre mot de passe"
                    required
                  />
                  <span class="icone-password" onclick="voirPassword()">
                <i class="fa-solid fa-eye" id="icone-oeil"></i>
             </span>
           </div>
          </div>
          <button type="submit" name="valider">Se connecter</button><br>
          <p class="contact-admin">Vous n’avez pas de compte, contactez votre administrateur!!</p>
        </form>
      </div>
    </div>
    <script src="<?= caisseproUrl('asset/js/visibilite_password.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/notifications.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/animations.js') ?>?v=<?= filemtime(__DIR__ . '/caissepro/asset/js/animations.js') ?>"></script>
    <script src="<?= caisseproUrl('asset/js/connexion.js') ?>?v=<?= filemtime(__DIR__ . '/caissepro/asset/js/connexion.js') ?>"></script>
  </body>
</html>
