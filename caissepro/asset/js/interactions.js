(function () {
  "use strict";

  var formulairesEnCours = new WeakSet();
  var classesAnimation = [
    "cpro-visible",
    "cpro-section",
    "cpro-item",
    "cpro-table-row",
    "cpro-hoverable",
    "cpro-hoverable-modal-table",
    "cpro-hoverable-modal-host",
    "cpro-is-loading",
  ];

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

  function cleComposant(element) {
    var classes = Array.from(element.classList)
      .filter(function (classe) {
        return classesAnimation.indexOf(classe) === -1;
      })
      .sort()
      .join(".");
    return element.tagName + (element.id ? "#" + element.id : "." + classes);
  }

  function htmlComposantPourComparaison(element) {
    var copie = element.cloneNode(true);
    var elements = [copie].concat(Array.from(copie.querySelectorAll("*")));

    elements.forEach(function (elementCopie) {
      elementCopie.classList.remove.apply(
        elementCopie.classList,
        classesAnimation,
      );
      if (!elementCopie.classList.length) {
        elementCopie.removeAttribute("class");
      }
      if (elementCopie.style && elementCopie.style.removeProperty) {
        elementCopie.style.removeProperty("--cpro-reveal-index");
        if (!elementCopie.getAttribute("style")) {
          elementCopie.removeAttribute("style");
        }
      }
    });

    return copie.outerHTML;
  }

  function actualiserComposantsPrincipaux(contenuActuel, contenuReponse, formulaireSoumis) {
    var groupesActuels = new Map();
    Array.from(contenuActuel.children).forEach(function (element) {
      var cle = cleComposant(element);
      if (!groupesActuels.has(cle)) {
        groupesActuels.set(cle, []);
      }
      groupesActuels.get(cle).push(element);
    });

    var occurrencesReponse = new Map();
    var formulaireSoumisDans = formulaireSoumis;
    while (
      formulaireSoumisDans &&
      formulaireSoumisDans.parentElement !== contenuActuel
    ) {
      formulaireSoumisDans = formulaireSoumisDans.parentElement;
    }

    var composantsActualises = Array.from(contenuReponse.children).map(
      function (nouveauComposant) {
        var cle = cleComposant(nouveauComposant);
        var occurrence = occurrencesReponse.get(cle) || 0;
        occurrencesReponse.set(cle, occurrence + 1);
        var groupe = groupesActuels.get(cle) || [];
        var composantActuel = groupe[occurrence];

        if (
          composantActuel &&
          composantActuel !== formulaireSoumisDans &&
          htmlComposantPourComparaison(composantActuel) ===
            htmlComposantPourComparaison(nouveauComposant)
        ) {
          return composantActuel;
        }
        return document.importNode(nouveauComposant, true);
      },
    );

    var composantPosition = contenuActuel.firstElementChild;
    composantsActualises.forEach(function (composant) {
      if (composant !== composantPosition) {
        contenuActuel.insertBefore(composant, composantPosition);
      }
      composantPosition = composant.nextElementSibling;
    });

    var composantsConserves = new Set(composantsActualises);
    Array.from(contenuActuel.children).forEach(function (composant) {
      if (!composantsConserves.has(composant)) {
        composant.remove();
      }
    });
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
    var fragmentActif = window.location.hash;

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
        bouton.classList.remove("cpro-is-loading");
      });
    }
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

        contenuActuel.setAttribute("data-cpro-preserve-animations", "");
        actualiserComposantsPrincipaux(
          contenuActuel,
          contenuReponse,
          formulaire,
        );
        window.requestAnimationFrame(function () {
          contenuActuel.removeAttribute("data-cpro-preserve-animations");
        });
        if (confirmation) {
          var nouvelleAdresse = new URL(resultat.url);
          if (!nouvelleAdresse.hash && fragmentActif) {
            var identifiantFragment;
            try {
              identifiantFragment = decodeURIComponent(fragmentActif.slice(1));
            } catch (erreur) {
              if (!(erreur instanceof URIError)) {
                throw erreur;
              }
            }
            if (
              identifiantFragment &&
              documentReponse.getElementById(identifiantFragment)
            ) {
              nouvelleAdresse.hash = fragmentActif;
            }
          }
          window.history.replaceState(
            window.history.state,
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
        if (boutonSoumis) {
          boutonSoumis.classList.remove("cpro-is-loading");
        }
        formulaire.removeAttribute("aria-busy");
        formulairesEnCours.delete(formulaire);
      });
  }

  var requeteFiltresPage = null;
  var etatsInitiauxBoutonsFiltres = new WeakMap();

  function obtenirCibleFiltre(formulaire) {
    if (formulaire.matches(".entete-op")) {
      return ".liste-operations";
    }
    if (formulaire.matches(".filtres-caissiers")) {
      return ".liste-caissiers";
    }
    return null;
  }

  function urlFiltresPage(formulaire) {
    var url = new URL(
      formulaire.action || window.location.href,
      window.location.href,
    );
    new FormData(formulaire).forEach(function (valeur, cle) {
      url.searchParams.set(cle, valeur);
    });
    url.hash = window.location.hash;
    return url;
  }

  function afficherFiltresPage(
    url,
    cibleSelector,
    formulaire,
    modifierHistorique,
  ) {
    if (formulaire && formulairesEnCours.has(formulaire)) {
      return;
    }
    if (requeteFiltresPage) {
      requeteFiltresPage.abort();
    }

    var cible = document.querySelector(cibleSelector);
    if (!cible) {
      return;
    }
    var formulaireActuel =
      formulaire || cible.querySelector(".entete-op, .filtres-caissiers");
    var positionDefilement = { x: window.scrollX, y: window.scrollY };
    var bouton = formulaireActuel
      ? formulaireActuel.querySelector('button[type="submit"], input[type="submit"]')
      : null;
    if (bouton && !etatsInitiauxBoutonsFiltres.has(bouton)) {
      etatsInitiauxBoutonsFiltres.set(bouton, bouton.disabled);
    }
    var boutonInitialementDesactive = bouton
      ? etatsInitiauxBoutonsFiltres.get(bouton)
      : false;
    if (formulaireActuel) {
      formulairesEnCours.add(formulaireActuel);
      formulaireActuel.setAttribute("aria-busy", "true");
    }
    if (bouton) {
      bouton.disabled = true;
      bouton.classList.add("cpro-is-loading");
    }
    cible.setAttribute("aria-busy", "true");

    var requete = new AbortController();
    requeteFiltresPage = requete;
    fetch(url.href, {
      method: "GET",
      credentials: "same-origin",
      cache: "no-store",
      signal: requete.signal,
      headers: { Accept: "text/html" },
    })
      .then(function (reponse) {
        return reponse.text().then(function (html) {
          if (!reponse.ok || reponse.redirected) {
            var documentErreur = new DOMParser().parseFromString(
              html,
              "text/html",
            );
            var messageServeur = documentErreur.querySelector(
              ".caissepro-flash.is-error",
            );
            throw new Error(
              (messageServeur && messageServeur.textContent.trim()) ||
                (reponse.redirected
                  ? "Le serveur a redirigé la recherche. Votre session ou vos autorisations peuvent avoir expiré."
                  : "Les résultats n’ont pas pu être actualisés (HTTP " +
                    reponse.status +
                    ")."),
            );
          }
          return html;
        });
      })
      .then(function (html) {
        var documentReponse = new DOMParser().parseFromString(
          html,
          "text/html",
        );
        var nouvelleCible = documentReponse.querySelector(
          ".main-content " + cibleSelector,
        );
        if (!nouvelleCible) {
          throw new Error("La réponse du serveur ne contient pas les résultats attendus.");
        }

        cible.innerHTML = nouvelleCible.innerHTML;
        if (modifierHistorique) {
          var etatActuel = window.history.state;
          var etatInitial = etatActuel && typeof etatActuel === "object"
            ? Object.assign({}, etatActuel)
            : {};
          etatInitial.caisseproFilterTarget = cibleSelector;
          window.history.replaceState(
            etatInitial,
            "",
            window.location.pathname +
              window.location.search +
              window.location.hash,
          );
          window.history.pushState(
            { caisseproFilterTarget: cibleSelector },
            "",
            url.pathname + url.search + url.hash,
          );
        }
        document.dispatchEvent(new CustomEvent("caissepro:content-updated"));
        window.requestAnimationFrame(function () {
          window.scrollTo(positionDefilement.x, positionDefilement.y);
        });
      })
      .catch(function (erreur) {
        if (erreur.name !== "AbortError" && formulaireActuel) {
          afficherErreurLocale(
            formulaireActuel,
            erreur instanceof TypeError
              ? "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez."
              : erreur.message || "Les résultats n’ont pas pu être actualisés.",
          );
        }
      })
      .then(function () {
        if (requeteFiltresPage === requete) {
          requeteFiltresPage = null;
          if (bouton && bouton.isConnected) {
            bouton.disabled = boutonInitialementDesactive;
            bouton.classList.remove("cpro-is-loading");
          }
          if (bouton) {
            etatsInitiauxBoutonsFiltres.delete(bouton);
          }
          if (formulaireActuel) {
            formulaireActuel.removeAttribute("aria-busy");
            formulairesEnCours.delete(formulaireActuel);
          }
          var cibleActuelle = document.querySelector(cibleSelector);
          if (cibleActuelle) {
            cibleActuelle.removeAttribute("aria-busy");
          }
        }
      });
  }

  var requeteFiltresTransfert = null;

  function notifierTransfert(message, succes) {
    var contenu = document.querySelector(".main-content");
    if (!contenu) {
      return;
    }

    var ancienneNotification = contenu.querySelector("[data-transfert-notification]");
    if (ancienneNotification) {
      ancienneNotification.remove();
    }

    var notification = document.createElement("p");
    notification.className = succes
      ? "modal-info caissepro-flash is-success"
      : "modal-alerte caissepro-flash is-error";
    notification.setAttribute("role", succes ? "status" : "alert");
    notification.setAttribute("aria-live", succes ? "polite" : "assertive");
    notification.setAttribute("data-transfert-notification", "");
    notification.textContent = message;
    contenu.insertBefore(notification, contenu.firstChild);
    document.dispatchEvent(new CustomEvent("caissepro:content-updated"));
  }

  function initialiserDialogTransfert(dialog) {
    if (!dialog || dialog.dataset.transfertInitialise) {
      return;
    }
    dialog.dataset.transfertInitialise = "true";
    dialog.addEventListener("close", function () {
      if (dialog.returnValue === "fermer") {
        var url = new URL(window.location.href);
        url.searchParams.delete("p");
        if (url.hash === "#historique-transferts-modal") {
          url.hash = "";
        }
        window.history.replaceState(
          window.history.state,
          "",
          url.pathname + url.search + url.hash,
        );
      }
    });
    dialog.addEventListener("cancel", function () {
      window.setTimeout(function () {
        var url = new URL(window.location.href);
        url.searchParams.delete("p");
        if (url.hash === "#historique-transferts-modal") {
          url.hash = "";
        }
        window.history.replaceState(
          window.history.state,
          "",
          url.pathname + url.search + url.hash,
        );
      }, 0);
    });
  }

  function actualiserContenuTransfert(cible, source) {
    var tableauActuel = cible.querySelector(".table-transferts-wrapper");
    var nouveauTableau = source.querySelector(".table-transferts-wrapper");
    var paginationActuelle = cible.querySelector(".pagination-transferts");
    var nouvellePagination = source.querySelector(".pagination-transferts");
    if (!tableauActuel || !nouveauTableau || !paginationActuelle || !nouvellePagination) {
      throw new Error("Les résultats de transfert reçus sont incomplets.");
    }

    tableauActuel.innerHTML = nouveauTableau.innerHTML;
    paginationActuelle.innerHTML = nouvellePagination.innerHTML;
  }

  function synchroniserFiltresTransfert(cible, source) {
    var formulaireActuel = cible.querySelector(".filtres-transferts");
    var nouveauFormulaire = source.querySelector(".filtres-transferts");
    if (!formulaireActuel || !nouveauFormulaire) {
      return;
    }

    Array.from(formulaireActuel.elements).forEach(function (champ) {
      var champReponse = nouveauFormulaire.elements.namedItem(champ.name);
      if (champReponse && "value" in champ) {
        champ.value = champReponse.value;
      }
    });
  }

  function chargerResultatsTransfert(url, racine) {
    if (requeteFiltresTransfert) {
      requeteFiltresTransfert.abort();
    }
    var requete = new AbortController();
    requeteFiltresTransfert = requete;
    var positionDefilement = { x: window.scrollX, y: window.scrollY };
    racine.setAttribute("aria-busy", "true");

    return fetch(url.href, {
      method: "GET",
      credentials: "same-origin",
      cache: "no-store",
      signal: requete.signal,
      headers: { Accept: "text/html" },
    })
      .then(function (reponse) {
        if (!reponse.ok || reponse.redirected) {
          throw new Error("Les transferts n’ont pas pu être actualisés (HTTP " + reponse.status + ").");
        }
        return reponse.text();
      })
      .then(function (html) {
        var documentReponse = new DOMParser().parseFromString(html, "text/html");
        var nouvelleRacine = documentReponse.getElementById("demande-transfert-page");
        var resultatsActuels = racine.querySelector("#transferts-resultats");
        var nouveauxResultats = nouvelleRacine && nouvelleRacine.querySelector("#transferts-resultats");
        var erreursActuelles = racine.querySelector("#erreurs-filtres-transfert");
        var nouvellesErreurs = nouvelleRacine && nouvelleRacine.querySelector("#erreurs-filtres-transfert");
        if (!nouvelleRacine || !resultatsActuels || !nouveauxResultats) {
          throw new Error("La réponse du serveur ne contient pas les résultats attendus.");
        }

        synchroniserFiltresTransfert(racine, nouvelleRacine);
        actualiserContenuTransfert(resultatsActuels, nouveauxResultats);
        if (erreursActuelles && nouvellesErreurs) {
          erreursActuelles.innerHTML = nouvellesErreurs.innerHTML;
        }

        var dialogActuel = racine.querySelector("#historique-transferts-modal");
        var nouveauDialog = nouvelleRacine.querySelector("#historique-transferts-modal");
        if (dialogActuel && nouveauDialog) {
          actualiserContenuTransfert(dialogActuel, nouveauDialog);
        } else if (dialogActuel) {
          dialogActuel.remove();
          dialogActuel = null;
        } else if (nouveauDialog) {
          dialogActuel = document.importNode(nouveauDialog, true);
          racine.appendChild(dialogActuel);
          initialiserDialogTransfert(dialogActuel);
        }

        window.history.replaceState(
          window.history.state,
          "",
          url.pathname + url.search + url.hash,
        );

        var pageModal = Number(url.searchParams.get("p") || 1);
        if (dialogActuel && typeof dialogActuel.showModal === "function") {
          if (pageModal > 1 && !dialogActuel.open) {
            dialogActuel.showModal();
          } else if (pageModal <= 1 && dialogActuel.open) {
            dialogActuel.close("fermer");
          }
        }
        window.requestAnimationFrame(function () {
          window.scrollTo(positionDefilement.x, positionDefilement.y);
        });
      })
      .catch(function (erreur) {
        if (erreur.name !== "AbortError") {
          notifierTransfert(
            erreur instanceof TypeError
              ? "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez."
              : erreur.message || "Les transferts n’ont pas pu être actualisés.",
            false,
          );
        }
      })
      .then(function () {
        if (requeteFiltresTransfert === requete) {
          requeteFiltresTransfert = null;
          racine.removeAttribute("aria-busy");
        }
      });
  }

  function urlFiltresTransfert(formulaire) {
    var url = new URL(formulaire.action || window.location.href, window.location.href);
    new FormData(formulaire).forEach(function (valeur, cle) {
      url.searchParams.set(cle, valeur);
    });
    url.searchParams.set("page", "transfert");
    url.searchParams.delete("p");
    url.hash = "";
    return url;
  }

  function rechercherTransferts(formulaire) {
    var racine = formulaire.closest("#demande-transfert-page");
    if (racine) {
      chargerResultatsTransfert(urlFiltresTransfert(formulaire), racine);
    }
  }

  function envoyerDemandeTransfert(formulaire, boutonSoumis) {
    if (formulairesEnCours.has(formulaire)) {
      return;
    }
    formulairesEnCours.add(formulaire);

    var boutons = Array.from(
      formulaire.querySelectorAll('button[type="submit"], input[type="submit"]'),
    );
    var etatsBoutons = boutons.map(function (bouton) {
      return bouton.disabled;
    });
    boutons.forEach(function (bouton) {
      bouton.disabled = true;
    });
    if (boutonSoumis) {
      boutonSoumis.classList.add("cpro-is-loading");
    }
    formulaire.setAttribute("aria-busy", "true");

    var url = new URL(formulaire.action || window.location.href, window.location.href);
    if (url.origin !== window.location.origin) {
      formulaire.removeAttribute("aria-busy");
      formulairesEnCours.delete(formulaire);
      boutons.forEach(function (bouton, index) {
        bouton.disabled = etatsBoutons[index];
        bouton.classList.remove("cpro-is-loading");
      });
      notifierTransfert("La destination de la demande n’est pas autorisée.", false);
      return;
    }
    var donnees = new FormData(formulaire);
    if (boutonSoumis && boutonSoumis.name) {
      donnees.append(boutonSoumis.name, boutonSoumis.value);
    }

    fetch(url.href, {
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
        if (reponse.redirected) {
          return reponse.text().then(function (html) {
            var documentReponse = new DOMParser().parseFromString(
              html,
              "text/html",
            );
            var confirmation = documentReponse.querySelector(
              ".caissepro-flash.is-success",
            );
            var erreurServeur = documentReponse.querySelector(
              ".caissepro-flash.is-error",
            );
            var notification = confirmation || erreurServeur;
            if (notification) {
              var cleRequete = documentReponse.querySelector(
                'input[name="cle_requete"]',
              );
              return {
                success: Boolean(confirmation),
                message: notification.textContent.trim(),
                cle_requete_suivante: cleRequete ? cleRequete.value : null,
              };
            }

            if (documentReponse.querySelector(".main-bloc .form-container form")) {
              throw new Error(
                "La page de connexion a été renvoyée. Votre session ou vos autorisations ne sont plus valides.",
              );
            }

            throw new Error(
              "Le serveur a redirigé la demande sans confirmer son résultat. Vérifiez l’historique avant de réessayer.",
            );
          });
        }
        if (!(reponse.headers.get("content-type") || "").includes("application/json")) {
          throw new Error("Le serveur a renvoyé une réponse inattendue.");
        }
        return reponse.json().then(function (resultat) {
          if (!resultat || typeof resultat.success !== "boolean") {
            throw new Error("La réponse du serveur est invalide.");
          }
          return resultat;
        });
      })
      .then(function (resultat) {
        notifierTransfert(resultat.message, resultat.success);
        if (resultat.success) {
          var champCleRequete = formulaire.querySelector(
            'input[name="cle_requete"]',
          );
          if (
            !champCleRequete ||
            typeof resultat.cle_requete_suivante !== "string" ||
            !/^[a-f0-9]{64}$/i.test(resultat.cle_requete_suivante)
          ) {
            window.location.reload();
            return;
          }
          champCleRequete.value = resultat.cle_requete_suivante;
          champCleRequete.defaultValue = resultat.cle_requete_suivante;
          formulaire.reset();
          var racine = formulaire.closest("#demande-transfert-page");
          if (racine) {
            chargerResultatsTransfert(new URL(window.location.href), racine);
          }
        }
      })
      .catch(function (erreur) {
        notifierTransfert(
          erreur instanceof TypeError
            ? "Impossible de joindre le serveur. Vérifiez votre connexion puis réessayez."
            : erreur.message || "La demande de transfert n’a pas pu être enregistrée.",
          false,
        );
      })
      .then(function () {
        boutons.forEach(function (bouton, index) {
          bouton.disabled = etatsBoutons[index];
          bouton.classList.remove("cpro-is-loading");
        });
        formulaire.removeAttribute("aria-busy");
        formulairesEnCours.delete(formulaire);
      });
  }

  document.addEventListener("submit", function (evenement) {
    var formulaire = evenement.target;
    if (
      !(formulaire instanceof HTMLFormElement) ||
      !formulaire.closest(".main-content")
    ) {
      return;
    }
    if (formulairesEnCours.has(formulaire)) {
      evenement.preventDefault();
      return;
    }

    var boutonSoumis = evenement.submitter || null;
    var confirmation = boutonSoumis && boutonSoumis.getAttribute("data-confirm");
    if (confirmation && !window.confirm(confirmation)) {
      evenement.preventDefault();
      return;
    }
    var methode = (
      boutonSoumis && boutonSoumis.formMethod
        ? boutonSoumis.formMethod
        : formulaire.method
    ).toUpperCase();
    if (formulaire.closest("#demande-transfert-page")) {
      if (methode === "DIALOG") {
        return;
      }
      evenement.preventDefault();
      if (methode === "POST") {
        envoyerDemandeTransfert(formulaire, boutonSoumis);
      } else if (formulaire.matches(".filtres-transferts")) {
        rechercherTransferts(formulaire);
      }
      return;
    }

    var cibleFiltre = obtenirCibleFiltre(formulaire);
    if (methode === "GET" && cibleFiltre) {
      evenement.preventDefault();
      afficherFiltresPage(urlFiltresPage(formulaire), cibleFiltre, formulaire, true);
      return;
    }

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

  document.addEventListener("click", function (evenement) {
    var lienReinitialisation = evenement.target && evenement.target.closest
      ? evenement.target.closest(".entete-op a, .filtres-caissiers a")
      : null;
    if (lienReinitialisation) {
      var formulaireFiltre = lienReinitialisation.closest(
        "form.entete-op, form.filtres-caissiers",
      );
      var cibleFiltre = formulaireFiltre && obtenirCibleFiltre(formulaireFiltre);
      var urlReinitialisation = new URL(
        lienReinitialisation.href,
        window.location.href,
      );
      if (
        cibleFiltre &&
        urlReinitialisation.origin === window.location.origin &&
        urlReinitialisation.pathname === window.location.pathname
      ) {
        evenement.preventDefault();
        urlReinitialisation.hash = window.location.hash;
        afficherFiltresPage(urlReinitialisation, cibleFiltre, null, true);
        return;
      }
    }

    var lien = evenement.target && evenement.target.closest
      ? evenement.target.closest("#demande-transfert-page a")
      : null;
    if (!lien) {
      return;
    }

    var url = new URL(lien.href, window.location.href);
    if (
      url.origin !== window.location.origin ||
      url.pathname !== window.location.pathname ||
      url.searchParams.get("page") !== "transfert"
    ) {
      return;
    }

    var racine = lien.closest("#demande-transfert-page");
    if (!racine) {
      return;
    }
    evenement.preventDefault();
    chargerResultatsTransfert(url, racine);
  });

  window.addEventListener("popstate", function (evenement) {
    var cibleSelector = evenement.state && evenement.state.caisseproFilterTarget;
    if (cibleSelector) {
      afficherFiltresPage(
        new URL(window.location.href),
        cibleSelector,
        null,
        false,
      );
    }
  });
})();
