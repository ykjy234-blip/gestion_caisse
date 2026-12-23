<?php
$preferences = obtenirPreferencesAdministrateur((int) $_SESSION['id']);
$nombreAttente = obtenirNombreOperationsEnAttente();
$changementObligatoire = !empty($_SESSION['must_change_password']);
?>
<div class="entete">
        <div>
          <h2><i class="fa-solid fa-gear" aria-hidden="true"></i> Paramètres</h2>
          <p class="pp">Profil, sécurité et préférences</p>
        </div>
      </div>
      <div class="param-grille">
        <div class="param-col">
          <?php if (!$changementObligatoire): ?>
          <section class="carte-param" aria-labelledby="titre-profil">
            <h3 class="param-titre" id="titre-profil"><i class="fa-solid fa-user" aria-hidden="true"></i> Profil</h3>
            <div class="profil-resume">
              <span class="profil-avatar" aria-hidden="true"><?= htmlspecialchars($initiale) ?></span>
              <div class="profil-infos">
                <strong class="profil-nom"><?= htmlspecialchars($_SESSION['nom'] . ' ' . $_SESSION['prenom']) ?></strong>
                <span class="profil-role">Rôle : administrateur</span>
              </div>
            </div>
            <form action="" method="post">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
              <input type="hidden" name="action" value="modifier_profil">
              <div class="param-ligne">
                <div class="champ-param">
                  <label for="prenom">Prénom</label>
                  <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($_SESSION['prenom']) ?>"/>
                </div>
                <div class="champ-param">
                  <label for="nom">Nom</label>
                  <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($_SESSION['nom']) ?>"/>
                </div>
              </div>
              <div class="champ-param">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($_SESSION['email']) ?>"/>
              </div>
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
            </form>
          </section>
          <?php endif; ?>
          <section class="carte-param" aria-labelledby="titre-mdp">
            <h3 class="param-titre" id="titre-mdp"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Mot de passe</h3>
            <form action="" method="post">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
              <input type="hidden" name="action" value="modifier_mot_de_passe">
              <div class="champ-param">
                <label for="mdp-actuel">Mot de passe actuel</label>
                <div class="champ-password">
                  <input type="password" id="mdp-actuel" name="mdp_actuel" autocomplete="current-password" required/>
                  <span class="icone-password" data-password-toggle role="button" tabindex="0">
                <i class="fa-solid fa-eye"></i>
              </span>
                </div>
              </div>
              <div class="champ-param">
                <label for="mdp-nouveau">Nouveau mot de passe</label>
                <div class="champ-password">
                  <input type="password" id="mdp-nouveau" name="mdp_nouveau" autocomplete="new-password" minlength="12" required/>
                  <span class="icone-password" data-password-toggle role="button" tabindex="0">
                <i class="fa-solid fa-eye"></i>
              </span>
                </div>
              </div>
              <div class="champ-param">
                <label for="mdp-confirmation">Confirmer le mot de passe</label>
                <div class="champ-password">
                  <input type="password" id="mdp-confirmation" name="mdp_confirmation" autocomplete="new-password" minlength="12" required/>
                  <span class="icone-password" data-password-toggle role="button" tabindex="0">
                <i class="fa-solid fa-eye"></i>
              </span>
                </div>
              </div>
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
            </form>
          </section>
        </div>
        <div class="param-col">
          <?php if (!$changementObligatoire): ?>
          <section class="carte-param" aria-labelledby="titre-pref">
            <h3 class="param-titre" id="titre-pref"><i class="fa-solid fa-sliders" aria-hidden="true"></i> Préférences</h3>
            <form action="" method="post">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
              <input type="hidden" name="action" value="modifier_preferences">
              <div class="champ-param">
                <label for="devise">Devise</label>
                <select id="devise" name="devise">
                  <option value="XOF" selected>FCFA (XOF)</option>
                </select>
              </div>
              <div class="champ-param">
                <label for="format-date">Format de date</label>
                <select id="format-date" name="format_date">
                  <option value="court" <?= $preferences['format_date'] === 'court' ? 'selected' : '' ?>>Court</option>
                  <option value="jj/mm/aaaa" <?= $preferences['format_date'] === 'jj/mm/aaaa' ? 'selected' : '' ?>>JJ/MM/AAAA</option>
                  <option value="iso" <?= $preferences['format_date'] === 'iso' ? 'selected' : '' ?>>AAAA-MM-JJ</option>
                </select>
              </div>
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
            </form>
          </section>
          <section class="carte-param" aria-labelledby="titre-notif">
            <h3 class="param-titre" id="titre-notif"><i class="fa-solid fa-bell" aria-hidden="true"></i> Notifications</h3>
            <form action="" method="post">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
              <input type="hidden" name="action" value="modifier_preferences">
              <input type="hidden" name="notif_fields_present" value="1">
              <label class="option-notif" for="notif-attente">
                <input type="checkbox" id="notif-attente" name="notif_attente" <?= (int) $preferences['notif_attente'] === 1 ? 'checked' : '' ?> />
                <span>Alerter pour chaque opération en attente</span>
              </label>
              <label class="option-notif" for="notif-negatif">
                <input type="checkbox" id="notif-negatif" name="notif_negatif" <?= (int) $preferences['notif_negatif'] === 1 ? 'checked' : '' ?> />
                <span>Alerter si le solde d’une caisse est négatif</span>
              </label>
              <input type="hidden" name="devise" value="<?= htmlspecialchars($preferences['devise']) ?>">
              <input type="hidden" name="format_date" value="<?= htmlspecialchars($preferences['format_date']) ?>">
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
            </form>
          </section>
          <?php endif; ?>
          <section class="carte-param" aria-labelledby="titre-session">
            <h3 class="param-titre" id="titre-session"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Session</h3>
            <p class="session-info"><?= (int) $nombreAttente ?> opération(s) actuellement en attente de validation.</p>
            <div class="session-actions">
              <form action="<?= caisseproUrl('auth/deconnexion.php') ?>" method="post">
                <input type="hidden" name="csrf_token"
             value="<?= htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8') ?>" />
                <button type="submit" class="btn-session btn-session-danger"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Se déconnecter</button>
              </form>
            </div>
          </section>
        </div>
      </div>