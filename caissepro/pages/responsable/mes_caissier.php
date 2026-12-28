<?php
$recherche = isset($_GET['recherche']) && is_string($_GET['recherche'])
    ? trim($_GET['recherche'])
    : '';
$statutParam = $_GET['statut'] ?? '';
$statut = is_string($statutParam) && in_array($statutParam, ['actif', 'inactif'], true)
    ? $statutParam
    : '';
$caissiers = rechercherCaissiersResponsable((int) $_SESSION['id'], $recherche, $statut);
$resumesCaissiers = [];
?>
<div class="entete"><div class="titre-tb"><h2><i class="fa-solid fa-users" aria-hidden="true"></i> Mes caissiers</h2><p class="pp">Une ligne par caisse attribuée au caissier</p></div></div>
<section class="liste-utilisateurs liste-caissiers">
  <form class="filtres-caissiers" role="search" method="get" action="">
    <input type="hidden" name="page" value="mescaissiers">
    <input class="recherche-caissier" type="text" id="recherche-caissier" name="recherche" value="<?= htmlspecialchars($recherche) ?>" placeholder="Rechercher un caissier ou une caisse" aria-label="Rechercher un caissier ou une caisse">
    <select class="filtre-statut" id="filtre-statut" name="statut" aria-label="Filtrer par statut">
      <option value="">Tous les statuts</option>
      <option value="actif" <?= $statut === 'actif' ? 'selected' : '' ?>>Actif</option>
      <option value="inactif" <?= $statut === 'inactif' ? 'selected' : '' ?>>Inactif</option>
    </select>
    <button type="submit" class="btn-modifier">Filtrer</button>
  </form>
  <table class="table-caissiers">
    <tr><th>Caissier</th><th>Caisse</th><th class="col-nombre">Solde</th><th class="col-nombre">Entrées</th><th class="col-nombre">Sorties</th><th>En attente</th><th>Statut du caissier</th><th>Actions</th></tr>
    <?php if (!$caissiers): ?>
      <tr><td colspan="8">Aucun caissier trouvé.</td></tr>
    <?php else: foreach ($caissiers as $caissier):
      $idCaissier = (int) $caissier['id_caissier'];
      $idCaisse = (int) $caissier['id_caisse'];
      $idDetailCaissier = 'detail-caissier-' . $idCaissier . '-' . $idCaisse;
      $resume = obtenirResumeCaissierResponsable((int) $_SESSION['id'], $idCaissier, $idCaisse);
      $resumesCaissiers[$idCaissier][$idCaisse] = $resume;
      $initiales = mb_strtoupper(mb_substr($caissier['prenom'], 0, 1) . mb_substr($caissier['nom'], 0, 1));
      $solde = (float) $resume['entrees'] - (float) $resume['sorties'];
      $caissierActif = caissierResponsableActif($caissier);
      $caisseActive = etatGestionActif($caissier['etat_caisse'] ?? null);
    ?>
      <tr>
        <td><div class="avatar-nom"><span class="avatar"><?= htmlspecialchars($initiales) ?></span><div class="caissier-infos"><strong><?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?></strong><span class="caissier-email"><?= htmlspecialchars($caissier['email']) ?></span></div></div></td>
        <td><div class="cellule-double"><span><?= htmlspecialchars($caissier['caisse']) ?></span><span class="caisse-code"><?= htmlspecialchars($caissier['reference_caisse']) ?></span><span class="badge <?= $caisseActive ? 'badge-validee' : 'badge-rejete' ?>" title="Statut de la caisse"><?= $caisseActive ? 'Caisse active' : 'Caisse inactive' ?></span></div></td>
        <td class="col-nombre montant-solde"><?= number_format($solde, 0, ',', '&nbsp;') ?> FCFA</td>
        <td class="col-nombre valeur-entree"><?= number_format((float) $resume['entrees'], 0, ',', '&nbsp;') ?></td>
        <td class="col-nombre valeur-sortie"><?= number_format((float) $resume['sorties'], 0, ',', '&nbsp;') ?></td>
        <td><span class="badge badge-attente"><?= (int) $resume['nombre_attente'] ?> · <?= number_format((float) $resume['montant_attente'], 0, ',', '&nbsp;') ?> FCFA</span></td>
        <td><span class="badge <?= $caissierActif ? 'badge-validee' : 'badge-rejete' ?>"><?= $caissierActif ? 'Actif' : 'Inactif' ?></span></td>
        <td><button type="button" class="btn-modifier" data-modal-open="<?= htmlspecialchars($idDetailCaissier, ENT_QUOTES, 'UTF-8') ?>" aria-haspopup="dialog" aria-controls="<?= htmlspecialchars($idDetailCaissier, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-eye" aria-hidden="true"></i> Voir le détail</button></td>
      </tr>
    <?php endforeach; endif; ?>
  </table>

  <?php foreach ($caissiers as $caissier):
    $idCaissier = (int) $caissier['id_caissier'];
    $idCaisse = (int) $caissier['id_caisse'];
    $idDetailCaissier = 'detail-caissier-' . $idCaissier . '-' . $idCaisse;
    $resume = $resumesCaissiers[$idCaissier][$idCaisse];
    $operations = obtenirOperationsCaissierResponsable((int) $_SESSION['id'], $idCaissier, $idCaisse, 10);
    $derniere = $operations[0] ?? null;
    $initiales = mb_strtoupper(mb_substr($caissier['prenom'], 0, 1) . mb_substr($caissier['nom'], 0, 1));
    $caissierActif = caissierResponsableActif($caissier);
    $caisseActive = etatGestionActif($caissier['etat_caisse'] ?? null);
  ?>
    <dialog class="modal-fond modal-caissier" id="<?= htmlspecialchars($idDetailCaissier, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="titre-detail-<?= htmlspecialchars($idDetailCaissier, ENT_QUOTES, 'UTF-8') ?>" tabindex="-1">
      <button type="button" class="modal-arriere" data-modal-close aria-label="Fermer" tabindex="-1"></button>
      <div class="modal-carte modal-large">
        <div class="modal-entete modal-profil">
          <div class="profil-resume"><span class="profil-avatar" aria-hidden="true"><?= htmlspecialchars($initiales) ?></span><div class="profil-infos"><h3 class="profil-nom" id="titre-detail-<?= $idDetailCaissier ?>"><i class="fa-solid fa-user" aria-hidden="true"></i> <?= htmlspecialchars(trim($caissier['prenom'] . ' ' . $caissier['nom'])) ?></h3><span class="profil-role"><?= htmlspecialchars($caissier['email']) ?></span></div></div>
          <div class="modal-profil-droite"><button type="button" class="modal-fermer" data-modal-close aria-label="Fermer">&times;</button><span class="badge <?= $caissierActif ? 'badge-validee' : 'badge-rejete' ?>" title="Statut du compte du caissier"><?= $caissierActif ? 'Actif' : 'Inactif' ?></span></div>
        </div>
        <dl class="detail-infos">
          <div class="detail-info"><dt>Caisse affiliée</dt><dd><?= htmlspecialchars($caissier['caisse']) ?> · <?= htmlspecialchars($caissier['reference_caisse']) ?> <span class="badge <?= $caisseActive ? 'badge-validee' : 'badge-rejete' ?>" title="Statut de la caisse"><?= $caisseActive ? 'Caisse active' : 'Caisse inactive' ?></span></dd></div>
          <div class="detail-info"><dt>Rôle</dt><dd>Caissier</dd></div>
          <div class="detail-info"><dt>Dernière saisie</dt><dd><?= htmlspecialchars($derniere ? formaterDateResponsable($derniere['date_heure'], $preferencesResponsable['format_date'], true) : '-') ?></dd></div>
          <div class="detail-info"><dt>Compte créé le</dt><dd><?= htmlspecialchars(formaterDateResponsable($caissier['date_creation'] ?? null, $preferencesResponsable['format_date'])) ?></dd></div>
        </dl>
        <div class="modal-stats modal-stats-4">
          <div class="modal-stat"><span class="modal-stat-label">Solde</span><span class="modal-stat-valeur"><?= number_format((float) $resume['entrees'] - (float) $resume['sorties'], 0, ',', '&nbsp;') ?>&nbsp;FCFA</span></div>
          <div class="modal-stat"><span class="modal-stat-label">Entrées</span><span class="modal-stat-valeur valeur-entree"><?= number_format((float) $resume['entrees'], 0, ',', '&nbsp;') ?>&nbsp;FCFA</span></div>
          <div class="modal-stat"><span class="modal-stat-label">Sorties</span><span class="modal-stat-valeur valeur-sortie"><?= number_format((float) $resume['sorties'], 0, ',', '&nbsp;') ?>&nbsp;FCFA</span></div>
          <div class="modal-stat"><span class="modal-stat-label">En attente</span><span class="modal-stat-valeur valeur-attente"><?= (int) $resume['nombre_attente'] ?></span><span class="modal-stat-sous"><?= number_format((float) $resume['montant_attente'], 0, ',', '&nbsp;') ?> FCFA</span></div>
        </div>
        <h4 class="detail-titre"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historique des opérations</h4>
        <div class="mouvements-defilement"><table class="table-mouvements"><tr><th>Réf.</th><th>Motif</th><th>Catégorie</th><th>Date</th><th class="col-montant">Montant</th><th>Statut</th><th>Actions</th></tr>
          <?php if (!$operations): ?>
            <tr><td colspan="7">Aucune opération.</td></tr>
          <?php else: foreach ($operations as $operation):
            $entree = operationHistoriqueEstEntrante($operation);
            $referenceTransfert = referenceTransfertHistorique($operation);
            $statutOperation = $operation['statut_de_validation'];
          ?>
            <tr>
              <td class="ref-op"><?= htmlspecialchars($operation['reference']) ?><?php if ($referenceTransfert !== ''): ?><small class="statut-operation-details"><?= htmlspecialchars($referenceTransfert) ?></small><?php endif; ?></td>
              <td><?= htmlspecialchars(libelleOperationHistorique($operation)) ?></td>
              <td><?= htmlspecialchars(categorieOperationHistorique($operation)) ?></td>
              <td><?= htmlspecialchars(formaterDateResponsable($operation['date_heure'], $preferencesResponsable['format_date'], true)) ?></td>
              <td class="col-montant <?= $entree ? 'montant-entree' : 'montant-sortie' ?>"><?= $entree ? '+' : '-' ?>&nbsp;<?= number_format((float) $operation['montant'], 0, ',', '&nbsp;') ?>&nbsp;FCFA</td>
              <td><span class="badge <?= $statutOperation === 'valider' ? 'badge-validee' : ($statutOperation === 'rejeter' ? 'badge-rejete' : 'badge-attente') ?>"><?= $statutOperation === 'valider' ? 'Validée' : ($statutOperation === 'rejeter' ? 'Rejetée' : 'En attente') ?></span></td>
              <td>
                <?php if ($statutOperation === 'en attente' && !operationHistoriqueLieeATransfert($operation)): ?>
                  <form method="post" action="" class="cellule-actions cellule-actions-icones">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(obtenirCsrfTokenResponsable()) ?>">
                    <input type="hidden" name="id_operation" value="<?= (int) $operation['id_operation'] ?>">
                    <button type="submit" name="action" value="valider_operation" class="btn-enregistrer" aria-label="Valider l’opération" title="Valider"><i class="fa-solid fa-check" aria-hidden="true"></i></button>
                    <button type="submit" name="action" value="rejeter_operation" class="btn-rejeter" aria-label="Rejeter l’opération" title="Rejeter"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                  </form>
                <?php elseif ($statutOperation === 'en attente'): ?>
                  <small>Traitement réservé à l’administrateur</small>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </table></div>
        <div class="modal-pied"><button type="button" class="btn-modifier" data-modal-close><i class="fa-solid fa-xmark" aria-hidden="true"></i> Fermer</button><a class="btn-enregistrer" href="index.php?page=operation&amp;caissier=<?= $idCaissier ?>&amp;caisse=<?= $idCaisse ?>"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Voir toutes ses opérations</a></div>
      </div>
    </dialog>
  <?php endforeach; ?>
</section>
