// Permet d'afficher ou masquer le mot de passe, avec ou sans élément de champ passé en argument.
function voirPassword(icone) {
  const password = icone
    ? icone.parentElement.querySelector("input")
    : document.getElementById("password");
  const oeilIcon = icone
    ? icone.querySelector("i")
    : document.getElementById("icone-oeil");

  if (password.type === "password") {
    password.type = "text";
    oeilIcon.classList.replace("fa-eye", "fa-eye-slash");
  } else {
    password.type = "password";
    oeilIcon.classList.replace("fa-eye-slash", "fa-eye");
  }
}
