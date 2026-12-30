<?php
$caisses = obtenirCaissesCaissier((int) $_SESSION['id']);
$caissesActives = array_filter($caisses, static fn($caisse) => etatGestionActif($caisse['etat'] ?? null));
$categoriesActives = obtenirCategoriesActivesCaissier();
$nombreCaisses = count($caisses);
$caisseUnique = $nombreCaisses === 1 ? $caisses[0] : null;
$caisseUniqueActive = $caisseUnique ? etatGestionActif($caisseUnique['etat'] ?? null) : false;
$resumeUnique = $caisseUnique ? obtenirResumeCaisse((int) $caisseUnique['id_caisse']) : null;
$soldeUnique = $caisseUnique ? obtenirSoldeCaisse((int) $caisseUnique['id_caisse']) : 0;
$mouvements = $caisseUnique
    ? obtenirOperationsCaisseCaissierFiltres(
        (int) $_SESSION['id'],
        '',
        '',
        '',
        '',
        '',
        (int) $caisseUnique['id_caisse'],
        10
    )
    : [];
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-cash-register" aria-hidden="true"></i> <?= $nombreCaisses > 1 ? 'Mes caisses' : 'Ma caisse' ?></h2>
    <p class="pp"><?= $nombreCaisses > 0 ? ($nombreCaisses === 1 ? htmlspecialchars($caisseUnique['nom'] . ' · ' . $caisseUnique['reference']) : $nombreCaisses . ' caisses affiliées') : 'Aucune caisse affiliée' ?></p>
  </div>
  <?php if ($caissesActives && $categoriesActives): ?><div class="entete-actions"><a class="lien-dashboard-op" href="index.php?page=operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a></div><?php endif; ?>
</div>

<?php if ($nombreCaisses === 0): ?>
  <section class="carte-param"><p class="op">Aucune caisse ne vous est actuellement affiliée.</p></section>
<?php elseif ($nombreCaisses === 1): ?>
<?php if (!$caisseUniqueActive): ?>
<p class="modal-info" role="status">Cette caisse est inactive. Son historique reste consultable, mais aucune nouvelle opération ne peut y être saisie.</p>
<?php endif; ?>
<section class="macaisse-grille">
  <article class="carte-caisse <?= (int) $resumeUnique['operations_en_attente'] > 0 ? 'caisse-en-attente' : '' ?>" aria-labelledby="titre-solde">
    <span class="notification-caisse <?= (int) $resumeUnique['operations_en_attente'] === 0 ? 'notification-caisse-vide' : '' ?>" aria-label="<?= (int) $resumeUnique['operations_en_attente'] ?> opérations en attente"><?= (int) $resumeUnique['operations_en_attente'] ?></span>
    <h3 class="caisse-nom" id="titre-solde"><i class="fa-solid fa-wallet" aria-hidden="true"></i> <?= htmlspecialchars($caisseUnique['nom']) ?></h3>
    <p class="caisse-code"><?= htmlspecialchars($caisseUnique['reference']) ?></p>
    <p class="caisse-solde"><?= number_format((float) $soldeUnique, 0, ',', '&nbsp;') ?> FCFA</p>
    <p class="caisse-meta">Opérations validées uniquement</p>
    <div class="modal-stats">
      <div class="modal-stat"><span class="modal-stat-label"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resumeUnique['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</span></div>
      <div class="modal-stat"><span class="modal-stat-label"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resumeUnique['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</span></div>
      <div class="modal-stat"><span class="modal-stat-label"><i class="fa-solid fa-clock" aria-hidden="true"></i> En attente</span><span class="modal-stat-valeur valeur-attente"><?= (int) $resumeUnique['operations_en_attente'] ?> · <?= number_format((float) $resumeUnique['montant_en_attente'], 0, ',', '&nbsp;') ?> FCFA</span></div>
    </div>
  </article>
  <article class="carte-param" aria-labelledby="titre-infos">
    <h3 class="param-titre" id="titre-infos"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Informations de la caisse</h3>
    <dl class="info-liste">
      <div class="info-ligne"><dt>Nom</dt><dd><?= htmlspecialchars($caisseUnique['nom']) ?></dd></div>
      <div class="info-ligne"><dt>Référence</dt><dd><?= htmlspecialchars($caisseUnique['reference']) ?></dd></div>
      <div class="info-ligne"><dt>Date de création</dt><dd><?= htmlspecialchars(formaterDateCaissepro($caisseUnique['date_creation'], $formatDateCaissier)) ?></dd></div>
      <div class="info-ligne"><dt>Caissier affilié</dt><dd><?= htmlspecialchars(trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''))) ?> (moi)</dd></div>
      <div class="info-ligne"><dt>Statut</dt><dd><span class="badge <?= $caisseUniqueActive ? 'badge-validee' : 'badge-caisse' ?>"><?= $caisseUniqueActive ? 'Active' : 'Inactive' ?></span></dd></div>
    </dl>
  </article>
