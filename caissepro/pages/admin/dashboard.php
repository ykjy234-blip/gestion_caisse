<?php
// Charge les indicateurs globaux, les listes actives et les données des graphiques du tableau de bord.
$totalEntrees = obtenirTotalMontantEntree();
$totalSorties = obtenirTotalMontantSortie();
$nombreAttente = obtenirNombreOperationsEnAttente();
$soldeTotal = obtenirSoldeTotal();
$categories = obtenirCategories('actif', true);
$caisses = obtenirCaisses('actif');
$caissesAvecActivite = [];
foreach ($caisses as $ordre => $caisse) {
    $resumeCaisse = obtenirResumeCaisse((int) $caisse['id_caisse']);
    $caissesAvecActivite[] = [
        'caisse' => $caisse,
        'resume' => $resumeCaisse,
        'volume_valide' => (float) $resumeCaisse['total_entrees'] + (float) $resumeCaisse['total_sorties'],
        'ordre' => $ordre
    ];
}
usort($caissesAvecActivite, static function ($caisseA, $caisseB) {
    $comparaison = (float) $caisseB['volume_valide'] <=> (float) $caisseA['volume_valide'];
    return $comparaison !== 0 ? $comparaison : $caisseA['ordre'] <=> $caisseB['ordre'];
});
$caissesAffichees = array_slice($caissesAvecActivite, 0, 3);
$peutCreerOperation = $categories && $caisses;
$operationsRecentes = obtenirOperationsRecentes(10);
$flux7Jours = obtenirFluxSeptDerniersJours();
usort($categories, static function ($categorieA, $categorieB) {
    $comparaison = (int) $categorieB['nombre_operations'] <=> (int) $categorieA['nombre_operations'];
    return $comparaison !== 0 ? $comparaison : strcasecmp($categorieA['libelle'], $categorieB['libelle']);
});
$categoriesAffichees = array_slice($categories, 0, 5);
$montantAttente = 0;
// Calcule le montant total actuellement en attente de validation.
foreach (obtenirOperationsEnAttente(true) as $operationAttente) {
    $montantAttente += (int) $operationAttente['montant'];
}
$totalOperationsCategorie = array_sum(array_map(fn($categorie) => (int) $categorie['nombre_operations'], $categories));
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Tableau de bord</h2>
    <p class="pp"><?= htmlspecialchars(formaterDateCaissepro(date('Y-m-d'), $formatDateAdministrateur)) ?></p>
  </div>
  <div class="dashboard-actions">
    <?php if ($peutCreerOperation): ?><a href="index.php?page=operation" class="lien-dashboard-op"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?>
    <?php rendreCentreNotifications('administrateur', obtenirCsrfToken()); ?>
  </div>
