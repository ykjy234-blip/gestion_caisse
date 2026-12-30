<?php

// Seuls les formulaires envoyés en POST peuvent déclencher un traitement.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

// Construit une destination de retour locale, sans accepter une URL externe ou contenant des caractères invalides.
$scriptRetour = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
if (!is_string($scriptRetour) || $scriptRetour === '' || $scriptRetour[0] !== '/' || strncmp($scriptRetour, '//', 2) === 0 || preg_match('/[\r\n]/', $scriptRetour)) {
    $scriptRetour = 'index.php';
}
$destinationRetour = $scriptRetour;

// Conserve la chaîne de requête afin de revenir sur la vue exacte demandée.
$queryString = $_SERVER['QUERY_STRING'] ?? '';
if (is_string($queryString) && $queryString !== '' && !preg_match('/[\r\n]/', $queryString)) {
    $destinationRetour .= '?' . $queryString;
}

$action = $_POST['action'] ?? '';
$ajaxTransfert = ($_GET['page'] ?? '') === 'transfert'
    && $action === 'creer_transfert_caisse'
    && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
$ajaxNotification = in_array($action, ['charger_notifications', 'charger_historique_notifications', 'marquer_notification_lue', 'marquer_toutes_notifications_lues'], true)
    && strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';

// Vérifie le jeton CSRF avant toute modification liée à la session du caissier.
if (!isset($_POST['csrf_token']) || !verifierCsrfTokenCaissier($_POST['csrf_token'])) {
    $_SESSION['message_erreur'] = 'La session du formulaire a expiré. Veuillez réessayer.';
    if ($ajaxTransfert || $ajaxNotification) {
        unset($_SESSION['message_erreur']);
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'La session du formulaire a expiré. Veuillez réessayer.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: ' . $destinationRetour);
    exit;
}

repondreApiNotificationsAjax('caissier', (int) $_SESSION['id']);

// Identifie l'action métier demandée par le formulaire soumis.

