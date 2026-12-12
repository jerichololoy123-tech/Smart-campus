/* =====================================================================
   Smart Campus — client behaviour (vanilla JS).
   Validation here is for convenience only; PHP validates everything again.
   ===================================================================== */
(function () {
  "use strict";

  /* ----------------------------- Toasts ---------------------------- */
  function toast(message, tone) {
    var box = document.getElementById("toasts");
    if (!box) { alert(message); return; }
    var el = document.createElement("div");
    el.className = "toast " + (tone || "");
    el.textContent = message;
    box.appendChild(el);
    setTimeout(function () { el.remove(); }, 5000);
  }
  window.toast = toast;

  /* Add responsive row labels and keyboard access to tables that scroll. */
  function updateResponsiveTables() {
    var useCards = window.matchMedia("(max-width: 600px)").matches;
    document.querySelectorAll(".table-wrap > table").forEach(function (table) {
      var wrapper = table.parentElement;
      var headings = table.tHead ? Array.from(table.tHead.querySelectorAll("tr:last-child th")) : [];
      if (headings.length > 2) {
        table.classList.toggle("mobile-card-table", useCards);
        wrapper.classList.toggle("mobile-card-wrap", useCards);
        if (useCards) {
          Array.from(table.tBodies).forEach(function (body) {
            Array.from(body.rows).forEach(function (row) {
              Array.from(row.cells).forEach(function (cell, index) {
                if (cell.colSpan > 1) return;
                var heading = headings[index];
                var label = heading ? heading.textContent.trim() : "";
                if (!label && index === row.cells.length - 1) label = "Actions";
                if (label) cell.dataset.label = label;
              });
            });
          });
        }
      }
      if (wrapper.scrollWidth > wrapper.clientWidth + 2 && !useCards) {
        if (!wrapper.hasAttribute("tabindex")) {
          wrapper.tabIndex = 0;
          wrapper.dataset.tableOwnTabindex = "true";
        }
        if (!wrapper.hasAttribute("role")) {
          wrapper.setAttribute("role", "region");
          wrapper.dataset.tableOwnRole = "true";
        }
        if (!wrapper.hasAttribute("aria-label")) {
          var caption = table.querySelector("caption");
          var headingText = Array.from(headings).map(function (th) { return th.textContent.trim(); }).filter(Boolean).slice(0, 3).join(", ");
          wrapper.setAttribute("aria-label", caption ? caption.textContent.trim() : (headingText ? "Scrollable data table: " + headingText : "Scrollable data table"));
          wrapper.dataset.tableOwnLabel = "true";
        }
      } else {
        if (wrapper.dataset.tableOwnTabindex === "true") { wrapper.removeAttribute("tabindex"); delete wrapper.dataset.tableOwnTabindex; }
        if (wrapper.dataset.tableOwnRole === "true") { wrapper.removeAttribute("role"); delete wrapper.dataset.tableOwnRole; }
        if (wrapper.dataset.tableOwnLabel === "true") { wrapper.removeAttribute("aria-label"); delete wrapper.dataset.tableOwnLabel; }
      }
    });
  }
  updateResponsiveTables();
  var responsiveTableTimer;
  window.addEventListener("resize", function () {
    window.clearTimeout(responsiveTableTimer);
    responsiveTableTimer = window.setTimeout(updateResponsiveTables, 120);
  });

  function portalApiUrl(url) {
    if (!window.APP_URL || !window.PORTAL_CONTEXT) return url;
    var requestUrl = new URL(url, window.location.href);
    var apiPrefix = new URL(window.APP_URL + "/api/", window.location.origin).pathname;
    if (requestUrl.origin === window.location.origin
        && requestUrl.pathname.indexOf(apiPrefix) === 0
        && !requestUrl.searchParams.has("portal")
        && ["student", "office_a", "office_b", "admin"].indexOf(window.PORTAL_CONTEXT) !== -1) {
      requestUrl.searchParams.set("portal", window.PORTAL_CONTEXT);
    }
    return requestUrl.toString();
  }

  /* --------------------------- Mobile nav -------------------------- */
  var toggle = document.getElementById("navToggle");
  var sidebar = document.getElementById("sidebar");
  var scrim = document.getElementById("scrim");
  var accountMenu = document.getElementById("accountMenu");
  var accountTrigger = document.getElementById("accountMenuTrigger");
  var accountDropdown = document.getElementById("accountDropdown");
  function closeNav(returnFocus) {
    if (!sidebar) return;
    var wasOpen = sidebar.classList.contains("open");
    sidebar.classList.remove("open");
    if (scrim) scrim.hidden = true;
    if (toggle) {
      toggle.setAttribute("aria-expanded", "false");
      toggle.setAttribute("aria-label", "Open navigation");
      if (returnFocus && wasOpen) toggle.focus();
    }
    document.body.classList.remove("menu-open");
  }
  function setNavState(open) {
    if (!sidebar || !toggle) return;
    sidebar.classList.toggle("open", !!open);
    toggle.setAttribute("aria-expanded", String(!!open));
    if (scrim) {
      scrim.hidden = !open;
    }
    document.body.classList.toggle("menu-open", !!open);
    toggle.setAttribute("aria-label", open ? "Close navigation" : "Open navigation");
    if (open) {
      var firstLink = sidebar.querySelector(".nav-link");
      if (firstLink) firstLink.focus();
    }
  }
  function closeAccountMenu(returnFocus) {
    if (!accountMenu || !accountTrigger || !accountDropdown || accountDropdown.hidden) return;
    accountDropdown.hidden = true;
    accountTrigger.setAttribute("aria-expanded", "false");
    if (returnFocus) accountTrigger.focus();
  }
  if (toggle && sidebar) {
    toggle.addEventListener("click", function () {
      var open = !sidebar.classList.contains("open");
      if (open) setNavState(true);
      else closeNav(true);
    });
    sidebar.addEventListener("click", function (event) {
      if (event.target.closest(".nav-link")) closeNav();
    });
  }
  if (scrim) scrim.addEventListener("click", function () { closeNav(true); });
  window.addEventListener("resize", function () {
    if (window.innerWidth > 900) closeNav(false);
  });
  if (accountMenu && accountTrigger && accountDropdown) {
    accountTrigger.addEventListener("click", function () {
      var opening = accountDropdown.hidden;
      accountDropdown.hidden = !opening;
      accountTrigger.setAttribute("aria-expanded", String(opening));
      if (opening) {
        var notifications = document.querySelector(".notification-menu");
        if (notifications) notifications.open = false;
      }
    });
    document.addEventListener("click", function (event) {
      if (!accountMenu.contains(event.target)) closeAccountMenu(false);
      if (event.target.closest(".notification-menu > summary")) closeAccountMenu(false);
    });
  }
  document.querySelectorAll("[data-account-avatar]").forEach(function (image) {
    image.addEventListener("error", function () { image.hidden = true; });
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") { closeNav(true); closeModal(); closeAccountMenu(true); }
    if (e.key === "Tab" && activeModal && !activeModal.hidden) {
      var modalFocusables = Array.from(activeModal.querySelectorAll("a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex='-1'])"))
        .filter(function (element) { return element.getClientRects().length > 0 && element.getAttribute("aria-hidden") !== "true"; });
      if (!modalFocusables.length) { e.preventDefault(); activeModal.focus(); return; }
      var modalFirst = modalFocusables[0], modalLast = modalFocusables[modalFocusables.length - 1];
      if (e.shiftKey && (document.activeElement === modalFirst || !activeModal.contains(document.activeElement))) {
        e.preventDefault(); modalLast.focus();
      } else if (!e.shiftKey && (document.activeElement === modalLast || !activeModal.contains(document.activeElement))) {
        e.preventDefault(); modalFirst.focus();
      }
    }
    if (e.key === "Tab" && sidebar && sidebar.classList.contains("open")) {
      var focusable = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex='-1'])"))
        .filter(function (element) { return element.getClientRects().length > 0; });
      if (!focusable.length) { e.preventDefault(); return; }
      var first = focusable[0], last = focusable[focusable.length - 1];
      if (e.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
        e.preventDefault(); last.focus();
      } else if (!e.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
        e.preventDefault(); first.focus();
      }
    }
  });

  /* --------------------------- Password ---------------------------- */
  document.querySelectorAll(".pw-toggle").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var input = document.getElementById(btn.dataset.target);
      if (!input) return;
      var showing = input.type === "text";
      input.type = showing ? "password" : "text";
      btn.textContent = showing ? "Show" : "Hide";
      btn.setAttribute("aria-label", showing ? "Show password" : "Hide password");
      btn.setAttribute("aria-pressed", String(!showing));
    });
  });

  /* ------------------------- Image preview ------------------------- */
  document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
    input.addEventListener("change", function () {
      var img = document.getElementById(input.dataset.preview);
      if (!img) return;
      var file = input.files && input.files[0];
      if (input._previewUrl) {
        URL.revokeObjectURL(input._previewUrl);
        input._previewUrl = null;
      }
      if (!file) { img.hidden = true; return; }
        if (!file.type || !file.type.startsWith("image/")) { img.hidden = true; return; }
      var maxSizeMb = Number(input.dataset.maxSizeMb) || 4;
      if (file.size > maxSizeMb * 1024 * 1024) {
          toast("That file is over " + maxSizeMb + " MB. Choose a smaller one.", "bad");
        input.value = "";
        img.hidden = true;
        return;
      }
      input._previewUrl = URL.createObjectURL(file);
      img.src = input._previewUrl;
      img.hidden = false;
    });
  });

  /* ---------------------------- Modals ----------------------------- */
  var activeModal = null;
  var modalOpener = null;
  function openModal(id, fill) {
    var m = document.getElementById(id);
    if (!m) return;
    var returnTarget = activeModal ? modalOpener : document.activeElement;
    closeModal(false);
    modalOpener = returnTarget;
    activeModal = m;
    m.querySelectorAll("form").forEach(function (form) {
      form.reset();
      form._submitButton = null;
    });
    m.querySelectorAll(".field-error").forEach(function (note) { note.remove(); });
    m.querySelectorAll("[aria-invalid]").forEach(function (field) { field.removeAttribute("aria-invalid"); });
    if (fill) Object.keys(fill).forEach(function (key) {
      m.querySelectorAll('[data-fill="' + key + '"]').forEach(function (n) { n.textContent = fill[key]; });
      m.querySelectorAll('[data-value="' + key + '"]').forEach(function (n) { n.value = fill[key]; });
      m.querySelectorAll('[data-fill-image="' + key + '"]').forEach(function (n) {
        n.hidden = !fill[key];
        if (fill[key]) n.src = fill[key];
      });
    });
    if (fill && Array.isArray(fill.proof)) {
      m.querySelectorAll('[data-fill-list="proof"]').forEach(function (list) {
        list.replaceChildren();
        fill.proof.forEach(function (proof) {
          var entry = document.createElement("p");
          entry.className = "tiny";
          entry.textContent = (proof.type || "Evidence") + (proof.notes ? ": " + proof.notes : "");
          if (proof.url) {
            var link = document.createElement("a");
            link.href = proof.url;
            link.target = "_blank";
            link.rel = "noopener";
            link.textContent = " Open private evidence";
            entry.appendChild(link);
          }
          list.appendChild(entry);
        });
        if (!fill.proof.length) {
          var empty = document.createElement("span");
          empty.className = "tiny muted";
          empty.textContent = "No uploaded files.";
          list.appendChild(empty);
        }
      });
    }
    if (fill && Array.isArray(fill.history)) {
      m.querySelectorAll('[data-fill-list="history"]').forEach(function (list) {
        list.replaceChildren();
        fill.history.forEach(function (event) {
          var entry = document.createElement("p");
          entry.className = "tiny";
          entry.textContent = [event.at, event.event, event.actor, event.note].filter(Boolean).join(" · ");
          list.appendChild(entry);
        });
        if (!fill.history.length) {
          var empty = document.createElement("span");
          empty.className = "tiny muted";
          empty.textContent = "No history has been recorded.";
          list.appendChild(empty);
        }
      });
    }
    m.hidden = false;
    if (scrim) scrim.hidden = false;
    var first = m.querySelector("input, select, textarea, button");
    if (first) first.focus();
  }
  function closeModal(restoreFocus) {
    document.querySelectorAll(".modal").forEach(function (m) { m.hidden = true; });
    if (scrim && !(sidebar && sidebar.classList.contains("open"))) scrim.hidden = true;
    activeModal = null;
    if (restoreFocus !== false && modalOpener && modalOpener.isConnected) modalOpener.focus();
    modalOpener = null;
  }
  window.openModal = openModal;
  window.closeModal = closeModal;

  document.addEventListener("click", function (e) {
    var opener = e.target.closest("[data-modal]");
    if (opener) {
      e.preventDefault();
      openModal(opener.dataset.modal, opener.dataset.fill ? JSON.parse(opener.dataset.fill) : null);
    }
    var detailOpener = e.target.closest("[data-open-details]");
    if (detailOpener) {
      e.preventDefault();
      var details = document.getElementById(detailOpener.dataset.openDetails);
      if (details) {
        details.open = true;
        details.scrollIntoView({ behavior: "smooth", block: "center" });
      }
    }
    var submitValue = e.target.closest("[data-submit-value]");
    if (submitValue) {
      e.preventDefault();
      var form = submitValue.closest("form");
      var field = form && form.querySelector('[name="' + submitValue.dataset.submitField + '"]');
      if (form && field) {
        field.value = submitValue.dataset.submitValue;
        form._submitButton = submitValue;
        form.requestSubmit();
      }
    }
    if (e.target.closest("[data-close-modal]")) { e.preventDefault(); closeModal(); }
  });

  /* ------------------------- Field validation ---------------------- */
  function setError(field, message) {
    var holder = field.closest(".field") || field.parentNode;
    var note = holder.querySelector(".field-error");
    if (!note) {
      note = document.createElement("span");
      note.className = "field-error";
      holder.appendChild(note);
    }
    note.textContent = message || "";
    field.setAttribute("aria-invalid", message ? "true" : "false");
  }

  function validate(form) {
    var ok = true;
    form.querySelectorAll("input, select, textarea").forEach(function (field) {
      if (field.type === "hidden" || field.disabled) return;
      setError(field, "");
      var value = (field.value || "").trim();
      if (field.type === "checkbox" && field.required && !field.checked) {
        setError(field, "This confirmation is required.");
        ok = false;
        return;
      }
      if (field.required && !value) { setError(field, "This field is required."); ok = false; return; }
      if (field.type === "email" && value) {
        if (field.dataset.gmailOnly === "true") {
          if (!/^[^@\s]+@gmail\.com$/i.test(value) || field.validity.typeMismatch) {
            setError(field, "Please enter a valid Gmail address ending in @gmail.com."); ok = false;
          }
        } else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)) {
          setError(field, "Enter a valid email address."); ok = false;
        }
      }
      if (field.dataset.minlength && value && value.length < +field.dataset.minlength) {
        setError(field, "Use at least " + field.dataset.minlength + " characters."); ok = false;
      }
      if (field.dataset.match) {
        var other = form.querySelector(field.dataset.match);
        if (other && other.value !== value) { setError(field, "The two entries do not match."); ok = false; }
      }
      if (field.type === "datetime-local" && value && new Date(value) > new Date()) {
        setError(field, "Pick a date and time that has already happened."); ok = false;
      }
    });
    return ok;
  }

  /* --------------------- Forms posted with fetch ------------------- */
  function ensureCsrfToken(form) {
    var input = form.querySelector('input[name="csrf_token"]');
    if (!input) {
      input = document.createElement("input");
      input.type = "hidden";
      input.name = "csrf_token";
      form.appendChild(input);
    }
    input.value = window.CSRF || "";
    return input;
  }

  function protectedFormHasChanges(form) {
    if (form.dataset.discardConfirmed === "true") return false;
    return Array.prototype.some.call(form.elements, function (control) {
      if (!control.name || control.name === "csrf_token" || control.disabled
          || ["button", "reset", "submit"].indexOf(control.type) !== -1) return false;
      if (control.type === "file") return Boolean(control.files && control.files.length);
      if (control.type === "checkbox" || control.type === "radio") {
        return control.checked !== control.defaultChecked;
      }
      if (control.tagName === "SELECT") {
        return Array.prototype.some.call(control.options, function (option) {
          return option.selected !== option.defaultSelected;
        });
      }
      return control.value !== control.defaultValue;
    });
  }

  function clearFormPreviews(form) {
    form.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
      if (input._previewUrl) {
        URL.revokeObjectURL(input._previewUrl);
        input._previewUrl = null;
      }
      var image = document.getElementById(input.dataset.preview);
      if (image) image.hidden = true;
    });
  }

  function markProtectedFormSaved(form) {
    Array.prototype.forEach.call(form.elements, function (control) {
      if (control.type === "file") {
        control.value = "";
      } else if (control.type === "checkbox" || control.type === "radio") {
        control.defaultChecked = control.checked;
      } else if (control.tagName === "SELECT") {
        Array.prototype.forEach.call(control.options, function (option) {
          option.defaultSelected = option.selected;
        });
      } else if (typeof control.defaultValue === "string") {
        control.defaultValue = control.value;
      }
    });
    clearFormPreviews(form);
    delete form.dataset.discardConfirmed;
  }

  document.querySelectorAll("form.js-form").forEach(function (form) {
    ensureCsrfToken(form);
    if (form.hasAttribute("data-protect-unsaved")) {
      form.addEventListener("reset", function (event) {
        if (protectedFormHasChanges(form)
            && !window.confirm("Discard your unsaved profile changes?")) {
          event.preventDefault();
          return;
        }
        window.setTimeout(function () { clearFormPreviews(form); }, 0);
      });
      window.addEventListener("beforeunload", function (event) {
        if (!protectedFormHasChanges(form)) return;
        event.preventDefault();
        event.returnValue = "";
      });
    }
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      if (!validate(form)) { toast("Check the highlighted fields.", "bad"); return; }

      var button = form._submitButton || form.querySelector('button[type="submit"]');
      form._submitButton = null;
      var label = button ? button.innerHTML : "";
      if (button) { button.disabled = true; button.innerHTML = '<span class="spinner"></span> Working…'; }

      ensureCsrfToken(form);
      var data = new FormData(form);
      data.set("csrf_token", window.CSRF || form.querySelector('input[name="csrf_token"]').value);

      fetch(portalApiUrl(form.dataset.endpoint || form.action), { method: "POST", body: data, credentials: "same-origin" })
        .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
        .then(function (res) {
          if (res.status === 401) {
            var endpoint = form.dataset.endpoint || form.action || "";
            if (endpoint.indexOf("/api/auth/login.php") !== -1) {
              throw new Error(res.body.error || "The request could not be completed.");
            }
            var returnUrl = window.location.pathname + window.location.search;
            var loginParams = new URLSearchParams({
              expired: "1",
              return: returnUrl
            });
            window.location.href = window.APP_URL + "/login.php?" + loginParams.toString();
            return;
          }
          if (!res.body.ok) { throw new Error(res.body.error || "The request could not be completed."); }
          if (form.hasAttribute("data-protect-unsaved")) markProtectedFormSaved(form);
          toast(res.body.message || "Saved.", "ok");
          if (form.dataset.reset !== "no") form.reset();
          document.querySelectorAll(".preview").forEach(function (p) { p.hidden = true; });
          var go = res.body.redirect || form.dataset.redirect;
          if (go) setTimeout(function () { window.location.href = go; }, 700);
          else if (form.dataset.reload === "yes") setTimeout(function () { window.location.reload(); }, 700);
        })
        .catch(function (err) { toast(err.message || "Network problem. Try again.", "bad"); })
        .finally(function () { if (button) { button.disabled = false; button.innerHTML = label; } });
    });
  });

  /* ------------------- One-click actions with confirm --------------- */
  document.querySelectorAll("[data-post]").forEach(function (el) {
    el.addEventListener("click", function (e) {
      e.preventDefault();
      if (el.dataset.submitting === "true") return;
      var protectedForm = Array.prototype.find.call(
        document.querySelectorAll("form[data-protect-unsaved]"),
        protectedFormHasChanges
      );
      var confirmation = el.dataset.confirm || "";
      if (protectedForm) {
        confirmation = "You have unsaved profile changes that will be discarded if you continue."
          + (confirmation ? "\n\n" + confirmation : "");
      }
      if (confirmation && !window.confirm(confirmation)) return;
      if (protectedForm) protectedForm.dataset.discardConfirmed = "true";
      var payload = JSON.parse(el.dataset.payload || "{}");
      payload.csrf_token = window.CSRF;
      el.dataset.submitting = "true";
      el.disabled = true;
      el.classList.add("is-loading");
      fetch(portalApiUrl(el.dataset.post), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify(payload)
      })
        .then(function (r) { return r.json(); })
        .then(function (body) {
          if (!body.ok) throw new Error(body.error || "That action could not be completed.");
          toast(body.message || "Done.", "ok");
          setTimeout(function () { window.location.reload(); }, 700);
        })
        .catch(function (err) {
          toast(err.message, "bad");
          if (protectedForm) delete protectedForm.dataset.discardConfirmed;
          el.classList.remove("is-loading");
          el.disabled = false;
          delete el.dataset.submitting;
        });
    });
  });

  /* ----------------------- Notification updates --------------------- */
  function updateUnreadCount(count) {
    count = Math.max(0, Number(count) || 0);
    document.querySelectorAll("[data-unread-badge]").forEach(function (badge) {
      badge.hidden = count === 0;
    });
    document.querySelectorAll("[data-unread-count]").forEach(function (node) {
      node.textContent = count > 99 ? "99+" : String(count);
      node.hidden = node.classList.contains("pill") && count === 0;
    });
    var summary = document.querySelector(".notification-menu > summary");
    if (summary) summary.setAttribute("aria-label", "Notifications, " + count + " unread");
    var markAll = document.querySelector("[data-notification-mark-all]");
    if (markAll) markAll.hidden = count === 0;
  }
  function normalizeRoutePath(route) {
    if (!route) return "";
    var candidate = String(route).trim();
    if (!candidate) return "";
    try {
      var url = new URL(candidate, window.location.origin);
      var path = url.pathname || "/";
      var appBase = new URL(window.APP_URL || "/", window.location.origin).pathname.replace(/\/+$/, "") || "";
      if (appBase && path.indexOf(appBase + "/") === 0) {
        path = path.slice(appBase.length) || "/";
      }
      return path.replace(/\/+$/, "") || "/";
    } catch (error) {
      return String(candidate).split("?")[0].split("#")[0].replace(/\/+$/, "") || "/";
    }
  }
  function updateFeatureDots(body) {
    var routes = new Set((Array.isArray(body.unread_routes) ? body.unread_routes : []).map(function (route) {
      return normalizeRoutePath(route);
    }));
    document.querySelectorAll("[data-route-notification-dot]").forEach(function (dot) {
      var route = dot.dataset.notificationRoute || "";
      var shouldShow = routes.has(normalizeRoutePath(route));
      dot.hidden = !shouldShow;
    });
    document.querySelectorAll("[data-announcement-unread-dot]").forEach(function (dot) {
      dot.hidden = body.announcement_unread !== true;
    });
  }
  function notificationSenderName(notification) {
    if (notification.sender_name) return String(notification.sender_name);
    var prefix = "New message from ";
    return String(notification.title || "").indexOf(prefix) === 0
      ? String(notification.title).slice(prefix.length)
      : "Campus user";
  }
  function notificationInitials(name) {
    var words = String(name || "").trim().split(/\s+/).filter(Boolean);
    return words.length
      ? words.slice(0, 2).map(function (word) { return word.charAt(0); }).join("").toUpperCase()
      : "?";
  }
  function notificationHref(link) {
    if (!link) return "";
    try {
      var url = new URL(link, window.location.origin);
      var appPath = new URL(window.APP_URL || "/", window.location.origin).pathname.replace(/\/$/, "");
      if (url.origin !== window.location.origin || url.pathname.indexOf(appPath + "/") !== 0) return "";
      if (["student", "office_a", "office_b", "admin"].indexOf(window.PORTAL_CONTEXT) !== -1) {
        url.searchParams.set("portal", window.PORTAL_CONTEXT);
      }
      return url.toString();
    } catch (error) {
      return "";
    }
  }
  function notificationAvatar(notification) {
    var senderId = Number(notification.sender_user_id) || 0;
    var conversationId = Number(notification.conversation_id) || 0;
    var hasMessage = notification.type === "MESSAGE_RECEIVED"
      || (notification.type === "CONVERSATION_REOPENED" && Number(notification.message_id) > 0);
    if (!hasMessage || !senderId || !conversationId) return null;

    var senderName = notificationSenderName(notification);
    var avatar = document.createElement("span");
    avatar.className = "notification-avatar";
    var initials = document.createElement("span");
    initials.setAttribute("aria-hidden", "true");
    initials.textContent = notificationInitials(senderName);
    avatar.appendChild(initials);

    var image = document.createElement("img");
    image.alt = "Profile picture of " + senderName;
    image.src = portalApiUrl(window.APP_URL + "/api/files/message-avatar.php?user_id="
      + encodeURIComponent(senderId) + "&conversation_id=" + encodeURIComponent(conversationId));
    image.addEventListener("error", function () { image.remove(); });
    avatar.appendChild(image);
    return avatar;
  }
  function notificationItem(notification) {
    var item = document.createElement("article");
    var tone = ["critical", "success", "warning", "info", "neutral"].indexOf(notification.tone) !== -1
      ? notification.tone
      : "neutral";
    item.className = "notification-item notification-" + tone
      + (notification.read_at ? " read" : " unread");
    item.dataset.notificationItem = String(notification.notification_id);

    var href = notificationHref(notification.link);
    var content = document.createElement(href ? "a" : "div");
    content.className = href ? "notification-open" : "notification-copy";
    if (href) {
      content.href = href;
      content.dataset.notificationId = String(notification.notification_id);
    }

    var avatar = notificationAvatar(notification);
    if (avatar) content.appendChild(avatar);
    var copy = document.createElement("span");
    copy.className = "notification-copy-content";
    var title = document.createElement("strong");
    title.textContent = String(notification.title || "Notification");
    copy.appendChild(title);
    if (notification.type === "ANNOUNCEMENT") {
      var badge = document.createElement("span");
      badge.className = "badge badge-info";
      badge.textContent = "ANNOUNCEMENT";
      copy.appendChild(badge);
    }
    var message = document.createElement("p");
    message.textContent = String(notification.message || "");
    copy.appendChild(message);
    var meta = document.createElement("span");
    meta.className = "notification-meta";
    var created = new Date(String(notification.created_at || "").replace(" ", "T"));
    var dateLabel = Number.isNaN(created.getTime())
      ? String(notification.created_at || "")
      : new Intl.DateTimeFormat(undefined, {
          month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit"
        }).format(created);
    meta.textContent = dateLabel + " · " + String(notification.priority || "LOW").toLowerCase() + " priority";
    copy.appendChild(meta);
    content.appendChild(copy);
    item.appendChild(content);
    return item;
  }
  function renderNotificationList(notifications) {
    var list = document.querySelector("[data-notification-items]");
    if (!list) return;
    list.replaceChildren();
    if (!notifications.length) {
      var empty = document.createElement("div");
      empty.className = "notification-empty";
      var title = document.createElement("strong");
      title.textContent = "You're All Caught Up!";
      var message = document.createElement("p");
      message.textContent = "You currently have no notifications.";
      empty.append(title, message);
      list.appendChild(empty);
      return;
    }
    notifications.forEach(function (notification) {
      list.appendChild(notificationItem(notification));
    });
  }
  function showRefreshError(id, visible) {
    var errorNotice = document.getElementById(id);
    if (errorNotice) errorNotice.hidden = !visible;
  }
  function refreshNotificationCenter() {
    if (document.hidden || !document.querySelector("[data-notification-items]")) return;
    fetch(portalApiUrl(window.APP_URL + "/api/notifications/list.php?limit=5"), {
      credentials: "same-origin",
      cache: "no-store"
    })
      .then(function (response) {
        if (!response.ok) throw new Error("Notifications could not be refreshed.");
        return response.json();
      })
      .then(function (body) {
        if (!body.ok || typeof body.unread !== "number" || !Array.isArray(body.notifications)) {
          throw new Error("Notifications could not be refreshed.");
        }
        updateUnreadCount(body.unread);
        updateFeatureDots(body);
        renderNotificationList(body.notifications);
        showRefreshError("notificationLoadError", false);
      })
      .catch(function () {
        showRefreshError("notificationLoadError", true);
      });
  }
  function updateMessageUnreadCount(count) {
    count = Math.max(0, Number(count) || 0);
    document.querySelectorAll("[data-message-unread-dot]").forEach(function (dot) {
      dot.hidden = count === 0;
    });
  }
  function refreshMessageUnreadCount() {
    if (document.hidden || !document.querySelector("[data-message-unread-dot]")) return;
    fetch(portalApiUrl(window.APP_URL + "/api/chat/unread-count.php"), {
      credentials: "same-origin",
      cache: "no-store"
    })
      .then(function (response) {
        if (!response.ok) throw new Error("Messages unread count could not be refreshed.");
        return response.json();
      })
      .then(function (body) {
        if (!body.ok || typeof body.unread !== "number") {
          throw new Error("Messages unread count could not be refreshed.");
        }
        updateMessageUnreadCount(body.unread);
        showRefreshError("messageUnreadLoadError", false);
      })
      .catch(function () {
        showRefreshError("messageUnreadLoadError", true);
      });
  }
  window.refreshSmartCampusNotifications = refreshNotificationCenter;
  window.refreshSmartCampusMessageCount = refreshMessageUnreadCount;
  if (document.querySelector("[data-unread-badge]")) {
    refreshNotificationCenter();
    window.setInterval(refreshNotificationCenter, 10000);
    document.addEventListener("visibilitychange", refreshNotificationCenter);
  }
  if (document.querySelector("[data-message-unread-dot]")) {
    refreshMessageUnreadCount();
    window.setInterval(refreshMessageUnreadCount, 10000);
    document.addEventListener("visibilitychange", refreshMessageUnreadCount);
  }
  document.addEventListener("click", function (event) {
    var link = event.target.closest && event.target.closest(".notification-open[data-notification-id]");
    if (link) {
      event.preventDefault();
      var destination = link.href;
      fetch(portalApiUrl(window.APP_URL + "/api/notifications/list.php"), {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
          action: "mark_read",
          notification_id: Number(link.dataset.notificationId),
          csrf_token: window.CSRF
        })
      })
        .then(function (response) {
          return response.json().then(function (body) {
            if (!response.ok || !body.ok) throw new Error(body.error || "The notification could not be opened.");
            return body;
          });
        })
        .then(function (body) {
          updateUnreadCount(body.unread);
          window.location.assign(destination);
        })
        .catch(function (error) {
          toast(error.message || "The notification could not be opened.", "bad");
        });
    }
  });

  /* ------------------------ Table/card search ----------------------- */
  document.querySelectorAll("[data-filter-target]").forEach(function (input) {
    input.addEventListener("input", function () {
      var term = input.value.toLowerCase().trim();
      var rows = document.querySelectorAll(input.dataset.filterTarget);
      var shown = 0;
      rows.forEach(function (row) {
        var hit = row.textContent.toLowerCase().indexOf(term) !== -1;
        row.hidden = !hit;
        if (hit) shown++;
      });
      var note = document.getElementById(input.dataset.filterCount || "");
      if (note) note.textContent = shown + " shown";
    });
  });

  /* -------------------- Sortable table headers ---------------------- */
  document.querySelectorAll("th[data-sort]").forEach(function (th) {
    th.style.cursor = "pointer";
    th.addEventListener("click", function () {
      var table = th.closest("table");
      var index = Array.prototype.indexOf.call(th.parentNode.children, th);
      var asc = th.dataset.dir !== "asc";
      th.dataset.dir = asc ? "asc" : "desc";
      var body = table.tBodies[0];
      Array.from(body.rows)
        .sort(function (a, b) {
          var x = a.cells[index].innerText.trim(), y = b.cells[index].innerText.trim();
          var nx = parseFloat(x), ny = parseFloat(y);
          if (!isNaN(nx) && !isNaN(ny)) return asc ? nx - ny : ny - nx;
          return asc ? x.localeCompare(y) : y.localeCompare(x);
        })
        .forEach(function (row) { body.appendChild(row); });
    });
  });

  /* ------------------- Live dashboard statistics -------------------- */
  var statsBox = document.getElementById("liveStats");
  if (statsBox) {
    fetch(window.APP_URL + "/api/reports/dashboard.php", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (body) {
        if (!body.ok) return;
        Object.keys(body.stats).forEach(function (key) {
          var node = statsBox.querySelector('[data-stat="' + key + '"]');
          if (node) node.textContent = body.stats[key];
        });
      })
      .catch(function () { /* the server-rendered numbers stay on screen */ });
  }
})();
