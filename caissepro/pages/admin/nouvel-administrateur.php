<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Nouvel administrateur</h2>
    <p class="pp">Créer un compte administrateur sans caisse affiliée.</p>
  </div>
  <a class="btn-modifier" href="index.php?page=utilisateur#administrateurs"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour aux administrateurs</a>
</div>
<section class="formulaire-nouvel-admin">
  <form method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
    <input type="hidden" name="action" value="creer_utilisateur">
    <input type="hidden" name="role" value="administrateur" />
    <div class="param-ligne">
      <div class="champ-param">
        <label for="admin-prenom">Prénom</label>
        <input type="text" id="admin-prenom" name="prenom" placeholder="Ex. Awa" required />
      </div>
      <div class="champ-param">
        <label for="admin-nom">Nom</label>
        <input type="text" id="admin-nom" name="nom" placeholder="Ex. Diallo" required />
      </div>
    </div>
    <div class="champ-param">
      <label for="admin-email">Email</label>
      <input type="email" id="admin-email" name="email" placeholder="prenom.nom@caisse.com" required />
    </div>
    <div class="param-ligne">
      <div class="champ-param">
        <label for="admin-statut">Statut</label>
        <select id="admin-statut" name="statut">
          <option value="Actif">Actif</option>
          <option value="Inactif">Inactif</option>
        </select>
      </div>
      <div class="champ-param">
        <label for="admin-mdp">Mot de passe temporaire</label>
        <input type="password" id="admin-mdp" name="mot_de_passe" minlength="12" required />
      </div>
    </div>
    <p class="modal-info">L’administrateur devra changer son mot de passe à la première connexion. Aucun rattachement à une caisse n’est requis.</p>
    <div class="modal-pied">
      <a class="btn-modifier" href="index.php?page=utilisateur#administrateurs">Annuler</a>
      <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Créer l’administrateur</button>
    </div>
  </form>
</section>