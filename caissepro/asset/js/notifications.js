var centreNotificationsActif = null;
var intervalleNotifications = null;
var notificationsDejaRecues = null;
var contexteAudioNotifications = null;

function preparerAudioNotifications() {
  var ContexteAudio = window.AudioContext || window.webkitAudioContext;
  if (!ContexteAudio || contexteAudioNotifications) {
    return;
  }
  try {
    contexteAudioNotifications = new ContexteAudio();
    if (contexteAudioNotifications.state === "suspended") {
      contexteAudioNotifications.resume().catch(function (erreur) {
        console.warn("Le son des notifications n’a pas pu être activé.", erreur);
      });
    }
  } catch (erreur) {
    console.warn("Le son des notifications n’est pas disponible.", erreur);
  }
}

function jouerSonNotificationCategorie() {
  var contexte = contexteAudioNotifications;
  if (!contexte || contexte.state !== "running") {
    return;
  }

  var maintenant = contexte.currentTime;
  var oscillateur = contexte.createOscillator();
  var volume = contexte.createGain();
  oscillateur.type = "sine";
  oscillateur.frequency.setValueAtTime(740, maintenant);
  oscillateur.frequency.setValueAtTime(880, maintenant + 0.09);
  volume.gain.setValueAtTime(0.0001, maintenant);
  volume.gain.exponentialRampToValueAtTime(0.055, maintenant + 0.015);
  volume.gain.exponentialRampToValueAtTime(0.0001, maintenant + 0.24);
  oscillateur.connect(volume);
  volume.connect(contexte.destination);
  oscillateur.start(maintenant);
  oscillateur.stop(maintenant + 0.25);
}

function obtenirRegionToastNotifications() {
  var region = document.querySelector(".notification-toast-region");
  if (!region) {
    region = document.createElement("div");
    region.className = "notification-toast-region";
    region.setAttribute("role", "status");
    region.setAttribute("aria-live", "polite");
    region.setAttribute("aria-relevant", "additions");
    document.body.appendChild(region);
  }
  return region;
}

function afficherToastNotificationCategorie(notification) {
  var region = obtenirRegionToastNotifications();
  var toast = document.createElement("article");
  toast.className = "notification-toast";
  var titre = document.createElement("h2");
  titre.textContent = notification.title;
  var message = document.createElement("p");
  message.textContent = notification.message;
  toast.appendChild(titre);
  toast.appendChild(message);
  region.appendChild(toast);

  window.setTimeout(function () {
    toast.classList.add("is-hidden");
    window.setTimeout(function () {
      toast.remove();
    }, 250);
  }, 6500);
}

function signalerNouvellesNotifications(resultat, notifier) {
  var notifications = Array.isArray(resultat.notifications)
    ? resultat.notifications
    : [];
  if (notificationsDejaRecues === null) {
    notificationsDejaRecues = new Set(
      notifications.map(function (notification) {
        return String(notification.id);
      }),
    );
    return;
  }

  notifications.forEach(function (notification) {
    var id = String(notification.id);
    if (notificationsDejaRecues.has(id)) {
      return;
    }
    notificationsDejaRecues.add(id);
    if (notifier && !notification.read && notification.type === "categorie") {
      afficherToastNotificationCategorie(notification);
      jouerSonNotificationCategorie();
    }
  });
}

// Attache un minuteur aux messages flash présents après le chargement ou une mise à jour AJAX.
function initialiserNotifications() {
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

  initialiserCentreNotifications();
}

function afficherErreurCentreNotifications(centre, message) {
  var erreur = centre.querySelector("[data-notification-error]");
  erreur.textContent = message;
  erreur.hidden = false;
}

