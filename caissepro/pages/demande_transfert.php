<?php
// Adapte les caisses accessibles et le jeton CSRF au rôle de l'utilisateur connecté.
$role = $_SESSION['role'] ?? '';
$donneesTransfert = [];

if ($role === 'administrateur') {
    $caisses = obtenirCaisses('tous');
    $csrfToken = obtenirCsrfToken();
    $cleFormulaire = 'admin_transfert_form';
} elseif ($role === 'caissier') {
    $caisses = obtenirCaissesCaissier((int) $_SESSION['id']);
    $csrfToken = obtenirCsrfTokenCaissier();
    $cleFormulaire = 'caissier_transfert_form';
} elseif ($role === 'responsable') {
    $caisses = obtenirCaissesResponsable((int) $_SESSION['id']);
    $csrfToken = obtenirCsrfTokenResponsable();
    $cleFormulaire = 'responsable_transfert_form';
} else {
    $caisses = [];
    $csrfToken = '';
    $cleFormulaire = '';
}

// Limite la création aux comptes disposant d'au moins deux caisses actives.
$caissesActives = array_values(array_filter(
    $caisses,
    static fn($caisse) => etatGestionActif($caisse['etat'] ?? null)
));
$peutCreerTransfert = count($caissesActives) >= 2;
if ($cleFormulaire !== '') {
    $donneesTransfert = $_SESSION[$cleFormulaire] ?? [];
    unset($_SESSION[$cleFormulaire]);
}

// Valide les filtres d'historique avant leur utilisation dans la requête.
$erreursFiltresTransfert = [];
$rechercheTransfert = $_GET['recherche'] ?? '';
if (!is_string($rechercheTransfert)) {
    $rechercheTransfert = '';
    $erreursFiltresTransfert[] = 'Le texte de recherche est invalide.';
}
$rechercheTransfert = trim(mb_substr($rechercheTransfert, 0, 100));

$statutTransfert = $_GET['statut'] ?? '';
if (!is_string($statutTransfert)
    || !in_array($statutTransfert, ['', 'en attente', 'valider', 'rejeter'], true)) {
    $statutTransfert = '';
    $erreursFiltresTransfert[] = 'Le statut sélectionné est invalide.';
}

