<?php
$categories = obtenirCategoriesCaissier((int) $_SESSION['id']);
?>
<div class="entete"><div class="titre-tb"><h2><i class="fa-solid fa-tags" aria-hidden="true"></i> Catégories</h2><p class="pp">Catégories disponibles et opérations associées</p></div></div>
<section class="flux-container">
  <div class="stat liste-categories">
    <div class="table-categories-wrapper">
    <table class="table-categories">
      <colgroup>
        <col style="width:20%">
        <col style="width:12%">
        <col style="width:9%">
        <col style="width:10%">
        <col style="width:9%">
        <col style="width:20%">
        <col style="width:20%">
      </colgroup>
      <tr><th>Libellé</th><th>Type de flux</th><th>Validées</th><th>En attente</th><th>Rejetées</th><th class="col-total">Total validé</th><th>Actions</th></tr>
      <?php if (!$categories): ?>
        <tr><td colspan="7" class="libelle-cat">Aucune catégorie active disponible.</td></tr>
      <?php else: foreach ($categories as $categorie): ?>
        <tr>
          <td data-label="Libellé" class="libelle-cat"><i class="fa-solid fa-tag" aria-hidden="true"></i> <?= htmlspecialchars($categorie['libelle']) ?></td>
          <td data-label="Type de flux"><span class="badge <?= $categorie['type_flux'] === 'entree' ? 'badge-entree' : 'badge-sortie' ?>"><i class="fa-solid <?= $categorie['type_flux'] === 'entree' ? 'fa-arrow-down' : 'fa-arrow-up' ?>" aria-hidden="true"></i> <?= $categorie['type_flux'] === 'entree' ? 'Entrée' : 'Sortie' ?></span></td>
          <td data-label="Validées"><?= (int) $categorie['nombre_operations_validees'] ?></td>
          <td data-label="En attente"><?= (int) $categorie['nombre_operations_en_attente'] ?></td>
          <td data-label="Rejetées"><?= (int) $categorie['nombre_operations_rejetees'] ?></td>
          <td data-label="Total validé" class="col-total montant-total <?= $categorie['type_flux'] === 'entree' ? 'valeur-entree' : 'valeur-sortie' ?>"><?= number_format((float) $categorie['total_montant'], 0, ',', '&nbsp;') ?> FCFA</td>
          <td data-label="Actions"><a class="btn-modifier" href="#categorie-<?= (int) $categorie['id_categorie'] ?>"><i class="fa-solid fa-eye" aria-hidden="true"></i> Voir les opérations</a></td>
        </tr>
      <?php endforeach; endif; ?>
    </table>
    </div>
  </div>
</section>
<?php foreach ($categories as $categorie):
  $operationsCategorie = obtenirOperationsCategorieCaissier((int) $_SESSION['id'], (int) $categorie['id_categorie']);
?>
<div class="modal-fond" id="categorie-<?= (int) $categorie['id_categorie'] ?>" role="dialog" aria-modal="true" aria-labelledby="titre-cat-<?= (int) $categorie['id_categorie'] ?>">
  <a class="modal-arriere" href="#" aria-label="Fermer"></a>
  <div class="modal-carte modal-large">
    <div class="modal-entete"><div><h3 class="modal-titre" id="titre-cat-<?= (int) $categorie['id_categorie'] ?>"><i class="fa-solid fa-tags" aria-hidden="true"></i> <?= htmlspecialchars($categorie['libelle']) ?></h3><p class="modal-sous-titre"><?= $categorie['type_flux'] === 'entree' ? 'Catégorie de type entrée' : 'Catégorie de type sortie' ?></p></div><a class="modal-fermer" href="#" aria-label="Fermer">&times;</a></div>
    <div class="mouvements-defilement"><table class="table-mouvements"><tr><th>Référence</th><th>Caisse</th><th>Motif</th><th>Date</th><th class="col-montant">Montant</th><th>Statut</th></tr>
      <?php if (!$operationsCategorie): ?>
        <tr><td colspan="6">Aucune opération associée.</td></tr>
      <?php else: foreach ($operationsCategorie as $operation):
        $statut = $operation['statut_de_validation'];
      ?>
        <tr><td class="ref-op"><?= htmlspecialchars($operation['reference']) ?></td><td><?= htmlspecialchars($operation['caisse'] ?? '') ?></td><td><?= htmlspecialchars($operation['motif']) ?></td><td><?= htmlspecialchars($operation['date_heure'] ? date('d/m/Y H:i', strtotime($operation['date_heure'])) : '') ?></td><td class="col-montant <?= $categorie['type_flux'] === 'entree' ? 'montant-entree' : 'montant-sortie' ?>"><?= $categorie['type_flux'] === 'entree' ? '+' : '-' ?> <?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?> FCFA</td><td><span class="badge <?= $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statut === 'valider' ? 'Validée' : ($statut === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td></tr>
      <?php endforeach; endif; ?>
    </table></div>
    <div class="modal-pied"><a class="btn-modifier" href="#">Fermer</a></div>
  </div>
</div>
<?php endforeach; ?>
