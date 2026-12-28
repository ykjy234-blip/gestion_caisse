(function () {
  "use strict";

  var sectionSelector = [
    ".main-content > :not(.caissepro-flash):not(.modal-fond):not(dialog):not(script):not(style):not(template):not(.liste-operations):not(#demande-transfert-page)",
    ".main-content :is(section, article, .entete, .titre, .titre-avec-lien, .titre-tb, .stat, .operation, .transaction, .caisse-container, .caisse, .liste-categories, .liste-utilisateurs, .formulaire-nouvel-admin, .formulaire-demande-transfert, .filtres-transferts, .modal-carte, .modal-entete, .modal-pied, .modal-stats, .param-ligne, .graph-barres, .hero, .logo-container, .hero-text, .form-container, .titre-form, .champ):not(.historique-transferts)",
  ].join(",");

  var itemSelector = [
    ".main-content :is(h1, h2, h3, h4, p, label, a, button, input, select, textarea, li, th, td, figure, canvas, details, summary, .badge, .info-valeur, .info-sous, .caisse-items, .graph-jour, .cat-ligne, .modal-stat, .resume-ligne, .pagination-transferts)",
  ].join(",");

  var tableRowSelector = ".main-content table tbody tr";

  var counterSelector = [
    ".info-valeur",
    ".modal-stat-valeur",
    ".caisse-solde",
    ".caisse-meta",
    ".info-sous",
    ".notification-caisse",
    ".montant-entree",
    ".montant-sortie",
    ".montant-transfert",
    ".montant-solde",
    ".montant-total",
    ".col-nombre",
    ".valeur-entree",
    ".valeur-sortie",
    ".valeur-attente",
    ".cat-pct",
    ".badge",
  ].join(",");

  var hoverSelector = [
    ".main-content .transaction",
    ".main-content .stat",
    ".main-content .operation",
    ".main-content .caisse-container",
    ".main-content .op-container",
    ".main-content .liste-categories",
    ".main-content .liste-utilisateurs",
    ".main-content .caisse-items",
    ".main-content .caisse-tuile",
    ".main-content .carte-param",
    ".main-content .carte-caisse",
    ".main-content .carte-flux",
    ".main-content .carte-categories",
    ".main-content .modal-carte",
    ".main-content .modal-historique-transferts",
    ".main-content .formulaire-nouvel-admin",
    ".main-content .formulaire-demande-transfert",
    ".main-content .filtres-transferts",
    ".main-content .table-transferts-wrapper",
  ].join(",");

  function correspond(element, selector) {
    return element.matches && element.matches(selector);
  }

  function estDansModale(element) {
    return Boolean(element.closest(".modal-fond, dialog"));
  }

  function initialiserRetoursClic(reduceMotion) {
    if (reduceMotion || !document.addEventListener) {
      return;
    }

    var animationsClic = new WeakMap();
    document.addEventListener(
      "click",
      function (event) {
        if (
          window.matchMedia &&
          window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ) {
          return;
        }

        var source =
          event.target && event.target.nodeType === 1
            ? event.target
            : event.target && event.target.parentElement;
        if (!source || !source.closest) {
          return;
        }

        var controle = source.closest(
          "a, button, input[type='button'], input[type='submit'], [role='button']",
        );
        if (!controle || typeof controle.animate !== "function") {
          return;
        }

        var animationPrecedente = animationsClic.get(controle);
        if (animationPrecedente) {
          animationPrecedente.cancel();
        }

        var animation = controle.animate(
          [{ scale: "1" }, { scale: "0.965" }, { scale: "1" }],
          {
            duration: 220,
            easing: "cubic-bezier(0.2, 0.7, 0.25, 1)",
          },
        );
        animationsClic.set(controle, animation);
        animation.onfinish = function () {
          if (animationsClic.get(controle) === animation) {
            animationsClic.delete(controle);
          }
        };
      },
      true,
    );
  }

  function initialiserProgression() {
    var progress = document.createElement("div");
    progress.className = "cpro-scroll-progress";
    progress.setAttribute("aria-hidden", "true");
    document.body.appendChild(progress);

    var framePending = false;
    function actualiserProgression() {
      if (framePending) {
        return;
      }

      framePending = true;
      window.requestAnimationFrame(function () {
        var maximum =
          document.documentElement.scrollHeight - window.innerHeight;
        var ratio = maximum > 0 ? window.scrollY / maximum : 0;
        progress.style.transform =
          "scaleX(" + Math.min(Math.max(ratio, 0), 1) + ")";
        framePending = false;
      });
    }

    window.addEventListener("scroll", actualiserProgression, { passive: true });
    window.addEventListener("resize", actualiserProgression, { passive: true });
    actualiserProgression();
  }

  function initialiserAnimations() {
    var reduceMotion =
      window.matchMedia &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    var main = document.querySelector(".main-content");
    var petitMobile = window.matchMedia
      ? window.matchMedia("(max-width: 480px)")
      : { matches: false };

    initialiserRetoursClic(reduceMotion);
    initialiserProgression();

    if (main && main.hasAttribute("data-cpro-skip-reveal")) {
      return;
    }

    if (main && !reduceMotion) {
      main.classList.add("cpro-page-enter");
    }

    if (!main || reduceMotion || !("IntersectionObserver" in window)) {
      return;
    }

    var revealObserver;
    var counterObserver;
    var revealQueue = [];
    var revealTimer = null;
    var queuedReveals = new Set();
    var pendingReveals = new WeakSet();
    var counterRecords = new WeakMap();
    var revealElements = new WeakSet();
    var itemElements = new WeakSet();

    function concerneOperation(element) {
      return Boolean(
        element.closest(".operation-op") ||
        element.querySelector(".operation-op"),
      );
    }

    function animationOperationDesactivee() {
      return petitMobile.matches;
    }

    function nettoyerAnimationOperation() {
      main
        .querySelectorAll(".cpro-section, .cpro-item")
        .forEach(function (element) {
          if (!concerneOperation(element)) {
            return;
          }

          revealObserver.unobserve(element);
          counterObserver.unobserve(element);

          var record = counterRecords.get(element);
          if (record) {
            terminerCompteur(record);
            counterRecords.delete(element);
          }

          element.classList.remove(
            "cpro-section",
            "cpro-item",
            "cpro-table-row",
            "cpro-visible",
          );
          queuedReveals.delete(element);
          pendingReveals.delete(element);
          revealElements.delete(element);
          itemElements.delete(element);
        });
      revealQueue = revealQueue.filter(function (element) {
        return !concerneOperation(element);
      });
    }

    function comparerOrdreDocument(a, b) {
      if (a === b) {
        return 0;
      }

      var position = a.compareDocumentPosition(b);
      if (position & 4) {
        return -1;
      }
      if (position & 2) {
        return 1;
      }
      return 0;
    }

    function parentReveal(element) {
      return element.parentElement
        ? element.parentElement.closest(".cpro-section")
        : null;
    }

    function peutObserver(element) {
      var parent = parentReveal(element);
      return !parent || parent.classList.contains("cpro-visible");
    }

    function observerSiPret(element) {
      if (
        element.isConnected &&
        !element.classList.contains("cpro-visible") &&
        peutObserver(element)
      ) {
        revealObserver.observe(element);
      }
    }

    function debloquerEnfants(element) {
      element
        .querySelectorAll(".cpro-section, .cpro-item")
        .forEach(function (child) {
          if (
            parentReveal(child) === element &&
            !child.classList.contains("cpro-visible")
          ) {
            if (pendingReveals.has(child)) {
              ajouterFileRevelation(child);
            } else {
              observerSiPret(child);
            }
          }
        });
    }

    function traiterFileRevelation() {
      revealTimer = null;
      var element = revealQueue.shift();
      if (!element) {
        return;
      }

      element.classList.add("cpro-visible");
      revelerCompteursDans(element);
      debloquerEnfants(element);

      var delai = element.classList.contains("cpro-item") ? 42 : 85;
      revealTimer = window.setTimeout(traiterFileRevelation, delai);
    }

    function ajouterFileRevelation(element) {
      if (queuedReveals.has(element)) {
        return;
      }

      queuedReveals.add(element);
      revealObserver.unobserve(element);
      revealQueue.push(element);
      revealQueue.sort(comparerOrdreDocument);

      if (revealTimer === null) {
        traiterFileRevelation();
      }
    }

    revealObserver = new IntersectionObserver(
      function (entries) {
        var visibles = [];
        entries.forEach(function (entry) {
          if (!entry.isIntersecting) {
            pendingReveals.delete(entry.target);
            return;
          }

          pendingReveals.add(entry.target);
          if (peutObserver(entry.target)) {
            visibles.push(entry.target);
          }
        });
        visibles.sort(comparerOrdreDocument);
        visibles.forEach(ajouterFileRevelation);
      },
      {
        rootMargin: "0px 0px -24px 0px",
        threshold: 0.08,
      },
    );

    function textes(element) {
      var nodes = [];
      function parcourir(node) {
        if (node.nodeType === 3) {
          nodes.push(node);
          return;
        }
        for (var child = node.firstChild; child; child = child.nextSibling) {
          parcourir(child);
        }
      }
      parcourir(element);
      return nodes;
    }

    function decrireNombre(texte) {
      var debuteParSigne = texte.trim().match(/^([+-])(\s*)/);
      var signeEspace = debuteParSigne ? debuteParSigne[2] : "";
      var source = texte
        .trim()
        .replace(/^[+-]\s*/, "")
        .replace(/[\u00a0\u202f ]/g, "");
      var positionDecimale = Math.max(
        source.lastIndexOf(","),
        source.lastIndexOf("."),
      );
      var decimales =
        positionDecimale >= 0 ? source.length - positionDecimale - 1 : 0;
      var separateurDecimal =
        positionDecimale >= 0 ? source.charAt(positionDecimale) : "";
      var entierSource =
        decimales > 0 ? source.slice(0, positionDecimale) : source;
      var entier = entierSource.replace(/\D/g, "");
      var fraction =
        decimales > 0
          ? source.slice(positionDecimale + 1).replace(/\D/g, "")
          : "";
      var valeur = Number(entier + (decimales > 0 ? "." + fraction : ""));
      if (debuteParSigne && debuteParSigne[1] === "-") {
        valeur *= -1;
      }
      if (!Number.isFinite(valeur)) {
        return null;
      }

      var groupe = texte.match(
        /\d([\u00a0\u202f ])(?=\d{3}(?:[\u00a0\u202f ]|[,.]|$))/,
      );
      return {
        valeur: valeur,
        decimales: decimales,
        separateurDecimal: separateurDecimal,
        separateurGroupe: groupe ? groupe[1] : "",
        signePlus: Boolean(debuteParSigne && debuteParSigne[1] === "+"),
        signeEspace: signeEspace,
      };
    }

    function formaterNombre(valeur, description) {
      var fixe = Math.abs(valeur).toFixed(description.decimales).split(".");
      var entier = fixe[0];
      if (description.separateurGroupe) {
        entier = entier.replace(
          /\B(?=(\d{3})+(?!\d))/g,
          description.separateurGroupe,
        );
      }
      var signe = valeur < 0 ? "-" : description.signePlus ? "+" : "";
      var fraction =
        description.decimales > 0
          ? description.separateurDecimal + fixe[1]
          : "";
      return signe + (signe ? description.signeEspace : "") + entier + fraction;
    }

    function enregistrerCompteur(element) {
      if (main.hasAttribute("data-cpro-preserve-animations")) {
        return;
      }

      if (animationOperationDesactivee() && concerneOperation(element)) {
        return;
      }

      if (counterRecords.has(element)) {
        return;
      }

      var texteComplet = element.textContent;
      if (/\b\d{1,2}[/-]\d{1,2}[/-]\d{2,4}\b/.test(texteComplet)) {
        return;
      }

      var enregistrements = [];
      textes(element).forEach(function (node) {
        var original = node.nodeValue;
        var nombres = [];
        var expression = /[+-]?\s*\d(?:[\d\u00a0\u202f ]*\d)*(?:[,.]\d+)?/g;
        var correspondance;
        while ((correspondance = expression.exec(original)) !== null) {
          var description = decrireNombre(correspondance[0]);
          if (description) {
            nombres.push({
              texte: correspondance[0],
              debut: correspondance.index,
              fin: correspondance.index + correspondance[0].length,
              description: description,
            });
          }
        }
        if (nombres.length) {
          enregistrements.push({
            node: node,
            original: original,
            nombres: nombres,
          });
        }
      });

      if (!enregistrements.length) {
        return;
      }

      var record = {
        element: element,
        textes: enregistrements,
        demarre: false,
      };
      counterRecords.set(element, record);
      afficherValeurs(record, 0);
      counterObserver.observe(element);
    }

    function afficherValeurs(record, progression) {
      record.textes.forEach(function (texte) {
        var resultat = "";
        var position = 0;
        texte.nombres.forEach(function (nombre) {
          resultat += texte.original.slice(position, nombre.debut);
          var valeur = nombre.description.valeur * progression;
          resultat += formaterNombre(valeur, nombre.description);
          position = nombre.fin;
        });
        resultat += texte.original.slice(position);
        texte.node.nodeValue = resultat;
      });
    }

    function terminerCompteur(record) {
      record.textes.forEach(function (texte) {
        texte.node.nodeValue = texte.original;
      });
    }

    function compteurMasqueParRevelation(element) {
      for (
        var parent = element;
        parent && parent !== main;
        parent = parent.parentElement
      ) {
        if (
          (parent.classList.contains("cpro-section") ||
            parent.classList.contains("cpro-item")) &&
          !parent.classList.contains("cpro-visible")
        ) {
          return true;
        }
      }
      return false;
    }

    function demarrerCompteurSiVisible(element) {
      var record = counterRecords.get(element);
      if (!record || record.demarre || compteurMasqueParRevelation(element)) {
        return;
      }

      record.demarre = true;
      counterObserver.unobserve(element);
      var debut = null;
      var duree = 1350;

      function animer(temps) {
        if (debut === null) {
          debut = temps;
        }
        var progression = Math.min((temps - debut) / duree, 1);
        var douceur = 1 - Math.pow(1 - progression, 3);
        afficherValeurs(record, douceur);
        if (progression < 1) {
          window.requestAnimationFrame(animer);
        } else {
          terminerCompteur(record);
        }
      }

      window.requestAnimationFrame(animer);
    }

    counterObserver = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            demarrerCompteurSiVisible(entry.target);
          }
        });
      },
      {
        rootMargin: "0px 0px -16px 0px",
        threshold: 0.15,
      },
    );

    function revelerCompteursDans(element) {
      var compteurs = [];
      if (element.matches(counterSelector)) {
        compteurs.push(element);
      }
      element.querySelectorAll(counterSelector).forEach(function (compteur) {
        compteurs.push(compteur);
      });
      compteurs.forEach(demarrerCompteurSiVisible);
    }

    function definirIndice(element) {
      var parent = element.parentElement;
      var freres = parent
        ? Array.from(parent.children).filter(function (frere) {
            return frere.matches(".cpro-section, .cpro-item");
          })
        : [];
      var index = freres.indexOf(element);

      if (index >= 0) {
        element.style.setProperty("--cpro-reveal-index", Math.min(index, 6));
      }
    }

    function enregistrerSection(element) {
      if (
        revealElements.has(element) ||
        estDansModale(element) ||
        (animationOperationDesactivee() && concerneOperation(element))
      ) {
        return;
      }

      element.classList.add("cpro-section");
      revealElements.add(element);
      definirIndice(element);
      if (main.hasAttribute("data-cpro-preserve-animations")) {
        element.classList.add("cpro-visible");
      } else {
        observerSiPret(element);
      }
    }

    function enregistrerItem(element) {
      if (
        itemElements.has(element) ||
        estDansModale(element) ||
        (animationOperationDesactivee() && concerneOperation(element)) ||
        element.matches(sectionSelector) ||
        element.querySelector(sectionSelector)
      ) {
        return;
      }

      element.classList.add("cpro-item");
      itemElements.add(element);
      if (correspond(element, tableRowSelector)) {
        element.classList.add("cpro-table-row");
      } else {
        definirIndice(element);
      }
      if (main.hasAttribute("data-cpro-preserve-animations")) {
        element.classList.add("cpro-visible");
      } else {
        observerSiPret(element);
      }
    }

    function enregistrerSurvol(element) {
      var estConteneurModal = element.matches(
        ".modal-carte, .modal-historique-transferts",
      );
      var conteneurTableauModal =
        estConteneurModal && element.querySelector("table");

      if (
        element.classList.contains("cpro-hoverable") ||
        (estDansModale(element) && !conteneurTableauModal)
      ) {
        return;
      }

      element.classList.add("cpro-hoverable");
      if (conteneurTableauModal) {
        element.classList.add("cpro-hoverable-modal-table");
      }
      if (element.querySelector(".modal-fond, dialog")) {
        element.classList.add("cpro-hoverable-modal-host");
      }
    }

    function enregistrerArbre(root) {
      if (root.nodeType !== 1) {
        return;
      }

      if (correspond(root, sectionSelector)) {
        enregistrerSection(root);
      }
      if (correspond(root, itemSelector)) {
        enregistrerItem(root);
      }
      if (correspond(root, tableRowSelector)) {
        enregistrerItem(root);
      }
      if (correspond(root, counterSelector)) {
        enregistrerCompteur(root);
      }
      if (correspond(root, hoverSelector)) {
        enregistrerSurvol(root);
      }

      root.querySelectorAll(sectionSelector).forEach(enregistrerSection);
      root.querySelectorAll(itemSelector).forEach(enregistrerItem);
      root.querySelectorAll(tableRowSelector).forEach(enregistrerItem);
      root.querySelectorAll(counterSelector).forEach(enregistrerCompteur);
      root.querySelectorAll(hoverSelector).forEach(enregistrerSurvol);
    }

    main.classList.add("cpro-reveal-ready");
    enregistrerArbre(main);

    function nettoyerArbre(root) {
      if (root.nodeType !== 1) {
        return;
      }

      var elements = [root].concat(Array.from(root.querySelectorAll("*")));
      elements.forEach(function (element) {
        revealObserver.unobserve(element);
        counterObserver.unobserve(element);
        queuedReveals.delete(element);
        pendingReveals.delete(element);
        revealElements.delete(element);
        itemElements.delete(element);

        var record = counterRecords.get(element);
        if (record) {
          terminerCompteur(record);
          counterRecords.delete(element);
        }
      });
      revealQueue = revealQueue.filter(function (element) {
        return element.isConnected;
      });
    }

    var observerContenu = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.removedNodes.forEach(nettoyerArbre);
        mutation.addedNodes.forEach(enregistrerArbre);
      });
    });
    observerContenu.observe(main, { childList: true, subtree: true });

    document.addEventListener("caissepro:content-updated", function () {
      enregistrerArbre(main);
    });

    function actualiserModeResponsive() {
      if (animationOperationDesactivee()) {
        nettoyerAnimationOperation();
      } else {
        enregistrerArbre(main);
      }
    }

    if (petitMobile.addEventListener) {
      petitMobile.addEventListener("change", actualiserModeResponsive);
    } else if (petitMobile.addListener) {
      petitMobile.addListener(actualiserModeResponsive);
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initialiserAnimations, {
      once: true,
    });
  } else {
    initialiserAnimations();
  }
})();
