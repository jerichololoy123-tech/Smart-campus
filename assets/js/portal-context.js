(function () {
  "use strict";

  var appPath = window.APP_URL;
  var storageKey = "smartCampusAuthContext";
  var workerRegistration = null;

  if (window.PORTAL_CONTEXT && "serviceWorker" in navigator) {
    var scopePath = (appPath || "") + "/";
    workerRegistration = navigator.serviceWorker.register(
      scopePath + "smart-campus-tab-auth-worker.js", { scope: scopePath }
    ).then(function () { return navigator.serviceWorker.ready; }).catch(function () { return null; });
  }

  function getContext() {
    try { return JSON.parse(sessionStorage.getItem(storageKey) || "null"); }
    catch (error) { return null; }
  }

  function setContext(value) {
    if (!value) {
      sessionStorage.removeItem(storageKey);
      return syncWorkerContext(null);
    }
    if (!/^[a-f0-9]{64}$/.test(value.token || "")
        || !/^[a-f0-9]{64}$/.test(value.csrf || "")) {
      sessionStorage.removeItem(storageKey);
      return Promise.resolve(false);
    }
    sessionStorage.setItem(storageKey, JSON.stringify(value));
    return syncWorkerContext(value).then(function (saved) {
      // Session storage only transports the server-issued context. The PHP
      // session fallback remains an independently validated MySQL-backed
      // identity, so login must not fail merely because this browser cannot
      // register a service worker.
      return true;
    });
  }

  function workerMessage(message) {
    if (!workerRegistration) return Promise.resolve(false);
    return workerRegistration.then(function (registration) {
      if (!registration) return false;
      var worker = navigator.serviceWorker.controller || registration.active;
      if (!worker) return false;
      return new Promise(function (resolve) {
        var channel = new MessageChannel();
        var finished = false;
        var timeout = window.setTimeout(function () {
          if (finished) return;
          finished = true;
          channel.port1.close();
          resolve(false);
        }, 1500);
        channel.port1.onmessage = function (event) {
          if (finished) return;
          finished = true;
          window.clearTimeout(timeout);
          channel.port1.close();
          resolve(event.data || null);
        };
        worker.postMessage(message, [channel.port2]);
      });
    });
  }

  function syncWorkerContext(value) {
    return workerMessage(value && value.token
      ? { type: "set-tab-auth-context", context: value }
      : { type: "clear-tab-auth-context" }).then(function (result) {
      return !!(result && result.ok);
    });
  }

  function readWorkerContext() {
    return workerMessage({ type: "get-tab-auth-context" }).then(function (result) {
      return result && result.ok && result.context ? result.context : null;
    });
  }

  // A successful login must not navigate away until this page is controlled.
  // Registration.ready only guarantees an active worker; controllerchange
  // confirms this client is under its fetch handler for the next PHP request.
  function waitForServiceWorkerControl() {
    if (!window.PORTAL_CONTEXT || !("serviceWorker" in navigator)) {
      return Promise.resolve(false);
    }
    if (navigator.serviceWorker.controller) return Promise.resolve(true);

    return new Promise(function (resolve) {
      var settled = false;
      var timeout;
      function finish(controlled) {
        if (settled) return;
        settled = true;
        window.clearTimeout(timeout);
        navigator.serviceWorker.removeEventListener("controllerchange", check);
        resolve(controlled);
      }
      function check() {
        if (navigator.serviceWorker.controller) finish(true);
      }

      timeout = window.setTimeout(function () {
        finish(!!navigator.serviceWorker.controller);
      }, 5000);
      navigator.serviceWorker.addEventListener("controllerchange", check);
      check();
    });
  }

  // The service worker's per-client record distinguishes the real tab from a
  // duplicated tab whose sessionStorage was copied by the browser. A copied
  // bearer token is discarded unless this actual client already owns it.
  var initialContext = getContext();
  var tabContextReady = Promise.resolve(workerRegistration).then(function (registration) {
    if (!window.PORTAL_CONTEXT) {
      if (initialContext && initialContext.token) sessionStorage.removeItem(storageKey);
      return null;
    }
    if (!registration) {
      return initialContext && initialContext.token ? initialContext : null;
    }
    return readWorkerContext().then(function (workerContext) {
      if (workerContext) {
        sessionStorage.setItem(storageKey, JSON.stringify(workerContext));
        return workerContext;
      }
      sessionStorage.removeItem(storageKey);
      return null;
    });
  }).catch(function () {
    if (!window.PORTAL_CONTEXT) {
      sessionStorage.removeItem(storageKey);
      return null;
    }
    return initialContext && initialContext.token ? initialContext : null;
  });

  if (window.TAB_AUTH_RESTORE && window.PORTAL_CONTEXT) {
    tabContextReady.then(function (context) {
      if (!context || !context.token) return;
      return window.fetch(appPath + "/api/auth/context.php?portal="
        + encodeURIComponent(window.PORTAL_CONTEXT), {
        credentials: "same-origin",
        cache: "no-store",
        headers: { Accept: "application/json" }
      }).then(function (response) {
        if (!response.ok) throw new Error("Tab context expired.");
        return response.json();
      }).then(function (body) {
        if (!body || !body.ok) throw new Error("Tab context expired.");
        var destination = window.TAB_AUTH_RETURN || "";
        if (!destination) {
          var dashboards = {
            student: "/student/dashboard.php",
            staff: "/office-a/dashboard.php",
            security: "/staff/dashboard.php",
            admin: "/admin/dashboard.php"
          };
          destination = appPath + (dashboards[body.context.role] || "/index.php");
        }
        window.location.replace(destination);
      }).catch(function () {
        setContext(null);
      });
    });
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
    var promise = tabContextReady.then(function (context) {
      var request = input instanceof Request
        ? new Request(scoped, input)
        : new Request(scoped, options);
      if (input instanceof Request && Object.keys(options).length) {
        request = new Request(request, options);
      }
      var headers = new Headers(request.headers);
      if (context && context.token) headers.set("X-Smart-Auth-Context", context.token);
      if (context && context.csrf) headers.set("X-Smart-CSRF", context.csrf);
      if (scoped.indexOf("/api/auth/login.php") !== -1) headers.set("X-Smart-Tab-Login", "1");
      return nativeFetch(new Request(request, { headers: headers }));
    });
    if (scoped.indexOf("/api/auth/login.php") !== -1) {
      promise = promise.then(function (response) {
        return response.clone().json().then(function (body) {
          if (body && body.auth_context && body.auth_csrf) {
            return setContext({
              token: body.auth_context,
              csrf: body.auth_csrf,
              portal: body.auth_portal || window.PORTAL_CONTEXT
            }).then(function (saved) {
              return saved ? response : new Response(JSON.stringify({
                ok: false,
                error: "This browser could not save the sign-in for this tab. Allow site storage, reload, and try again."
              }), { status: 503, headers: { "Content-Type": "application/json; charset=utf-8" } });
            });
          }
          return response;
        }, function () { return response; });
      });
    } else if (scoped.indexOf("/api/auth/register.php") !== -1) {
      promise = promise.then(function (response) {
        return response.clone().json().then(function (body) {
          if (body && body.auth_context && body.auth_csrf) {
            return setContext({
              token: body.auth_context,
              csrf: body.auth_csrf,
              portal: body.auth_portal || "student"
            }).then(function (saved) {
              return saved ? response : new Response(JSON.stringify({
                ok: false,
                error: "This browser could not save the registration session for this tab. Allow site storage, reload, and try again."
              }), { status: 503, headers: { "Content-Type": "application/json; charset=utf-8" } });
            });
          }
          return response;
        }, function () { return response; });
      });
    } else if (scoped.indexOf("/api/auth/student-verification.php") !== -1) {
      promise = promise.then(function (response) {
        return response.clone().json().then(function (body) {
          if (body && body.auth_context && body.auth_csrf && body.auth_state === "ACTIVE") {
            return setContext({
              token: body.auth_context,
              csrf: body.auth_csrf,
              portal: body.auth_portal || window.PORTAL_CONTEXT
            }).then(function (saved) {
              return saved ? response : new Response(JSON.stringify({
                ok: false,
                error: "Your verification was accepted, but this tab could not keep the sign-in. Reload this page and sign in again."
              }), { status: 503, headers: { "Content-Type": "application/json; charset=utf-8" } });
            });
          }
          if (body && body.auth_state === "REVOKED") {
            return setContext(null).then(function () { return response; });
          }
          return response;
        }, function () { return response; });
      });
    } else if (scoped.indexOf("/api/auth/logout.php") !== -1) {
      promise = promise.then(function (response) {
        return response.ok ? setContext(null).then(function () { return response; }) : response;
      });
    }
    promise = promise.then(function (response) {
      if (response.status !== 401) return response;
      return response.clone().json().then(function (body) {
        if (body && body.error_code === "TAB_CONTEXT_INVALID") {
          setContext(null).then(function () {
            if (!window.PORTAL_CONTEXT || /\/login\.php$/i.test(window.location.pathname)) return;
            var loginUrl = new URL(appPath + "/login.php", window.location.origin);
            loginUrl.searchParams.set("portal", window.PORTAL_CONTEXT);
            loginUrl.searchParams.set("tab_restore", "1");
            loginUrl.searchParams.set("expired", "1");
            loginUrl.searchParams.set("return", window.location.pathname + window.location.search);
            window.location.replace(loginUrl.href);
          });
        }
        return response;
      }, function () { return response; });
    });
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
      var downloadUrl = new URL(href, window.location.href);
      if (link.hasAttribute("download")
          && downloadUrl.origin === window.location.origin
          && /\.php$/i.test(downloadUrl.pathname)) {
        event.preventDefault();
        window.fetch(downloadUrl.href, { credentials: "same-origin", cache: "no-store" })
          .then(function (response) {
            if (!response.ok) throw new Error("This file is no longer available to this account.");
            return response.blob();
          }).then(function (blob) {
            var objectUrl = URL.createObjectURL(blob);
            var download = document.createElement("a");
            download.href = objectUrl;
            download.download = link.getAttribute("download") || "download";
            document.body.appendChild(download);
            download.click();
            download.remove();
            window.setTimeout(function () { URL.revokeObjectURL(objectUrl); }, 60000);
          }).catch(function (error) {
            if (window.toast) window.toast(error.message || "The download failed.", "error");
            else window.alert(error.message || "The download failed.");
          });
      }
    }
  }, true);

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (form instanceof HTMLFormElement) {
      var actionUrl = scopedUrl(form.getAttribute("action") || window.location.href);
      form.setAttribute("action", actionUrl);
      if (actionUrl.indexOf("/logout.php") !== -1) {
        event.preventDefault();
        var body = new FormData(form);
        tabContextReady.then(function (context) {
          if (context && context.csrf) body.set("csrf_token", context.csrf);
          var headers = new Headers({ Accept: "application/json" });
          if (context && context.token) {
            headers.set("X-Smart-Auth-Context", context.token);
            headers.set("X-Smart-CSRF", context.csrf || "");
          }
          return nativeFetch(actionUrl, {
            method: "POST",
            credentials: "same-origin",
            headers: headers,
            body: body
          });
        }).then(function (response) {
          return setContext(null).then(function () { return response; });
        }).then(function (response) {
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
