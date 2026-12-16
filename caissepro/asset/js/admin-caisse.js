// Initialise le comportement d'affiliation après le chargement ou une mise à jour AJAX.
function initialiserAffiliationsCaissier() {
  const form = document.getElementById("form-affilier-caissier");
  if (!form || form.dataset.initialise === "true") {
    return;
  }

  const select = form.querySelector("#affilier-caissier-utilisateur");
  // Récupère les cases à cocher représentant les caisses disponibles.
  const cases = Array.from(form.querySelectorAll('input[name="id_caisses[]"]'));
  if (!select) {
    return;
  }
  form.dataset.initialise = "true";

  // Synchronise les cases cochées avec les caisses déjà affiliées au caissier sélectionné.
  function afficherAffiliationsSelectionnees() {
    const option = select.selectedOptions[0];
    let caisses = [];
    if (option && option.dataset.caisses) {
      try {
        caisses = JSON.parse(option.dataset.caisses);
      } catch (erreur) {
        console.error("La liste des caisses affiliées est invalide.", erreur);
      }
    }

    cases.forEach(function (caseCaisse) {
      caseCaisse.checked = caisses.includes(Number(caseCaisse.value));
    });
  }

  select.addEventListener("change", afficherAffiliationsSelectionnees);
  if (form.dataset.restaurer !== "true") {
    afficherAffiliationsSelectionnees();
  }
}

document.addEventListener("DOMContentLoaded", initialiserAffiliationsCaissier);
document.addEventListener("caissepro:content-updated", initialiserAffiliationsCaissier);