$validerDateTransfert = static function ($valeur) {
    if (!is_string($valeur)) {
        return null;
    }
    if ($valeur === '') {
        return '';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
    $erreursDate = DateTimeImmutable::getLastErrors();
    if ($date === false
        || $date->format('Y-m-d') !== $valeur
        || ($erreursDate !== false
            && ($erreursDate['warning_count'] > 0 || $erreursDate['error_count'] > 0))) {
        return null;
    }
    return $valeur;
};
$dateTransfert = $_GET['date_transfert'] ?? '';
if (!is_string($dateTransfert)) {
    $dateTransfert = '';
    $erreursFiltresTransfert[] = 'La date sélectionnée est invalide.';
} else {
    $dateTransfert = $validerDateTransfert($dateTransfert);
    if ($dateTransfert === null) {
        $dateTransfert = '';
        $erreursFiltresTransfert[] = 'La date sélectionnée est invalide.';
    }
}

$filtresTransfert = [
    'recherche' => $rechercheTransfert,
    'statut' => $statutTransfert,
    'date_transfert' => $dateTransfert
];
$historiqueTransferts = [
    'transferts' => [],
    'total' => 0,
    'page' => 1,
    'total_pages' => 1,
    'par_page' => 10
];
$pageDemandeeTransfert = $_GET['p'] ?? 1;
$pageDemandeeTransfert = is_scalar($pageDemandeeTransfert)
    ? filter_var($pageDemandeeTransfert, FILTER_VALIDATE_INT)
    : false;
$pageDemandeeTransfert = max(1, $pageDemandeeTransfert === false ? 1 : $pageDemandeeTransfert);
$historiqueTransfertsModal = $historiqueTransferts;
if ($cleFormulaire !== '') {
    $historiqueTransferts = obtenirHistoriqueTransfertsCaisse(
        $role,
        (int) $_SESSION['id'],
        $filtresTransfert,
        1,
        10
    );
    if ($pageDemandeeTransfert > 1) {
        $historiqueTransfertsModal = obtenirHistoriqueTransfertsCaisse(
            $role,
            (int) $_SESSION['id'],
            $filtresTransfert,
            $pageDemandeeTransfert,
            10
        );
    }
}
$determinerClasseMontantTransfert = static function (array $transfert) use ($caisses) {
    $idCaisseSource = (int) ($transfert['id_caisse_source'] ?? 0);
    $idCaisseDestination = (int) ($transfert['id_caisse_destination'] ?? 0);
    $caisseSourceAccessible = false;
    $caisseDestinationAccessible = false;

    foreach ($caisses as $caisse) {
        $idCaisseAccessible = (int) ($caisse['id_caisse'] ?? 0);
        $caisseSourceAccessible = $caisseSourceAccessible
            || $idCaisseAccessible === $idCaisseSource;
        $caisseDestinationAccessible = $caisseDestinationAccessible
            || $idCaisseAccessible === $idCaisseDestination;
    }

    return $caisseDestinationAccessible && !$caisseSourceAccessible
        ? 'montant-entree'
        : 'montant-sortie';
};
$rendreTableauTransferts = static function (array $transferts) use ($determinerClasseMontantTransfert) {
    ?>
    <div class="table-transferts-wrapper">
      <table class="table-transferts">
        <thead>
          <tr>
            <th>Référence</th>
            <th>Caisse source</th>
            <th>Caisse destinataire</th>
            <th>Montant transféré</th>
            <th>Demandé par</th>
            <th>Date et heure</th>
            <th>Motif</th>
            <th>Statut</th>
            <th>Validé/rejeté par</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$transferts): ?>
            <tr><td class="aucun-transfert" colspan="9">Aucun transfert ne correspond à ces critères.</td></tr>
          <?php else: ?>
            <?php foreach ($transferts as $transfert): ?>
              <?php
              $statut = $transfert['statut'];
              $libelleStatut = $statut === 'valider' ? 'Validé' : ($statut === 'rejeter' ? 'Rejeté' : 'En attente');
              $classeStatut = $statut === 'valider' ? 'badge-validee' : ($statut === 'rejeter' ? 'badge-rejete' : 'badge-attente');
              $classeMontant = $determinerClasseMontantTransfert($transfert);
              $signeMontant = $classeMontant === 'montant-entree' ? '+' : ($classeMontant === 'montant-sortie' ? '-' : '');
              ?>
              <tr>
                <td data-label="Référence"><?= htmlspecialchars($transfert['reference_transfert'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Caisse source"><?= htmlspecialchars($transfert['caisse_source'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Caisse destinataire"><?= htmlspecialchars($transfert['caisse_destination'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Montant transféré" class="montant-transfert <?= $classeMontant ?>"><?= $signeMontant ?> <?= number_format((float) $transfert['montant'], 0, ',', '&nbsp;') ?> FCFA</td>
                <td data-label="Demandé par"><?= htmlspecialchars($transfert['demandeur'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Date et heure"><?= htmlspecialchars($transfert['date_heure'] ? date('d/m/Y H:i', strtotime($transfert['date_heure'])) : '', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Motif"><?= htmlspecialchars($transfert['motif'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td data-label="Statut"><span class="badge <?= $classeStatut ?>"><?= $libelleStatut ?></span></td>
                <td data-label="Validé/rejeté par"><?= htmlspecialchars($transfert['validateur'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php
};
?>
<div id="demande-transfert-page">
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-arrow-right-arrow-left" aria-hidden="true"></i> Demande de transfert</h2>
    <p class="pp">Choisissez une caisse source, une caisse destinataire et un montant.</p>
  </div>
  <a class="btn-modifier" href="index.php?page=operation"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour aux opérations</a>
</div>
<?php if (!$peutCreerTransfert): ?>
  <p class="modal-info">Vous devez avoir accès à au moins deux caisses actives pour demander un transfert.</p>
<?php else: ?>
<section class="formulaire-demande-transfert">
  <form method="post" action="index.php?page=transfert">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="creer_transfert_caisse">
    <div class="champ-param">
      <label for="transfert-source">Caisse source</label>
      <select id="transfert-source" name="id_caisse_source" required>
        <option value="">Sélectionner</option>
        <?php foreach ($caissesActives as $caisse): ?>
          <option value="<?= (int) $caisse['id_caisse'] ?>" <?= (string) ($donneesTransfert['id_caisse_source'] ?? '') === (string) $caisse['id_caisse'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($caisse['nom']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="champ-param">
      <label for="transfert-destination">Caisse destinataire</label>
      <select id="transfert-destination" name="id_caisse_destination" required>
        <option value="">Sélectionner</option>
        <?php foreach ($caissesActives as $caisse): ?>
          <option value="<?= (int) $caisse['id_caisse'] ?>" <?= (string) ($donneesTransfert['id_caisse_destination'] ?? '') === (string) $caisse['id_caisse'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($caisse['nom']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="champ-param">
      <label for="transfert-montant">Montant (FCFA)</label>
      <input type="number" min="1" id="transfert-montant" name="montant" value="<?= htmlspecialchars($donneesTransfert['montant'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <p class="modal-info">La demande restera en attente et les soldes ne changeront qu’après validation.</p>
    <div class="modal-pied">
      <a class="btn-modifier" href="index.php?page=operation">Annuler</a>
      <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Envoyer la demande</button>
    </div>
  </form>
</section>
<?php endif; ?>
<section class="historique-transferts">
  <div class="entete">
    <div class="titre-tb">
      <h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historique des transferts</h2>
      <p class="pp">Transferts simples et transferts liés à une dépense.</p>
    </div>
  </div>
  <div id="erreurs-filtres-transfert" aria-live="polite">
    <?php foreach ($erreursFiltresTransfert as $erreurFiltre): ?>
      <p class="erreur-filtre-transfert" role="alert"><?= htmlspecialchars($erreurFiltre, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endforeach; ?>
  </div>
  <form class="filtres-transferts" method="get" action="index.php">
    <input type="hidden" name="page" value="transfert">
    <div class="champ-param">
      <label for="transfert-recherche">Recherche</label>
      <input type="search" id="transfert-recherche" name="recherche" value="<?= htmlspecialchars($rechercheTransfert, ENT_QUOTES, 'UTF-8') ?>" placeholder="Référence, caisse, personne ou motif">
    </div>
    <div class="champ-param">
      <label for="transfert-statut">Statut</label>
      <select id="transfert-statut" name="statut">
        <option value="">Tous les statuts</option>
        <option value="en attente" <?= $statutTransfert === 'en attente' ? 'selected' : '' ?>>En attente</option>
        <option value="valider" <?= $statutTransfert === 'valider' ? 'selected' : '' ?>>Validé</option>
        <option value="rejeter" <?= $statutTransfert === 'rejeter' ? 'selected' : '' ?>>Rejeté</option>
      </select>
    </div>
    <div class="champ-param">
      <label for="transfert-date">Date</label>
      <input type="date" id="transfert-date" name="date_transfert" value="<?= htmlspecialchars($dateTransfert, ENT_QUOTES, 'UTF-8') ?>">
    </div>
    <div class="actions-filtres-transferts">
      <button type="submit" class="btn-enregistrer"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Rechercher</button>
      <a class="btn-modifier" href="index.php?page=transfert">Effacer les filtres</a>
    </div>
  </form>

  <div id="transferts-resultats" aria-live="polite">
    <?php $rendreTableauTransferts($historiqueTransferts['transferts']); ?>

    <?php
    $totalPagesTransfert = (int) $historiqueTransferts['total_pages'];
    $parametresPagination = [
        'page' => 'transfert',
        'recherche' => $rechercheTransfert,
        'statut' => $statutTransfert,
        'date_transfert' => $dateTransfert
    ];
    ?>
    <div class="pagination-transferts">
      <p>
        <?= count($historiqueTransferts['transferts']) ?> transfert(s) affiché(s) sur
        <?= (int) $historiqueTransferts['total'] ?> au total
        <?= $totalPagesTransfert > 1 ? '— les plus récents en premier' : '— tous les transferts sont affichés' ?>
      </p>
      <?php if ($totalPagesTransfert > 1): ?>
        <?php
        $parametresPagination['p'] = 2;
        $lienModalTransfert = 'index.php?' . http_build_query($parametresPagination) . '#historique-transferts-modal';
        ?>
        <a class="btn-modifier" href="<?= htmlspecialchars($lienModalTransfert, ENT_QUOTES, 'UTF-8') ?>">Voir plus</a>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php if ($totalPagesTransfert > 1): ?>
  <?php
  $parametresPagination['p'] = (int) $historiqueTransfertsModal['page'];
  ?>
  <dialog class="modal-historique-transferts" id="historique-transferts-modal" aria-labelledby="titre-modal-historique-transferts">
    <div class="modal-historique-transferts-entete">
      <h2 id="titre-modal-historique-transferts">Tous les transferts</h2>
      <form method="dialog"><button class="btn-modifier" value="fermer" aria-label="Fermer">Fermer</button></form>
    </div>
    <p class="pp">Transferts supplémentaires correspondant aux filtres sélectionnés.</p>
    <?php $rendreTableauTransferts($historiqueTransfertsModal['transferts']); ?>
    <div class="pagination-transferts">
      <p>Page <?= (int) $historiqueTransfertsModal['page'] ?> sur <?= $totalPagesTransfert ?></p>
      <nav aria-label="Pagination des transferts supplémentaires">
        <?php if ((int) $historiqueTransfertsModal['page'] > 2): ?>
          <?php $parametresPagination['p'] = (int) $historiqueTransfertsModal['page'] - 1; ?>
          <a class="btn-modifier" href="index.php?<?= htmlspecialchars(http_build_query($parametresPagination), ENT_QUOTES, 'UTF-8') ?>#historique-transferts-modal">Précédent</a>
        <?php endif; ?>
        <?php if ((int) $historiqueTransfertsModal['page'] < $totalPagesTransfert): ?>
          <?php $parametresPagination['p'] = (int) $historiqueTransfertsModal['page'] + 1; ?>
          <a class="btn-modifier" href="index.php?<?= htmlspecialchars(http_build_query($parametresPagination), ENT_QUOTES, 'UTF-8') ?>#historique-transferts-modal">Suivant</a>
        <?php endif; ?>
      </nav>
    </div>
  </dialog>
  <script>
    (function () {
      var dialog = document.getElementById('historique-transferts-modal');
      if (!dialog || typeof dialog.showModal !== 'function') {
        return;
      }

      function ouvrirSiDemande() {
        var page = Number(new URLSearchParams(window.location.search).get('p') || 1);
        if (page > 1 && !dialog.open) {
          dialog.showModal();
        }
      }

      function reinitialiserUrl() {
        var url = new URL(window.location.href);
        url.searchParams.delete('p');
        if (url.hash === '#historique-transferts-modal') {
          url.hash = '';
        }
        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
      }

      dialog.addEventListener('close', function () {
        if (dialog.returnValue === 'fermer') {
          reinitialiserUrl();
        }
      });
      dialog.addEventListener('cancel', function () {
        window.setTimeout(reinitialiserUrl, 0);
      });
      window.addEventListener('pageshow', ouvrirSiDemande);
      ouvrirSiDemande();
    })();
  </script>
<?php endif; ?>
</div>