</section>
<section class="carte-param" aria-labelledby="titre-mouvements">
  <h3 class="param-titre" id="titre-mouvements"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historique des opérations</h3>
  <p><a class="lien-voir-plus" href="index.php?page=operation&amp;caisse=<?= (int) $caisseUnique['id_caisse'] ?>">Voir l’historique complet &rarr;</a></p>
  <div class="mouvements-defilement"><table class="table-mouvements"><tr><th>Référence</th><th>Motif</th><th>Catégorie</th><th>Auteur</th><th>Date</th><th class="col-montant">Montant</th><th>Statut</th></tr>
    <?php if (!$mouvements): ?>
      <tr><td colspan="7">Aucun mouvement.</td></tr>
    <?php else: foreach ($mouvements as $mouvement):
      $entree = operationHistoriqueEstEntrante($mouvement);
      $referenceTransfert = referenceTransfertHistorique($mouvement);
      $statut = $mouvement['statut_de_validation'];
    ?>
      <tr><td class="ref-op"><?= htmlspecialchars($mouvement['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td><td><?= htmlspecialchars(libelleOperationHistorique($mouvement)) ?></td><td><?= htmlspecialchars(categorieOperationHistorique($mouvement)) ?></td><td><?= htmlspecialchars($mouvement['auteur'] ?? '') ?></td><td><?= htmlspecialchars(formaterDateCaissepro($mouvement['date_heure'], $formatDateCaissier, true)) ?></td><td class="col-montant <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $mouvement['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td><span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td></tr>
    <?php endforeach; endif; ?>
  </table></div>
</section>
<?php else: ?>
<section class="grille-caisses">
  <?php foreach ($caisses as $caisseMulti):
    $idCaisseMulti = (int) $caisseMulti['id_caisse'];
    $resumeMulti = obtenirResumeCaisse($idCaisseMulti);
    $soldeMulti = obtenirSoldeCaisse($idCaisseMulti);
    $supprimee = !etatGestionActif($caisseMulti['etat'] ?? null);
    $operationsEnAttente = (int) $resumeMulti['operations_en_attente'];
  ?>
    <article class="carte-caisse <?= $supprimee ? 'caisse-supprimee' : ($operationsEnAttente > 0 ? 'caisse-en-attente' : '') ?>">
      <a href="#detail-caisse-<?= $idCaisseMulti ?>">
        <?php if (!$supprimee && $operationsEnAttente > 0): ?><span class="notification-caisse" aria-label="<?= $operationsEnAttente ?> opérations en attente"><?= $operationsEnAttente ?></span><?php endif; ?>
        <h3 class="caisse-nom"><i class="fa-solid fa-wallet" aria-hidden="true"></i> <?= htmlspecialchars($caisseMulti['nom']) ?></h3>
        <p class="caisse-code"><?= htmlspecialchars($caisseMulti['reference']) ?></p>
        <p class="caisse-solde"><?= number_format((float) $soldeMulti, 0, ',', '&nbsp;') ?> FCFA</p>
        <div class="modal-stats">
          <div class="modal-stat"><span class="modal-stat-label">Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resumeMulti['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</span></div>
          <div class="modal-stat"><span class="modal-stat-label">Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resumeMulti['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</span></div>
        </div>
        <span class="badge <?= $supprimee ? 'badge-caisse' : 'badge-validee' ?>"><?= $supprimee ? 'Inactive' : 'Active' ?></span>
      </a>
    </article>
  <?php endforeach; ?>
</section>
<?php foreach ($caisses as $caisseMulti):
  $idCaisseMulti = (int) $caisseMulti['id_caisse'];
  $resumeMulti = obtenirResumeCaisse($idCaisseMulti);
  $soldeMulti = obtenirSoldeCaisse($idCaisseMulti);
  $operationsMulti = obtenirOperationsCaisseCaissierFiltres(
      (int) $_SESSION['id'],
      '',
      '',
      '',
      '',
      '',
      $idCaisseMulti,
      10
  );
?>
<div class="modal-fond" id="detail-caisse-<?= $idCaisseMulti ?>" role="dialog" aria-modal="true" aria-labelledby="titre-detail-caisse-<?= $idCaisseMulti ?>">
  <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
  <section class="modal-carte modal-caisse-caissier modal-detail-caisse">
    <?php if (!etatGestionActif($caisseMulti['etat'] ?? null)): ?><p class="modal-info" role="status">Cette caisse est inactive. Son historique reste consultable, mais aucune nouvelle opération ne peut y être saisie.</p><?php endif; ?>
    <div class="modal-entete"><div><h3 class="modal-titre" id="titre-detail-caisse-<?= $idCaisseMulti ?>"><?= htmlspecialchars($caisseMulti['nom']) ?></h3><p class="modal-sous-titre"><?= htmlspecialchars($caisseMulti['reference']) ?></p><a class="lien-voir-plus" href="index.php?page=operation&amp;caisse=<?= $idCaisseMulti ?>">Voir l’historique complet &rarr;</a></div><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a></div>
    <div class="modal-stats"><div class="modal-stat"><span class="modal-stat-label">Solde actuel</span><span class="modal-stat-valeur"><?= number_format((float) $soldeMulti, 0, ',', '&nbsp;') ?> FCFA</span></div><div class="modal-stat"><span class="modal-stat-label">Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resumeMulti['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</span></div><div class="modal-stat"><span class="modal-stat-label">Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resumeMulti['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</span></div></div>
    <div class="mouvements-defilement"><table class="table-mouvements"><tr><th>Référence</th><th>Motif</th><th>Type</th><th>Auteur</th><th>Date</th><th>Montant</th><th>Statut</th></tr>
    <?php foreach ($operationsMulti as $operation): $entree = operationHistoriqueEstEntrante($operation); $referenceTransfert = referenceTransfertHistorique($operation); ?>
      <tr><td><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td><td><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td><td><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td><td><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td><?= htmlspecialchars(formaterDateCaissepro($operation['date_heure'], $formatDateCaissier, true)) ?></td><td class="<?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td><span class="badge <?= $operation['statut_de_validation'] === 'valider' ? 'badge-validee' : ($operation['statut_de_validation'] === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $operation['statut_de_validation'] === 'valider' ? 'Validée' : ($operation['statut_de_validation'] === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td></tr>
    <?php endforeach; if (!$operationsMulti): ?><tr><td colspan="7">Aucune opération.</td></tr><?php endif; ?>
    </table></div>
  </section>
</div>
<?php endforeach; ?>
<?php endif; ?>
