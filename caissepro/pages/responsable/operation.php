<?php
$recherche = isset($_GET['recherche']) && is_string($_GET['recherche'])
    ? trim($_GET['recherche'])
    : '';
$fluxParam = $_GET['flux'] ?? '';
$typeFlux = is_string($fluxParam) && in_array($fluxParam, ['entree', 'sortie'], true)
    ? $fluxParam
    : '';
$caisseParam = $_GET['caisse'] ?? '';
$idCaisseFiltre = is_string($caisseParam) && ctype_digit($caisseParam) ? $caisseParam : '';
$categorieParam = $_GET['categorie'] ?? '';
$idCategorieFiltre = is_string($categorieParam) && ctype_digit($categorieParam) ? $categorieParam : '';
$caissierParam = $_GET['caissier'] ?? '';
$idCaissierFiltre = is_string($caissierParam)
    && ctype_digit($caissierParam)
    && (int) $caissierParam > 0
    ? (int) $caissierParam
    : '';
$statutParam = $_GET['statut'] ?? '';
$statutFiltre = is_string($statutParam)
    && in_array($statutParam, ['en attente', 'valider', 'rejeter'], true)
    ? $statutParam
    : '';
$pageParam = isset($_GET['p']) && is_scalar($_GET['p'])
    ? filter_var($_GET['p'], FILTER_VALIDATE_INT)
    : 1;
$pageOperations = max(1, $pageParam === false ? 1 : $pageParam);
$parPage = 20;
$caisses = obtenirCaissesResponsable((int) $_SESSION['id']);
$caissesActives = array_values(array_filter(
    $caisses,
    static fn($caisse) => etatGestionActif($caisse['etat'] ?? null)
));
$categories = obtenirCategoriesResponsable((int) $_SESSION['id']);
$categoriesActives = obtenirCategoriesResponsable((int) $_SESSION['id'], 'actif');
$peutCreerOperation = $caissesActives && $categoriesActives;
$totalOperations = obtenirNombreOperationsResponsableFiltrees(
    (int) $_SESSION['id'], $recherche, $typeFlux, $idCaisseFiltre,
    $idCategorieFiltre, $statutFiltre, $idCaissierFiltre
);
$totalPages = max(1, (int) ceil($totalOperations / $parPage));
$pageOperations = min($pageOperations, $totalPages);
$operations = obtenirOperationsResponsableFiltrees(
    (int) $_SESSION['id'], $recherche, $typeFlux, $idCaisseFiltre,
    $idCategorieFiltre, $statutFiltre, $idCaissierFiltre,
    $parPage, ($pageOperations - 1) * $parPage
);
$parametresPagination = ['page' => 'operation'];
foreach ([
    'recherche' => $recherche,
    'flux' => $typeFlux,
    'caisse' => $idCaisseFiltre,
    'categorie' => $idCategorieFiltre,
    'statut' => $statutFiltre,
    'caissier' => $idCaissierFiltre
] as $nomParametre => $valeurParametre) {
    if ($valeurParametre !== '') {
        $parametresPagination[$nomParametre] = $valeurParametre;
    }
}
$donneesFormulaire = $_SESSION['responsable_operation_form'] ?? [];
unset($_SESSION['responsable_operation_form']);
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> Opérations</h2>
    <p class="pp">Saisie, suivi et validation</p>
  </div>
  <?php if ($peutCreerOperation): ?><a class="lien-dashboard-op" href="#modal-operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</a><?php endif; ?>
