/*
 * Adds the current tab's auth context to same-origin PHP navigations and
 * protected PHP requests. Tokens stay in browser storage/headers and never
 * enter URLs. This worker deliberately does not cache authenticated pages.
 */
"use strict";

const STORE_NAME = "smart-campus-tab-auth-v1";
const STORE_VERSION = 1;
const STORE = "clients";
const appScope = new URL(self.registration.scope).pathname;

self.addEventListener("install", event => event.waitUntil(self.skipWaiting()));
self.addEventListener("activate", event => event.waitUntil(self.clients.claim()));

function openStore() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(STORE_NAME, STORE_VERSION);
    request.onupgradeneeded = () => {
      if (!request.result.objectStoreNames.contains(STORE)) {
        request.result.createObjectStore(STORE, { keyPath: "clientId" });
      }
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error("Tab auth storage is unavailable."));
  });
}

async function readContext(clientId) {
  if (!clientId) return null;
  const db = await openStore();
  return new Promise((resolve, reject) => {
    const transaction = db.transaction(STORE, "readonly");
    const request = transaction.objectStore(STORE).get(clientId);
    request.onsuccess = () => resolve(request.result || null);
    request.onerror = () => reject(request.error || new Error("Could not read tab auth context."));
    transaction.oncomplete = () => db.close();
  });
}

async function writeContext(clientId, context) {
  if (!clientId || !context) return;
  const db = await openStore();
  return new Promise((resolve, reject) => {
    const transaction = db.transaction(STORE, "readwrite");
    transaction.objectStore(STORE).put({
      clientId,
      token: context.token,
      csrf: context.csrf,
      portal: context.portal || "",
      updatedAt: Date.now()
    });
    transaction.oncomplete = () => { db.close(); resolve(); };
    transaction.onerror = () => { db.close(); reject(transaction.error || new Error("Could not save tab auth context.")); };
    transaction.onabort = () => { db.close(); reject(transaction.error || new Error("Could not save tab auth context.")); };
  });
}

async function removeContext(clientId) {
  if (!clientId) return;
  const db = await openStore();
  return new Promise((resolve, reject) => {
    const transaction = db.transaction(STORE, "readwrite");
    transaction.objectStore(STORE).delete(clientId);
    transaction.oncomplete = () => { db.close(); resolve(); };
    transaction.onerror = () => { db.close(); reject(transaction.error || new Error("Could not clear tab auth context.")); };
  });
}

self.addEventListener("message", event => {
  const message = event.data || {};
  const clientId = event.source && event.source.id;
  const port = event.ports && event.ports[0];
  let work = Promise.resolve();

  if (message.type === "set-tab-auth-context") {
    const context = message.context || {};
    if (/^[a-f0-9]{64}$/.test(context.token || "")
        && /^[a-f0-9]{64}$/.test(context.csrf || "")) {
      work = writeContext(clientId, context);
    }
  } else if (message.type === "clear-tab-auth-context") {
    work = removeContext(clientId);
  } else if (message.type === "get-tab-auth-context") {
    work = readContext(clientId).then(context => {
      if (!port) return;
      if (context && /^[a-f0-9]{64}$/.test(context.token || "")
          && /^[a-f0-9]{64}$/.test(context.csrf || "")) {
        port.postMessage({
          ok: true,
          context: { token: context.token, csrf: context.csrf, portal: context.portal || "" }
        });
      } else {
        port.postMessage({ ok: true, context: null });
      }
    });
  }

  event.waitUntil(work.then(() => {
    if (port && message.type !== "get-tab-auth-context") port.postMessage({ ok: true });
  }).catch(() => {
    if (port) port.postMessage({ ok: false });
  }));
});

self.addEventListener("fetch", event => {
  const request = event.request;
  if (request.method === "OPTIONS") return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin || !url.pathname.startsWith(appScope)) return;

  // Static assets and public uploads do not need user authentication headers.
  const isPhpRequest = /\.php$/i.test(url.pathname);
  if (!isPhpRequest) return;

  event.respondWith((async () => {
    const headers = new Headers(request.headers);
    // A page-supplied token may have been copied with sessionStorage when a
    // tab was duplicated. Only the actual source/replaced client selects auth.
    headers.delete("X-Smart-Auth-Context");
    headers.delete("X-Smart-CSRF");
    let context = null;
    const isNavigation = request.mode === "navigate";
    // A navigation in the current tab identifies the client it replaces.
    // A new tab has no replacesClientId, so it cannot inherit its opener's
    // context even when the browser supplies an initiator clientId.
    const sourceClientId = isNavigation ? event.replacesClientId : event.clientId;
    if (sourceClientId) {
      try { context = await readContext(sourceClientId); }
      catch (error) { context = null; }
    }

    if (context && context.token) {
      headers.set("X-Smart-Auth-Context", context.token);
      if (context.csrf) headers.set("X-Smart-CSRF", context.csrf);
      if (isNavigation && event.resultingClientId) {
        try { await writeContext(event.resultingClientId, context); }
        catch (error) { /* The server still validates and rejects missing tokens. */ }
      }
    }

    try {
      const response = await fetch(new Request(request, { headers }));
      if (url.pathname.endsWith("/logout.php") || url.pathname.endsWith("/api/auth/logout.php")) {
        try { await removeContext(sourceClientId); } catch (error) { /* Revoked tokens still fail server validation. */ }
        if (event.resultingClientId) {
          try { await removeContext(event.resultingClientId); } catch (error) { /* Best-effort navigation cleanup. */ }
        }
      }
      return response;
    } catch (error) {
      return new Response(JSON.stringify({ ok: false, error: "The request could not reach the server." }), {
        status: 503,
        headers: { "Content-Type": "application/json; charset=utf-8", "Cache-Control": "no-store" }
      });
    }
  })());
});
