<?php
$caissesPersonnelles = obtenirCaissePersonnelleResponsable((int) $_SESSION['id']);
$caissesActives = array_filter(
    $caissesPersonnelles,
    static fn($caisse) => etatGestionActif($caisse['etat'] ?? null)
);
$aUneCaisseActive = (bool) $caissesActives;
$categoriesActives = obtenirCategoriesResponsable((int) $_SESSION['id'], 'actif');
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Ma caisse</h2>
    <p class="pp"><?= $caissesPersonnelles ? htmlspecialchars(implode(' · ', array_map(static fn($c) => $c['nom'], $caissesPersonnelles))) : 'Aucune caisse affiliée' ?></p>
  </div>
  <div class="entete-actions">
    <a class="btn-modifier btn-valider" href="index.php?page=mescaissiers"><i class="fa-solid fa-users" aria-hidden="true"></i> Voir mes caissiers</a>
    <?php if ($aUneCaisseActive && $categoriesActives): ?><a class="lien-dashboard-op" href="index.php?page=operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?>
  </div>
</div>
<?php if (!$caissesPersonnelles): ?>
  <section class="carte-param"><p class="op">Vous n’avez pas de caisse affiliée pour le moment.</p></section>
<?php else: ?>
<?php foreach ($caissesPersonnelles as $caisse):
  $idCaisse = (int) $caisse['id_caisse'];
  $caisseActive = etatGestionActif($caisse['etat'] ?? null);
  $resume = obtenirResumeCaisse($idCaisse);
  $solde = obtenirSoldeCaisse($idCaisse);
  $mouvements = obtenirOperationsResponsableFiltrees((int) $_SESSION['id'], '', '', (string) $idCaisse, '', '', '');
?>
<?php if (!$caisseActive): ?>
  <p class="modal-info" role="status">Cette caisse a été désactivée par un administrateur. Son historique reste consultable, mais aucune nouvelle opération ne peut y être saisie.</p>
<?php endif; ?>
<section class="macaisse-grille">
  <article class="carte-caisse <?= (int) $resume['operations_en_attente'] > 0 ? 'caisse-en-attente' : '' ?>" aria-labelledby="titre-solde">
    <?php if ((int) $preferencesResponsable['notif_attente'] === 1): ?><span class="notification-caisse <?= (int) $resume['operations_en_attente'] === 0 ? 'notification-caisse-vide' : '' ?>" role="img" aria-label="<?= (int) $resume['operations_en_attente'] ?> opérations en attente"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resume['operations_en_attente'] ?></span><?php endif; ?>
    <h3 class="caisse-nom" id="titre-solde"><i class="fa-solid fa-wallet" aria-hidden="true"></i> <?= htmlspecialchars($caisse['nom']) ?></h3>
    <p class="caisse-code"><?= htmlspecialchars($caisse['reference']) ?></p>
    <p class="caisse-solde"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</p>
    <p class="caisse-meta">Opérations validées uniquement</p>
    <div class="modal-stats">
      <div class="modal-stat"><span class="modal-stat-label"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resume['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</span></div>
      <div class="modal-stat"><span class="modal-stat-label"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resume['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</span></div>
      <div class="modal-stat caisse-notif-vide"><span class="modal-stat-label"><i class="fa-solid fa-clock" aria-hidden="true"></i> En attente</span><span class="modal-stat-valeur valeur-attente"><?= (int) $resume['operations_en_attente'] ?> · <?= number_format((float) $resume['montant_en_attente'], 0, ',', '&nbsp;') ?> FCFA</span></div>
    </div>
  </article>
  <article class="carte-param" aria-labelledby="titre-infos">
    <h3 class="param-titre" id="titre-infos"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Informations de la caisse</h3>
    <dl class="info-liste">
      <div class="info-ligne"><dt>Nom</dt><dd><?= htmlspecialchars($caisse['nom']) ?></dd></div>
      <div class="info-ligne"><dt>Référence</dt><dd><?= htmlspecialchars($caisse['reference']) ?></dd></div>
      <div class="info-ligne"><dt>Date de création</dt><dd><?= htmlspecialchars(formaterDateResponsable($caisse['date_creation'], $preferencesResponsable['format_date'])) ?></dd></div>
      <div class="info-ligne"><dt>Responsable</dt><dd><?= htmlspecialchars(trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''))) ?> (moi)</dd></div>
      <div class="info-ligne"><dt>État</dt><dd><span class="badge <?= $caisseActive ? 'badge-validee' : 'badge-attente' ?>"><?= $caisseActive ? 'Active' : 'Supprimée' ?></span></dd></div>
    </dl>
  </article>
</section>
<section class="carte-param" aria-labelledby="titre-mouvements">
  <h3 class="param-titre" id="titre-mouvements"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historique des opérations</h3>
  <div class="mouvements-defilement">
    <table class="table-mouvements"><tr><th>Référence</th><th>Motif</th><th>Catégorie</th><th>Saisi par</th><th>Date</th><th class="col-montant">Montant</th><th>Statut</th></tr>
      <?php if (!$mouvements): ?>
        <tr><td colspan="7">Aucun mouvement.</td></tr>
      <?php else: foreach ($mouvements as $mouvement):
        $entree = ($mouvement['type_flux'] ?? '') === 'entree';
        $statut = $mouvement['statut_de_validation'];
      ?>
        <tr><td class="ref-op"><?= htmlspecialchars($mouvement['reference']) ?></td><td><?= htmlspecialchars($mouvement['motif']) ?></td><td><?= htmlspecialchars($mouvement['categorie'] ?? '') ?></td><td><?= htmlspecialchars($mouvement['auteur'] ?? '') ?></td><td><?= htmlspecialchars(formaterDateResponsable($mouvement['date_heure'], $preferencesResponsable['format_date'], true)) ?></td><td class="col-montant <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $mouvement['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td><span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td></tr>
      <?php endforeach; endif; ?>
    </table>
  </div>
</section>
<?php endforeach; ?>
<?php endif; ?>
