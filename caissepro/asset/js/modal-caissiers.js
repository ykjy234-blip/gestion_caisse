(function () {
  "use strict";

  var delaiFermeture = 220;
  var ecouteursInstalles = new WeakSet();
  var dialogueActif = null;
  var identifiantActif = null;
  var declencheurActif = null;
  var positionDefilement = null;

  function obtenirDialogue(identifiant) {
    var dialogue = document.getElementById(identifiant);
    return dialogue instanceof HTMLDialogElement &&
      dialogue.classList.contains("modal-caissier")
      ? dialogue
      : null;
  }

  function installerEcouteurAnnulation(dialogue) {
    if (ecouteursInstalles.has(dialogue)) {
      return;
    }

    dialogue.addEventListener("cancel", function (evenement) {
      evenement.preventDefault();
      fermerDialogue(dialogue);
    });
    ecouteursInstalles.add(dialogue);
  }

  function ouvrirDialogue(dialogue, declencheur) {
    if (dialogue.open) {
      return;
    }

    installerEcouteurAnnulation(dialogue);
    dialogueActif = dialogue;
    identifiantActif = dialogue.id;
    declencheurActif = declencheur;
    positionDefilement = { x: window.scrollX, y: window.scrollY };
    dialogue.showModal();
    dialogue.focus({ preventScroll: true });
  }

  function retrouverDeclencheur(identifiant, ancienDeclencheur) {
    if (ancienDeclencheur && ancienDeclencheur.isConnected) {
      return ancienDeclencheur;
    }

    return Array.from(document.querySelectorAll("[data-modal-open]")).find(
      function (declencheur) {
        return declencheur.getAttribute("data-modal-open") === identifiant;
      },
    );
  }

  function fermerDialogue(dialogue) {
    if (!dialogue.open || dialogue.classList.contains("is-closing")) {
      return;
    }

    dialogue.classList.add("is-closing");
    var identifiant = dialogue.id;
    var anciennePosition = positionDefilement;
    var ancienDeclencheur = declencheurActif;

    window.setTimeout(function () {
      if (dialogue.open) {
        dialogue.close();
      }
      dialogue.classList.remove("is-closing");

      if (identifiantActif === identifiant) {
        dialogueActif = null;
        identifiantActif = null;
        declencheurActif = null;
        positionDefilement = null;
      }
      window.requestAnimationFrame(function () {
        var declencheur = retrouverDeclencheur(
          identifiant,
          ancienDeclencheur,
        );
        if (declencheur) {
          declencheur.focus({ preventScroll: true });
        }
        if (anciennePosition) {
          window.scrollTo(anciennePosition.x, anciennePosition.y);
        }
      });
    }, delaiFermeture);
  }

  document.addEventListener("click", function (evenement) {
    if (!(evenement.target instanceof Element)) {
      return;
    }

    var declencheur = evenement.target.closest("[data-modal-open]");
    if (declencheur) {
      var dialogue = obtenirDialogue(
        declencheur.getAttribute("data-modal-open"),
      );
      if (dialogue && declencheur.closest(".liste-caissiers")) {
        evenement.preventDefault();
        ouvrirDialogue(dialogue, declencheur);
        return;
      }
    }

    var boutonFermeture = evenement.target.closest("[data-modal-close]");
    if (boutonFermeture) {
      var dialogueParent = boutonFermeture.closest("dialog.modal-caissier");
      if (dialogueParent) {
        evenement.preventDefault();
        fermerDialogue(dialogueParent);
        return;
      }
    }

    var fondDialogue = evenement.target.closest("dialog.modal-caissier");
    if (fondDialogue && evenement.target === fondDialogue) {
      fermerDialogue(fondDialogue);
    }
  });

  document.addEventListener("caissepro:content-updated", function () {
    if (
      !identifiantActif ||
      (dialogueActif && dialogueActif.classList.contains("is-closing"))
    ) {
      return;
    }

    var dialogueActualise = obtenirDialogue(identifiantActif);
    if (!dialogueActualise || dialogueActualise === dialogueActif) {
      return;
    }

    if (dialogueActif && dialogueActif.open) {
      dialogueActif.close();
    }
    installerEcouteurAnnulation(dialogueActualise);
    dialogueActif = dialogueActualise;
    dialogueActualise.showModal();
    dialogueActualise.focus({ preventScroll: true });
  });
})();
