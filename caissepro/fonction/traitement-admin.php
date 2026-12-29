<?php

// Centralise les traitements POST de l'espace administrateur.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    return;
}

$scriptRetour = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
if (!is_string($scriptRetour) || $scriptRetour === '' || $scriptRetour[0] !== '/' || strncmp($scriptRetour, '//', 2) === 0 || preg_match('/[\r\n]/', $scriptRetour)) {
    $scriptRetour = 'index.php';
}
$destinationRetour = $scriptRetour;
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

if (!isset($_POST['csrf_token']) || !verifierCsrfToken($_POST['csrf_token'])) {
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

repondreApiNotificationsAjax('administrateur', (int) $_SESSION['id']);

// Détermine les informations nécessaires à son éventuel affichage modal.
$messageSucces = '';
$modalErreur = '';
$idOperationCree = 0;
$idTransfertCree = 0;
$cleRequeteSuivante = null;
$idCaisseCree = 0;
$idCategorieCree = 0;
$idUtilisateurCree = 0;
unset($_SESSION['open_modal']);
unset($_SESSION['message_succes'], $_SESSION['message_erreur']);
// Associe chaque action affectant un élément à la modale qui doit rester ouverte en cas d'erreur.
if (isset($_POST['id_caisse']) && in_array($action, ['modifier_caisse', 'supprimer_caisse', 'desactiver_caisse', 'reactiver_caisse', 'affilier_utilisateur_caisse', 'supprimer_affiliation_caisse'], true)) {
    $modalErreur = $action === 'reactiver_caisse'
        ? 'detail-caisse-' . (int) $_POST['id_caisse']
        : 'modal-' . ($action === 'modifier_caisse' || $action === 'supprimer_caisse' || $action === 'desactiver_caisse' ? 'modifier-caisse-' : 'affilier-caisse-') . (int) $_POST['id_caisse'];
} elseif ($action === 'mettre_a_jour_affiliations_caissier') {
    $modalErreur = 'modal-affilier-caissier';
} elseif (isset($_POST['id_categorie']) && in_array($action, ['modifier_categorie', 'supprimer_categorie', 'desactiver_categorie', 'reactiver_categorie'], true)) {
    $modalErreur = 'modifier-categorie-' . (int) $_POST['id_categorie'];
} elseif (isset($_POST['id']) && in_array($action, ['modifier_utilisateur', 'supprimer_utilisateur', 'desactiver_utilisateur', 'reactiver_utilisateur'], true)) {
    $modalErreur = ($_POST['role'] ?? '') === 'administrateur'
        ? 'modifier-administrateur-' . (int) $_POST['id']
        : 'modifier-utilisateur-' . ($_POST['role'] ?? '') . '-' . (int) $_POST['id'];
} elseif ($action === 'creer_caisse') {
    $modalErreur = 'modal-creer-caisse';
} elseif ($action === 'creer_categorie') {
    $modalErreur = 'ajouter-categorie';
} elseif ($action === 'creer_utilisateur') {
    $modalErreur = ($_POST['role'] ?? '') === 'administrateur' ? 'ajouter-administrateur' : 'ajouter-utilisateur';
} elseif ($action === 'creer_operation') {
    $modalErreur = 'modal-operation';
}

// Capture les affiliations et valeurs antérieures nécessaires sans toucher à l’action métier.
$contexteNotificationAvant = [];
$cleContexteNotificationAvantRequise = caisseproCleContexteNotificationAvantRequise($action);
$contexteNotificationObligatoireIndisponible = false;
try {
    $contexteNotificationAvant = caisseproCapturerContexteActionNotification($action, $_POST);
} catch (Throwable $erreurNotification) {
    error_log(
        '[CaissePro] Contexte de notification indisponible (administrateur) : '
        . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
    );
    $contexteNotificationObligatoireIndisponible =
        $cleContexteNotificationAvantRequise !== null;
}

// Exécute les actions métier dans une transaction logique de formulaire administrateur.
try {
    if ($contexteNotificationObligatoireIndisponible
        || ($cleContexteNotificationAvantRequise !== null
            && empty($contexteNotificationAvant[$cleContexteNotificationAvantRequise]))) {
        throw new RuntimeException(
            'Action annulée : les informations nécessaires aux notifications n’ont pas pu être vérifiées. Veuillez réessayer.'
        );
    }

    // Oriente chaque commande vers la fonction métier appropriée.
    switch ($action) {
        case 'creer_caisse':
            $idCaisseCree = creerCaisse(
                $_POST['nom'] ?? '',
                (int) $_SESSION['id'],
                $_POST['id_caissier'] ?? null,
                $_POST['id_responsable'] ?? null
            );
            $messageSucces = 'Caisse créée avec succès.';
            break;

        case 'modifier_caisse':
            modifierCaisse(
                $_POST['id_caisse'] ?? 0,
                $_POST['nom'] ?? '',
                isset($_POST['affiliations_present']) ? ($_POST['id_caissier'] ?? []) : null,
                isset($_POST['affiliations_present']) ? ($_POST['id_responsable'] ?? []) : null
            );
            $messageSucces = 'Caisse modifiée avec succès.';
            break;

        case 'supprimer_caisse':
            supprimerCaisse($_POST['id_caisse'] ?? 0);
            $messageSucces = 'Caisse supprimée définitivement.';
            break;

        case 'desactiver_caisse':
            desactiverCaisse($_POST['id_caisse'] ?? 0);
            $messageSucces = 'Caisse désactivée. Son historique est conservé.';
            break;

        case 'reactiver_caisse':
            reactiverCaisse($_POST['id_caisse'] ?? 0);
            $messageSucces = 'Caisse réactivée avec succès.';
            break;

        case 'affilier_utilisateur_caisse':
            ajouterAffiliationCaisse(
                $_POST['role'] ?? '',
                $_POST['id_caisse'] ?? 0,
                $_POST['id_utilisateur'] ?? 0
            );
            $messageSucces = 'Utilisateur affilié à la caisse avec succès.';
            break;

        case 'supprimer_affiliation_caisse':
            supprimerAffiliationCaisse(
                $_POST['role'] ?? '',
                $_POST['id_caisse'] ?? 0,
                $_POST['id_utilisateur'] ?? 0
            );
            $messageSucces = 'Affiliation supprimée avec succès.';
            break;

        case 'mettre_a_jour_affiliations_caissier':
            unset($_SESSION['affiliation_caissier_form']);
            mettreAJourAffiliationsCaissier(
                $_POST['id_caissier'] ?? 0,
                $_POST['id_caisses'] ?? []
            );
            $messageSucces = 'Les caisses attribuées au caissier ont été mises à jour.';
            break;

        case 'creer_categorie':
            $idCategorieCree = creerCategorie($_POST['libelle'] ?? '', $_POST['type_flux'] ?? '');
            $messageSucces = 'Catégorie créée avec succès.';
            break;

        case 'modifier_categorie':
            modifierCategorie($_POST['id_categorie'] ?? 0, $_POST['libelle'] ?? '', $_POST['type_flux'] ?? '');
            $messageSucces = 'Catégorie modifiée avec succès.';
            break;

        case 'supprimer_categorie':
            supprimerCategorie($_POST['id_categorie'] ?? 0);
            $messageSucces = 'Catégorie supprimée définitivement.';
            break;

        case 'desactiver_categorie':
            desactiverCategorie($_POST['id_categorie'] ?? 0);
            $messageSucces = 'Catégorie désactivée. Son historique est conservé.';
            break;

        case 'reactiver_categorie':
            reactiverCategorie($_POST['id_categorie'] ?? 0);
            $messageSucces = 'Catégorie réactivée avec succès.';
            break;

        case 'creer_utilisateur':
            $idUtilisateurCree = creerUtilisateur(
                $_POST['role'] ?? '',
                $_POST['nom'] ?? '',
                $_POST['prenom'] ?? '',
                $_POST['email'] ?? '',
                $_POST['mot_de_passe'] ?? '',
                $_POST['statut'] ?? 'Actif'
            );
            $messageSucces = 'Utilisateur créé avec succès.';
            break;

        case 'modifier_utilisateur':
            modifierUtilisateur(
                $_POST['role'] ?? '',
                $_POST['id'] ?? 0,
                $_POST['nom'] ?? '',
                $_POST['prenom'] ?? '',
                $_POST['email'] ?? '',
                $_POST['statut'] ?? 'Actif',
                $_POST['mot_de_passe'] ?? ''
            );
            $messageSucces = 'Utilisateur modifié avec succès.';
            break;

        case 'supprimer_utilisateur':
            supprimerUtilisateur($_POST['role'] ?? '', $_POST['id'] ?? 0);
            $messageSucces = 'Compte supprimé définitivement.';
            break;

        case 'desactiver_utilisateur':
            desactiverUtilisateur($_POST['role'] ?? '', $_POST['id'] ?? 0);
            $messageSucces = 'Compte désactivé. Les opérations associées sont conservées.';
            break;

        case 'reactiver_utilisateur':
            reactiverUtilisateur($_POST['role'] ?? '', $_POST['id'] ?? 0);
            $messageSucces = 'Compte réactivé avec succès.';
            break;

        case 'creer_operation':
            $idOperationCree = creerOperation(
                $_POST['motif'] ?? '',
                $_POST['montant'] ?? 0,
                $_POST['id_caisse'] ?? 0,
                $_POST['id_categorie'] ?? 0,
                $_POST['id_caisse_source'] ?? null
            );
            $messageSucces = 'Opération enregistrée avec succès.';
            unset($_SESSION['admin_operation_form']);
            break;

        case 'creer_transfert_caisse':
            $cleRequeteSuivante = bin2hex(random_bytes(32));
            $idTransfertCree = creerTransfertCaisse(
                $_POST['id_caisse_source'] ?? 0,
                $_POST['id_caisse_destination'] ?? 0,
                $_POST['montant'] ?? 0,
                $_POST['cle_requete'] ?? ''
            );
            $messageSucces = 'Demande de transfert enregistrée. Elle sera appliquée après validation.';
            unset($_SESSION['admin_transfert_form']);
            break;

        case 'valider_operation':
            validerOperation($_POST['id_operation'] ?? 0, (int) $_SESSION['id']);
            $messageSucces = 'Opération validée avec succès.';
            break;

        case 'rejeter_operation':
            rejeterOperation($_POST['id_operation'] ?? 0, (int) $_SESSION['id']);
            $messageSucces = 'Opération rejetée avec succès.';
            break;

        case 'modifier_profil':
            modifierProfilAdministrateur(
                (int) $_SESSION['id'],
                $_POST['nom'] ?? '',
                $_POST['prenom'] ?? '',
                $_POST['email'] ?? ''
            );
            $messageSucces = 'Profil modifié avec succès.';
            break;

        case 'modifier_mot_de_passe':
            verifierConfirmationMotDePasse(
                $_POST['mdp_nouveau'] ?? '',
                $_POST['mdp_confirmation'] ?? ''
            );
            modifierMotDePasseAdministrateur(
                (int) $_SESSION['id'],
                $_POST['mdp_actuel'] ?? '',
                $_POST['mdp_nouveau'] ?? ''
            );
            $messageSucces = 'Mot de passe modifié avec succès.';
            break;

        case 'modifier_preferences':
            $preferencesActuelles = obtenirPreferencesAdministrateur((int) $_SESSION['id']);
            $notificationsPostees = $_POST['notifications'] ?? [];
            if (!is_array($notificationsPostees)) {
                throw new InvalidArgumentException('Les préférences de notification sont invalides.');
            }
            if (isset($_POST['notif_fields_present'])) {
                $notificationsEnregistrees = [];
                foreach (caisseproTypesPreferencesNotification('administrateur') as $type => $valeurParDefaut) {
                    $notificationsEnregistrees[$type] = isset($notificationsPostees[$type]) ? 1 : 0;
                }
            } else {
                $notificationsEnregistrees = $preferencesActuelles['notifications'];
            }
            $notifAttente = (int) $notificationsEnregistrees['operation_soumise'] === 1;
            $notifNegatif = (int) $notificationsEnregistrees['solde_negatif'] === 1;
            modifierPreferencesAdministrateur(
                (int) $_SESSION['id'],
                $_POST['format_date'] ?? $preferencesActuelles['format_date'],
                $notifAttente,
                $notifNegatif,
                $notificationsEnregistrees
            );
            $messageSucces = 'Préférences enregistrées.';
            break;

        default:
            throw new InvalidArgumentException('Action non reconnue.');
    }

    try {
        $notificationsEnregistrees = notifierActionCaisseproReussie(
            'administrateur',
            (int) $_SESSION['id'],
            $action,
            array_merge($contexteNotificationAvant, [
                'id_operation' => $action === 'creer_operation'
                    ? $idOperationCree
                    : (int) ($_POST['id_operation'] ?? 0),
                'id_utilisateur_cible' => $action === 'creer_utilisateur'
                    ? $idUtilisateurCree
                    : (int) ($_POST['id'] ?? $_POST['id_utilisateur'] ?? $_POST['id_caissier'] ?? 0),
                'role_cible' => $action === 'mettre_a_jour_affiliations_caissier'
                    ? 'caissier'
                    : ($_POST['role'] ?? ''),
                'id_caisse' => (int) ($_POST['id_caisse'] ?? 0),
                'id_caisse_cree' => $idCaisseCree,
                'id_categorie' => (int) ($_POST['id_categorie'] ?? 0),
                'id_categorie_creee' => $idCategorieCree,
                'id_transfert' => $idTransfertCree
            ])
        );
    } catch (Throwable $erreurNotification) {
        error_log(
            '[CaissePro] Notifications non enregistrées (administrateur) : '
            . get_class($erreurNotification) . ' - ' . $erreurNotification->getMessage()
        );
        $notificationsEnregistrees = false;
    }
    if (!$notificationsEnregistrees) {
        $messageSucces .= ' Attention : une notification n’a pas pu être enregistrée.';
    }
    $_SESSION['message_succes'] = $messageSucces;
} catch (Throwable $erreur) {
    $erreurTechnique = $erreur instanceof PDOException
        || $erreur instanceof SchemaTransfertIncompatibleException
        || !($erreur instanceof InvalidArgumentException
            || $erreur instanceof RuntimeException
            || $erreur instanceof DomainException);
    if ($erreurTechnique) {
        error_log('[CaissePro] Échec du traitement administrateur : ' . get_class($erreur) . ' - ' . $erreur->getMessage());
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
    if ($action === 'mettre_a_jour_affiliations_caissier') {
        $_SESSION['affiliation_caissier_form'] = [
            'id_caissier' => $_POST['id_caissier'] ?? '',
            'id_caisses' => $_POST['id_caisses'] ?? []
        ];
    }
    if ($modalErreur !== '') {
        $_SESSION['open_modal'] = $modalErreur;
    }
    if ($action === 'creer_operation') {
        $_SESSION['admin_operation_form'] = array_intersect_key(
            $_POST,
            array_flip(['motif', 'montant', 'id_caisse', 'id_categorie', 'id_caisse_source'])
        );
    }
    if ($action === 'creer_transfert_caisse') {
        $_SESSION['admin_transfert_form'] = array_intersect_key(
            $_POST,
            array_flip(['id_caisse_source', 'id_caisse_destination', 'montant'])
        );
    }
}
if ($ajaxTransfert) {
    $message = $_SESSION['message_succes'] ?? $_SESSION['message_erreur'] ?? 'La demande de transfert n’a pas pu être traitée.';
    $succes = isset($_SESSION['message_succes']);
    unset($_SESSION['message_succes'], $_SESSION['message_erreur']);
    http_response_code($succes ? 200 : ($ajaxHttpStatus ?? 422));
    header('Content-Type: application/json; charset=utf-8');
    $reponse = ['success' => $succes, 'message' => $message];
    if ($succes && $cleRequeteSuivante !== null) {
        $reponse['cle_requete_suivante'] = $cleRequeteSuivante;
    }
    echo json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$destination = $destinationRetour;
if (!empty($_SESSION['open_modal'])) {
    $destination = preg_replace('/#.*$/', '', $destination) . '#' . $_SESSION['open_modal'];
} else {
    $destination = preg_replace('/#.*$/', '', $destination);
}
header('Location: ' . $destination);
exit;