// Centralise les traitements et transforme toute erreur métier ou système en message affichable.
$idOperationCree = 0;
$contexteNotificationAvant = [];
try {
    $contexteNotificationAvant = caisseproCapturerContexteActionNotification($action, $_POST);
} catch (Throwable $erreurNotification) {
    error_log(
        '[CaissePro] Contexte de notification indisponible (caissier) : '
        . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
    );
}
try {
    // Oriente chaque action vers la fonction métier correspondante.
    switch ($action) {
        case 'creer_operation':
            // Enregistre une nouvelle opération à partir des données de caisse, catégorie et montant.
            $idOperationCree = creerOperation(
                $_POST['motif'] ?? '',
                $_POST['montant'] ?? 0,
                $_POST['id_caisse'] ?? 0,
                $_POST['id_categorie'] ?? 0,
                $_POST['id_caisse_source'] ?? null
            );
            $_SESSION['message_succes'] = 'Opération enregistrée avec succès.';
            break;
        case 'creer_transfert_caisse':
            throw new DomainException('La gestion des transferts est réservée à l’administrateur.');
        case 'modifier_profil':
            // Met à jour les informations personnelles du caissier actuellement connecté.
            modifierProfilCaissier(
                (int) $_SESSION['id'],
                $_POST['nom'] ?? '',
                $_POST['prenom'] ?? '',
                $_POST['email'] ?? ''
            );
            $_SESSION['message_succes'] = 'Profil modifié avec succès.';
            break;
        case 'modifier_mot_de_passe':
            verifierConfirmationMotDePasse(
                $_POST['mdp_nouveau'] ?? '',
                $_POST['mdp_confirmation'] ?? ''
            );
            // Utilise l'identifiant de session pour modifier uniquement le mot de passe du caissier concerné.
            modifierMotDePasseCaissier(
                (int) $_SESSION['id'],
                $_POST['mdp_actuel'] ?? '',
                $_POST['mdp_nouveau'] ?? ''
            );
            $_SESSION['message_succes'] = 'Mot de passe modifié avec succès.';
            break;
        case 'modifier_preferences':
            // Charge les préférences existantes afin de préserver les valeurs non présentes dans certains formulaires.
            $preferencesActuelles = obtenirPreferencesCaissier((int) $_SESSION['id']);
            $notificationsPostees = $_POST['notifications'] ?? [];
            if (!is_array($notificationsPostees)) {
                throw new InvalidArgumentException('Les préférences de notification sont invalides.');
            }
            if (isset($_POST['notif_fields_present'])) {
                $notificationsEnregistrees = [];
                foreach (caisseproTypesPreferencesNotification('caissier') as $type => $valeurParDefaut) {
                    $notificationsEnregistrees[$type] = isset($notificationsPostees[$type]) ? 1 : 0;
                }
            } else {
                $notificationsEnregistrees = $preferencesActuelles['notifications'];
            }
            $notifValidee = (int) $notificationsEnregistrees['operation_validee'] === 1;
            $notifRejete = (int) $notificationsEnregistrees['operation_rejetee'] === 1;
            modifierPreferencesCaissier(
                (int) $_SESSION['id'],
                $_POST['format_date'] ?? $preferencesActuelles['format_date'],
                $notifValidee,
                $notifRejete,
                $notificationsEnregistrees
            );
            $_SESSION['message_succes'] = 'Préférences enregistrées.';
            break;
        default:
            // Refuse explicitement toute commande autre que celles prises en charge ci-dessus.
            throw new InvalidArgumentException('Action non reconnue.');
    }
    try {
        $notificationsEnregistrees = notifierActionCaisseproReussie(
            'caissier',
            (int) $_SESSION['id'],
            $action,
            array_merge($contexteNotificationAvant, [
                'id_operation' => $action === 'creer_operation'
                    ? $idOperationCree
                    : (int) ($_POST['id_operation'] ?? 0)
            ])
        );
    } catch (Throwable $erreurNotification) {
        error_log(
            '[CaissePro] Notifications non enregistrées (caissier) : '
            . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
        );
        $notificationsEnregistrees = false;
    }
    if ($notificationsEnregistrees === false && isset($_SESSION['message_succes'])) {
        $_SESSION['message_succes'] .= ' Attention : une notification n’a pas pu être enregistrée.';
    }
} catch (Throwable $erreur) {
    // Keep business validation messages visible without exposing database or runtime errors.
    $erreurTechnique = $erreur instanceof PDOException
        || !($erreur instanceof InvalidArgumentException
            || $erreur instanceof RuntimeException
            || $erreur instanceof DomainException);
    if ($erreurTechnique) {
        error_log('[CaissePro] Échec du traitement caissier : ' . get_class($erreur) . ' - ' . $erreur->getMessage());
        $_SESSION['message_erreur'] = 'Une erreur technique est survenue. Veuillez réessayer.';
    } else {
        $_SESSION['message_erreur'] = $erreur->getMessage();
    }
    $ajaxHttpStatus = $erreurTechnique ? 500 : 422;
    if ($ajaxTransfert && $erreur instanceof DomainException) {
        $ajaxHttpStatus = 403;
    } elseif ($ajaxTransfert && stripos($erreur->getMessage(), 'solde') !== false) {
        $ajaxHttpStatus = 409;
    }
    // Préserve les champs de l'opération saisie afin de faciliter la correction après une erreur.
    if ($action === 'creer_operation') {
        $_SESSION['caissier_operation_form'] = array_intersect_key(
            $_POST,
            array_flip(['motif', 'montant', 'id_caisse', 'id_categorie'])
        );
    }
}
if ($ajaxTransfert) {
    $message = $_SESSION['message_succes'] ?? $_SESSION['message_erreur'] ?? 'La demande de transfert n’a pas pu être traitée.';
    $succes = isset($_SESSION['message_succes']);
    unset($_SESSION['message_succes'], $_SESSION['message_erreur']);
    http_response_code($succes ? 200 : ($ajaxHttpStatus ?? 422));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $succes, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Supprime toute ancre éventuelle avant la redirection HTTP finale.
$destination = preg_replace('/#.*$/', '', $destinationRetour);
header('Location: ' . $destination);
exit;