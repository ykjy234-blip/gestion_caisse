<?php
$caisses = obtenirCaisses('tous');
$caissesActives = obtenirCaisses('actif');
$caissiers = obtenirCaissiersDisponibles();
$caissiersPourAffiliation = $caissiers;
$affiliationsCaissiers = obtenirCaissesAffilieesCaissiers();
$responsables = obtenirResponsablesDisponibles();
$donneesAffiliationCaissier = $_SESSION['affiliation_caissier_form'] ?? [];
unset($_SESSION['affiliation_caissier_form']);
$idCaissierSelectionne = (string) ($donneesAffiliationCaissier['id_caissier'] ?? '');
$caissesSoumises = $donneesAffiliationCaissier['id_caisses'] ?? [];
$caissesSelectionnees = is_array($caissesSoumises) ? array_map('strval', $caissesSoumises) : [];
$restaurerAffiliationCaissier = isset($donneesAffiliationCaissier['id_caissier']);
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Caisses</h2>
    <p class="pp">Créées par les administrateurs</p>
  </div>
  <a class="lien-dashboard-op" href="#modal-creer-caisse"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle caisse</a>
</div>
<section class="liste-caisses">
  <?php if (!$caisses): ?>
    <article class="carte-caisse"><p class="caisse-meta">Aucune caisse enregistrée.</p></article>
  <?php else: ?>
    <?php $resumesCaisses = []; $soldesCaisses = []; ?>
    <?php foreach ($caisses as $caisse):
      $idCaisse = (int) $caisse['id_caisse'];
      $resume = obtenirResumeCaisse($idCaisse);
      $solde = obtenirSoldeCaisse($idCaisse);
      $resumesCaisses[$idCaisse] = $resume;
      $soldesCaisses[$idCaisse] = $solde;
      $caisseActif = etatGestionActif($caisse['etat']);
    ?>
      <article class="carte-caisse <?= !$caisseActif ? 'caisse-supprimee' : '' ?> <?= (int) $resume['operations_en_attente'] > 0 ? 'caisse-en-attente' : '' ?>">
        <a class="carte-caisse-lien" href="#detail-caisse-<?= $idCaisse ?>" aria-label="Voir les détails de <?= htmlspecialchars($caisse['nom']) ?>">
          <?php if ((int) $resume['operations_en_attente'] > 0): ?><span class="notification-caisse"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resume['operations_en_attente'] ?></span><?php endif; ?>
          <h3 class="caisse-nom"><i class="fa-solid fa-wallet" aria-hidden="true"></i> <?= htmlspecialchars($caisse['nom']) ?></h3>
          <p class="caisse-code"><?= htmlspecialchars($caisse['reference']) ?></p>
          <span class="badge <?= $caisseActif ? 'badge-validee' : 'badge-attente' ?>"><?= $caisseActif ? 'Active' : 'Supprimée' ?></span>
          <p class="caisse-solde"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</p>
          <p class="caisse-meta"><?= (int) $resume['nombre_operations'] ?> opération(s) · <?= (int) $resume['operations_en_attente'] ?> en attente</p>
          <p class="caisse-meta"><?= $caisse['date_creation'] ? 'Créée le ' . date('d/m/Y', strtotime($caisse['date_creation'])) : '' ?><?= $caisse['administrateur'] ? ' par ' . htmlspecialchars($caisse['administrateur']) : '' ?></p>
        </a>
        <div class="actions-caisse">
          <?php if ($caisseActif): ?>
            <a class="btn-modifier" href="#modal-modifier-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-pen" aria-hidden="true"></i> Modifier</a>
            <a class="btn-modifier" href="#modal-affilier-caissier"><i class="fa-solid fa-link" aria-hidden="true"></i> Affilier un caissier</a>
            <a class="btn-modifier" href="#modal-affilier-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Affilier un responsable</a>
          <?php else: ?>
            <form method="post" action="">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
              <input type="hidden" name="action" value="reactiver_caisse">
              <input type="hidden" name="id_caisse" value="<?= $idCaisse ?>">
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Réactiver</button>
            </form>
            <?php if ((int) $resume['nombre_operations'] === 0): ?>
              <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
                <input type="hidden" name="action" value="supprimer_caisse">
                <input type="hidden" name="id_caisse" value="<?= $idCaisse ?>">
                <button type="submit" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
              </form>
            <?php else: ?>
              <p class="modal-note">Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver.</p>
            <?php endif; ?>
          <?php endif; ?>
          <a class="btn-modifier" href="#detail-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Voir le détail</a>
        </div>
      </article>
    <?php endforeach; ?>

    <div class="modal-fond" id="modal-affilier-caissier" role="dialog" aria-modal="true" aria-labelledby="titre-affilier-caissier">
      <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
      <div class="modal-carte modal-large">
        <div class="modal-entete">
          <div><h3 class="modal-titre" id="titre-affilier-caissier"><i class="fa-solid fa-users" aria-hidden="true"></i> Affilier un caissier à plusieurs caisses</h3><p class="modal-sous-titre">Les cases cochées seront les seules caisses attribuées à ce caissier.</p></div>
          <a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a>
        </div>
        <form method="post" action="" id="form-affilier-caissier" data-restaurer="<?= $restaurerAffiliationCaissier ? 'true' : 'false' ?>">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
          <input type="hidden" name="action" value="mettre_a_jour_affiliations_caissier">
          <div class="champ-param">
            <label for="affilier-caissier-utilisateur">Caissier</label>
            <select id="affilier-caissier-utilisateur" name="id_caissier" required>
              <option value="">Sélectionner un caissier</option>
              <?php foreach ($caissiersPourAffiliation as $caissier):
                $idCaissier = (int) $caissier['id_caissier'];
                $idsCaisses = $affiliationsCaissiers[$idCaissier] ?? [];
              ?>
                <option value="<?= $idCaissier ?>" data-caisses="<?= htmlspecialchars(json_encode($idsCaisses), ENT_QUOTES, 'UTF-8') ?>" <?= $idCaissierSelectionne === (string) $idCaissier ? 'selected' : '' ?>><?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?><?= $caissier['statut'] !== 'Actif' ? ' · Inactif' : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <fieldset class="champ-param liste-caisses-affiliation">
            <legend>Caisses attribuées</legend>
            <p class="champ-note">Cochez une ou plusieurs caisses. Décochez tout pour retirer toutes les affiliations.</p>
            <?php foreach ($caissesActives as $caisse): ?>
              <label class="case-caisse-affiliation" for="affilier-caisse-<?= (int) $caisse['id_caisse'] ?>">
                <input type="checkbox" id="affilier-caisse-<?= (int) $caisse['id_caisse'] ?>" name="id_caisses[]" value="<?= (int) $caisse['id_caisse'] ?>" <?= in_array((string) $caisse['id_caisse'], $caissesSelectionnees, true) ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($caisse['nom']) ?> · <?= htmlspecialchars($caisse['reference']) ?><?= $caisse['etat'] !== 'Activée' ? ' · ' . htmlspecialchars($caisse['etat']) : '' ?></span>
              </label>
            <?php endforeach; ?>
            <?php if (!$caissesActives): ?><p class="champ-note">Aucune caisse active n’est disponible.</p><?php endif; ?>
          </fieldset>
          <div class="modal-pied"><a class="btn-modifier btn-valider" href="#fermer">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer les affiliations</button></div>
        </form>
      </div>
    </div>
  <?php endif; ?>
  <a class="carte-caisse-creer" href="#modal-creer-caisse"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Créer une caisse</a>
