(function () {
  "use strict";

  var form = document.getElementById("loginForm");
  if (!form) return;

  var submit = document.getElementById("signInButton");
  var identifier = document.getElementById("identifier");

  form.addEventListener("submit", function () {
    if (submit) submit.setAttribute("aria-busy", "true");
  });

  if (identifier) {
    identifier.addEventListener("input", function () {
      var inlineError = document.getElementById("loginError");
      if (inlineError) inlineError.hidden = true;
    });
  }
})();
