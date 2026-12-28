<?php
$caissiers = obtenirCaissiers('tous');
$responsables = obtenirResponsables('tous');
$administrateurs = obtenirAdministrateurs('tous');
$statistiquesOperations = obtenirStatistiquesOperationsUtilisateurs();
$utilisateurs = array_merge(
    array_map(function ($u) { $u['role'] = 'caissier'; return $u; }, $caissiers),
    array_map(function ($u) { $u['role'] = 'responsable'; return $u; }, $responsables)
);
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-users" aria-hidden="true"></i> Utilisateurs</h2>
    <p class="pp">Comptes utilisateurs et administrateurs</p>
  </div>
  <a class="lien-dashboard-op lien-nouvel-utilisateur" href="#ajouter-utilisateur"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Nouvel utilisateur</a>
  <a class="lien-dashboard-op lien-nouvel-administrateur" href="#ajouter-administrateur"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Nouvel administrateur</a>
</div>
<div class="onglets">
  <a class="onglet onglet-users" href="#utilisateurs"><i class="fa-solid fa-users" aria-hidden="true"></i> Utilisateurs (<?= count($utilisateurs) ?>)</a>
  <a class="onglet onglet-admins" href="#administrateurs"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Administrateurs (<?= count($administrateurs) ?>)</a>
</div>
<section class="liste-utilisateurs" id="utilisateurs">
  <table class="table-utilisateurs">
    <tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Accès</th><th>Opérations saisies</th><th>Actions</th></tr>
    <?php if (!$utilisateurs): ?>
      <tr><td colspan="6">Aucun utilisateur enregistré.</td></tr>
    <?php else: ?>
      <?php foreach ($utilisateurs as $utilisateur):
        $cle = $utilisateur['role'] === 'caissier' ? 'id_caissier' : 'id_responsable';
        $id = (int) $utilisateur[$cle];
        $nombre = $statistiquesOperations['saisies'][$utilisateur['role']][$id] ?? 0;
        $initiales = mb_strtoupper(mb_substr($utilisateur['prenom'], 0, 1) . mb_substr($utilisateur['nom'], 0, 1));
        $accesActif = etatGestionActif($utilisateur['etat']) && $utilisateur['statut'] === 'Actif';
        $libelleAcces = $accesActif ? $utilisateur['statut'] : 'Inactif';
      ?>
        <tr>
          <td><div class="avatar-nom"><span class="avatar"><?= htmlspecialchars($initiales) ?></span><strong><?= htmlspecialchars(trim($utilisateur['prenom'] . ' ' . $utilisateur['nom'])) ?></strong></div></td>
          <td><?= htmlspecialchars($utilisateur['email']) ?></td>
          <td><?= $utilisateur['role'] === 'caissier' ? 'Caissier' : 'Responsable' ?></td>
          <td><span class="badge <?= $accesActif ? 'badge-validee' : 'badge-rejete' ?>"><?= htmlspecialchars($libelleAcces) ?></span></td>
          <td><?= (int) $nombre ?></td>
          <td><a class="btn-modifier" href="#modifier-utilisateur-<?= $utilisateur['role'] ?>-<?= $id ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> Modifier</a></td>
        </tr>
      <?php endforeach; ?>
    <?php endif; ?>
  </table>
</section>
  <div class="modal-fond" id="ajouter-utilisateur" role="dialog" aria-modal="true" aria-labelledby="titre-ajout-user">
    <a class="modal-arriere" href="#utilisateurs" aria-label="Fermer"></a>
    <form class="modal-carte" method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
      <input type="hidden" name="action" value="creer_utilisateur">
      <div class="modal-entete"><div><h3 class="modal-titre" id="titre-ajout-user"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Nouvel utilisateur</h3><p class="modal-sous-titre">Réservé aux administrateurs.</p></div><a class="modal-fermer" href="#utilisateurs" aria-label="Fermer">&times;</a></div>
      <div class="param-ligne"><div class="champ-param"><label for="ajout-prenom">Prénom</label><input type="text" id="ajout-prenom" name="prenom" required /></div><div class="champ-param"><label for="ajout-nom">Nom</label><input type="text" id="ajout-nom" name="nom" required /></div></div>
      <div class="champ-param"><label for="ajout-email">Email</label><input type="email" id="ajout-email" name="email" required /></div>
      <div class="param-ligne"><div class="champ-param"><label for="ajout-role">Rôle</label><select id="ajout-role" name="role"><option value="caissier">Caissier</option><option value="responsable">Responsable</option></select></div><div class="champ-param"><label for="ajout-statut">Statut</label><select id="ajout-statut" name="statut"><option value="Actif">Actif</option><option value="Inactif">Inactif</option></select></div></div>
      <div class="champ-param"><label for="ajout-mdp">Mot de passe temporaire</label><div class="champ-password"><input type="password" id="ajout-mdp" name="mot_de_passe" minlength="12" required /><span class="icone-password" data-password-toggle role="button" tabindex="0"><i class="fa-solid fa-eye"></i></span></div></div>
      <div class="modal-pied"><a class="btn-modifier" href="#utilisateurs">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Créer l’utilisateur</button></div>
    </form>
  </div>

