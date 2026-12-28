<?php
// Assemble les données du périmètre du responsable, notamment ses caisses et ses caissiers.
$idResponsable = (int) $_SESSION['id'];
$resume = obtenirResumeResponsable($idResponsable);
$caisses = obtenirCaissesResponsable($idResponsable);
$caissesActives = array_filter($caisses, static fn($caisse) => etatGestionActif($caisse['etat'] ?? null));
$caissiers = array_values(array_filter(
    rechercherCaissiersResponsable($idResponsable),
    static fn($caissier) => etatGestionActif($caissier['etat_caisse'] ?? null)
));
$volumesValidesParCaisse = [];
$caissiersAvecActivite = [];
foreach ($caissiers as $ordre => $caissier) {
    $idCaisse = (int) $caissier['id_caisse'];
    if (!array_key_exists($idCaisse, $volumesValidesParCaisse)) {
        $resumeCaisse = obtenirResumeCaisse($idCaisse);
        $volumesValidesParCaisse[$idCaisse] =
            (float) $resumeCaisse['total_entrees'] + (float) $resumeCaisse['total_sorties'];
    }
    $caissiersAvecActivite[] = [
        'caissier' => $caissier,
        'volume_valide' => $volumesValidesParCaisse[$idCaisse],
        'ordre' => $ordre
    ];
}
usort($caissiersAvecActivite, static function ($caissierA, $caissierB) {
    $comparaison = (float) $caissierB['volume_valide'] <=> (float) $caissierA['volume_valide'];
    return $comparaison !== 0 ? $comparaison : $caissierA['ordre'] <=> $caissierB['ordre'];
});
$caissiersAffiches = array_slice($caissiersAvecActivite, 0, 2);
$categories = obtenirCategoriesResponsable($idResponsable, 'actif', true);
$peutCreerOperation = $caissesActives && $categories;
$operationsRecentes = obtenirOperationsResponsable($idResponsable);
$operationsRecentes = array_slice($operationsRecentes, 0, 10);
$flux = obtenirFluxSeptJoursResponsable($idResponsable);
$caissesPersonnelles = obtenirCaissePersonnelleResponsable($idResponsable);
$soldeTotal = 0;
$montantAttente = 0;
$caissesSoldeNegatif = [];
foreach ($caisses as $caisse) {
    if (!etatGestionActif($caisse['etat'] ?? null)) {
        continue;
    }
    $solde = obtenirSoldeCaisse((int) $caisse['id_caisse']);
    $soldeTotal += (float) $solde;
    if ($solde < 0) {
        $caissesSoldeNegatif[] = $caisse['nom'];
    }
    $resumeCaisse = obtenirResumeCaisse((int) $caisse['id_caisse']);
    $montantAttente += (float) $resumeCaisse['montant_en_attente'];
}
$totalOperationsCategorie = array_sum(array_map(static fn($categorie) => (int) $categorie['nombre_operations'], $categories));
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-chart-line" aria-hidden="true"></i> Tableau de bord</h2>
    <p class="pp"><?= htmlspecialchars(formaterDateResponsable(date('Y-m-d'), $preferencesResponsable['format_date'])) ?></p>
  </div>
  <div class="dashboard-actions">
    <?php if ($peutCreerOperation): ?><a href="index.php?page=operation" class="lien-dashboard-op"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?>
    <?php rendreCentreNotifications('responsable', obtenirCsrfTokenResponsable()); ?>
  </div>
</div>
<?php if ((int) $preferencesResponsable['notif_negatif'] === 1 && $caissesSoldeNegatif): ?>
  <p class="modal-alerte" role="alert">Solde négatif détecté pour : <?= htmlspecialchars(implode(', ', $caissesSoldeNegatif)) ?>.</p>