function envoyerRequeteNotifications(centre, action, idNotification) {
  if (centre.dataset.notificationLoading === "true") {
    if (action === "charger_notifications") {
      return Promise.resolve(null);
    }
    return centre.notificationRequest
      .catch(function () {})
      .then(function () {
        return envoyerRequeteNotifications(centre, action, idNotification);
      });
  }
  centre.dataset.notificationLoading = "true";
  var donnees = new FormData();
  donnees.append("csrf_token", centre.dataset.csrfToken || "");
  donnees.append("action", action);
  if (idNotification) {
    donnees.append("id_notification", idNotification);
  }

  var requete = fetch(centre.dataset.endpoint, {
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
        throw new Error(
          "Le serveur n’a pas renvoyé une réponse JSON valide.",
        );
      }
      return reponse.text().then(function (texte) {
        var resultat;
        try {
          resultat = JSON.parse(texte);
        } catch (erreurAnalyse) {
          throw new Error("La réponse des notifications est invalide.");
        }
        if (!reponse.ok || !resultat.success) {
          throw new Error(
            resultat.message ||
              "Les notifications n’ont pas pu être actualisées.",
          );
        }
        return resultat;
      });
    })
    .catch(function (erreur) {
      if (erreur instanceof TypeError) {
        throw new Error(
          "Impossible de joindre le serveur de notifications.",
        );
      }
      throw erreur;
    })
    .finally(function () {
      delete centre.dataset.notificationLoading;
      if (centre.notificationRequest === requete) {
        delete centre.notificationRequest;
      }
    });
  centre.notificationRequest = requete;
  return requete;
}

function ajouterTexteNotification(parent, nomElement, classe, texte) {
  var element = document.createElement(nomElement);
  if (classe) {
    element.className = classe;
  }
  element.textContent = texte;
  parent.appendChild(element);
  return element;
}

function actualiserAffichageCentreNotifications(centre, resultat) {
  var compteur = centre.querySelector("[data-notification-count]");
  var boutonToutLire = centre.querySelector("[data-notification-mark-all]");
  var liste = centre.querySelector("[data-notification-list]");
  var nombreNonLues = Math.max(0, Number(resultat.unread_count) || 0);

  compteur.textContent = nombreNonLues > 99 ? "99+" : String(nombreNonLues);
  compteur.hidden = nombreNonLues === 0;
  centre
    .querySelector("[data-notification-toggle]")
    .setAttribute(
      "aria-label",
      nombreNonLues > 0
        ? "Ouvrir les notifications, " + nombreNonLues + " non lue(s)"
        : "Ouvrir les notifications",
    );
  boutonToutLire.disabled = nombreNonLues === 0;

  while (liste.firstChild) {
    liste.removeChild(liste.firstChild);
  }
  if (!resultat.notifications || resultat.notifications.length === 0) {
    ajouterTexteNotification(
      liste,
      "p",
      "notification-center-empty",
      "Aucune notification.",
    );
    return;
  }

  resultat.notifications.forEach(function (notification) {
    var element = document.createElement("article");
    element.className =
      "notification-center-item " +
      (notification.read ? "is-read" : "is-unread");
    element.dataset.notificationId = String(notification.id);

    ajouterTexteNotification(element, "h4", "", notification.title);
    if (notification.author) {
      ajouterTexteNotification(
        element,
        "p",
        "notification-center-author",
        "Par " + notification.author,
      );
    }
    ajouterTexteNotification(element, "p", "", notification.message);
    ajouterTexteNotification(element, "time", "", notification.date);

    if (notification.url) {
      var lien = document.createElement("a");
      lien.href = notification.url;
      lien.textContent = notification.link_label || "Voir le détail";
      lien.dataset.notificationLink = "";
      element.appendChild(lien);
    } else if (notification.read) {
      ajouterTexteNotification(element, "span", "", "Lue");
    }

    if (!notification.read) {
      var boutonLire = document.createElement("button");
      boutonLire.type = "button";
      boutonLire.className = "notification-mark-read";
      boutonLire.textContent = "Marquer comme lue";
      boutonLire.dataset.notificationMarkRead = "";
      element.appendChild(boutonLire);
    }
    liste.appendChild(element);
  });
}

function actualiserCentreNotifications(centre) {
  if (centre.dataset.notificationLoading === "true") {
    return Promise.resolve();
  }
  return envoyerRequeteNotifications(centre, "charger_notifications")
    .then(function (resultat) {
      centre.querySelector("[data-notification-error]").hidden = true;
      signalerNouvellesNotifications(resultat, true);
      actualiserAffichageCentreNotifications(centre, resultat);
    })
    .catch(function (erreur) {
      afficherErreurCentreNotifications(
        centre,
        erreur.message || "Les notifications ne sont pas disponibles.",
      );
    });
}