<?php foreach ($utilisateurs as $utilisateur):
  $role = $utilisateur['role'];
  $cle = $role === 'caissier' ? 'id_caissier' : 'id_responsable';
  $id = (int) $utilisateur[$cle];
  $nombre = $statistiquesOperations['saisies'][$role][$id] ?? 0;
  $aDesOperations = ($statistiquesOperations['associees'][$role][$id] ?? 0) > 0;
  $accesActif = etatGestionActif($utilisateur['etat']) && $utilisateur['statut'] === 'Actif';
?>
  <div class="modal-fond" id="modifier-utilisateur-<?= $role ?>-<?= $id ?>" role="dialog" aria-modal="true" aria-labelledby="titre-modif-user-<?= $role ?>-<?= $id ?>">
    <a class="modal-arriere" href="#utilisateurs" aria-label="Fermer"></a>
    <form class="modal-carte" method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
      <input type="hidden" name="action" value="modifier_utilisateur">
      <input type="hidden" name="role" value="<?= $role ?>">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-entete"><div><h3 class="modal-titre" id="titre-modif-user-<?= $role ?>-<?= $id ?>"><i class="fa-solid fa-user-pen" aria-hidden="true"></i> Modifier l’utilisateur</h3><p class="modal-sous-titre"><?= htmlspecialchars(trim($utilisateur['prenom'] . ' ' . $utilisateur['nom'])) ?> · <?= ucfirst($role) ?></p></div><a class="modal-fermer" href="#utilisateurs" aria-label="Fermer">&times;</a></div>
      <div class="modal-stats"><div class="modal-stat"><span class="modal-stat-label">Opérations saisies</span><span class="modal-stat-valeur"><?= (int) $nombre ?></span></div><div class="modal-stat"><span class="modal-stat-label">Accès</span><span class="badge <?= $accesActif ? 'badge-validee' : 'badge-rejete' ?>"><?= $accesActif ? 'Actif' : 'Inactif' ?></span></div></div>
      <div class="param-ligne"><div class="champ-param"><label for="modif-<?= $role ?>-prenom-<?= $id ?>">Prénom</label><input type="text" id="modif-<?= $role ?>-prenom-<?= $id ?>" name="prenom" value="<?= htmlspecialchars($utilisateur['prenom']) ?>" required /></div><div class="champ-param"><label for="modif-<?= $role ?>-nom-<?= $id ?>">Nom</label><input type="text" id="modif-<?= $role ?>-nom-<?= $id ?>" name="nom" value="<?= htmlspecialchars($utilisateur['nom']) ?>" required /></div></div>
      <div class="champ-param"><label for="modif-<?= $role ?>-email-<?= $id ?>">Email</label><input type="email" id="modif-<?= $role ?>-email-<?= $id ?>" name="email" value="<?= htmlspecialchars($utilisateur['email']) ?>" required /></div>
      <div class="champ-param"><label for="modif-<?= $role ?>-statut-<?= $id ?>">Statut</label><select id="modif-<?= $role ?>-statut-<?= $id ?>" name="statut"><option value="Actif" <?= $utilisateur['statut'] === 'Actif' ? 'selected' : '' ?>>Actif</option><option value="Inactif" <?= $utilisateur['statut'] === 'Inactif' ? 'selected' : '' ?>>Inactif</option></select></div>
      <div class="champ-param"><label for="modif-<?= $role ?>-mdp-<?= $id ?>">Nouveau mot de passe</label><input type="password" id="modif-<?= $role ?>-mdp-<?= $id ?>" name="mot_de_passe" autocomplete="new-password" minlength="12" /><p class="champ-note">Laissez vide pour conserver le mot de passe actuel.</p></div>
          <div class="modal-pied">
            <?php if (!($role === 'administrateur' && $id === (int) $_SESSION['id'])): ?>
              <?php if (etatGestionActif($utilisateur['etat'])): ?>
                <?php if ($aDesOperations): ?>
                  <p class="modal-note">Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver ; les opérations seront conservées.</p>
                  <button type="submit" name="action" value="desactiver_utilisateur" class="btn-supprimer"><i class="fa-solid fa-ban" aria-hidden="true"></i> Désactiver</button>
                <?php else: ?>
                  <button type="submit" name="action" value="supprimer_utilisateur" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
                <?php endif; ?>
              <?php else: ?>
                <?php if ($aDesOperations): ?>
                  <p class="modal-note">Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver ; les opérations seront conservées.</p>
                <?php else: ?>
                  <button type="submit" name="action" value="supprimer_utilisateur" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
                <?php endif; ?>
                <button type="submit" name="action" value="reactiver_utilisateur" class="btn-enregistrer"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Réactiver</button>
              <?php endif; ?>
            <?php endif; ?>
            <a class="btn-modifier" href="#utilisateurs">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
          </div>
    </form>
  </div>