<?php endif; ?>
<section class="solde">
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i> Entrées</p><p class="info-valeur valeur-entree"><?= number_format((float) $resume['entrees'], 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i> Sorties</p><p class="info-valeur valeur-sortie"><?= number_format((float) $resume['sorties'], 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <div class="transaction"><div class="info-carte"><p class="info-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Solde total</p><p class="info-valeur"><?= number_format($soldeTotal, 0, ',', '&nbsp;') ?> FCFA</p><p class="info-sous">Opérations validées</p></div></div>
  <a href="index.php?page=operation" class="transaction transaction-en-attente lien-dashboard-attente <?= (int) $preferencesResponsable['notif_attente'] === 1 && (int) $resume['en_attente'] > 0 ? 'notification-action-requise' : '' ?>" aria-label="Voir les opérations à valider"><?php if ((int) $preferencesResponsable['notif_attente'] === 1): ?><span class="notification-caisse" role="img" aria-label="<?= (int) $resume['en_attente'] ?> opérations en attente"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resume['en_attente'] ?></span><?php endif; ?><div class="info-carte"><p class="info-label"><i class="fa-solid fa-clock" aria-hidden="true"></i> À valider</p><p class="info-valeur valeur-attente"><?= (int) $resume['en_attente'] ?> opération(s)</p><p class="info-sous"><?= number_format($montantAttente, 0, ',', '&nbsp;') ?> FCFA en attente</p></div></a>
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
    <?php if (!$categories): ?>
      <p class="op">Aucune catégorie disponible.</p>
    <?php else: ?>
      <ul class="liste-cat">
        <?php foreach (array_slice($categories, 0, 5) as $index => $categorie):
          $pct = $totalOperationsCategorie > 0 ? round(((int) $categorie['nombre_operations'] / $totalOperationsCategorie) * 100) : 0;
        ?>
          <li class="cat-ligne"><div class="cat-infos"><span class="cat-nom"><?= htmlspecialchars($categorie['libelle']) ?><span class="cat-flux"> · <?= $categorie['type_flux'] === 'entree' ? 'Entrée' : 'Sortie' ?></span></span><span class="cat-pct"><?= $pct ?>&nbsp;%</span></div><div class="cat-piste" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span class="cat-remplissage" style="--w: <?= $pct ?>%; --c: var(--cat-<?= ($index % 5) + 1 ?>)"></span></div></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </article>
</section>
<section class="caisses-dashboard">
  <article class="caisse-container" aria-labelledby="titre-mes-caissiers">
    <div class="titre-avec-lien"><h3 class="caisses-titre" id="titre-mes-caissiers"><i class="fa-solid fa-users" aria-hidden="true"></i> Mes caissiers</h3><a class="lien-voir-plus" href="index.php?page=mescaissiers">Voir plus de caissiers <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
    <?php if (!$caissiers): ?>
      <p class="op">Aucun caissier affilié.</p>
    <?php else: ?>
      <div class="caisse">
        <?php foreach ($caissiersAffiches as $caissierAvecActivite):
          $caissier = $caissierAvecActivite['caissier'];
          $resumeCaissier = obtenirResumeCaissierResponsable(
              $idResponsable,
              (int) $caissier['id_caissier'],
              (int) $caissier['id_caisse']
          );
          $initiales = mb_strtoupper(mb_substr($caissier['prenom'], 0, 1) . mb_substr($caissier['nom'], 0, 1));
          $caissierActif = caissierResponsableActif($caissier);
          $caisseActif = etatGestionActif($caissier['etat_caisse'] ?? null);
        ?>
          <a class="caisse-items caisse-tuile <?= (int) $resumeCaissier['nombre_attente'] > 0 ? 'caisse-en-attente' : '' ?> lien-caisse-dashboard" href="index.php?page=mescaissiers#detail-caissier-<?= (int) $caissier['id_caissier'] ?>-<?= (int) $caissier['id_caisse'] ?>">
            <?php if ((int) $preferencesResponsable['notif_attente'] === 1 && (int) $resumeCaissier['nombre_attente'] > 0): ?><span class="notification-caisse"><i class="fa-solid fa-bell" aria-hidden="true"></i> <?= (int) $resumeCaissier['nombre_attente'] ?></span><?php endif; ?>
            <div class="avatar-nom"><span class="avatar"><?= htmlspecialchars($initiales) ?></span><div class="caissier-infos"><strong><?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?></strong><span class="caisse-code"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> <?= htmlspecialchars($caissier['caisse']) ?></span></div></div>
            <span class="badge <?= $caissierActif ? 'badge-validee' : 'badge-rejete' ?>">Caissier <?= $caissierActif ? 'actif' : 'inactif' ?></span>
            <span class="badge <?= $caisseActif ? 'badge-validee' : 'badge-rejete' ?>">Caisse <?= $caisseActif ? 'active' : 'inactive' ?></span>
            <p class="info-valeur"><?= number_format((float) $resumeCaissier['entrees'] - (float) $resumeCaissier['sorties'], 0, ',', '&nbsp;') ?> FCFA</p>
            <?php if ((int) $preferencesResponsable['notif_attente'] === 1 && (int) $resumeCaissier['nombre_attente'] > 0): ?><span class="badge badge-attente"><?= (int) $resumeCaissier['nombre_attente'] ?> opération en attente</span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>
  <?php if ($caissesPersonnelles): ?>
    <?php foreach (array_slice($caissesPersonnelles, 0, 1) as $caissePersonnelle):
      $caissePersonnelleActive = etatGestionActif($caissePersonnelle['etat'] ?? null);
      $resumeCaissePersonnelle = obtenirResumeCaisse((int) $caissePersonnelle['id_caisse']);
      $soldeCaissePersonnelle = obtenirSoldeCaisse((int) $caissePersonnelle['id_caisse']);
    ?>
      <a class="caisse-container carte-ma-caisse lien-caisse-dashboard <?= !$caissePersonnelleActive ? 'caisse-supprimee' : ((int) $resumeCaissePersonnelle['operations_en_attente'] > 0 ? 'caisse-en-attente' : '') ?>" href="index.php?page=caisse" aria-labelledby="titre-ma-caisse-<?= (int) $caissePersonnelle['id_caisse'] ?>">
        <h3 class="carte-titre" id="titre-ma-caisse-<?= (int) $caissePersonnelle['id_caisse'] ?>"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Ma caisse</h3>
        <dl class="info-liste">
          <div class="info-ligne"><dt>Caisse</dt><dd><?= htmlspecialchars($caissePersonnelle['nom']) ?> · <?= htmlspecialchars($caissePersonnelle['reference']) ?></dd></div>
          <div class="info-ligne"><dt>Solde</dt><dd><?= number_format((float) $soldeCaissePersonnelle, 0, ',', '&nbsp;') ?> FCFA</dd></div>
          <div class="info-ligne"><dt>Entrées</dt><dd class="valeur-entree"><?= number_format((float) $resumeCaissePersonnelle['total_entrees'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
          <div class="info-ligne"><dt>Sorties</dt><dd class="valeur-sortie"><?= number_format((float) $resumeCaissePersonnelle['total_sorties'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
          <div class="info-ligne"><dt>En attente</dt><dd class="valeur-attente"><?= (int) $resumeCaissePersonnelle['operations_en_attente'] ?> · <?= number_format((float) $resumeCaissePersonnelle['montant_en_attente'], 0, ',', '&nbsp;') ?> FCFA</dd></div>
          <div class="info-ligne"><dt>État</dt><dd><span class="badge <?= $caissePersonnelleActive ? 'badge-validee' : 'badge-rejete' ?>"><?= $caissePersonnelleActive ? 'Active' : 'Inactive' ?></span></dd></div>
        </dl>
      </a>
    <?php endforeach; ?>
  <?php else: ?>
  <article class="caisse-container carte-ma-caisse">
    <h3 class="carte-titre" id="titre-ma-caisse"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Ma caisse</h3>
    <p class="op">Vous n’avez pas de caisse affiliée pour le moment.</p>
  </article>
  <?php endif; ?>
</section>
<section class="op-container">
  <div class="titre-avec-lien"><h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Opérations récentes</h2><a class="lien-voir-plus" href="index.php?page=operation">Voir plus d'opérations <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
  <div class="operation-op"><table><tr><th>Référence</th><th>Motif</th><th>Catégorie</th><th>Caisse</th><th>Saisi par</th><th>Date &amp; Heure</th><th>Montant</th><th>Statut</th><th>Actions</th></tr>
    <?php if (!$operationsRecentes): ?>
      <tr><td colspan="9" class="op">Aucune opération trouvée.</td></tr>
    <?php else: foreach ($operationsRecentes as $operation):
      $entree = operationHistoriqueEstEntrante($operation);
      $referenceTransfert = referenceTransfertHistorique($operation);
      $statut = $operation['statut_de_validation'];
    ?>
      <tr><td class="op ref-op"><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td><td class="op"><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars($operation['caisse'] ?? '') ?></td><td class="op"><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td class="op"><?= htmlspecialchars(formaterDateResponsable($operation['date_heure'], $preferencesResponsable['format_date'], true)) ?></td><td class="op <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td class="op"><span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td><td class="op"><?php if ($statut === 'en attente' && !operationHistoriqueLieeATransfert($operation)): ?><form method="post" action="" class="cellule-actions cellule-actions-icones"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenResponsable()) ?>"><input type="hidden" name="id_operation" value="<?= (int) $operation['id_operation'] ?>"><button type="submit" name="action" value="valider_operation" class="btn-enregistrer" aria-label="Valider l’opération" title="Valider"><i class="fa-solid fa-check" aria-hidden="true"></i></button><button type="submit" name="action" value="rejeter_operation" class="btn-rejeter" aria-label="Rejeter l’opération" title="Rejeter"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></form><?php elseif ($statut === 'en attente'): ?><small>Traitement réservé à l’administrateur</small><?php endif; ?></td></tr>
    <?php endforeach; endif; ?>
  </table></div>
</section>
