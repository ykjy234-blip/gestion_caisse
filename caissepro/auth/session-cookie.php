<?php
function caisseproRequeteHTTPS(): bool
{
    $https = $_SERVER['HTTPS'] ?? '';
    if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
        return true;
    }

    $scheme = $_SERVER['REQUEST_SCHEME'] ?? '';
    if (is_string($scheme) && strtolower($scheme) === 'https') {
        return true;
    }

    $proxiesAutorises = getenv('CAISSEPRO_TRUSTED_PROXIES');
    $adresseDistante = $_SERVER['REMOTE_ADDR'] ?? '';
    $protocoleTransmis = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    if (!is_string($proxiesAutorises)
        || trim($proxiesAutorises) === ''
        || !is_string($adresseDistante)
        || filter_var($adresseDistante, FILTER_VALIDATE_IP) === false
        || !is_string($protocoleTransmis)) {
        return false;
    }

    $listeProxies = array_map('trim', explode(',', $proxiesAutorises));
    return in_array($adresseDistante, $listeProxies, true)
        && strtolower(trim($protocoleTransmis)) === 'https';
}

function caisseproConfigurerCookieSession(): bool
{
    if (session_status() !== PHP_SESSION_NONE) {
        throw new LogicException('Les paramètres du cookie doivent être définis avant le démarrage de la session.');
    }

    $httpsActif = caisseproRequeteHTTPS();
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $httpsActif,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    return $httpsActif;
}
