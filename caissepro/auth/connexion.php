
<?php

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
    } elseif (isset($_SESSION['login_attempts'])
        && (int) $_SESSION['login_attempts']['count'] >= 5
        && time() - (int) $_SESSION['login_attempts']['time'] < 900) {
        $erreur_msg = 'Trop de tentatives. Réessayez dans quelques minutes.';
    } elseif (!empty($_POST['email']) && !empty($_POST['password'])) {

        // Normalise les identifiants saisis avant leur recherche dans les profils.
        $user_email = trim($_POST['email']);
        $user_password = $_POST['password'];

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
                $erreur_msg = "Votre compte est inactif. Veuillez contacter l'administrateur.";
            }

        } else {
            $erreur_msg = "Email ou mot de passe incorrect !";
            $_SESSION['login_attempts'] = [
                'count' => (int) ($_SESSION['login_attempts']['count'] ?? 0) + 1,
                'time' => time(),
            ];
        }

    } else {
        $erreur_msg = "Veuillez remplir tous les champs !";
    }
}