<?php endforeach; ?>

<section class="liste-utilisateurs liste-administrateurs" id="administrateurs">
  <table class="table-utilisateurs">
    <tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Accès</th><th>Opérations saisies</th><th>Actions</th></tr>
    <?php if (!$administrateurs): ?>
      <tr><td colspan="6">Aucun administrateur enregistré.</td></tr>
    <?php else: ?>
      <?php foreach ($administrateurs as $administrateur):
        $id = (int) $administrateur['id_admin'];
        $nombre = $statistiquesOperations['saisies']['administrateur'][$id] ?? 0;
        $initiales = mb_strtoupper(mb_substr($administrateur['prenom'], 0, 1) . mb_substr($administrateur['nom'], 0, 1));
        $accesActif = etatGestionActif($administrateur['etat']) && $administrateur['statut'] === 'Actif';
        $libelleAcces = $accesActif ? $administrateur['statut'] : 'Inactif';
      ?>
        <tr><td><div class="avatar-nom"><span class="avatar"><?= htmlspecialchars($initiales) ?></span><strong><?= htmlspecialchars(trim($administrateur['prenom'] . ' ' . $administrateur['nom'])) ?></strong></div></td><td><?= htmlspecialchars($administrateur['email']) ?></td><td>Administrateur</td><td><span class="badge <?= $accesActif ? 'badge-validee' : 'badge-rejete' ?>"><?= htmlspecialchars($libelleAcces) ?></span></td><td><?= $nombre ?></td><td><a class="btn-modifier" href="#modifier-administrateur-<?= $id ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> Modifier</a></td></tr>
      <?php endforeach; ?>
    <?php endif; ?>
  </table>
</section>

<div class="modal-fond" id="ajouter-administrateur" role="dialog" aria-modal="true" aria-labelledby="titre-ajout-admin">
  <a class="modal-arriere" href="#administrateurs" aria-label="Fermer"></a>
  <form class="modal-carte" method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>"><input type="hidden" name="action" value="creer_utilisateur"><input type="hidden" name="role" value="administrateur">
    <div class="modal-entete"><div><h3 class="modal-titre" id="titre-ajout-admin"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Nouvel administrateur</h3><p class="modal-sous-titre">Créer un compte administrateur.</p></div><a class="modal-fermer" href="#administrateurs" aria-label="Fermer">&times;</a></div>
    <div class="param-ligne"><div class="champ-param"><label for="admin-prenom">Prénom</label><input type="text" id="admin-prenom" name="prenom" required /></div><div class="champ-param"><label for="admin-nom">Nom</label><input type="text" id="admin-nom" name="nom" required /></div></div>
    <div class="champ-param"><label for="admin-email">Email</label><input type="email" id="admin-email" name="email" required /></div>
    <div class="param-ligne"><div class="champ-param"><label for="admin-statut">Statut</label><select id="admin-statut" name="statut"><option value="Actif">Actif</option><option value="Inactif">Inactif</option></select></div><div class="champ-param"><label for="admin-mdp">Mot de passe temporaire</label><input type="password" id="admin-mdp" name="mot_de_passe" minlength="12" required /></div></div>
    <div class="modal-pied"><a class="btn-modifier" href="#administrateurs">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Créer l’administrateur</button></div>
  </form>
