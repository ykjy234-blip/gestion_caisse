
<?php

function initialiserTentativesConnexion() {
    global $connexion;

    $connexion->exec(
        "CREATE TABLE IF NOT EXISTS login_attempts (
            scope VARCHAR(10) NOT NULL,
            identifier VARCHAR(255) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
            first_attempt_at DATETIME NOT NULL,
            last_attempt_at DATETIME NOT NULL,
            locked_until DATETIME NULL,
            PRIMARY KEY (scope, identifier, ip_address),
            KEY idx_login_attempts_last_attempt (last_attempt_at)
         ) ENGINE=InnoDB"
    );
}

function normaliserIdentifiantConnexion($email) {
    return mb_substr(mb_strtolower(trim((string) $email), 'UTF-8'), 0, 255, 'UTF-8');
}

function obtenirIpConnexion() {
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

function obtenirEtatTentativesConnexion($email, $ip) {
    global $connexion;

    $connexion->exec(
        "DELETE FROM login_attempts
         WHERE last_attempt_at < " . $connexion->quote(date('Y-m-d H:i:s', time() - 900))
    );

    $req = $connexion->prepare(
        "SELECT scope, failed_attempts, locked_until
         FROM login_attempts
         WHERE (scope = 'email_ip' AND identifier = ? AND ip_address = ?)
            OR (scope = 'ip' AND identifier = '' AND ip_address = ?)"
    );
    $req->execute([$email, $ip, $ip]);

    $etat = [
        'email_ip' => ['failed' => 0, 'locked' => false],
        'ip' => ['failed' => 0, 'locked' => false]
    ];
    $maintenant = time();
    foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $scope = $ligne['scope'];
        if (!isset($etat[$scope])) {
            continue;
        }
        $etat[$scope]['failed'] = (int) $ligne['failed_attempts'];
        $etat[$scope]['locked'] = !empty($ligne['locked_until'])
            && strtotime($ligne['locked_until']) > $maintenant;
    }

    return $etat;
}

function enregistrerEchecConnexion($email, $ip) {
    global $connexion;

    $maintenant = date('Y-m-d H:i:s');
    $debutFenetre = date('Y-m-d H:i:s', time() - 900);
    $connexion->beginTransaction();
    try {
        $reqInsertion = $connexion->prepare(
            "INSERT IGNORE INTO login_attempts
                (scope, identifier, ip_address, failed_attempts, first_attempt_at, last_attempt_at)
             VALUES (?, ?, ?, 0, ?, ?)"
        );
        $reqInsertion->execute(['email_ip', $email, $ip, $maintenant, $maintenant]);
        $reqInsertion->execute(['ip', '', $ip, $maintenant, $maintenant]);

        $reqLecture = $connexion->prepare(
            "SELECT failed_attempts, first_attempt_at, last_attempt_at, locked_until
             FROM login_attempts
             WHERE scope = ? AND identifier = ? AND ip_address = ?
             FOR UPDATE"
        );
        $reqMiseAJour = $connexion->prepare(
            "UPDATE login_attempts
             SET failed_attempts = ?, first_attempt_at = ?, last_attempt_at = ?, locked_until = ?
             WHERE scope = ? AND identifier = ? AND ip_address = ?"
        );

        foreach ([['email_ip', $email], ['ip', '']] as $cle) {
            $reqLecture->execute([$cle[0], $cle[1], $ip]);
            $ligne = $reqLecture->fetch(PDO::FETCH_ASSOC);
            $echecs = (int) $ligne['failed_attempts'];
            $nouvelleFenetre = strtotime($ligne['last_attempt_at']) < strtotime($debutFenetre);
            if ($nouvelleFenetre) {
                $echecs = 1;
            } else {
                $echecs++;
            }
            $reqMiseAJour->execute([
                $echecs,
                $nouvelleFenetre ? $maintenant : $ligne['first_attempt_at'],
                $maintenant,
                $nouvelleFenetre ? null : $ligne['locked_until'],
                $cle[0],
                $cle[1],
                $ip
            ]);
        }
        $connexion->commit();
    } catch (Throwable $erreur) {
        if ($connexion->inTransaction()) {
            $connexion->rollBack();
        }
        throw $erreur;
    }

    $verrouillage = date('Y-m-d H:i:s', time() + 900);
    $reqVerrouillage = $connexion->prepare(
        "UPDATE login_attempts
         SET locked_until = ?
         WHERE scope = 'email_ip' AND identifier = ? AND ip_address = ?
           AND failed_attempts >= 5"
    );
    $reqVerrouillage->execute([$verrouillage, $email, $ip]);

    $reqVerrouillage = $connexion->prepare(
        "UPDATE login_attempts
         SET locked_until = ?
         WHERE scope = 'ip' AND identifier = '' AND ip_address = ?
           AND failed_attempts >= 50"
    );
    $reqVerrouillage->execute([$verrouillage, $ip]);

    return obtenirEtatTentativesConnexion($email, $ip);
}

function reinitialiserTentativesConnexion($email, $ip) {
    global $connexion;

    $req = $connexion->prepare(
        "DELETE FROM login_attempts
         WHERE scope = 'email_ip' AND identifier = ? AND ip_address = ?"
    );
    $req->execute([$email, $ip]);
}

initialiserTentativesConnexion();

// Consomme une notification d'expiration uniquement lors de son affichage sur la connexion.
if (isset($_SESSION['session_expired_message'])) {
    $erreur_msg = $_SESSION['session_expired_message'];
    unset($_SESSION['session_expired_message']);
}
if (isset($_SESSION['message_erreur'])) {
    if (!isset($erreur_msg)) {
        $erreur_msg = $_SESSION['message_erreur'];
    }
    unset($_SESSION['message_erreur']);
}

