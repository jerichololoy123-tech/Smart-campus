(function () {
  "use strict";

  var root = document.querySelector("[data-settings-root]");
  if (!root) return;

  var form = document.querySelector("[data-settings-form]");
  var status = root.querySelector("[data-settings-status]");
  var retryButton = root.querySelector("[data-settings-retry]");
  var notificationOptions = root.querySelector("[data-notification-options]");
  var saveButtons = Array.from(root.querySelectorAll("[data-settings-save]"));
  var themeControl = root.querySelector('[data-user-preference="theme"]');
  var busy = false;
  var saving = false;
  var savingTheme = false;

  function initSectionNavigation() {
    if (!root.hasAttribute("data-settings-single-section")) return;
    var links = Array.from(root.querySelectorAll(".settings-nav a[href^='#']"));
    var sections = Array.from(root.querySelectorAll(".settings-sections > .settings-section"));
    if (!links.length || !sections.length) return;

    function showSection(id) {
      var selected = sections.find(function (section) { return section.id === id; });
      if (!selected) selected = sections[0];
      sections.forEach(function (section) { section.hidden = section !== selected; });
      links.forEach(function (link) {
        var active = link.hash === "#" + selected.id;
        if (active) link.setAttribute("aria-current", "location");
        else link.removeAttribute("aria-current");
      });
    }

    showSection(window.location.hash.slice(1));
    links.forEach(function (link) {
      link.addEventListener("click", function () { showSection(link.hash.slice(1)); });
    });
    window.addEventListener("hashchange", function () { showSection(window.location.hash.slice(1)); });
  }

  initSectionNavigation();

  if (themeControl) {
    themeControl.addEventListener("change", function () {
      if (savingTheme || busy || saving) return;
      var previousPreference = document.documentElement.dataset.themePreference || "system";
      var nextPreference = themeControl.value;
      if (["system", "light", "dark"].indexOf(nextPreference) === -1) return;
      if (typeof window.setSmartCampusThemePreference !== "function") {
        themeControl.value = previousPreference;
        setStatus("The theme controller is unavailable. Reload the page and try again.", true);
        return;
      }

      savingTheme = true;
      themeControl.disabled = true;
      saveButtons.forEach(function (button) { button.disabled = true; });
      setStatus("Applying and saving your appearance preference…", false);
      window.setSmartCampusThemePreference(nextPreference)
        .then(function () {
          setStatus("Your appearance preference was saved.", false);
        })
        .catch(function (error) {
          themeControl.value = previousPreference;
          setStatus(error.message || "Your appearance preference could not be saved.", true);
        })
        .finally(function () {
          savingTheme = false;
          themeControl.disabled = false;
          saveButtons.forEach(function (button) { button.disabled = false; });
        });
    });
  }

  function endpointUrl() {
    var url = new URL(root.dataset.api, window.location.href);
    if (window.PORTAL_CONTEXT && !url.searchParams.has("portal")) {
      url.searchParams.set("portal", window.PORTAL_CONTEXT);
    }
    return url.toString();
  }

  function setStatus(message, isError) {
    if (!status) return;
    status.textContent = message;
    status.classList.toggle("settings-error", Boolean(isError));
  }

  function setControlsEnabled(enabled) {
    root.querySelectorAll("[data-user-preference]").forEach(function (control) {
      control.disabled = !enabled;
    });
    root.querySelectorAll("[data-notification-category]").forEach(function (control) {
      control.disabled = !enabled;
    });
    if (notificationOptions) notificationOptions.disabled = !enabled;
    saveButtons.forEach(function (button) { button.disabled = !enabled; });
  }

  function applyPreferences(preferences) {
    var systemDark = false;
    try { systemDark = window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches; } catch (error) { /* Use the app fallback. */ }
    var hasSystemPreference = false;
    try { hasSystemPreference = Boolean(window.matchMedia); } catch (error) { /* Use the app fallback. */ }
    var theme = preferences.theme === "system"
      ? (hasSystemPreference ? (systemDark ? "dark" : "light") : (document.documentElement.dataset.defaultTheme || "light"))
      : preferences.theme;
    document.documentElement.classList.add("theme-switching");
    document.documentElement.dataset.themePreference = preferences.theme;
    document.documentElement.dataset.theme = theme;
    try {
      if (preferences.theme === "system") window.localStorage.removeItem("smart-campus-theme");
      else window.localStorage.setItem("smart-campus-theme", theme);
    } catch (error) { /* Saved account settings still apply on this page. */ }
    document.body.classList.remove("theme-light", "theme-dark", "density-comfortable", "density-compact", "font-normal", "font-large", "reduced-motion");
    document.body.classList.add(
      "theme-" + theme,
      "density-" + preferences.layout_density,
      "font-" + preferences.font_size
    );
    if (Number(preferences.reduced_motion) === 1) document.body.classList.add("reduced-motion");
    document.dispatchEvent(new CustomEvent("smartcampus:themechange", { detail: { theme: theme } }));
    window.clearTimeout(applyPreferences.themeTimer);
    applyPreferences.themeTimer = window.setTimeout(function () {
      document.documentElement.classList.remove("theme-switching");
    }, 280);
  }

  function loadSettings() {
    if (busy) return;
    busy = true;
    setControlsEnabled(false);
    if (retryButton) retryButton.hidden = true;
    setStatus("Loading your saved preferences…", false);

    var controller = new AbortController();
    var timeout = window.setTimeout(function () { controller.abort(); }, 15000);
    fetch(endpointUrl(), { method: "GET", credentials: "same-origin", signal: controller.signal })
      .then(function (response) {
        return response.json().then(function (body) {
          if (!response.ok || !body.ok) throw new Error(body.error || "Your settings could not be loaded.");
          return body;
        });
      })
      .then(function (body) {
        root.querySelectorAll("[data-user-preference]").forEach(function (control) {
          var key = control.dataset.userPreference;
          if (control.type === "checkbox") control.checked = Number(body.preferences[key]) === 1;
          else if (Object.prototype.hasOwnProperty.call(body.preferences, key)) control.value = body.preferences[key];
        });
        root.querySelectorAll("[data-notification-category]").forEach(function (control) {
          control.checked = body.notification_preferences[control.dataset.notificationCategory] !== false;
        });
        document.documentElement.dataset.defaultTheme = body.default_theme === "dark" ? "dark" : "light";
        applyPreferences(body.preferences);
        setControlsEnabled(true);
        setStatus("Your saved settings are loaded.", false);
      })
      .catch(function (error) {
        setStatus(error.name === "AbortError"
          ? "Loading took too long. Retry to load your saved settings."
          : (error.message || "Your settings could not be loaded. Retry to try again."), true);
        if (retryButton) retryButton.hidden = false;
      })
      .finally(function () {
        window.clearTimeout(timeout);
        busy = false;
      });
  }

  if (form) {
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      if (saving || busy || savingTheme) return;

      var selectedButton = event.submitter || form.querySelector("[data-settings-save]");
      saving = true;
      setControlsEnabled(false);
      if (selectedButton) {
        selectedButton.dataset.originalText = selectedButton.textContent;
        selectedButton.textContent = "Saving…";
      }

      var preferences = {};
      root.querySelectorAll("[data-user-preference]").forEach(function (control) {
        preferences[control.dataset.userPreference] = control.type === "checkbox" ? control.checked : control.value;
      });
      var notificationPreferences = {};
      root.querySelectorAll("[data-notification-category]").forEach(function (control) {
        notificationPreferences[control.dataset.notificationCategory] = control.checked;
      });

      var controller = new AbortController();
      var timeout = window.setTimeout(function () { controller.abort(); }, 15000);
      fetch(endpointUrl(), {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        signal: controller.signal,
        body: JSON.stringify({
          action: "save_preferences",
          csrf_token: window.CSRF,
          preferences: preferences,
          notification_preferences: notificationPreferences
        })
      })
        .then(function (response) {
          return response.json().then(function (body) {
            if (!response.ok || !body.ok) throw new Error(body.error || "Your settings could not be saved.");
            return body;
          });
        })
        .then(function (body) {
          applyPreferences(preferences);
          setStatus(body.message || "Your settings were saved.", false);
          if (typeof window.toast === "function") window.toast(body.message || "Your settings were saved.", "ok");
        })
        .catch(function (error) {
          var message = error.name === "AbortError"
            ? "Saving took too long. Check your connection and try again."
            : (error.message || "Your settings could not be saved.");
          setStatus(message, true);
          if (typeof window.toast === "function") window.toast(message, "bad");
        })
        .finally(function () {
          window.clearTimeout(timeout);
          saving = false;
          setControlsEnabled(true);
          if (selectedButton && selectedButton.dataset.originalText) {
            selectedButton.textContent = selectedButton.dataset.originalText;
            delete selectedButton.dataset.originalText;
          }
        });
    });
  }

  if (retryButton) retryButton.addEventListener("click", loadSettings);
  loadSettings();
}());
