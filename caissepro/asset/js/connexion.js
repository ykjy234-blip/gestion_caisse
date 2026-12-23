(function () {
  "use strict";

  var formulaire = document.getElementById("form-connexion");
  if (!(formulaire instanceof HTMLFormElement)) {
    return;
  }

  var envoiEnCours = false;

  function afficherErreur(message) {
    formulaire
      .querySelectorAll(".caissepro-flash.is-error")
      .forEach(function (notification) {
        notification.remove();
      });

    var notification = document.createElement("p");
    notification.className = "caissepro-flash is-error";
    notification.setAttribute("role", "alert");
    notification.setAttribute("aria-live", "assertive");
    notification.textContent = message;

    var titre = formulaire.querySelector(".titre-form");
    if (titre) {
      titre.appendChild(notification);
    } else {
      formulaire.insertBefore(notification, formulaire.firstChild);
    }
    document.dispatchEvent(new CustomEvent("caissepro:content-updated"));
  }

  formulaire.addEventListener("submit", function (evenement) {
    if (formulaire.method.toUpperCase() !== "POST") {
      return;
    }

    evenement.preventDefault();
    if (envoiEnCours) {
      return;
    }

    var boutonSoumis = evenement.submitter || formulaire.querySelector(
      'button[type="submit"], input[type="submit"]',
    );
    var action = boutonSoumis && boutonSoumis.hasAttribute("formaction")
      ? boutonSoumis.formAction
      : formulaire.getAttribute("action");
    var url = new URL(action || window.location.href, window.location.href);
    if (url.origin !== window.location.origin) {
      afficherErreur("La destination de connexion n’est pas autorisée.");
      return;
    }

    formulaire
      .querySelectorAll(".caissepro-flash.is-error")
      .forEach(function (notification) {
        notification.remove();
      });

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

    envoiEnCours = true;
    boutons.forEach(function (bouton) {
      bouton.disabled = true;
    });
    if (boutonSoumis) {
      boutonSoumis.classList.add("cpro-is-loading");
    }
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
        return reponse.text().then(function (html) {
          return {
            reponse: reponse,
            document: new DOMParser().parseFromString(html, "text/html"),
          };
        });
      })
      .then(function (resultat) {
        if (resultat.reponse.redirected) {
          var destination = new URL(resultat.reponse.url);
          if (
            destination.origin === window.location.origin &&
            (destination.pathname !== window.location.pathname ||
              destination.search !== window.location.search ||
              destination.hash !== window.location.hash)
          ) {
            window.location.assign(destination.href);
            return;
          }
        }

        var erreurServeur = resultat.document.querySelector(
          ".caissepro-flash.is-error",
        );
        if (!resultat.reponse.ok || erreurServeur) {
          var message = erreurServeur && erreurServeur.textContent.trim();
          afficherErreur(
            message || "La connexion n’a pas pu être effectuée. Veuillez réessayer.",
          );
        } else {
          afficherErreur("Le serveur n’a pas confirmé la connexion.");
        }

        var formulaireReponse = resultat.document.getElementById("form-connexion");
        if (formulaireReponse) {
          var jetonReponse = formulaireReponse.querySelector(
            'input[name="csrf_token"]',
          );
          var jetonActuel = formulaire.querySelector(
            'input[name="csrf_token"]',
          );
          if (jetonReponse && jetonActuel) {
            jetonActuel.value = jetonReponse.value;
          }

          var emailReponse = formulaireReponse.querySelector(
            'input[name="email"]',
          );
          var emailActuel = formulaire.querySelector('input[name="email"]');
          if (emailReponse && emailActuel) {
            emailActuel.value = emailReponse.value;
          }
        }
        var motDePasse = formulaire.querySelector('input[name="password"]');
        if (motDePasse) {
          motDePasse.value = "";
        }
      })
      .catch(function (erreur) {
        afficherErreur(
          erreur instanceof TypeError
            ? "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez."
            : "La connexion n’a pas pu être effectuée. Veuillez réessayer.",
        );
      })
      .then(function () {
        boutons.forEach(function (bouton, index) {
          bouton.disabled = etatsBoutons[index];
          bouton.classList.remove("cpro-is-loading");
        });
        formulaire.removeAttribute("aria-busy");
        envoiEnCours = false;
      });
  });
})();
