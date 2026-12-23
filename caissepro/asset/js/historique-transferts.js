(function () {
  var dialog = document.getElementById("historique-transferts-modal");
  if (!dialog || typeof dialog.showModal !== "function") {
    return;
  }

  function ouvrirSiDemande() {
    var page = Number(new URLSearchParams(window.location.search).get("p") || 1);
    if (page > 1 && !dialog.open) {
      dialog.showModal();
    }
  }

  function reinitialiserUrl() {
    var url = new URL(window.location.href);
    url.searchParams.delete("p");
    if (url.hash === "#historique-transferts-modal") {
      url.hash = "";
    }
    window.history.replaceState(window.history.state, "", url.pathname + url.search + url.hash);
  }

  dialog.addEventListener("close", function () {
    if (dialog.returnValue === "fermer") {
      reinitialiserUrl();
    }
  });
  dialog.addEventListener("cancel", function () {
    window.setTimeout(reinitialiserUrl, 0);
  });
  window.addEventListener("pageshow", ouvrirSiDemande);
  ouvrirSiDemande();
})();
