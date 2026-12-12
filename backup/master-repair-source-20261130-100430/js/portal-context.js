(function () {
  "use strict";

  var appPath = window.APP_URL;
  if (!window.PORTAL_CONTEXT) return;

  function scopedUrl(value) {
    var context = window.PORTAL_CONTEXT;
    if (!context) return value;
    var url = new URL(value, window.location.href);
    if (url.origin !== window.location.origin) return value;
    if (url.pathname.indexOf(appPath + "/api/") === 0
        || url.pathname.indexOf(appPath + "/student/") === 0
        || url.pathname.indexOf(appPath + "/staff/") === 0
        || url.pathname.indexOf(appPath + "/office-a/") === 0
        || url.pathname.indexOf(appPath + "/admin/") === 0
        || url.pathname === appPath + "/logout.php"
        || url.pathname === appPath + "/student-verify.php"
        || url.pathname === appPath + "/login.php"
        || url.pathname === appPath + "/forgot-password.php"
        || url.pathname === appPath + "/reset-password.php"
        || url.pathname === appPath + "/register.php") {
      url.searchParams.set("portal", context);
      return url.href;
    }
    return value;
  }

  var nativeFetch = window.fetch.bind(window);
  window.fetch = function (input, options) {
    if (input instanceof Request) {
      return nativeFetch(new Request(scopedUrl(input.url), input), options);
    }
    return nativeFetch(scopedUrl(input), options);
  };

  function scopeElements(root) {
    root.querySelectorAll("a[href]:not([data-no-portal-context]), form[action], img[src], [data-endpoint], [data-post]")
      .forEach(function (element) {
        ["href", "action", "src", "data-endpoint", "data-post"].forEach(function (attribute) {
          var value = element.getAttribute(attribute);
          if (value) element.setAttribute(attribute, scopedUrl(value));
        });
      });
  }

  document.addEventListener("DOMContentLoaded", function () {
    scopeElements(document);
  });

  document.addEventListener("click", function (event) {
    var target = event.target instanceof Element ? event.target : event.target.parentElement;
    var link = target && target.closest("a[href]");
    if (link && !link.hasAttribute("data-no-portal-context")) link.href = scopedUrl(link.href);
  }, true);

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (form instanceof HTMLFormElement && form.action) {
      form.action = scopedUrl(form.action);
    }
  }, true);
})();
