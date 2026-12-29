<?php

// Empêche tout traitement sauf celui déclenché par un formulaire POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

// Prépare une destination locale conservant la page et ses paramètres actuels.
$scriptRetour = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
if (!is_string($scriptRetour) || $scriptRetour === '' || $scriptRetour[0] !== '/' || strncmp($scriptRetour, '//', 2) === 0 || preg_match('/[\r\n]/', $scriptRetour)) {
    $scriptRetour = 'index.php';
}
$destinationRetour = $scriptRetour;
// Ajoute les paramètres de requête à la destination de retour lorsqu'ils sont sûrs.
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

// Vérifie le jeton CSRF propre aux actions du responsable.
if (!isset($_POST['csrf_token']) || !verifierCsrfTokenResponsable($_POST['csrf_token'])) {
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

repondreApiNotificationsAjax('responsable', (int) $_SESSION['id']);

// Identifie la commande métier demandée.

// Centre les traitements métier et convertit leurs exceptions en messages de session.
$idOperationCree = 0;
$idCategorieCree = 0;
$contexteNotificationAvant = [];
try {
    $contexteNotificationAvant = caisseproCapturerContexteActionNotification($action, $_POST);
} catch (Throwable $erreurNotification) {
    error_log(
        '[CaissePro] Contexte de notification indisponible (responsable) : '
        . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
    );
}
try {
    // Sélectionne la fonction correspondant à chaque action du responsable.
    switch ($action) {
        case 'creer_operation':
            // Crée une opération liée à la caisse et à la catégorie choisies.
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
        case 'valider_operation':
            // Autorise une opération appartenant au périmètre du responsable connecté.
            validerOperationResponsable((int) $_SESSION['id'], (int) ($_POST['id_operation'] ?? 0));
            $_SESSION['message_succes'] = 'Opération validée avec succès.';
            break;
        case 'rejeter_operation':
            // Rejette une opération appartenant au périmètre du responsable connecté.
            rejeterOperationResponsable((int) $_SESSION['id'], (int) ($_POST['id_operation'] ?? 0));
            $_SESSION['message_succes'] = 'Opération rejetée avec succès.';
            break;
        case 'modifier_profil':
            // Met à jour les informations personnelles du responsable connecté.
            modifierProfilResponsable(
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
            modifierMotDePasseResponsable(
                (int) $_SESSION['id'],
                $_POST['mdp_actuel'] ?? '',
                $_POST['mdp_nouveau'] ?? ''
            );
            $_SESSION['message_succes'] = 'Mot de passe modifié avec succès.';
            break;
        case 'creer_categorie':
            // Ajoute une catégorie disponible pour les opérations du responsable.
            $idCategorieCree = creerCategorieResponsable($_POST['libelle'] ?? '', $_POST['type_flux'] ?? '');
            $_SESSION['message_succes'] = 'Catégorie créée avec succès.';
            break;
        case 'modifier_categorie':
            // Modifie une catégorie existante avec le nouveau libellé et type de flux.
            modifierCategorieResponsable(
                (int) ($_POST['id_categorie'] ?? 0),
                $_POST['libelle'] ?? '',
                $_POST['type_flux'] ?? ''
            );
            $_SESSION['message_succes'] = 'Catégorie modifiée avec succès.';
            break;
        case 'modifier_preferences':
            // Charge les préférences actuelles pour conserver les options absentes du formulaire.
            $preferencesActuelles = obtenirPreferencesResponsable((int) $_SESSION['id']);
            $notificationsPostees = $_POST['notifications'] ?? [];
            if (!is_array($notificationsPostees)) {
                throw new InvalidArgumentException('Les préférences de notification sont invalides.');
            }
            if (isset($_POST['notif_fields_present'])) {
                $notificationsEnregistrees = [];
                foreach (caisseproTypesPreferencesNotification('responsable') as $type => $valeurParDefaut) {
                    $notificationsEnregistrees[$type] = isset($notificationsPostees[$type]) ? 1 : 0;
                }
            } else {
                $notificationsEnregistrees = $preferencesActuelles['notifications'];
            }
            $notifAttente = (int) $notificationsEnregistrees['operation_soumise'] === 1;
            $notifNegatif = (int) $notificationsEnregistrees['solde_negatif'] === 1;
            modifierPreferencesResponsable(
                (int) $_SESSION['id'],
                $_POST['format_date'] ?? $preferencesActuelles['format_date'],
                $notifAttente,
                $notifNegatif,
                $notificationsEnregistrees
            );
            $_SESSION['message_succes'] = 'Préférences enregistrées.';
            break;
        default:
            // Rejette toute action non prise en charge par le routeur métier.
            throw new InvalidArgumentException('Action non reconnue.');
    }
    try {
        $notificationsEnregistrees = notifierActionCaisseproReussie(
            'responsable',
            (int) $_SESSION['id'],
            $action,
            array_merge($contexteNotificationAvant, [
                'id_operation' => $action === 'creer_operation'
                    ? $idOperationCree
                    : (int) ($_POST['id_operation'] ?? 0),
                'id_categorie' => (int) ($_POST['id_categorie'] ?? 0),
                'id_categorie_creee' => $idCategorieCree
            ])
        );
    } catch (Throwable $erreurNotification) {
        error_log(
            '[CaissePro] Notifications non enregistrées (responsable) : '
            . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
        );
        $notificationsEnregistrees = false;
    }
    if (!$notificationsEnregistrees && isset($_SESSION['message_succes'])) {
        $_SESSION['message_succes'] .= ' Attention : une notification n’a pas pu être enregistrée.';
    }
} catch (Throwable $erreur) {
    // Keep business validation messages visible without exposing database or runtime errors.
    $erreurTechnique = $erreur instanceof PDOException
        || !($erreur instanceof InvalidArgumentException
            || $erreur instanceof RuntimeException
            || $erreur instanceof DomainException);
    if ($erreurTechnique) {
        error_log('[CaissePro] Échec du traitement responsable : ' . get_class($erreur) . ' - ' . $erreur->getMessage());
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
    // Préserve les champs saisis afin d'éviter une nouvelle saisie complète après une erreur.
    if ($action === 'creer_operation') {
        $_SESSION['responsable_operation_form'] = array_intersect_key(
            $_POST,
            array_flip(['motif', 'montant', 'id_caisse', 'id_categorie'])
        );
    }
    if ($action === 'creer_categorie') {
        $_SESSION['responsable_categorie_form'] = array_intersect_key(
            $_POST,
            array_flip(['libelle', 'type_flux'])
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

$destination = preg_replace('/#.*$/', '', $destinationRetour);
header('Location: ' . $destination);
exit;
