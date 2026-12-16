// Attache un minuteur aux messages flash présents après le chargement ou une mise à jour AJAX.
function initialiserNotifications() {
  // Masque chaque notification puis la retire du DOM après l'animation.
  document.querySelectorAll(".caissepro-flash").forEach(function (flash) {
    if (flash.dataset.notificationInitialisee) {
      return;
    }
    flash.dataset.notificationInitialisee = "true";
    window.setTimeout(function () {
      flash.classList.add("is-hidden");
      window.setTimeout(function () {
        flash.remove();
      }, 220);
    }, 4000);
  });
}

document.addEventListener("DOMContentLoaded", initialiserNotifications);
document.addEventListener("caissepro:content-updated", initialiserNotifications);
