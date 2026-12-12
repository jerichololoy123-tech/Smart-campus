(function () {
  "use strict";

  var form = document.getElementById("loginForm");
  var portal = document.getElementById("portal");
  if (!form || !portal) return;

  var config = {
    student: {
      description: "Sign in using your registered student ID number or email address.",
      label: "Student ID number or email address",
      placeholder: "Enter your student ID or email",
      type: "text",
      forgot: "/forgot-password.php?portal=student",
      endpoint: "/api/auth/login.php?portal=student",
      register: true
    },
    office_a: {
      description: "Sign in using your authorized Lost & Found Office account.",
      label: "Email address",
      placeholder: "Enter your office email address",
      type: "email",
      forgot: "/forgot-password.php?portal=office_a",
      endpoint: "/api/auth/login.php?portal=office_a",
      register: false
    },
    office_b: {
      description: "Sign in using your authorized Campus Security Office account.",
      label: "Email address",
      placeholder: "Enter your office email address",
      type: "email",
      forgot: "/forgot-password.php?portal=office_b",
      endpoint: "/api/auth/login.php?portal=office_b",
      register: false
    },
    admin: {
      description: "Sign in using the designated System Administrator account.",
      label: "Email address",
      placeholder: "Enter your administrator email",
      type: "email",
      forgot: "/forgot-password.php?portal=admin",
      endpoint: "/api/auth/login.php?portal=admin",
      register: false
    }
  };

  var description = document.getElementById("portalDescription");
  var identifier = document.getElementById("identifier");
  var identifierLabel = document.getElementById("identifierLabel");
  var forgot = document.getElementById("forgotPassword");
  var register = document.getElementById("registerActions");
  var submit = document.getElementById("signInButton");
  var error = document.getElementById("loginError");
  var csrfRequest = 0;

  function syncPortalUrl(value) {
    var url = new URL(window.location.href);
    if (url.searchParams.get("portal") === value) return;
    url.searchParams.set("portal", value);
    window.history.replaceState(window.history.state, "", url.pathname + url.search + url.hash);
  }

  function updatePortal() {
    var selected = config[portal.value];
    if (!selected) return;
    var requestId = ++csrfRequest;
    window.PORTAL_CONTEXT = portal.value;
    syncPortalUrl(portal.value);
    description.textContent = selected.description;
    identifierLabel.textContent = selected.label;
    identifier.placeholder = selected.placeholder;
    identifier.type = selected.type;
    forgot.href = window.APP_URL + selected.forgot;
    register.hidden = !selected.register;
    form.dataset.endpoint = window.APP_URL + selected.endpoint;
    form.action = form.dataset.endpoint;
    error.hidden = true;
    submit.disabled = true;

    fetch(window.APP_URL + "/api/auth/csrf.php?portal=" + encodeURIComponent(portal.value), {
      credentials: "same-origin",
      cache: "no-store",
      headers: { "Accept": "application/json" }
    }).then(function (response) {
      return response.json().then(function (body) {
        if (!response.ok || !body.ok || !body.csrf_token) throw new Error(body.error || "Could not initialize this portal. Refresh and try again.");
        return body;
      });
    }).then(function (body) {
      if (requestId !== csrfRequest) return;
      window.CSRF = body.csrf_token;
      submit.disabled = false;
    }).catch(function (problem) {
      if (requestId !== csrfRequest) return;
      error.textContent = problem.message || "Could not initialize this portal. Refresh and try again.";
      error.hidden = false;
    });
  }

  portal.addEventListener("change", updatePortal);
  window.addEventListener("pageshow", function (event) {
    if (event.persisted) updatePortal();
  });
  updatePortal();

})();
