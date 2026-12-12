(function () {
  "use strict";

  var appPath = window.APP_URL;
  var storageKey = "smartCampusAuthContext";
  var tabMarkerKey = "smartCampusTabMarker";

  function randomId() {
    if (window.crypto && typeof window.crypto.randomUUID === "function") return window.crypto.randomUUID();
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
    return Array.prototype.map.call(bytes, function (byte) {
      return ("0" + byte.toString(16)).slice(-2);
    }).join("");
  }

  function getContext() {
    try { return JSON.parse(sessionStorage.getItem(storageKey) || "null"); }
    catch (error) { return null; }
  }

  function setContext(value) {
    if (!value) {
      sessionStorage.removeItem(storageKey);
      return;
    }
    sessionStorage.setItem(storageKey, JSON.stringify(value));
  }

  var tabMarker = sessionStorage.getItem(tabMarkerKey);
  if (!tabMarker) {
    tabMarker = randomId();
    sessionStorage.setItem(tabMarkerKey, tabMarker);
  }
  if (!window.name) window.name = tabMarker;
  else if (window.name !== tabMarker) {
    tabMarker = window.name;
    sessionStorage.setItem(tabMarkerKey, tabMarker);
  }

  var tabInstance = randomId();
  var isPublicAuthPage = /\/(login|register|student-verify|forgot-password|reset-password)\.php(?:$|\?)/.test(window.location.pathname + window.location.search);
  if ("BroadcastChannel" in window && window.PORTAL_CONTEXT && !isPublicAuthPage) {
    var tabChannel = new BroadcastChannel("smart-campus-tab-auth");
    var existingContext = getContext();
    tabChannel.addEventListener("message", function (event) {
      var message = event.data || {};
      if (!message.marker || message.instance === tabInstance) return;
      var currentContext = getContext();
      if (message.type === "hello" && message.marker === tabMarker && currentContext && currentContext.token) {
        tabMarker = randomId();
        tabInstance = randomId();
        sessionStorage.setItem(tabMarkerKey, tabMarker);
        window.name = tabMarker;
        setContext(null);
        tabChannel.close();
        window.location.replace(scopedUrl(appPath + "/login.php"));
      } else if (message.type === "probe" && message.marker === tabMarker) {
        tabChannel.postMessage({ type: "hello", marker: tabMarker, instance: tabInstance });
      }
    });
    if (existingContext && existingContext.token) {
      tabChannel.postMessage({ type: "probe", marker: tabMarker, instance: tabInstance });
    }
  }

  if (!window.PORTAL_CONTEXT) {
    // Public pages can still use portal-context links, but no auth header is injected.
  }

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
    options = options || {};
    var originalUrl = input instanceof Request ? input.url : String(input);
    var scoped = scopedUrl(originalUrl);
    var context = getContext();
    var headers = new Headers(input instanceof Request ? input.headers : (options.headers || {}));
    if (context && context.token) headers.set("X-Smart-Auth-Context", context.token);
    if (context && context.csrf) headers.set("X-Smart-CSRF", context.csrf);
    if (scoped.indexOf("/api/auth/login.php") !== -1) headers.set("X-Smart-Tab-Login", "1");
    options.headers = headers;
    var request = input instanceof Request
      ? new Request(scoped, input)
      : scoped;
    if (input instanceof Request) {
      return nativeFetch(new Request(scoped, input), options);
    }
    var promise = nativeFetch(request, options);
    if (scoped.indexOf("/api/auth/login.php") !== -1) {
      promise = promise.then(function (response) {
        response.clone().json().then(function (body) {
          if (body && body.auth_context && body.auth_csrf) {
            setContext({
              token: body.auth_context,
              csrf: body.auth_csrf,
              portal: body.auth_portal || window.PORTAL_CONTEXT,
              tabMarker: tabMarker
            });
          }
        }).catch(function () {});
        return response;
      });
    }
    return promise;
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
    if (link && !link.hasAttribute("data-no-portal-context")) {
      var href = scopedUrl(link.href);
      link.href = href;
    }
  }, true);

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (form instanceof HTMLFormElement && form.action) {
      form.action = scopedUrl(form.action);
      if (form.action.indexOf("/logout.php") !== -1) {
        event.preventDefault();
        var context = getContext();
        var csrf = form.querySelector('[name="csrf_token"]');
        var body = new FormData(form);
        if (context && context.csrf) body.set("csrf_token", context.csrf);
        nativeFetch(form.action, {
          method: "POST",
          credentials: "same-origin",
          headers: context && context.token ? {
            "X-Smart-Auth-Context": context.token,
            "X-Smart-CSRF": context.csrf || "",
            "Accept": "application/json"
          } : { "Accept": "application/json" },
          body: body
        }).then(function (response) {
          setContext(null);
          return response.json().catch(function () { return {}; }).then(function (body) {
            window.location.replace(body.redirect || scopedUrl(appPath + "/login.php"));
          });
        }).catch(function () {
          setContext(null);
          window.location.replace(scopedUrl(appPath + "/login.php"));
        });
      }
    }
  }, true);
})();