</section>

<div class="modal-fond" id="modal-creer-caisse" role="dialog" aria-modal="true" aria-labelledby="titre-creer-caisse">
  <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
  <form class="modal-carte" method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
    <input type="hidden" name="action" value="creer_caisse">
    <div class="modal-entete"><div><h3 class="modal-titre" id="titre-creer-caisse"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Créer une caisse</h3><p class="modal-sous-titre">Réservé aux administrateurs.</p></div><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a></div>
    <div class="champ-param"><label for="creer-nom">Nom de la caisse</label><input type="text" id="creer-nom" name="nom" required /></div>
    <div class="champ-param"><label for="creer-ref">Référence automatique</label><input type="text" id="creer-ref" value="<?= htmlspecialchars(genererReferenceCaisse()) ?>" readonly /></div>
    <div class="champ-param">
      <label for="creer-caissier">Caissier affecté <span class="indice">(optionnel pour une caisse personnelle)</span></label>
      <select id="creer-caissier" name="id_caissier">
        <option value="">Aucun caissier</option>
        <?php foreach ($caissiers as $caissier): ?>
          <option value="<?= (int) $caissier['id_caissier'] ?>"><?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="champ-param">
      <label for="creer-responsable">Responsable superviseur <span class="indice">(ou propriétaire de la caisse personnelle)</span></label>
      <select id="creer-responsable" name="id_responsable">
        <option value="">Aucun responsable</option>
        <?php foreach ($responsables as $responsable): ?>
          <option value="<?= (int) $responsable['id_responsable'] ?>"><?= htmlspecialchars(trim($responsable['prenom'] . ' ' . $responsable['nom'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="modal-pied"><a class="btn-modifier btn-valider" href="#fermer">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Créer la caisse</button></div>
  </form>
</div>

<?php foreach ($caisses as $caisse):
  $idCaisse = (int) $caisse['id_caisse'];
  $resume = $resumesCaisses[$idCaisse] ?? [];
  $solde = $soldesCaisses[$idCaisse] ?? 0;
  $operationsCaisse = rechercherOperations('', '', $idCaisse, null, '', 10);
  $caisseActif = etatGestionActif($caisse['etat']);
?>
  <?php if ($caisseActif): ?>
  <div class="modal-fond" id="modal-modifier-caisse-<?= $idCaisse ?>" role="dialog" aria-modal="true" aria-labelledby="titre-modifier-caisse-<?= $idCaisse ?>">
    <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
    <form class="modal-carte" method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
      <input type="hidden" name="action" value="modifier_caisse">
      <input type="hidden" name="id_caisse" value="<?= $idCaisse ?>">
      <div class="modal-entete"><div><h3 class="modal-titre" id="titre-modifier-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Modifier la caisse</h3><p class="modal-sous-titre"><?= htmlspecialchars($caisse['nom']) ?> · <?= htmlspecialchars($caisse['reference']) ?></p></div><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a></div>
      <div class="modal-stats"><div class="modal-stat"><span class="modal-stat-label">Solde</span><span class="modal-stat-valeur"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</span></div><div class="modal-stat"><span class="modal-stat-label">Opérations</span><span class="modal-stat-valeur"><?= (int) $resume['nombre_operations'] ?></span></div><div class="modal-stat"><span class="modal-stat-label">Créée le</span><span class="modal-stat-valeur"><?= $caisse['date_creation'] ? date('d/m/Y', strtotime($caisse['date_creation'])) : '' ?></span></div></div>
      <div class="champ-param"><label for="modif-nom-<?= $idCaisse ?>">Nom de la caisse</label><input type="text" id="modif-nom-<?= $idCaisse ?>" name="nom" value="<?= htmlspecialchars($caisse['nom']) ?>" required /></div>
      <div class="champ-param"><label for="modif-ref-<?= $idCaisse ?>">Référence</label><input type="text" id="modif-ref-<?= $idCaisse ?>" value="<?= htmlspecialchars($caisse['reference']) ?>" readonly /></div>
      <?php
        $caissiersDisponiblesModification = obtenirCaissiersDisponibles($idCaisse);
        $responsablesDisponiblesModification = obtenirResponsablesDisponibles($idCaisse);
        $caissierActuel = obtenirAffiliationsCaisse('caissier', $idCaisse);
        $responsableActuel = obtenirAffiliationsCaisse('responsable', $idCaisse);
        $idsCaissiersActuels = array_map('intval', array_column($caissierActuel, 'id_utilisateur'));
        $idsResponsablesActuels = array_map('intval', array_column($responsableActuel, 'id_utilisateur'));
      ?>
      <input type="hidden" name="affiliations_present" value="1">
      <fieldset class="champ-param liste-caisses-affiliation">
        <legend>Caissiers affectés</legend>
        <p class="champ-note">Les affiliations actuelles sont présélectionnées. Décochez uniquement les personnes à retirer.</p>
        <?php foreach ($caissiersDisponiblesModification as $caissier):
          $idUtilisateur = (int) $caissier['id_caissier'];
          $actif = $caissier['statut'] === 'Actif' && etatGestionActif($caissier['etat']);
        ?>
          <label class="case-caisse-affiliation" for="modif-caissier-<?= $idCaisse ?>-<?= $idUtilisateur ?>">
            <input type="checkbox" id="modif-caissier-<?= $idCaisse ?>-<?= $idUtilisateur ?>" name="id_caissier[]" value="<?= $idUtilisateur ?>" <?= in_array($idUtilisateur, $idsCaissiersActuels, true) ? 'checked' : '' ?>>
            <span><?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?><?= $actif ? '' : ' · Inactif' ?></span>
          </label>
        <?php endforeach; ?>
        <?php if (!$caissiersDisponiblesModification): ?><p class="champ-note">Aucun caissier actif ou déjà affilié.</p><?php endif; ?>
      </fieldset>
      <fieldset class="champ-param liste-caisses-affiliation">
        <legend>Responsables superviseurs</legend>
        <p class="champ-note">Les affiliations actuelles sont présélectionnées. Décochez uniquement les personnes à retirer.</p>
        <?php foreach ($responsablesDisponiblesModification as $responsable):
          $idUtilisateur = (int) $responsable['id_responsable'];
          $actif = $responsable['statut'] === 'Actif' && etatGestionActif($responsable['etat']);
        ?>
          <label class="case-caisse-affiliation" for="modif-responsable-<?= $idCaisse ?>-<?= $idUtilisateur ?>">
            <input type="checkbox" id="modif-responsable-<?= $idCaisse ?>-<?= $idUtilisateur ?>" name="id_responsable[]" value="<?= $idUtilisateur ?>" <?= in_array($idUtilisateur, $idsResponsablesActuels, true) ? 'checked' : '' ?>>
            <span><?= htmlspecialchars(trim($responsable['prenom'] . ' ' . $responsable['nom'])) ?><?= $actif ? '' : ' · Inactif' ?></span>
          </label>
        <?php endforeach; ?>
        <?php if (!$responsablesDisponiblesModification): ?><p class="champ-note">Aucun responsable actif ou déjà affilié.</p><?php endif; ?>
      </fieldset>
      <div class="modal-pied">
        <?php if ((int) $resume['nombre_operations'] > 0): ?>
          <p class="modal-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Cet élément est associé à une ou plusieurs opérations. Vous pouvez uniquement le désactiver ; les <?= (int) $resume['nombre_operations'] ?> opération(s) seront conservées.</p>
          <button type="submit" name="action" value="desactiver_caisse" class="btn-supprimer"><i class="fa-solid fa-ban" aria-hidden="true"></i> Désactiver</button>
        <?php else: ?>
          <button type="submit" name="action" value="supprimer_caisse" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
        <?php endif; ?>
        <a class="btn-modifier btn-valider" href="#fermer">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
      </div>
    </form>
  </div>

  <div class="modal-fond" id="modal-affilier-caisse-<?= $idCaisse ?>" role="dialog" aria-modal="true" aria-labelledby="titre-affilier-caisse-<?= $idCaisse ?>">
    <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
    <div class="modal-carte modal-large">
      <div class="modal-entete">
        <div><h3 class="modal-titre" id="titre-affilier-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-link" aria-hidden="true"></i> Affiliation responsable</h3><p class="modal-sous-titre"><?= htmlspecialchars($caisse['nom']) ?> · <?= htmlspecialchars($caisse['reference']) ?></p></div>
        <a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a>
      </div>

      <?php foreach (['responsable' => ['liste' => $responsables, 'id' => 'id_responsable', 'titre' => 'Responsable']] as $role => $configuration):
        $affiliees = obtenirAffiliationsCaisse($role, $idCaisse);
      ?>
        <section class="section-affectation">
          <h4 class="titre-section-modal"><i class="fa-solid fa-user" aria-hidden="true"></i> <?= $configuration['titre'] ?></h4>
          <form method="post" action="">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
            <input type="hidden" name="action" value="affilier_utilisateur_caisse">
            <input type="hidden" name="role" value="<?= $role ?>">
            <input type="hidden" name="id_caisse" value="<?= $idCaisse ?>">
            <div class="param-ligne">
              <div class="champ-param">
                <label for="affilier-<?= $role ?>-<?= $idCaisse ?>">Utilisateur</label>
                <select id="affilier-<?= $role ?>-<?= $idCaisse ?>" name="id_utilisateur" required>
                  <option value="">Sélectionner</option>
                  <?php foreach ($configuration['liste'] as $utilisateur):
                    $idUtilisateur = (int) $utilisateur[$configuration['id']];
                  ?>
                    <option value="<?= $idUtilisateur ?>"><?= htmlspecialchars(trim($utilisateur['prenom'] . ' ' . $utilisateur['nom'])) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-plus" aria-hidden="true"></i> Ajouter</button>
            </div>
          </form>
          <?php if (!$affiliees): ?>
            <p class="champ-note">Aucun <?= strtolower($configuration['titre']) ?> affilié.</p>
          <?php else: ?>
            <?php foreach ($affiliees as $affilie):
              $idUtilisateur = (int) $affilie['id_utilisateur'];
            ?>
              <form method="post" action="" class="param-ligne">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
                <input type="hidden" name="action" value="supprimer_affiliation_caisse">
                <input type="hidden" name="role" value="<?= $role ?>">
                <input type="hidden" name="id_caisse" value="<?= $idCaisse ?>">
                <input type="hidden" name="id_utilisateur" value="<?= $idUtilisateur ?>">
                <span><?= htmlspecialchars(trim($affilie['prenom'] . ' ' . $affilie['nom'])) ?><?= !etatGestionActif($affilie['etat']) ? ' · Inactif' : '' ?></span>
                <button type="submit" class="btn-supprimer"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Supprimer</button>
              </form>
            <?php endforeach; ?>
          <?php endif; ?>
        </section>
      <?php endforeach; ?>
      <div class="modal-pied"><a class="btn-modifier" href="#fermer">Fermer</a></div>
    </div>
  </div>
  <?php endif; ?>

  <div class="modal-fond" id="detail-caisse-<?= $idCaisse ?>" role="dialog" aria-modal="true" aria-labelledby="titre-detail-caisse-<?= $idCaisse ?>">
    <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
    <div class="modal-carte modal-large modal-detail-caisse">
      <div class="modal-entete modal-profil"><div class="profil-resume"><span class="profil-avatar" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($caisse['nom'], 0, 2))) ?></span><div class="profil-infos"><h3 class="profil-nom" id="titre-detail-caisse-<?= $idCaisse ?>"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> <?= htmlspecialchars($caisse['nom']) ?></h3><span class="profil-role"><?= htmlspecialchars($caisse['reference']) ?></span></div></div><div class="modal-profil-droite"><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a><span class="badge <?= $caisseActif ? 'badge-validee' : 'badge-attente' ?>"><?= $caisseActif ? 'Activée' : 'Supprimée' ?></span></div></div>
      <dl class="detail-infos"><div class="detail-info"><dt>Créée le</dt><dd><?= $caisse['date_creation'] ? date('d/m/Y', strtotime($caisse['date_creation'])) : '' ?></dd></div><div class="detail-info"><dt>Créée par</dt><dd><?= htmlspecialchars($caisse['administrateur'] ?? '') ?></dd></div></dl>
      <div class="modal-stats modal-stats-4">
        <div class="modal-stat"><span class="modal-stat-label">Solde</span><span class="modal-stat-valeur"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</span></div>
        <div class="modal-stat"><span class="modal-stat-label">Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resume['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</span></div>
        <div class="modal-stat"><span class="modal-stat-label">Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resume['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</span></div>
        <div class="modal-stat"><span class="modal-stat-label">En attente</span><span class="modal-stat-valeur valeur-attente"><?= (int) $resume['operations_en_attente'] ?></span></div>
      </div>
      <h4 class="detail-titre"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> 10 dernières opérations</h4>
      <div class="mouvements-defilement"><table class="table-mouvements"><tr><th>Réf.</th><th>Motif</th><th>Catégorie</th><th>Saisi par</th><th>Date</th><th class="col-montant">Montant</th><th>Statut</th></tr>
        <?php if (!$operationsCaisse): ?><tr><td colspan="7">Aucune opération trouvée.</td></tr><?php else: foreach ($operationsCaisse as $operation): ?>
          <?php
          $entree = ($operation['type_flux'] ?? '') === 'entree';
          $statutOperation = $operation['statut_de_validation'];
          $classeStatut = $statutOperation === 'valider' ? 'badge-validee' : ($statutOperation === 'rejeter' ? 'badge-rejete' : 'badge-attente');
          $libelleStatut = $statutOperation === 'valider' ? 'Validée' : ($statutOperation === 'rejeter' ? 'Rejetée' : 'En attente');
          ?>
          <tr><td class="ref-op"><?= htmlspecialchars($operation['reference']) ?></td><td><?= htmlspecialchars($operation['motif']) ?></td><td><?= htmlspecialchars($operation['categorie'] ?? '') ?></td><td><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td><?= date('d/m/Y H:i', strtotime($operation['date_heure'])) ?></td><td class="col-montant <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td><span class="badge <?= $classeStatut ?>"><?= $libelleStatut ?></span></td></tr>
        <?php endforeach; endif; ?>
      </table></div>
      <div class="modal-pied"><a class="btn-modifier" href="#fermer"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Fermer</a><a class="btn-enregistrer" href="index.php?page=operation&caisse=<?= $idCaisse ?>"><i class="fa-solid fa-list" aria-hidden="true"></i> Voir toutes ses opérations</a></div>
    </div>
  </div>
<?php endforeach; ?>