<?php
$categories = obtenirCategoriesResponsable((int) $_SESSION['id'], 'tous');
$donneesFormulaire = $_SESSION['responsable_categorie_form'] ?? [];
unset($_SESSION['responsable_categorie_form']);
?>
<div class="entete"><div class="titre-tb"><h2><i class="fa-solid fa-tags" aria-hidden="true"></i> Catégories</h2><p class="pp">Libellés et type de flux</p></div></div>
<section class="flux-container categories-responsable-layout">
  <div class="stat liste-categories">
    <div class="table-categories-wrapper table-categories-wrapper-responsable">
    <table class="table-categories">
      <tr><th>Libellé</th><th>Type de flux</th><th>État</th><th>Validées</th><th>En attente</th><th>Rejetées</th><th class="col-total">Total validé</th><th>Actions</th></tr>
      <?php if (!$categories): ?>
        <tr><td colspan="8" class="libelle-cat">Aucune catégorie disponible.</td></tr>
      <?php else: foreach ($categories as $categorie): $categorieActive = etatGestionActif($categorie['etat']); ?>
        <tr>
          <td data-label="Libellé" class="libelle-cat"><i class="fa-solid fa-tag" aria-hidden="true"></i> <?= htmlspecialchars($categorie['libelle']) ?></td>
          <td data-label="Type de flux"><span class="badge <?= $categorie['type_flux'] === 'entree' ? 'badge-entree' : 'badge-sortie' ?>"><i class="fa-solid <?= $categorie['type_flux'] === 'entree' ? 'fa-arrow-down' : 'fa-arrow-up' ?>" aria-hidden="true"></i> <?= $categorie['type_flux'] === 'entree' ? 'Entrée' : 'Sortie' ?></span></td>
          <td data-label="État"><span class="badge <?= $categorieActive ? 'badge-validee' : 'badge-rejete' ?>"><?= $categorieActive ? 'Active' : 'Inactive' ?></span></td>
          <td data-label="Validées"><?= (int) $categorie['nombre_operations_validees'] ?></td>
          <td data-label="En attente"><?= (int) $categorie['nombre_operations_en_attente'] ?></td>
          <td data-label="Rejetées"><?= (int) $categorie['nombre_operations_rejetees'] ?></td>
          <td data-label="Total validé" class="col-total montant-total <?= $categorie['type_flux'] === 'entree' ? 'valeur-entree' : 'valeur-sortie' ?>"><?= number_format((float) $categorie['total_montant'], 0, ',', '&nbsp;') ?> FCFA</td>
          <td data-label="Actions"><a class="btn-modifier" href="#modifier-categorie-<?= (int) $categorie['id_categorie'] ?>"><i class="fa-solid <?= $categorieActive ? 'fa-pen' : 'fa-eye' ?>" aria-hidden="true"></i> <?= $categorieActive ? 'Modifier' : 'Consulter' ?></a></td>
        </tr>
      <?php endforeach; endif; ?>
    </table>
    </div>
  </div>
  <div class="operation form-categorie">
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenResponsable()) ?>">
      <input type="hidden" name="action" value="creer_categorie">
      <div class="titre-form"><h2><i class="fa-solid fa-circle-plus" aria-hidden="true"></i> Nouvelle catégorie</h2></div>
      <div class="champ"><label for="libelle">Libellé</label><input type="text" id="libelle" name="libelle" value="<?= htmlspecialchars($donneesFormulaire['libelle'] ?? '') ?>" placeholder="Ex. Loyer" required></div>
      <div class="champ"><label for="filtre-flux">Type de flux</label><select name="type_flux" id="filtre-flux" class="type-flux"><option value="entree">Entrée</option><option value="sortie">Sortie</option></select></div>
      <button type="submit" name="valider"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button>
    </form>
  </div>
</section>
<?php foreach ($categories as $categorie):
  $categorieDetail = obtenirCategorieResponsableParId((int) $categorie['id_categorie'], (int) $_SESSION['id']);
  $categorieActive = etatGestionActif($categorie['etat']);
?>
<div class="modal-fond" id="modifier-categorie-<?= (int) $categorie['id_categorie'] ?>" role="dialog" aria-modal="true" aria-labelledby="titre-modif-cat-<?= (int) $categorie['id_categorie'] ?>">
  <a class="modal-arriere" href="#" aria-label="Fermer"></a>
  <div class="modal-carte">
    <div class="modal-entete"><div><h2 class="modal-titre" id="titre-modif-cat-<?= (int) $categorie['id_categorie'] ?>"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> <?= $categorieActive ? 'Modifier la catégorie' : 'Consulter la catégorie' ?></h2><p class="modal-sous-titre"><?= htmlspecialchars($categorie['libelle']) ?> · <span class="badge <?= $categorieActive ? 'badge-validee' : 'badge-rejete' ?>"><?= $categorieActive ? 'Active' : 'Inactive' ?></span></p></div><a class="modal-fermer" href="#" aria-label="Fermer">&times;</a></div>
    <div class="modal-stats modal-stats-4">
      <div class="modal-stat"><span class="modal-stat-label">Validées</span><span class="modal-stat-valeur"><?= (int) $categorieDetail['nombre_operations_validees'] ?></span></div>
      <div class="modal-stat"><span class="modal-stat-label">En attente</span><span class="modal-stat-valeur"><?= (int) $categorieDetail['nombre_operations_en_attente'] ?></span></div>
      <div class="modal-stat"><span class="modal-stat-label">Rejetées</span><span class="modal-stat-valeur"><?= (int) $categorieDetail['nombre_operations_rejetees'] ?></span></div>
      <div class="modal-stat"><span class="modal-stat-label">Total validé</span><span class="modal-stat-valeur <?= $categorie['type_flux'] === 'entree' ? 'valeur-entree' : 'valeur-sortie' ?>"><?= number_format((float) $categorieDetail['total_montant'], 0, ',', '&nbsp;') ?> FCFA</span></div>
    </div>
    <form method="post" action="">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenResponsable()) ?>">
      <input type="hidden" name="action" value="modifier_categorie">
      <input type="hidden" name="id_categorie" value="<?= (int) $categorie['id_categorie'] ?>">
      <div class="champ-param"><label for="modif-cat-libelle-<?= (int) $categorie['id_categorie'] ?>">Libellé</label><input type="text" id="modif-cat-libelle-<?= (int) $categorie['id_categorie'] ?>" name="libelle" value="<?= htmlspecialchars($categorie['libelle']) ?>" required <?= $categorieActive ? '' : 'readonly' ?>></div>
      <div class="champ-param"><label for="modif-cat-flux-<?= (int) $categorie['id_categorie'] ?>">Type de flux</label><select id="modif-cat-flux-<?= (int) $categorie['id_categorie'] ?>" name="type_flux" <?= $categorieActive ? '' : 'disabled' ?>><option value="entree" <?= $categorie['type_flux'] === 'entree' ? 'selected' : '' ?>>Entrée</option><option value="sortie" <?= $categorie['type_flux'] === 'sortie' ? 'selected' : '' ?>>Sortie</option></select></div>
      <div class="modal-pied"><a class="btn-modifier" href="#">Fermer</a><?php if ($categorieActive): ?><button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Enregistrer</button><?php endif; ?></div>
    </form>
  </div>
</div>
<?php endforeach; ?>