// Redirige immédiatement les utilisateurs déjà authentifiés vers leur tableau de bord.
if (isset($_SESSION['auth']) && $_SESSION['auth'] === true) {

    $pages = [
        'administrateur' => caisseproUrl('pages/admin/index.php'),
        'caissier'       => caisseproUrl('pages/caissier/index.php'),
        'responsable'    => caisseproUrl('pages/responsable/index.php')
    ];

    $roleConnecte = $_SESSION['role'] ?? '';
    if (isset($pages[$roleConnecte])) {
        header('Location: ' . $pages[$roleConnecte]);
        exit;
    }
}

// Traite uniquement une soumission de formulaire portant l'action de connexion.
if (isset($_POST['valider'])) {
    // Valide le jeton CSRF pour empêcher les soumissions provenant d'une autre session.
    $jetonSoumis = $_POST['csrf_token'] ?? null;
    if (!is_string($jetonSoumis)
        || empty($_SESSION['login_csrf_token'])
        || !hash_equals($_SESSION['login_csrf_token'], $jetonSoumis)) {
        $erreur_msg = 'La session du formulaire a expiré. Veuillez réessayer.';
    } elseif (!empty($_POST['email']) && !empty($_POST['password'])) {

        // Normalise les identifiants saisis avant leur recherche dans les profils.
        $user_email = normaliserIdentifiantConnexion($_POST['email']);
        $user_password = $_POST['password'];
        $ipConnexion = obtenirIpConnexion();
        $etatTentatives = obtenirEtatTentativesConnexion($user_email, $ipConnexion);

        if ($etatTentatives['email_ip']['locked'] || $etatTentatives['ip']['locked']) {
            $erreur_msg = 'Trop de tentatives. Réessayez dans quelques minutes.';
        } else {
            $niveauRalentissement = max(
                $etatTentatives['email_ip']['failed'] - 3,
                intdiv($etatTentatives['ip']['failed'], 10) - 2
            );
            if ($niveauRalentissement >= 0) {
                $delai = min(2 ** $niveauRalentissement, 8);
                sleep($delai);
            }

            // Définit les destinations accessibles pour chacun des trois rôles.
            $profils = [
                'administrateur' => caisseproUrl('pages/admin/index.php'),
                'caissier'       => caisseproUrl('pages/caissier/index.php'),
                'responsable'    => caisseproUrl('pages/responsable/index.php')
            ];
            $clesPrimaires = [
                'administrateur' => 'id_admin',
                'caissier'       => 'id_caissier',
                'responsable'    => 'id_responsable'
            ];

            $utilisateur = null;
            $role = null;

            // Recherche l'utilisateur successivement dans chaque table correspondant à un rôle.
            foreach ($profils as $table => $page) {

                $req = $connexion->prepare(
                    "SELECT * FROM `$table` WHERE LOWER(email) = LOWER(?)"
                );

                $req->execute([$user_email]);

                $resultat = $req->fetch(PDO::FETCH_ASSOC);

                if ($resultat) {
                    $utilisateur = $resultat;
                    $role = $table;
                    break;
                }
            }

            // Vérifie le mot de passe puis l'état du compte avant de créer la session.
            if ($utilisateur && password_verify(
                $user_password,
                $utilisateur['mot_de_passe']
            )) {

                $etatUtilisateur = mb_strtolower(trim((string) ($utilisateur['etat'] ?? 'actif')));
                if ($utilisateur['statut'] === 'Actif'
                    && in_array($etatUtilisateur, ['actif', 'active', 'activé', 'activée'], true)) {

                    session_regenerate_id(true);
                    unset($_SESSION['login_attempts']);
                    unset($_SESSION['login_csrf_token']);
                    unset($_SESSION['session_expired_message']);
                    unset($_SESSION['caissepro_compte_desactive_jusqua']);
                    unset($_SESSION['caissepro_compte_desactive_url']);
                    unset($_SESSION['caissepro_compte_desactive_base_url']);

                    $_SESSION['auth']   = true;
                    $_SESSION['id']     = (int) $utilisateur[$clesPrimaires[$role]];
                    $_SESSION['user_id'] = (int) $utilisateur[$clesPrimaires[$role]];
                    $_SESSION['nom']    = $utilisateur['nom'];
                    $_SESSION['prenom'] = $utilisateur['prenom'];
                    $_SESSION['email']  = $utilisateur['email'];
                    $_SESSION['role']   = $role;
                    $_SESSION['must_change_password'] = array_key_exists('must_change_password', $utilisateur)
                        && (int) $utilisateur['must_change_password'] === 1;
                    $_SESSION['session_started_at'] = time();
                    $_SESSION['last_activity'] = time();
                    reinitialiserTentativesConnexion($user_email, $ipConnexion);

                    if (password_needs_rehash($utilisateur['mot_de_passe'], PASSWORD_DEFAULT)) {
                        $nouveauHash = password_hash($user_password, PASSWORD_DEFAULT);
                        $cle = $clesPrimaires[$role];
                        $req = $connexion->prepare(
                            "UPDATE `$role` SET mot_de_passe = ? WHERE `$cle` = ?"
                        );
                        $req->execute([$nouveauHash, (int) $utilisateur[$cle]]);
                    }

                    header('Location: ' . $profils[$role]);
                    exit;

                } else {
                    enregistrerEchecConnexion($user_email, $ipConnexion);
                    $erreur_msg = 'Votre compte est inactif. Veuillez contacter votre administrateur.';
                }

            } else {
                enregistrerEchecConnexion($user_email, $ipConnexion);
                $erreur_msg = 'Email ou mot de passe incorrect.';
            }
        }

    } else {
        $erreur_msg = "Veuillez remplir tous les champs !";
    }
}