</div>

<?php foreach ($administrateurs as $administrateur):
  $id = (int) $administrateur['id_admin'];
  $aDesOperations = ($statistiquesOperations['associees']['administrateur'][$id] ?? 0) > 0;
?>
  <div class="modal-fond" id="modifier-administrateur-<?= $id ?>" role="dialog" aria-modal="true" aria-labelledby="titre-modif-admin-<?= $id ?>">
    <a class="modal-arriere" href="#administrateurs" aria-label="Fermer"></a>
    <form class="modal-carte" method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>"><input type="hidden" name="action" value="modifier_utilisateur"><input type="hidden" name="role" value="administrateur"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-entete"><div><h3 class="modal-titre" id="titre-modif-admin-<?= $id ?>"><i class="fa-solid fa-user-pen" aria-hidden="true"></i> Modifier l’administrateur</h3><p class="modal-sous-titre"><?= htmlspecialchars(trim($administrateur['prenom'] . ' ' . $administrateur['nom'])) ?></p></div><a class="modal-fermer" href="#administrateurs" aria-label="Fermer">&times;</a></div>
      <div class="param-ligne"><div class="champ-param"><label for="admin-mod-prenom-<?= $id ?>">Prénom</label><input type="text" id="admin-mod-prenom-<?= $id ?>" name="prenom" value="<?= htmlspecialchars($administrateur['prenom']) ?>" required /></div><div class="champ-param"><label for="admin-mod-nom-<?= $id ?>">Nom</label><input type="text" id="admin-mod-nom-<?= $id ?>" name="nom" value="<?= htmlspecialchars($administrateur['nom']) ?>" required /></div></div>
      <div class="champ-param"><label for="admin-mod-email-<?= $id ?>">Email</label><input type="email" id="admin-mod-email-<?= $id ?>" name="email" value="<?= htmlspecialchars($administrateur['email']) ?>" required /></div>
      <div class="champ-param"><label for="admin-mod-statut-<?= $id ?>">Statut</label><select id="admin-mod-statut-<?= $id ?>" name="statut"><option value="Actif" <?= $administrateur['statut'] === 'Actif' ? 'selected' : '' ?>>Actif</option><option value="Inactif" <?= $administrateur['statut'] === 'Inactif' ? 'selected' : '' ?>>Inactif</option></select></div>
      <div class="champ-param"><label for="admin-mod-mdp-<?= $id ?>">Nouveau mot de passe</label><input type="password" id="admin-mod-mdp-<?= $id ?>" name="mot_de_passe" autocomplete="new-password" minlength="12" /></div>
      <div class="modal-pied">
        <?php if ($id !== (int) $_SESSION['id']): ?>
          <?php if (etatGestionActif($administrateur['etat'])): ?>
            <?php if ($aDesOperations): ?>
              <p class="modal-note">Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver ; les opérations seront conservées.</p>
              <button type="submit" name="action" value="desactiver_utilisateur" class="btn-supprimer"><i class="fa-solid fa-ban" aria-hidden="true"></i> Désactiver</button>
            <?php else: ?>
              <button type="submit" name="action" value="supprimer_utilisateur" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
            <?php endif; ?>
          <?php else: ?>
            <?php if ($aDesOperations): ?>
              <p class="modal-note">Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver ; les opérations seront conservées.</p>
            <?php else: ?>
              <button type="submit" name="action" value="supprimer_utilisateur" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
            <?php endif; ?>
            <button type="submit" name="action" value="reactiver_utilisateur" class="btn-enregistrer"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Réactiver</button>
          <?php endif; ?>
        <?php endif; ?>
        <a class="btn-modifier" href="#administrateurs">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
      </div>
    </form>
  </div>
<?php endforeach; ?>
