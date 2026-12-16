<?php
// Initialise une session uniquement lorsqu'aucune session PHP active n'est déjà ouverte.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Les variables d'environnement permettent de remplacer les paramètres MySQL locaux sans modifier ce fichier.
$host = getenv('CAISSEPRO_DB_HOST') ?: 'localhost';
$dbname = getenv('CAISSEPRO_DB_NAME') ?: 'gestion_caisse';
$user = getenv('CAISSEPRO_DB_USER') ?: 'root';
$pass = getenv('CAISSEPRO_DB_PASSWORD') ?: '';
$port = getenv('CAISSEPRO_DB_PORT') ?: '3306';

// Détermine le chemin public de l'application et normalise les séparateurs.
$basePath = getenv('CAISSEPRO_BASE_PATH');
if (!is_string($basePath) || trim($basePath) === '') {
    $basePath = '/caissepro';
}
$basePath = '/' . trim(str_replace('\\', '/', $basePath), '/');
if ($basePath === '/') {
    $basePath = '';
}
define('CAISSEPRO_BASE_PATH', $basePath);

// Construit une URL interne relative à la racine publique de CaissePro.
function caisseproUrl($chemin = '') {
    $chemin = '/' . ltrim((string) $chemin, '/');
    return CAISSEPRO_BASE_PATH . $chemin;
}

// Construit une URL vers la racine du projet, utile pour les redirections externes à /caissepro.
function caisseproRootUrl($chemin = 'index.php') {
    if (CAISSEPRO_BASE_PATH === '') {
        return '/' . ltrim((string) $chemin, '/');
    }
    $racine = rtrim(str_replace('\\', '/', dirname(CAISSEPRO_BASE_PATH)), '/');
    if ($racine === '' || $racine === '.') {
        $racine = '';
    }
    return ($racine === '' ? '' : $racine) . '/' . ltrim((string) $chemin, '/');
}

// Tente d'ouvrir la connexion PDO commune à toutes les pages de l'application.
try {
    $connexion = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $erreur) {
    error_log('CaissePro - connexion MySQL impossible: ' . $erreur->getMessage());
    throw new RuntimeException('La connexion a la base de donnees est actuellement indisponible.');
}