<?php
// Récupère les données propres au caissier connecté pour construire ses indicateurs.
$idCaissier = (int) $_SESSION['id'];
$caissesActives = array_filter(
    obtenirCaissesCaissier($idCaissier),
    static fn($caisse) => etatGestionActif($caisse['etat'] ?? null)
);
$resume = obtenirResumeCaissier($idCaissier);
$solde = (float) $resume['total_entrees'] - (float) $resume['total_sorties'];
$categories = obtenirCategoriesCaissier($idCaissier, true);
$categoriesAffichees = array_slice($categories, 0, 5);
$operationsRecentes = obtenirOperationsCaisseCaissier($idCaissier);
$operationsRecentes = array_slice($operationsRecentes, 0, 10);
$flux = obtenirFluxSeptJoursCaissier($idCaissier);
$totalOperationsCategorie = array_sum(array_map(static fn($categorie) => (int) $categorie['nombre_operations'], $categories));
?>
<div class="entete">
  <div class="titre-tb"><h2><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Tableau de bord</h2><p class="pp"><?= htmlspecialchars(formaterDateCaissepro(date('Y-m-d'), $formatDateCaissier)) ?></p></div>
  <div class="dashboard-actions">
    <?php if ($caissesActives && $categories): ?><a href="index.php?page=operation" class="lien-dashboard-op"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?>
    <?php rendreCentreNotifications('caissier', obtenirCsrfTokenCaissier()); ?>
  </div>
</div>
<section class="solde">
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Entrées</p><p class="info-valeur valeur-entree"><?= number_format((float) $resume['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous"><?= (int) $resume['nombre_operations'] ?> opération(s) au total</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Sorties</p><p class="info-valeur valeur-sortie"><?= number_format((float) $resume['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Solde total</p><p class="info-valeur"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <a href="index.php?page=operation" class="transaction transaction-en-attente lien-dashboard-attente <?= (int) $resume['operations_en_attente'] > 0 ? 'notification-action-requise' : '' ?>" aria-label="Voir les opérations à valider"><span class="notification-caisse" role="img" aria-label="<?= (int) $resume['operations_en_attente'] ?> opérations en attente"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resume['operations_en_attente'] ?></span><div class="info-carte"><p class="info-label"><i class="fa-solid fa-clock" aria-hidden="true"></i> À valider</p><p class="info-valeur valeur-attente"><?= (int) $resume['operations_en_attente'] ?> opération(s)</p><p class="info-sous"><?= number_format((float) $resume['montant_en_attente'], 0, ',', '&nbsp;') ?> FCFA en attente</p></div></a>
</section>
<section class="flux-container">
  <article class="stat carte-flux">
    <header class="carte-entete"><h3 class="carte-titre"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Flux des 7 derniers jours</h3><ul class="legende"><li><span class="pastille pastille-entree"></span>Entrées</li><li><span class="pastille pastille-sortie"></span>Sorties</li></ul></header>
    <div class="graph-barres" role="img" aria-label="Histogramme des entrées et sorties des 7 derniers jours">
      <?php
      $maxFlux = 1;
      for ($offset = 6; $offset >= 0; $offset--) {
          $cle = date('Y-m-d', strtotime("-{$offset} days"));
          $maxFlux = max($maxFlux, (float) ($flux[$cle]['entrees'] ?? 0), (float) ($flux[$cle]['sorties'] ?? 0));
      }
      for ($offset = 6; $offset >= 0; $offset--):
          $timestamp = strtotime("-{$offset} days");
          $cle = date('Y-m-d', $timestamp);
          $entrees = (float) ($flux[$cle]['entrees'] ?? 0);
          $sorties = (float) ($flux[$cle]['sorties'] ?? 0);
          $jours = ['Mon' => 'lun.', 'Tue' => 'mar.', 'Wed' => 'mer.', 'Thu' => 'jeu.', 'Fri' => 'ven.', 'Sat' => 'sam.', 'Sun' => 'dim.'];
      ?>
        <div class="graph-jour"><div class="graph-paire"><span class="barre barre-entree" style="--h: <?= round($entrees / $maxFlux * 100) ?>%"></span><span class="barre barre-sortie" style="--h: <?= round($sorties / $maxFlux * 100) ?>%"></span></div><span class="graph-label"><?= $jours[date('D', $timestamp)] ?></span></div>
      <?php endfor; ?>
    </div>
  </article>
  <article class="operation carte-categories">
    <header class="carte-entete"><h3 class="carte-titre"><i class="fa-solid fa-tags" aria-hidden="true"></i> Par catégorie</h3></header>
    <?php if (!$categoriesAffichees): ?>
      <p class="op">Aucune catégorie disponible.</p>
    <?php else: ?>
      <ul class="liste-cat">
        <?php foreach ($categoriesAffichees as $index => $categorie):
          $pourcentage = $totalOperationsCategorie > 0 ? round(((int) $categorie['nombre_operations'] / $totalOperationsCategorie) * 100) : 0;
        ?>
          <li class="cat-ligne"><div class="cat-infos"><span class="cat-nom"><?= htmlspecialchars($categorie['libelle']) ?><span class="cat-flux"> · <?= $categorie['type_flux'] === 'entree' ? 'Entrée' : 'Sortie' ?></span></span><span class="cat-pct"><?= $pourcentage ?>&nbsp;%</span></div><div class="cat-piste" role="progressbar" aria-valuenow="<?= $pourcentage ?>" aria-valuemin="0" aria-valuemax="100"><span class="cat-remplissage" style="--w: <?= $pourcentage ?>%; --c: var(--cat-<?= ($index % 5) + 1 ?>)"></span></div></li>
        <?php endforeach; ?>
      </ul>
      <a class="lien-voir-plus" href="index.php?page=categorie">Voir plus &rarr;</a>
    <?php endif; ?>
  </article>
</section>
<section class="op-container">
  <div class="titre-avec-lien"><h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Opérations récentes</h2><a class="lien-voir-plus" href="index.php?page=operation">Voir plus d'opérations <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
  <div class="operation-op"><table><tr><th>Référence</th><th>Motif</th><th>Catégorie</th><th>Caisse</th><th>Saisi par</th><th>Date &amp; Heure</th><th>Montant</th><th>Statut</th></tr>
    <?php if (!$operationsRecentes): ?>
      <tr><td colspan="8" class="op">Aucune opération enregistrée.</td></tr>
    <?php else: foreach ($operationsRecentes as $operation):
      $entree = operationHistoriqueEstEntrante($operation);
      $referenceTransfert = referenceTransfertHistorique($operation);
      $statut = $operation['statut_de_validation'];
    ?>
      <tr><td class="op ref-op"><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td><td class="op"><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars($operation['caisse'] ?? '') ?></td><td class="op"><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td class="op"><?= htmlspecialchars(formaterDateCaissepro($operation['date_heure'], $formatDateCaissier, true)) ?></td><td class="op <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td class="op"><span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td></tr>
    <?php endforeach; endif; ?>
  </table></div>
</section>
