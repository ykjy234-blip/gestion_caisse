var centreNotificationsActif = null;
var intervalleNotifications = null;
var notificationsDejaRecues = null;
var contexteAudioNotifications = null;
var redirectionCompteDesactivee = false;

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

function jouerSonNouvelleNotification() {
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

function afficherToastNouvelleNotification(notification) {
  var region = obtenirRegionToastNotifications();
  var toast = document.createElement("article");
  toast.className = "notification-toast";
  var entete = document.createElement("div");
  entete.className = "notification-toast-header";
  var icone = document.createElement("i");
  icone.className = "fa-solid fa-bell notification-toast-icon";
  icone.setAttribute("aria-hidden", "true");
  var titre = document.createElement("h2");
  titre.className = "notification-toast-title";
  titre.textContent = notification.title;
  var boutonFermer = document.createElement("button");
  boutonFermer.type = "button";
  boutonFermer.className = "notification-toast-close";
  boutonFermer.setAttribute("aria-label", "Fermer cette notification");
  var iconeFermer = document.createElement("i");
  iconeFermer.className = "fa-solid fa-xmark";
  iconeFermer.setAttribute("aria-hidden", "true");
  boutonFermer.appendChild(iconeFermer);
  var message = document.createElement("p");
  message.textContent = notification.message;
  entete.appendChild(icone);
  entete.appendChild(titre);
  entete.appendChild(boutonFermer);
  toast.appendChild(entete);
  toast.appendChild(message);
  region.appendChild(toast);

  var toastFerme = false;
  var minuteurDisparition;
  function fermerToast() {
    if (toastFerme) {
      return;
    }
    toastFerme = true;
    window.clearTimeout(minuteurDisparition);
    toast.classList.add("is-hidden");
    window.setTimeout(function () {
      toast.remove();
    }, 250);
  }
  boutonFermer.addEventListener("click", fermerToast);
  minuteurDisparition = window.setTimeout(fermerToast, 5000);
}

function signalerToastNotification(notification) {
  var notificationToast = notification;
  if (notification.toast_message) {
    notificationToast = Object.assign({}, notification, {
      message: notification.toast_message,
    });
  }
  afficherToastNouvelleNotification(notificationToast);
  jouerSonNouvelleNotification();
}

function traiterCompteDesactive(message, urlConnexion) {
  if (redirectionCompteDesactivee) {
    return;
  }
  redirectionCompteDesactivee = true;
  if (intervalleNotifications !== null) {
    window.clearInterval(intervalleNotifications);
    intervalleNotifications = null;
  }

  afficherToastNouvelleNotification({
    title: "Compte désactivé",
    message: message,
  });

  var destination = window.location.origin + "/";
  if (typeof urlConnexion === "string" && urlConnexion !== "") {
    try {
      var url = new URL(urlConnexion, window.location.href);
      if (url.origin === window.location.origin) {
        destination = url.href;
      }
    } catch (erreur) {
      console.warn("L’adresse de connexion après désactivation est invalide.", erreur);
    }
  }
  window.setTimeout(function () {
    window.location.replace(destination);
  }, 4000);
}

function signalerNouvellesNotifications(resultat) {
  var notifications = Array.isArray(resultat.notifications)
    ? resultat.notifications
    : [];
  if (notificationsDejaRecues === null) {
    notificationsDejaRecues = new Set(
      notifications.map(function (notification) {
        return String(notification.id);
      }),
    );
    notifications.forEach(function (notification) {
      if (notification.toast === true && !notification.read) {
        signalerToastNotification(notification);
      }
    });
    return;
  }

  notifications.forEach(function (notification) {
    var id = String(notification.id);
    if (notificationsDejaRecues.has(id)) {
      return;
    }
    notificationsDejaRecues.add(id);
    if (!notification.read) {
      if (notification.toast_once && notification.toast !== true) {
        return;
      }
      signalerToastNotification(notification);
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
        if (resultat.code === "account_disabled") {
          traiterCompteDesactive(
            resultat.message || "Votre compte est désactivé. Vous allez être déconnecté.",
            resultat.redirect_url,
          );
          var erreurCompteDesactive = new Error(resultat.message);
          erreurCompteDesactive.code = "account_disabled";
          throw erreurCompteDesactive;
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

function creerElementNotification(notification) {
  var element = document.createElement("article");
  element.className = "notification-center-item";
  element.dataset.notificationId = String(notification.id);

  ajouterTexteNotification(element, "h4", "", notification.title).dataset.notificationTitle = "";
  if (notification.author) {
    ajouterTexteNotification(
      element,
      "p",
      "notification-center-author",
      "Par " + notification.author,
    ).dataset.notificationAuthor = "";
  }
  ajouterTexteNotification(element, "p", "", notification.message).dataset.notificationMessage = "";
  ajouterTexteNotification(element, "time", "", notification.date).dataset.notificationDate = "";
  actualiserElementNotification(element, notification);
  return element;
}

function actualiserElementNotification(element, notification) {
  var lue = Boolean(notification.read);
  if (lue) {
    if (element.classList.contains("is-unread")) {
      element.classList.remove("is-unread");
    }
    if (!element.classList.contains("is-read")) {
      element.classList.add("is-read");
    }
  } else {
    if (element.classList.contains("is-read")) {
      element.classList.remove("is-read");
    }
    if (!element.classList.contains("is-unread")) {
      element.classList.add("is-unread");
    }
  }

  var titre = element.querySelector("[data-notification-title]");
  if (titre.textContent !== notification.title) {
    titre.textContent = notification.title;
  }

  var auteur = element.querySelector("[data-notification-author]");
  if (notification.author) {
    if (!auteur) {
      auteur = ajouterTexteNotification(
        element,
        "p",
        "notification-center-author",
        "",
      );
      auteur.dataset.notificationAuthor = "";
      element.insertBefore(auteur, element.querySelector("[data-notification-message]"));
    }
    var texteAuteur = "Par " + notification.author;
    if (auteur.textContent !== texteAuteur) {
      auteur.textContent = texteAuteur;
    }
  } else if (auteur) {
    auteur.remove();
  }

  var message = element.querySelector("[data-notification-message]");
  if (message.textContent !== notification.message) {
    message.textContent = notification.message;
  }
  var date = element.querySelector("[data-notification-date]");
  if (date.textContent !== notification.date) {
    date.textContent = notification.date;
  }

  var lien = element.querySelector("a[data-notification-link]");
  if (notification.url) {
    if (!lien) {
      lien = document.createElement("a");
      lien.dataset.notificationLink = "";
      element.insertBefore(
        lien,
        element.querySelector("[data-notification-mark-read]"),
      );
    }
    if (lien.getAttribute("href") !== notification.url) {
      lien.setAttribute("href", notification.url);
    }
    var libelleLien = notification.link_label || "Voir le détail";
    if (lien.textContent !== libelleLien) {
      lien.textContent = libelleLien;
    }
  } else if (lien) {
    lien.remove();
  }

  var boutonLire = element.querySelector("[data-notification-mark-read]");
  var etiquetteLue = element.querySelector("[data-notification-read-label]");
  if (lue) {
    if (boutonLire) {
      boutonLire.remove();
    }
    if (!notification.url && !etiquetteLue) {
      etiquetteLue = ajouterTexteNotification(element, "span", "", "Lue");
      etiquetteLue.dataset.notificationReadLabel = "";
    }
  } else {
    if (etiquetteLue) {
      etiquetteLue.remove();
    }
    if (!boutonLire) {
      boutonLire = document.createElement("button");
      boutonLire.type = "button";
      boutonLire.className = "notification-mark-read";
      boutonLire.dataset.notificationMarkRead = "";
      boutonLire.textContent = "Marquer comme lue";
      element.appendChild(boutonLire);
    }
  }
}

function actualiserAffichageCentreNotifications(centre, resultat) {
  var compteur = centre.querySelector("[data-notification-count]");
  var boutonToutLire = centre.querySelector("[data-notification-mark-all]");
  var liste = centre.querySelector("[data-notification-list]");
  var nombreNonLues = Math.max(0, Number(resultat.unread_count) || 0);

  var texteCompteur = nombreNonLues > 99 ? "99+" : String(nombreNonLues);
  if (compteur.textContent !== texteCompteur) {
    compteur.textContent = texteCompteur;
  }
  if (compteur.hidden !== (nombreNonLues === 0)) {
    compteur.hidden = nombreNonLues === 0;
  }
  var bouton = centre.querySelector("[data-notification-toggle]");
  var libelleBouton = nombreNonLues > 0
    ? "Ouvrir les notifications, " + nombreNonLues + " non lue(s)"
    : "Ouvrir les notifications";
  if (bouton.getAttribute("aria-label") !== libelleBouton) {
    bouton.setAttribute("aria-label", libelleBouton);
  }
  if (boutonToutLire.disabled !== (nombreNonLues === 0)) {
    boutonToutLire.disabled = nombreNonLues === 0;
  }

  var notifications = Array.isArray(resultat.notifications)
    ? resultat.notifications
    : [];
  var listeVide = liste.querySelector(".notification-center-empty");
  if (notifications.length === 0) {
    Array.from(liste.children).forEach(function (enfant) {
      if (!enfant.classList.contains("notification-center-empty")) {
        enfant.remove();
      }
    });
    if (!listeVide) {
      ajouterTexteNotification(
        liste,
        "p",
        "notification-center-empty",
        "Aucune notification.",
      );
    }
    return;
  }

  if (listeVide) {
    listeVide.remove();
  }

  var positionDefilement = liste.scrollTop;
  var rectangleListe = liste.getBoundingClientRect();
  var limiteHaut = rectangleListe.top + liste.clientTop;
  var ancreDefilement = null;
  var decalageAncre = 0;
  Array.from(liste.children).some(function (enfant) {
    if (!enfant.classList.contains("notification-center-item")) {
      return false;
    }
    var rectangleEnfant = enfant.getBoundingClientRect();
    if (rectangleEnfant.bottom > limiteHaut) {
      ancreDefilement = enfant;
      decalageAncre = rectangleEnfant.top - limiteHaut;
      return true;
    }
    return false;
  });

  var elementsExistants = new Map();
  liste.querySelectorAll(".notification-center-item[data-notification-id]").forEach(
    function (element) {
      elementsExistants.set(element.dataset.notificationId, element);
    },
  );
  var identifiantsConserves = new Set(
    notifications.map(function (notification) {
      return String(notification.id);
    }),
  );
  elementsExistants.forEach(function (element, identifiant) {
    if (!identifiantsConserves.has(identifiant)) {
      element.remove();
    }
  });

  notifications.forEach(function (notification, index) {
    var identifiant = String(notification.id);
    var element = elementsExistants.get(identifiant);
    if (!element) {
      element = creerElementNotification(notification);
    }
    actualiserElementNotification(element, notification);
    if (liste.children[index] !== element) {
      liste.insertBefore(element, liste.children[index] || null);
    }
  });

  if (ancreDefilement && ancreDefilement.isConnected) {
    var nouvellePositionAncre =
      ancreDefilement.getBoundingClientRect().top -
      (limiteHaut + decalageAncre);
    if (nouvellePositionAncre !== 0) {
      liste.scrollTop += nouvellePositionAncre;
    }
  } else if (liste.scrollTop !== positionDefilement) {
    liste.scrollTop = positionDefilement;
  }
}

function actualiserCentreNotifications(centre) {
  if (centre.dataset.notificationLoading === "true") {
    return Promise.resolve();
  }
  return envoyerRequeteNotifications(centre, "charger_notifications")
    .then(function (resultat) {
      centre.querySelector("[data-notification-error]").hidden = true;
      signalerNouvellesNotifications(resultat);
      actualiserAffichageCentreNotifications(centre, resultat);
    })
    .catch(function (erreur) {
      if (erreur.code === "account_disabled") {
        return;
      }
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
      signalerNouvellesNotifications(resultat);
      actualiserAffichageCentreNotifications(centre, resultat);
    })
    .catch(function (erreur) {
      if (erreur.code === "account_disabled") {
        return;
      }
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
            if (!redirectionCompteDesactivee) {
              window.location.assign(destination);
            }
          },
          function () {
            if (!redirectionCompteDesactivee) {
              window.location.assign(destination);
            }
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
