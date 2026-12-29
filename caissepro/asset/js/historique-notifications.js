(function () {
  var historique = document.querySelector("[data-notification-history]");
  if (!historique) {
    return;
  }

  var corps = historique.querySelector("[data-notification-history-rows]");
  var erreur = historique.querySelector("[data-notification-history-error]");
  var boutonPrecedent = historique.querySelector("[data-notification-history-previous]");
  var boutonSuivant = historique.querySelector("[data-notification-history-next]");
  var etiquettePage = historique.querySelector("[data-notification-history-page]");
  var pageActuelle = 1;
  var nombrePages = 1;
  var chargement = false;

  function ajouterCellule(ligne, texte) {
    var cellule = document.createElement("td");
    cellule.textContent = texte;
    ligne.appendChild(cellule);
    return cellule;
  }

  function afficherHistorique(notifications) {
    corps.replaceChildren();
    if (notifications.length === 0) {
      var ligneVide = document.createElement("tr");
      var celluleVide = ajouterCellule(ligneVide, "Aucune notification dans l’historique.");
      celluleVide.colSpan = 5;
      corps.appendChild(ligneVide);
      return;
    }

    notifications.forEach(function (notification) {
      var ligne = document.createElement("tr");
      ajouterCellule(ligne, notification.created_at || "-");
      ajouterCellule(ligne, notification.type || "-");

      var celluleContenu = document.createElement("td");
      celluleContenu.className = "notification-history-message";
      var titre = document.createElement("strong");
      titre.textContent = notification.title || "";
      var message = document.createElement("p");
      message.textContent = notification.message || "";
      celluleContenu.appendChild(titre);
      celluleContenu.appendChild(message);
      ligne.appendChild(celluleContenu);

      var celluleStatut = document.createElement("td");
      var statut = document.createElement("span");
      statut.className = notification.read
        ? "notification-history-status is-read"
        : "notification-history-status is-unread";
      statut.textContent = notification.read ? "Lue" : "Non lue";
      celluleStatut.appendChild(statut);
      ligne.appendChild(celluleStatut);

      ajouterCellule(ligne, notification.read_at || "-");
      corps.appendChild(ligne);
    });
  }

  function chargerPage(page) {
    if (chargement) {
      return;
    }
    chargement = true;
    erreur.hidden = true;
    var donnees = new FormData();
    donnees.append("csrf_token", historique.dataset.csrfToken || "");
    donnees.append("action", "charger_historique_notifications");
    donnees.append("historique_page", String(page));

    fetch(historique.dataset.endpoint, {
      method: "POST",
      body: donnees,
      credentials: "same-origin",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    })
      .then(function (reponse) {
        var typeContenu = (reponse.headers.get("Content-Type") || "").toLowerCase();
        if (!typeContenu.includes("application/json")) {
          throw new Error("Le serveur n’a pas renvoyé une réponse JSON valide.");
        }
        return reponse.json().then(function (resultat) {
          if (!reponse.ok || !resultat.success) {
            throw new Error(resultat.message || "L’historique des notifications est indisponible.");
          }
          return resultat;
        });
      })
      .then(function (resultat) {
        if (!Array.isArray(resultat.notifications)) {
          throw new Error("Le contenu de l’historique est invalide.");
        }
        pageActuelle = Number(resultat.page) || 1;
        nombrePages = Math.max(1, Number(resultat.total_pages) || 1);
        afficherHistorique(resultat.notifications);
        etiquettePage.textContent =
          "Page " + pageActuelle + " sur " + nombrePages
          + " — " + (Number(resultat.total_count) || 0) + " notification(s)";
        boutonPrecedent.disabled = pageActuelle <= 1;
        boutonSuivant.disabled = pageActuelle >= nombrePages;
      })
      .catch(function (cause) {
        erreur.textContent = cause.message || "L’historique des notifications est indisponible.";
        erreur.hidden = false;
      })
      .finally(function () {
        chargement = false;
      });
  }

  boutonPrecedent.addEventListener("click", function () {
    if (pageActuelle > 1) {
      chargerPage(pageActuelle - 1);
    }
  });
  boutonSuivant.addEventListener("click", function () {
    if (pageActuelle < nombrePages) {
      chargerPage(pageActuelle + 1);
    }
  });
  chargerPage(1);
})();