</div>
<div class="liste-operations">
  <div class="bloc-entete">
    <form class="entete-op" method="get" action="">
      <input type="hidden" name="page" value="operation">
      <?php if ($idCaissierFiltre !== ''): ?><input type="hidden" name="caissier" value="<?= $idCaissierFiltre ?>"><?php endif; ?>
      <input class="recherche-motif" type="text" id="recherche" name="recherche" value="<?= htmlspecialchars($recherche) ?>" placeholder="Recherchez un motif ou une référence">
      <select name="flux" id="filtre-flux" class="recherche-motif">
        <option value="">Tous les flux</option>
        <option value="entree" <?= $typeFlux === 'entree' ? 'selected' : '' ?>>Entrée</option>
        <option value="sortie" <?= $typeFlux === 'sortie' ? 'selected' : '' ?>>Sortie</option>
      </select>
      <select name="caisse" id="filtre-caisse" class="recherche-motif">
        <option value="">Toutes les caisses</option>
        <?php foreach ($caisses as $caisse): ?>
          <option value="<?= (int) $caisse['id_caisse'] ?>" <?= (string) $idCaisseFiltre === (string) $caisse['id_caisse'] ? 'selected' : '' ?>><?= htmlspecialchars($caisse['nom']) ?><?= etatGestionActif($caisse['etat'] ?? null) ? '' : ' · Inactive' ?></option>
        <?php endforeach; ?>
      </select>
      <select name="categorie" id="filtre-categorie" class="recherche-motif">
        <option value="">Toutes les catégories</option>
        <?php foreach ($categories as $categorie): ?>
          <option value="<?= (int) $categorie['id_categorie'] ?>" <?= (string) $idCategorieFiltre === (string) $categorie['id_categorie'] ? 'selected' : '' ?>><?= htmlspecialchars($categorie['libelle']) ?><?= etatGestionActif($categorie['etat'] ?? null) ? '' : ' · Inactive' ?></option>
        <?php endforeach; ?>
      </select>
      <select name="statut" class="recherche-motif">
        <option value="">Tous les statuts</option>
        <option value="en attente" <?= $statutFiltre === 'en attente' ? 'selected' : '' ?>>En attente</option>
        <option value="valider" <?= $statutFiltre === 'valider' ? 'selected' : '' ?>>Validée</option>
        <option value="rejeter" <?= $statutFiltre === 'rejeter' ? 'selected' : '' ?>>Rejetée</option>
      </select>
      <button type="submit" class="btn-modifier">Filtrer</button>
      <a class="btn-modifier" href="index.php?page=operation<?= $idCaissierFiltre !== '' ? '&amp;caissier=' . $idCaissierFiltre : '' ?>">Réinitialiser</a>
    </form>
  </div>
  <div class="operation-op">
    <table>
      <tr><th class="tableau-op">Référence</th><th class="tableau-op">Motif</th><th class="tableau-op">Catégorie</th><th class="tableau-op">Caisse</th><th class="tableau-op">Saisi par</th><th class="tableau-op">Date &amp; Heure</th><th class="tableau-op">Montant</th><th class="tableau-op">Statut</th><th class="tableau-op">Action</th></tr>
      <?php if (!$operations): ?>
        <tr><td colspan="9" class="op">Aucune opération trouvée.</td></tr>
      <?php else: foreach ($operations as $operation):
        $entree = operationHistoriqueEstEntrante($operation);
        $referenceTransfert = referenceTransfertHistorique($operation);
        $statut = $operation['statut_de_validation'];
        $dateValidation = !empty($operation['date_validation'])
            ? date('d/m/y H:i', strtotime($operation['date_validation']))
            : '';
        $validateur = formaterValidateurOperation($operation['validateur'] ?? '');
        $detailsValidation = trim($dateValidation . ($validateur !== '' ? ' · ' . $validateur : ''));
      ?>
        <tr>
          <td class="op ref-op"><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td>
          <td class="op"><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td>
          <td class="op"><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td>
          <td class="op"><?= htmlspecialchars($operation['caisse'] ?? '') ?></td>
          <td class="op"><?= htmlspecialchars(formaterAuteurOperationResponsable($operation)) ?></td>
          <td class="op"><?= htmlspecialchars(formaterDateResponsable($operation['date_heure'], $preferencesResponsable['format_date'], true)) ?></td>
          <td class="op <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td>
          <td class="op">
            <div class="statut-operation">
              <span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span>
              <?php if ($detailsValidation !== ''): ?>
                <small class="statut-operation-details" title="<?= htmlspecialchars($detailsValidation) ?>"><?= htmlspecialchars($detailsValidation) ?></small>
              <?php endif; ?>
            </div>
          </td>
          <td class="op">
            <?php rendreActionsOperationResponsable($operation, (int) $_SESSION['id']); ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </table>
  </div>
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
<div class="modal-fond" id="modal-operation" role="dialog" aria-modal="true" aria-labelledby="titre-operation">
  <a class="modal-arriere" href="#fermer" aria-label="Fermer"></a>
  <form class="modal-carte" method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenResponsable()) ?>">
    <input type="hidden" name="action" value="creer_operation">
    <div class="modal-entete"><div><h3 class="modal-titre" id="titre-operation"><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle opération</h3><p class="modal-sous-titre">Saisissez une entrée ou une sortie de caisse.</p></div><a class="modal-fermer" href="#fermer" aria-label="Fermer">&times;</a></div>
    <div class="param-ligne">
      <div class="champ-param"><label>Référence <span class="indice">(automatique)</span></label><input type="text" value="<?= htmlspecialchars(genererReferenceOperation()) ?>" readonly></div>
      <div class="champ-param"><label>Date et heure <span class="indice">(automatique)</span></label><input type="text" value="" readonly></div>
    </div>
    <div class="champ-param"><label for="op-motif">Motif</label><input type="text" id="op-motif" name="motif" value="<?= htmlspecialchars($donneesFormulaire['motif'] ?? '') ?>" required></div>
    <div class="param-ligne">
      <div class="champ-param"><label for="op-montant">Montant (FCFA)</label><input type="number" min="1" id="op-montant" name="montant" value="<?= htmlspecialchars($donneesFormulaire['montant'] ?? '') ?>" required></div>
      <div class="champ-param"><label for="op-categorie">Catégorie</label><select id="op-categorie" name="id_categorie" required><option value="">Sélectionner</option><?php foreach ($categoriesActives as $categorie): ?><option value="<?= (int) $categorie['id_categorie'] ?>" <?= (string) ($donneesFormulaire['id_categorie'] ?? '') === (string) $categorie['id_categorie'] ? 'selected' : '' ?>><?= htmlspecialchars($categorie['libelle']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="champ-param"><label for="op-caisse">Caisse</label>    <select id="op-caisse" name="id_caisse" required><option value="">Sélectionner</option><?php foreach ($caissesActives as $caisse): ?><option value="<?= (int) $caisse['id_caisse'] ?>" <?= (string) ($donneesFormulaire['id_caisse'] ?? '') === (string) $caisse['id_caisse'] ? 'selected' : '' ?>><?= htmlspecialchars($caisse['nom']) ?></option><?php endforeach; ?></select></div>
    <div class="champ-param"><label>Saisi par</label><input type="text" value="<?= htmlspecialchars(trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''))) ?>" readonly></div>
    <p class="modal-alerte">Statut initial : En attente. Une validation est requise.</p>
    <div class="modal-pied"><a class="btn-modifier btn-valider" href="#fermer">Annuler</a><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer l’opération</button></div>
  </form>
</div>
<?php endif; ?>
