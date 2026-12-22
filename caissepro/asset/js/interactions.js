(function () {
  "use strict";

  var formulairesEnCours = new WeakSet();

  function afficherErreurLocale(formulaire, message) {
    var erreur = formulaire.querySelector("[data-ajax-error]");
    if (!erreur) {
      erreur = document.createElement("p");
      erreur.className = "modal-alerte";
      erreur.setAttribute("role", "alert");
      erreur.setAttribute("aria-live", "assertive");
      erreur.setAttribute("data-ajax-error", "");
      formulaire.insertBefore(erreur, formulaire.firstChild);
    }
    erreur.textContent = message;
  }

  function envoyerFormulaire(formulaire, boutonSoumis) {
    var ancienneErreur = formulaire.querySelector("[data-ajax-error]");
    if (ancienneErreur) {
      ancienneErreur.remove();
    }

    var action = boutonSoumis && boutonSoumis.hasAttribute("formaction")
      ? boutonSoumis.formAction
      : formulaire.getAttribute("action");
    var url = new URL(action || window.location.href, window.location.href);
    var positionDefilement = { x: window.scrollX, y: window.scrollY };

    if (
      url.origin !== window.location.origin ||
      /\/auth\/deconnexion\.php$/.test(url.pathname)
    ) {
      return;
    }

    var methode = (
      boutonSoumis && boutonSoumis.formMethod
        ? boutonSoumis.formMethod
        : formulaire.method
    ).toUpperCase();
    if (methode !== "POST") {
      return;
    }

    var donnees = new FormData(formulaire);
    if (boutonSoumis && boutonSoumis.name) {
      donnees.append(boutonSoumis.name, boutonSoumis.value);
    }

    var boutons = Array.from(
      formulaire.querySelectorAll('button[type="submit"], input[type="submit"]'),
    );
    var etatsBoutons = boutons.map(function (bouton) {
      return bouton.disabled;
    });
    function restaurerBoutons() {
      boutons.forEach(function (bouton, index) {
        bouton.disabled = etatsBoutons[index];
      });
    }
    boutons.forEach(function (bouton) {
      bouton.disabled = true;
    });
    formulaire.setAttribute("aria-busy", "true");

    fetch(url.href, {
      method: "POST",
      body: donnees,
      credentials: "same-origin",
      cache: "no-store",
      headers: {
        Accept: "text/html",
        "X-Requested-With": "XMLHttpRequest",
      },
    })
      .then(function (reponse) {
        if (!reponse.ok) {
          throw new Error("Le serveur a répondu avec le statut " + reponse.status + ".");
        }
        return reponse.text().then(function (html) {
          return { html: html, url: reponse.url };
        });
      })
      .then(function (resultat) {
        var documentReponse = new DOMParser().parseFromString(
          resultat.html,
          "text/html",
        );
        var contenuReponse = documentReponse.querySelector(".main-content");
        var contenuActuel = document.querySelector(".main-content");
        if (!contenuReponse || !contenuActuel) {
          throw new Error("La page actualisée n’a pas pu être affichée.");
        }

        var confirmation = contenuReponse.querySelector(
          ".caissepro-flash.is-success",
        );
        var erreurServeur = contenuReponse.querySelector(
          ".caissepro-flash.is-error",
        );
        if (!confirmation && !erreurServeur) {
          throw new Error("Le serveur n’a pas confirmé le résultat de l’action.");
        }

        if (erreurServeur) {
          var anciennesNotifications = contenuActuel.querySelectorAll(
            ".caissepro-flash",
          );
          anciennesNotifications.forEach(function (notification) {
            notification.remove();
          });
          var cibleErreur = formulaire.closest(".modal-carte") || contenuActuel;
          cibleErreur.insertBefore(
            document.importNode(erreurServeur, true),
            cibleErreur.firstChild,
          );
          restaurerBoutons();
          document.dispatchEvent(new CustomEvent("caissepro:content-updated"));
          return;
        }

        contenuActuel.innerHTML = contenuReponse.innerHTML;
        if (confirmation) {
          var nouvelleAdresse = new URL(resultat.url);
          window.history.replaceState(
            null,
            "",
            nouvelleAdresse.pathname +
              nouvelleAdresse.search +
              nouvelleAdresse.hash,
          );
          window.requestAnimationFrame(function () {
            window.scrollTo(positionDefilement.x, positionDefilement.y);
          });
        }
        document.dispatchEvent(new CustomEvent("caissepro:content-updated"));
      })
      .catch(function (erreur) {
        var message = erreur instanceof TypeError
          ? "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez."
          : erreur.message || "L’action n’a pas pu être enregistrée. Veuillez réessayer.";
        afficherErreurLocale(
          formulaire,
          message,
        );
        restaurerBoutons();
      })
      .then(function () {
        formulaire.removeAttribute("aria-busy");
        formulairesEnCours.delete(formulaire);
      });
  }

  document.addEventListener("submit", function (evenement) {
    var formulaire = evenement.target;
    if (
      !(formulaire instanceof HTMLFormElement) ||
      !formulaire.closest(".main-content") ||
      formulairesEnCours.has(formulaire)
    ) {
      return;
    }

    var boutonSoumis = evenement.submitter || null;
    var methode = (
      boutonSoumis && boutonSoumis.formMethod
        ? boutonSoumis.formMethod
        : formulaire.method
    ).toUpperCase();
    var action = boutonSoumis && boutonSoumis.hasAttribute("formaction")
      ? boutonSoumis.formAction
      : formulaire.getAttribute("action");
    var url = new URL(action || window.location.href, window.location.href);

    if (
      methode !== "POST" ||
      url.origin !== window.location.origin ||
      /\/auth\/deconnexion\.php$/.test(url.pathname)
    ) {
      return;
    }

    evenement.preventDefault();
    formulairesEnCours.add(formulaire);
    envoyerFormulaire(formulaire, boutonSoumis);
  });
})();
