<?php
$recherche = isset($_GET['recherche']) && is_string($_GET['recherche'])
    ? trim($_GET['recherche'])
    : '';
$fluxParam = $_GET['flux'] ?? '';
$typeFlux = is_string($fluxParam) && in_array($fluxParam, ['entree', 'sortie'], true)
    ? $fluxParam
    : '';
$statutParam = $_GET['statut'] ?? '';
$statut = is_string($statutParam)
    && in_array($statutParam, ['en attente', 'valider', 'rejeter'], true)
    ? $statutParam
    : '';
$caisseParam = $_GET['caisse'] ?? '';
$idCaisseFiltre = is_string($caisseParam)
    && ctype_digit($caisseParam)
    && (int) $caisseParam > 0
    ? (int) $caisseParam
    : null;
$pageParam = isset($_GET['p']) && is_scalar($_GET['p'])
    ? filter_var($_GET['p'], FILTER_VALIDATE_INT)
    : 1;
$pageOperations = max(1, $pageParam === false ? 1 : $pageParam);
$parPage = 20;
$caisses = obtenirCaissesCaissier((int) $_SESSION['id']);
if ($idCaisseFiltre !== null
    && !in_array($idCaisseFiltre, array_map('intval', array_column($caisses, 'id_caisse')), true)) {
    $idCaisseFiltre = null;
}
$caissesActives = array_values(array_filter($caisses, static fn($item) => etatGestionActif($item['etat'] ?? null)));
$caissesFonction = obtenirCaisseCaissier((int) $_SESSION['id']);
$caisse = count($caisses) === 1 ? $caisses[0] : ($caissesFonction[0] ?? null);
$categories = obtenirCategoriesActivesCaissier();
$peutCreerOperation = $caissesActives && $categories;
$totalOperations = obtenirNombreOperationsCaisseCaissierFiltres(
    (int) $_SESSION['id'],
    $recherche,
    $typeFlux,
    $statut,
    '',
    '',
    $idCaisseFiltre
);
$totalPages = max(1, (int) ceil($totalOperations / $parPage));
$pageOperations = min($pageOperations, $totalPages);
$operations = obtenirOperationsCaisseCaissierFiltres(
    (int) $_SESSION['id'],
    $recherche,
    $typeFlux,
    $statut,
    '',
    '',
    $idCaisseFiltre,
    $parPage,
    ($pageOperations - 1) * $parPage
);
$parametresPagination = ['page' => 'operation'];
if ($recherche !== '') {
    $parametresPagination['recherche'] = $recherche;
}
if ($typeFlux !== '') {
    $parametresPagination['flux'] = $typeFlux;
}
if ($statut !== '') {
    $parametresPagination['statut'] = $statut;
}
if ($idCaisseFiltre !== null) {
    $parametresPagination['caisse'] = $idCaisseFiltre;
}
$donneesFormulaire = $_SESSION['caissier_operation_form'] ?? [];
unset($_SESSION['caissier_operation_form']);
?>
<div class="entete"><div class="titre-tb"><h2><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> Opérations</h2><p class="pp">Saisie, suivi et validation</p></div><?php if ($peutCreerOperation): ?><a class="lien-dashboard-op" href="#modal-operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?></div>
<div class="liste-operations">
  <div class="bloc-entete">
    <form class="entete-op" method="get" action=""><input type="hidden" name="page" value="operation"><input class="recherche-motif" type="text" name="recherche" value="<?= htmlspecialchars($recherche) ?>" placeholder="Recherchez un motif ou une référence"><select name="flux" class="recherche-motif"><option value="">Tous les flux</option><option value="entree" <?= $typeFlux === 'entree' ? 'selected' : '' ?>>Entrée</option><option value="sortie" <?= $typeFlux === 'sortie' ? 'selected' : '' ?>>Sortie</option></select><select name="caisse" class="recherche-motif"><option value="">Toutes les caisses</option><?php foreach ($caisses as $caisseFiltre): ?><option value="<?= (int) $caisseFiltre['id_caisse'] ?>" <?= $idCaisseFiltre === (int) $caisseFiltre['id_caisse'] ? 'selected' : '' ?>><?= htmlspecialchars($caisseFiltre['nom']) ?></option><?php endforeach; ?></select><select name="statut" class="recherche-motif"><option value="">Tous les statuts</option><option value="en attente" <?= $statut === 'en attente' ? 'selected' : '' ?>>En attente</option><option value="valider" <?= $statut === 'valider' ? 'selected' : '' ?>>Validée</option><option value="rejeter" <?= $statut === 'rejeter' ? 'selected' : '' ?>>Rejetée</option></select><button type="submit" class="btn-modifier">Filtrer</button><a class="btn-modifier" href="index.php?page=operation">Réinitialiser</a></form>
  </div>
  <div class="operation-op"><table><tr><th class="tableau-op">Référence</th><th class="tableau-op">Motif</th><th class="tableau-op">Catégorie</th><th class="tableau-op">Caisse</th><th class="tableau-op">Saisi par</th><th class="tableau-op">Date &amp; Heure</th><th class="tableau-op">Montant</th><th class="tableau-op">Statut</th></tr>
    <?php if (!$operations): ?>
      <tr><td colspan="8" class="op">Aucune opération trouvée.</td></tr>
    <?php else: foreach ($operations as $operation):
      $entree = operationHistoriqueEstEntrante($operation);
      $referenceTransfert = referenceTransfertHistorique($operation);
      $statutOperation = $operation['statut_de_validation'];
      $dateValidation = !empty($operation['date_validation'])
          ? formaterDateCaissepro($operation['date_validation'], $formatDateCaissier, true)
          : '';
      $validateurBrut = !empty($operation['validateur_admin'])
          ? 'administrateur ' . $operation['validateur_admin']
          : (!empty($operation['validateur_responsable']) ? 'responsable ' . $operation['validateur_responsable'] : '');
      $validateur = formaterValidateurOperation($validateurBrut);
      $detailsValidation = trim($dateValidation . ($validateur !== '' ? ' · ' . $validateur : ''));
    ?>
      <tr><td class="op ref-op"><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td><td class="op"><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td><td class="op"><?= htmlspecialchars($operation['caisse'] ?? '') ?></td><td class="op"><?= htmlspecialchars($operation['auteur'] ?? '') ?></td><td class="op"><?= htmlspecialchars(formaterDateCaissepro($operation['date_heure'], $formatDateCaissier, true)) ?></td><td class="op <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td class="op"><div class="statut-operation"><span class="badge <?= $statutOperation === 'valider' ? 'badge-validee' : ($statutOperation === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statutOperation === 'valider' ? 'Validée' : ($statutOperation === 'rejeter' ? 'Rejetée' : 'En attente') ?></span><?php if ($detailsValidation !== ''): ?><small class="statut-operation-details" title="<?= htmlspecialchars($detailsValidation) ?>"><?= htmlspecialchars($detailsValidation) ?></small><?php endif; ?></div></td></tr>
    <?php endforeach; endif; ?>
  </table></div>
  <div class="pagination-operations">
    <p><?= count($operations) ?> opération(s) affichée(s) sur <?= $totalOperations ?><?= $totalPages > 1 ? ' · page ' . $pageOperations . ' sur ' . $totalPages : '' ?></p>
    <?php if ($totalPages > 1): ?>
      <nav aria-label="Pagination des opérations">
        <?php if ($pageOperations > 1): ?>
          <?php $parametresPagination['p'] = $pageOperations - 1; ?>
          <a class="btn-modifier" href="index.php?<?= htmlspecialchars(http_build_query($parametresPagination), ENT_QUOTES, 'UTF-8') ?>">Précédent</a>
        <?php endif; ?>
        <?php if ($pageOperations < $totalPages): ?>
          <?php $parametresPagination['p'] = $pageOperations + 1; ?>
          <a class="btn-modifier" href="index.php?<?= htmlspecialchars(http_build_query($parametresPagination), ENT_QUOTES, 'UTF-8') ?>">Suivant</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>
</div>
<?php if ($peutCreerOperation): ?>
<div class="modal-fond" id="modal-operation" role="dialog" aria-modal="true" aria-labelledby="titre-operation"><a class="modal-arriere" href="#fermer" aria-label="Fermer"></a><form class="modal-carte" method="post" action=""><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenCaissier()) ?>"><input type="hidden" name="action" value="creer_operation"><div class="modal-entete"><div><h3 class="modal-titre" id="titre-operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</h3><p class="modal-sous-titre">Saisissez une entrée ou une sortie dans une caisse active.</p></div><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a></div><div class="param-ligne"><div class="champ-param"><label>Référence <span class="indice">(automatique)</span></label><input type="text" value="<?= htmlspecialchars(genererReferenceOperation()) ?>" readonly></div><div class="champ-param"><label for="op-caisse">Caisse</label><?php if (count($caissesActives) === 1): ?><input type="text" value="<?= htmlspecialchars($caissesActives[0]['nom']) ?>" readonly><input type="hidden" name="id_caisse" value="<?= (int) $caissesActives[0]['id_caisse'] ?>"><?php else: ?><select id="op-caisse" name="id_caisse" required><option value="">Sélectionner une caisse</option><?php foreach ($caissesActives as $caisseActive): ?><option value="<?= (int) $caisseActive['id_caisse'] ?>" <?= (string) ($donneesFormulaire['id_caisse'] ?? '') === (string) $caisseActive['id_caisse'] ? 'selected' : '' ?>><?= htmlspecialchars($caisseActive['nom']) ?></option><?php endforeach; ?></select><?php endif; ?></div></div><div class="champ-param"><label for="op-motif">Motif</label><input type="text" id="op-motif" name="motif" value="<?= htmlspecialchars($donneesFormulaire['motif'] ?? '') ?>" required></div><div class="param-ligne"><div class="champ-param"><label for="op-montant">Montant (FCFA)</label><input type="number" min="1" id="op-montant" name="montant" value="<?= htmlspecialchars($donneesFormulaire['montant'] ?? '') ?>" required></div><div class="champ-param"><label for="op-categorie">Catégorie</label><select id="op-categorie" name="id_categorie" required><option value="">Sélectionner</option><?php foreach ($categories as $categorie): ?><option value="<?= (int) $categorie['id_categorie'] ?>" <?= (string) ($donneesFormulaire['id_categorie'] ?? '') === (string) $categorie['id_categorie'] ? 'selected' : '' ?>><?= htmlspecialchars($categorie['libelle']) ?></option><?php endforeach; ?></select></div></div><div class="champ-param"><label>Saisi par</label><input type="text" value="<?= htmlspecialchars(trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''))) ?>" readonly></div><p class="modal-alerte">Statut initial : En attente.</p><div class="modal-pied"><a class="btn-modifier btn-valider" href="#fermer">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer l’opération</button></div></form></div>
<?php endif; ?>
