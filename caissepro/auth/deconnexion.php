<?php
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
$httpsActif = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (isset($_SERVER['REQUEST_SCHEME']) && strtolower((string) $_SERVER['REQUEST_SCHEME']) === 'https');
if ($httpsActif) {
    header('Strict-Transport-Security: max-age=31536000');
}

// Initialise la session afin de pouvoir vérifier le jeton de déconnexion.
$secureSession = $httpsActif;
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $secureSession,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

// Exige une requête POST et un jeton correspondant pour éviter une déconnexion provoquée par lien externe.
$jetonSoumis = $_POST['csrf_token'] ?? null;
$jetonSession = $_SESSION['logout_csrf_token'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !is_string($jetonSoumis)
    || !is_string($jetonSession)
    || $jetonSession === ''
    || !hash_equals($jetonSession, $jetonSoumis)) {
    http_response_code(403);
    exit('Requête invalide.');
}
// Supprime toutes les données de session avant de terminer la session côté serveur.
session_regenerate_id(true);
$_SESSION = [];
$parametresCookie = session_get_cookie_params();
setcookie(
    session_name(),
    '',
    [
        'expires' => time() - 42000,
        'path' => $parametresCookie['path'],
        'domain' => $parametresCookie['domain'],
        'secure' => $parametresCookie['secure'],
        'httponly' => $parametresCookie['httponly'],
        'samesite' => 'Lax'
    ]
);
session_destroy();

// Calcule la racine publique de l'application pour la redirection finale.
$basePath = getenv('CAISSEPRO_BASE_PATH');
if (!is_string($basePath) || trim($basePath) === '') {
    $basePath = '/caissepro';
}
$basePath = '/' . trim(str_replace('\\', '/', $basePath), '/');
if ($basePath === '/') {
    $basePath = '';
}
$racineApplication = rtrim(str_replace('\\', '/', dirname($basePath)), '/');
if ($racineApplication === '' || $racineApplication === '.') {
    $racineApplication = '';
}

header('Location: ' . $racineApplication . '/index.php');
exit;