function traiterActionCentreNotifications(centre, action, idNotification) {
  return envoyerRequeteNotifications(centre, action, idNotification)
    .then(function (resultat) {
      centre.querySelector("[data-notification-error]").hidden = true;
      signalerNouvellesNotifications(resultat, false);
      actualiserAffichageCentreNotifications(centre, resultat);
    })
    .catch(function (erreur) {
      afficherErreurCentreNotifications(
        centre,
        erreur.message || "L’action sur la notification a échoué.",
      );
    });
}

function initialiserCentreNotifications() {
  var centre = document.querySelector("[data-notification-center]");
  if (!centre || centre === centreNotificationsActif) {
    return;
  }
  if (intervalleNotifications !== null) {
    window.clearInterval(intervalleNotifications);
  }
  centreNotificationsActif = centre;

  var bouton = centre.querySelector("[data-notification-toggle]");
  var panneau = centre.querySelector("[data-notification-panel]");
  bouton.addEventListener("click", function () {
    panneau.hidden = !panneau.hidden;
    bouton.setAttribute("aria-expanded", String(!panneau.hidden));
    if (!panneau.hidden) {
      actualiserCentreNotifications(centre);
    }
  });

  centre
    .querySelector("[data-notification-mark-all]")
    .addEventListener("click", function () {
      traiterActionCentreNotifications(
        centre,
        "marquer_toutes_notifications_lues",
      );
    });

  panneau.addEventListener("click", function (evenement) {
    var boutonLire = evenement.target.closest("[data-notification-mark-read]");
    if (boutonLire) {
      var element = boutonLire.closest("[data-notification-id]");
      if (element) {
        traiterActionCentreNotifications(
          centre,
          "marquer_notification_lue",
          element.dataset.notificationId,
        );
      }
      return;
    }

    var lien = evenement.target.closest("[data-notification-link]");
    if (lien) {
      evenement.preventDefault();
      var elementLie = lien.closest("[data-notification-id]");
      var destination = lien.href;
      if (elementLie) {
        envoyerRequeteNotifications(
          centre,
          "marquer_notification_lue",
          elementLie.dataset.notificationId,
        ).then(
          function () {
            window.location.assign(destination);
          },
          function () {
            window.location.assign(destination);
          },
        );
      }
    }
  });

  document.addEventListener("click", function (evenement) {
    if (!centre.contains(evenement.target) && !panneau.hidden) {
      panneau.hidden = true;
      bouton.setAttribute("aria-expanded", "false");
    }
  });
  document.addEventListener("keydown", function (evenement) {
    if (evenement.key === "Escape" && !panneau.hidden) {
      panneau.hidden = true;
      bouton.setAttribute("aria-expanded", "false");
      bouton.focus();
    }
  });

  obtenirRegionToastNotifications();
  actualiserCentreNotifications(centre);
  demarrerRafraichissementNotifications(centre);
}

function demarrerRafraichissementNotifications(centre) {
  if (intervalleNotifications !== null) {
    window.clearInterval(intervalleNotifications);
  }
  if (document.hidden) {
    intervalleNotifications = null;
    return;
  }
  intervalleNotifications = window.setInterval(function () {
    if (!document.hidden) {
      actualiserCentreNotifications(centre);
    }
  }, 5000);
}

document.addEventListener("visibilitychange", function () {
  if (!centreNotificationsActif) {
    return;
  }
  if (document.hidden) {
    if (intervalleNotifications !== null) {
      window.clearInterval(intervalleNotifications);
      intervalleNotifications = null;
    }
  } else {
    actualiserCentreNotifications(centreNotificationsActif);
    demarrerRafraichissementNotifications(centreNotificationsActif);
  }
});

document.addEventListener("DOMContentLoaded", initialiserNotifications);
document.addEventListener("caissepro:content-updated", initialiserNotifications);
document.addEventListener("pointerdown", preparerAudioNotifications, { once: true });
document.addEventListener("keydown", preparerAudioNotifications, { once: true });
