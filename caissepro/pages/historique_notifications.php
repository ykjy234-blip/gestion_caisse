<?php
if (!defined('CAISSEPRO_HISTORIQUE_NOTIFICATIONS')) {
    http_response_code(404);
    return;
}

$roleHistoriqueNotifications = $_SESSION['role'] ?? '';
if (!in_array($roleHistoriqueNotifications, ['administrateur', 'responsable', 'caissier'], true)) {
    http_response_code(403);
    return;
}

if ($roleHistoriqueNotifications === 'administrateur') {
    $csrfHistoriqueNotifications = obtenirCsrfToken();
} elseif ($roleHistoriqueNotifications === 'responsable') {
    $csrfHistoriqueNotifications = obtenirCsrfTokenResponsable();
} else {
    $csrfHistoriqueNotifications = obtenirCsrfTokenCaissier();
}
?>
<div class="entete">
  <div class="titre-tb">
    <h2><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Historique des notifications</h2>
    <p class="pp">Consultez les notifications de votre compte.</p>
  </div>
  <a class="btn-modifier" href="index.php?page=dashboard">
    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Retour au tableau de bord
  </a>
</div>
<section
  class="carte-param notification-history"
  data-notification-history
  data-endpoint="index.php?page=dashboard"
  data-csrf-token="<?= htmlspecialchars($csrfHistoriqueNotifications, ENT_QUOTES, 'UTF-8') ?>"
>
  <div class="mouvements-defilement">
    <table class="table-mouvements notification-history-table">
      <thead>
        <tr>
          <th>Date de création</th>
          <th>Type</th>
          <th>Notification</th>
          <th>Statut</th>
          <th>Date de lecture</th>
        </tr>
      </thead>
      <tbody data-notification-history-rows aria-live="polite">
        <tr><td colspan="5">Chargement de l’historique…</td></tr>
      </tbody>
    </table>
  </div>
  <p class="notification-history-error" role="alert" data-notification-history-error hidden></p>
  <nav class="notification-history-pagination" aria-label="Pagination de l’historique">
    <button type="button" class="btn-modifier" data-notification-history-previous disabled>Précédent</button>
    <span data-notification-history-page aria-live="polite">Page 1</span>
    <button type="button" class="btn-modifier" data-notification-history-next disabled>Suivant</button>
  </nav>
</section>
