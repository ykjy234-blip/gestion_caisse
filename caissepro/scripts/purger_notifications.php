<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$installationHash = substr(hash('sha256', realpath(__DIR__) ?: __DIR__), 0, 20);
$dossierTemporaire = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR);
$cheminVerrou = $dossierTemporaire . DIRECTORY_SEPARATOR
    . 'caissepro-notification-purge-' . $installationHash . '.lock';
$cheminJournal = $dossierTemporaire . DIRECTORY_SEPARATOR
    . 'caissepro-notification-purge-' . $installationHash . '.log';
$journaliser = static function (array $evenement) use ($cheminJournal) {
    $evenement = ['date_execution' => date(DATE_ATOM)] + $evenement;
    $ligne = json_encode($evenement, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($ligne)) {
        error_log('[CaissePro purge notifications] Échec de sérialisation du journal.');
        return false;
    }

    if (file_put_contents($cheminJournal, $ligne . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
        error_log('[CaissePro purge notifications] Échec d’écriture du journal : ' . $ligne);
        return false;
    }
    return true;
};

$verrou = fopen($cheminVerrou, 'c');
if ($verrou === false) {
    $journaliser([
        'statut' => 'erreur',
        'notifications_supprimees' => 0,
        'erreur' => 'Impossible d’ouvrir le fichier de verrou.'
    ]);
    fwrite(STDERR, "La purge des notifications n’a pas pu démarrer.\n");
    exit(1);
}

if (!flock($verrou, LOCK_EX | LOCK_NB)) {
    $journalOk = $journaliser([
        'statut' => 'ignoree_verrou_actif',
        'notifications_supprimees' => 0
    ]);
    fclose($verrou);
    if (!$journalOk) {
        fwrite(STDERR, "La purge est déjà en cours et le journal n’a pas pu être écrit.\n");
        exit(1);
    }
    fwrite(STDOUT, "Une autre purge est déjà en cours; aucune action effectuée.\n");
    exit(0);
}

$totalSupprime = 0;
$lotsSupprimes = 0;
$requetesExecutees = 0;
$codeSortie = 0;

try {
    require_once __DIR__ . '/../db/config.php';
    if (!($connexion instanceof PDO)) {
        throw new RuntimeException('Connexion de base de données indisponible.');
    }
    $connexion->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    do {
        $requete = $connexion->query(
            "DELETE FROM caissepro_notification
             WHERE date_lecture IS NOT NULL
               AND date_lecture <= DATE_SUB(NOW(), INTERVAL 90 DAY)
             LIMIT 500"
        );
        $nombreLot = $requete->rowCount();
        $requetesExecutees++;
        if ($nombreLot > 0) {
            $lotsSupprimes++;
            $totalSupprime += $nombreLot;
        }
    } while ($nombreLot === 500);

    $journalOk = $journaliser([
        'statut' => 'terminee',
        'notifications_supprimees' => $totalSupprime,
        'lots_supprimes' => $lotsSupprimes,
        'requetes_executees' => $requetesExecutees,
        'duree_conservation_jours' => 90,
        'taille_lot' => 500
    ]);
    if (!$journalOk) {
        $codeSortie = 1;
    } else {
        fwrite(
            STDOUT,
            'Purge terminée : ' . $totalSupprime . ' notification(s) supprimée(s) en '
            . $lotsSupprimes . " lot(s).\n"
        );
    }
} catch (Throwable $erreur) {
    $journalOk = $journaliser([
        'statut' => 'erreur',
        'notifications_supprimees' => $totalSupprime,
        'lots_supprimes' => $lotsSupprimes,
        'requetes_executees' => $requetesExecutees,
        'type_erreur' => get_class($erreur),
        'code_erreur' => (string) $erreur->getCode()
    ]);
    if (!$journalOk) {
        error_log('[CaissePro purge notifications] Échec de journalisation après une erreur.');
    }
    fwrite(STDERR, "La purge des notifications a échoué; consulter le journal PHP.\n");
    $codeSortie = 1;
} finally {
    flock($verrou, LOCK_UN);
    fclose($verrou);
}

if ($codeSortie !== 0) {
    exit($codeSortie);
}
