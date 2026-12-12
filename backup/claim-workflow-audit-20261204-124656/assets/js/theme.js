(function () {
  "use strict";
  var root = document.documentElement;
  var media = window.matchMedia ? window.matchMedia("(prefers-color-scheme: dark)") : null;
  var buttons = Array.prototype.slice.call(document.querySelectorAll("[data-theme-toggle]"));
  var themeChoices = Array.prototype.slice.call(document.querySelectorAll("[data-theme-choice]"));
  var themeSelects = Array.prototype.slice.call(document.querySelectorAll('[data-user-preference="theme"]'));
  var status = document.querySelector("[data-theme-status]");
  var saveInProgress = false;
  var applyingRemoteTheme = false;
  var accountId = root.dataset.themeUserId || "";
  var themeChannel = accountId && "BroadcastChannel" in window
    ? new BroadcastChannel("smart-campus-theme-" + accountId)
    : null;

  function effectiveSystemTheme() {
    if (media) return media.matches ? "dark" : "light";
    return root.dataset.themeDefault === "dark" ? "dark" : "light";
  }

  function apply(theme, preference) {
    var nextPreference = preference || root.dataset.themePreference || "system";
    var previousTheme = root.dataset.theme;
    var previousPreference = root.dataset.themePreference;
    if (previousTheme === theme && previousPreference === nextPreference) {
      syncControls(theme);
      return;
    }
    root.classList.add("theme-switching");
    root.dataset.theme = theme;
    root.dataset.themePreference = nextPreference;
    if (document.body) {
      document.body.classList.toggle("theme-dark", theme === "dark");
      document.body.classList.toggle("theme-light", theme === "light");
    }
    syncControls(theme);
    document.dispatchEvent(new CustomEvent("smartcampus:themechange", {
      detail: { theme: theme, preference: nextPreference }
    }));
    window.clearTimeout(apply.themeTimer);
    apply.themeTimer = window.setTimeout(function () {
      root.classList.remove("theme-switching");
    }, 280);
  }

  function syncControls(theme) {
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.content = theme === "dark" ? "#0B1220" : "#0B2854";
    buttons.forEach(function (button) {
      var dark = theme === "dark";
      button.setAttribute("aria-label", "Switch to " + (dark ? "light" : "dark") + " mode");
      button.setAttribute("aria-pressed", dark ? "true" : "false");
      button.title = "Current theme: " + (dark ? "Dark" : "Light") + ". Switch to " + (dark ? "light" : "dark") + " mode.";
      var label = button.querySelector("[data-theme-label]");
      if (label) label.textContent = dark ? "Dark mode" : "Light mode";
      button.querySelectorAll("[data-theme-icon]").forEach(function (icon) {
        icon.hidden = icon.dataset.themeIcon !== (dark ? "moon" : "sun");
      });
    });
    var preference = root.dataset.themePreference || "system";
    themeChoices.forEach(function (choice) {
      var selected = choice.dataset.themeChoice === preference;
      choice.setAttribute("aria-pressed", selected ? "true" : "false");
      choice.classList.toggle("is-selected", selected);
    });
    themeSelects.forEach(function (select) {
      if (document.activeElement !== select && select.value !== preference) select.value = preference;
    });
  }

  document.addEventListener("smartcampus:themechange", function (event) {
    if (event.detail && (event.detail.theme === "dark" || event.detail.theme === "light")) {
      syncControls(event.detail.theme);
      if (themeChannel && !applyingRemoteTheme) {
        themeChannel.postMessage({
          theme: event.detail.theme,
          preference: event.detail.preference || root.dataset.themePreference || event.detail.theme
        });
      }
    }
  });

  if (themeChannel) {
    themeChannel.addEventListener("message", function (event) {
      if (!event.data || (event.data.theme !== "dark" && event.data.theme !== "light")) return;
      var preference = ["dark", "light", "system"].indexOf(event.data.preference) !== -1
        ? event.data.preference
        : event.data.theme;
      applyingRemoteTheme = true;
      apply(event.data.theme, preference);
      applyingRemoteTheme = false;
    });
  }

  function saveLocal(preference) {
    try {
      if (preference === "system") window.localStorage.removeItem("smart-campus-theme");
      else window.localStorage.setItem("smart-campus-theme", preference);
    } catch (error) { /* Theme remains active for this page. */ }
  }

  function savePreference(preference) {
    var endpointButton = buttons.find(function (button) { return button.dataset.themeEndpoint; });
    if (!endpointButton || !window.CSRF) return Promise.resolve();

    saveInProgress = true;
    endpointButton.disabled = true;
    return fetch(endpointButton.dataset.themeEndpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify({
        action: "save_preferences",
        csrf_token: window.CSRF,
        preferences: { theme: preference },
        notification_preferences: {}
      })
    }).then(function (response) {
      return response.json().then(function (body) {
        if (!response.ok || !body.ok) throw new Error(body.error || "Theme preference could not be saved.");
        return body;
      });
    }).finally(function () {
      saveInProgress = false;
      endpointButton.disabled = false;
    });
  }

  function setPreference(preference) {
    if (["light", "dark", "system"].indexOf(preference) === -1) {
      return Promise.reject(new Error("Choose Light, Dark, or System appearance."));
    }
    if (saveInProgress) return Promise.reject(new Error("Your appearance preference is still being saved."));

    var previousPreference = root.dataset.themePreference || "system";
    var previousTheme = root.dataset.theme === "dark" ? "dark" : "light";
    var previousLocalPreference = null;
    try { previousLocalPreference = window.localStorage.getItem("smart-campus-theme"); } catch (error) { /* Ignore inaccessible storage. */ }

    saveLocal(preference);
    apply(preference === "system" ? effectiveSystemTheme() : preference, preference);
    if (status) status.textContent = "";

    return savePreference(preference).catch(function (error) {
      try {
        if (previousLocalPreference === null) window.localStorage.removeItem("smart-campus-theme");
        else window.localStorage.setItem("smart-campus-theme", previousLocalPreference);
      } catch (storageError) { /* Restore the in-page preference even when storage is unavailable. */ }
      apply(previousTheme, previousPreference);
      if (status) status.textContent = "Theme preference could not be saved. Your previous theme was restored.";
      throw error;
    }).then(function (result) {
      if (status && result) status.textContent = (preference === "system" ? "System" : preference === "dark" ? "Dark" : "Light") + " appearance saved.";
      return result;
    });
  }
  window.setSmartCampusThemePreference = setPreference;

  window.addEventListener("storage", function (event) {
    if (root.dataset.themeAccount === "1" || event.key !== "smart-campus-theme") return;
    var nextPreference = event.newValue === "dark" || event.newValue === "light"
      ? event.newValue
      : "system";
    apply(nextPreference === "system" ? effectiveSystemTheme() : nextPreference, nextPreference);
  });

  if (root.dataset.themePreference === "system" && media) {
    var systemChanged = function () {
      if (root.dataset.themePreference === "system") apply(effectiveSystemTheme(), "system");
    };
    if (media.addEventListener) media.addEventListener("change", systemChanged);
    else if (media.addListener) media.addListener(systemChanged);
  }

  buttons.forEach(function (button) {
    button.addEventListener("click", function () {
      if (saveInProgress) return;
      var previousTheme = root.dataset.theme === "dark" ? "dark" : "light";
      var nextTheme = previousTheme === "dark" ? "light" : "dark";
      setPreference(nextTheme).catch(function (error) {
        if (status && error.message) status.textContent = error.message;
      });
    });
  });

  themeChoices.forEach(function (choice) {
    choice.addEventListener("click", function () {
      setPreference(choice.dataset.themeChoice).catch(function (error) {
        if (status && error.message) status.textContent = error.message;
      });
    });
  });

  apply(root.dataset.theme === "dark" ? "dark" : "light", root.dataset.themePreference || "system");
}());
