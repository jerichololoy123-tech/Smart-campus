/* Synchronous first-paint theme selection. Keep this before the main stylesheet. */
(function () {
  "use strict";
  var root = document.documentElement;
  var preference = root.dataset.themePreference || "system";
  var fallback = root.dataset.themeDefault === "dark" ? "dark" : "light";
  var theme = preference === "dark" || preference === "light" ? preference : "";
  if (!theme && preference === "system" && root.dataset.themeAccount !== "1") {
    try {
      var saved = window.localStorage.getItem("smart-campus-theme");
      if (saved === "dark" || saved === "light") {
        theme = saved;
        root.dataset.themePreference = saved;
      }
    } catch (error) { /* Storage can be unavailable in private or restricted contexts. */ }
  }
  if (!theme) {
    try {
      var systemPreference = window.matchMedia ? window.matchMedia("(prefers-color-scheme: dark)") : null;
      theme = systemPreference ? (systemPreference.matches ? "dark" : "light") : fallback;
    } catch (error) { theme = fallback; }
  }
  root.dataset.theme = theme;
  var syncBodyTheme = function () {
    if (!document.body) return false;
    document.body.classList.toggle("theme-dark", root.dataset.theme === "dark");
    document.body.classList.toggle("theme-light", root.dataset.theme === "light");
    return true;
  };
  if (!syncBodyTheme() && window.MutationObserver) {
    var observer = new MutationObserver(function () {
      if (syncBodyTheme()) observer.disconnect();
    });
    observer.observe(root, { childList: true });
  }
}());