</div>
<section class="solde">
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Entrées</p><p class="info-valeur valeur-entree"><?= number_format((float) $totalEntrees, 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Sorties</p><p class="info-valeur valeur-sortie"><?= number_format((float) $totalSorties, 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Solde total</p><p class="info-valeur"><?= number_format((float) $soldeTotal, 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <a href="index.php?page=operation" class="transaction transaction-en-attente lien-dashboard-attente <?= (int) $nombreAttente > 0 ? 'notification-action-requise' : '' ?>" aria-label="Voir les opérations à valider">
    <span class="notification-caisse" role="img" aria-label="<?= (int) $nombreAttente ?> opérations en attente"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $nombreAttente ?></span>
    <div class="info-carte"><p class="info-label"><i class="fa-solid fa-clock" aria-hidden="true"></i> À valider</p><p class="info-valeur valeur-attente"><?= (int) $nombreAttente ?> opération(s)</p><p class="info-sous"><?= number_format((float) $montantAttente, 0, ',', '&nbsp;') ?> FCFA en attente</p></div>
  </a>
</section>
<section class="flux-container">
  <article class="stat carte-flux">
    <header class="carte-entete"><h3 class="carte-titre"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Flux des 7 derniers jours</h3><ul class="legende"><li><span class="pastille pastille-entree"></span>Entrées</li><li><span class="pastille pastille-sortie"></span>Sorties</li></ul></header>
    <div class="graph-barres" role="img" aria-label="Histogramme des entrées et sorties des 7 derniers jours">
      <?php
      $maxFlux = 1;
      for ($jourOffset = 6; $jourOffset >= 0; $jourOffset--) {
          $cleJour = date('Y-m-d', strtotime("-{$jourOffset} days"));
          $maxFlux = max($maxFlux, (float) ($flux7Jours[$cleJour]['entrees'] ?? 0), (float) ($flux7Jours[$cleJour]['sorties'] ?? 0));
      }
      for ($jourOffset = 6; $jourOffset >= 0; $jourOffset--):
          $timestamp = strtotime("-{$jourOffset} days");
          $cleJour = date('Y-m-d', $timestamp);
          $entrees = (float) ($flux7Jours[$cleJour]['entrees'] ?? 0);
          $sorties = (float) ($flux7Jours[$cleJour]['sorties'] ?? 0);
          $joursCourts = ['Mon' => 'lun.', 'Tue' => 'mar.', 'Wed' => 'mer.', 'Thu' => 'jeu.', 'Fri' => 'ven.', 'Sat' => 'sam.', 'Sun' => 'dim.'];
          $jourCourt = $joursCourts[date('D', $timestamp)] ?? date('d/m', $timestamp);
      ?>
        <div class="graph-jour"><div class="graph-paire"><span class="barre barre-entree" style="--h: <?= round($entrees / $maxFlux * 100) ?>%"></span><span class="barre barre-sortie" style="--h: <?= round($sorties / $maxFlux * 100) ?>%"></span></div><span class="graph-label"><?= htmlspecialchars($jourCourt) ?></span></div>
      <?php endfor; ?>
    </div>
  </article>
  <article class="operation carte-categories">
    <header class="carte-entete"><h3 class="carte-titre"><i class="fa-solid fa-chart-pie" aria-hidden="true"></i> Par catégorie</h3></header>
    <?php if (!$categories): ?>
      <p class="op">Aucune catégorie disponible.</p>
    <?php else: ?>
      <ul class="liste-cat">
        <?php foreach ($categoriesAffichees as $index => $categorie):
          $pourcentage = $totalOperationsCategorie > 0 ? round(((int) $categorie['nombre_operations'] / $totalOperationsCategorie) * 100) : 0;
        ?>
          <li class="cat-ligne"><div class="cat-infos"><span class="cat-nom"><?= htmlspecialchars($categorie['libelle']) ?><span class="cat-flux"> · <?= $categorie['type_flux'] === 'entree' ? 'Entrée' : 'Sortie' ?></span></span><span class="cat-pct"><?= (int) $pourcentage ?>&nbsp;%</span></div><div class="cat-piste" role="progressbar" aria-valuenow="<?= (int) $pourcentage ?>" aria-valuemin="0" aria-valuemax="100"><span class="cat-remplissage" style="--w: <?= (int) $pourcentage ?>%; --c: var(--cat-<?= ($index % 5) + 1 ?>)"></span></div></li>
        <?php endforeach; ?>
      </ul>
      <a class="lien-voir-plus" href="index.php?page=categorie">Voir plus &rarr;</a>
    <?php endif; ?>
  </article>
</section>
<section class="caisse-container">
  <div class="titre titre-avec-lien"><h2><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Caisses</h2><a class="lien-voir-plus" href="index.php?page=caisse">Voir plus de caisses &rarr;</a></div>
  <?php if (!$caissesAffichees): ?>
    <p class="op">Aucune caisse enregistrée.</p>
  <?php else: ?>
    <div class="caisse">
      <?php foreach ($caissesAffichees as $caisseAvecActivite):
        $caisse = $caisseAvecActivite['caisse'];
        $resume = $caisseAvecActivite['resume'];
        $solde = obtenirSoldeCaisse((int) $caisse['id_caisse']);
      ?>
        <a class="caisse-items <?= (int) $resume['operations_en_attente'] > 0 ? 'caisse-en-attente' : '' ?> lien-caisse-dashboard" href="index.php?page=caisse#detail-caisse-<?= (int) $caisse['id_caisse'] ?>">
          <?php if ((int) $resume['operations_en_attente'] > 0): ?><span class="notification-caisse"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resume['operations_en_attente'] ?></span><?php endif; ?>
          <div class="info-carte">
            <p class="caisse-nom"><i class="fa-solid fa-wallet" aria-hidden="true"></i> <?= htmlspecialchars($caisse['nom']) ?></p>
            <p class="caisse-code"><?= htmlspecialchars($caisse['reference']) ?></p>
            <p class="info-valeur"><?= number_format((float) $solde, 0, ',', '&nbsp;') ?> FCFA</p>
            <dl class="caisse-resume">
              <div class="resume-ligne"><dt>Entrées</dt><dd class="valeur-entree"><?= number_format((float) $resume['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
              <div class="resume-ligne"><dt>Sorties</dt><dd class="valeur-sortie"><?= number_format((float) $resume['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
              <div class="resume-ligne"><dt>À valider</dt><dd class="valeur-attente"><?= (int) $resume['operations_en_attente'] ?> · <?= number_format((float) $resume['montant_en_attente'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
            </dl>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<section class="op-container">
  <div class="titre-avec-lien"><h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Opérations récentes</h2><a class="lien-voir-plus" href="index.php?page=operation">Voir plus d'opérations &rarr;</a></div>
  <div class="operation-op">
    <table>
      <tr><th>Référence</th><th>Motif</th><th>Catégorie</th><th>Caisse</th><th>Saisi par</th><th>Date &amp; Heure</th><th>Montant</th><th>Statut</th><th>Actions</th></tr>
      <?php if (!$operationsRecentes): ?>
        <tr><td colspan="9" class="op">Aucune opération trouvée.</td></tr>
      <?php else: ?>
        <?php foreach ($operationsRecentes as $operation): ?>
          <?php $estEntree = ($operation['type_flux'] ?? '') === 'entree'; ?>
          <tr>
            <td class="op ref-op"><?= htmlspecialchars($operation['reference']) ?></td><td class="op"><?= htmlspecialchars($operation['motif']) ?></td><td class="op"><?= htmlspecialchars($operation['categorie'] ?? '') ?></td><td class="op"><?= htmlspecialchars($operation['caisse'] ?? '') ?></td><td class="op"><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td class="op"><?= htmlspecialchars(formaterDateCaissepro($operation['date_heure'], $formatDateAdministrateur, true)) ?></td>
            <td class="op <?= $estEntree ? 'montant-entree' : 'montant-sortie' ?>"><?= $estEntree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td>
            <td class="op"><span class="badge <?= $operation['statut_de_validation'] === 'valider' ? 'badge-validee' : ($operation['statut_de_validation'] === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $operation['statut_de_validation'] === 'valider' ? 'Validée' : ($operation['statut_de_validation'] === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td>
            <td class="op">
              <?php if ($operation['statut_de_validation'] === 'en attente'): ?>
                <?php if (!empty($operation['est_depense_transfert'])): ?>
                  <span title="Cette dépense doit être traitée avec son transfert.">À traiter avec le transfert</span>
                <?php else: ?>
                  <form method="post" action="" class="cellule-actions cellule-actions-icones">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfToken()) ?>">
                    <input type="hidden" name="id_operation" value="<?= (int) $operation['id_operation'] ?>">
                    <button type="submit" name="action" value="valider_operation" class="btn-enregistrer"><i class="fa-solid fa-check"></i></button>
                    <button type="submit" name="action" value="rejeter_operation" class="btn-rejeter"><i class="fa-solid fa-xmark"></i></button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </table>
  </div>
</section>