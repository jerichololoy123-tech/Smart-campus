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
  document.querySelectorAll("img[data-student-avatar]").forEach(function (image) {
    image.addEventListener("error", function () {
      var fallback = document.createElement("span");
      fallback.className = "student-avatar";
      fallback.setAttribute("aria-hidden", "true");
      fallback.textContent = image.dataset.avatarInitials || "?";
      image.replaceWith(fallback);
    });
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

  /* ------------------------- Image fallbacks ------------------------- */
  document.addEventListener("error", function (event) {
    var image = event.target;
    if (!(image instanceof HTMLImageElement)) return;
    var isItemPhoto = /\/api\/files\/item-photo\.php/.test(image.src);
    var isEvidencePhoto = /\/api\/files\/evidence\.php/.test(image.src);
    if (!isItemPhoto && !isEvidencePhoto) return;
    image.hidden = true;
    if (image.nextElementSibling && image.nextElementSibling.classList.contains("image-error-fallback")) return;
    var fallback = document.createElement("span");
    fallback.className = "tiny muted image-error-fallback";
    fallback.textContent = "Photograph unavailable.";
    if (image.parentNode) image.parentNode.insertBefore(fallback, image.nextSibling);
  }, true);

  /* ------------------------- Image preview ------------------------- */
  function setImageInputFile(input, file) {
    input._pendingImageFile = file;
    if (typeof DataTransfer !== "undefined") {
      try {
        var transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
      } catch (error) {
        // Keep the pending File; the submit handler adds it to FormData.
        input.value = "";
      }
    }
    input._dispatchingPendingImageChange = true;
    input.dispatchEvent(new Event("change", { bubbles: true }));
    input._dispatchingPendingImageChange = false;
    return true;
  }

  document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
    input.addEventListener("change", function () {
      // A real picker change replaces any pasted/dropped pending file.
      if (!input._dispatchingPendingImageChange) input._pendingImageFile = null;
      var img = document.getElementById(input.dataset.preview);
      if (!img) return;
      var field = input.closest('.field');
      var fileName = field && field.querySelector('[data-file-name]');
      var clearButton = field && field.querySelector('[data-clear-file]');
      var file = input._pendingImageFile || (input.files && input.files[0]);
      if (input._previewUrl) {
        URL.revokeObjectURL(input._previewUrl);
        input._previewUrl = null;
      }
      if (!file) {
        img.hidden = true;
        if (fileName) fileName.textContent = '';
        if (clearButton) clearButton.hidden = true;
        return;
      }
      var allowedTypes = (input.dataset.allowedTypes || '').split(',').filter(Boolean);
      var extension = (file.name.split('.').pop() || '').toLowerCase();
      var extensionTypes = {
        jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png',
        webp: 'image/webp', gif: 'image/gif', pdf: 'application/pdf'
      };
      var fileType = file.type || extensionTypes[extension] || '';
      var acceptedTypes = allowedTypes.length
        ? allowedTypes
        : ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
      var validType = acceptedTypes.indexOf(fileType) !== -1;
      var validExtension = extensionTypes[extension] === fileType;
      if (!validType || !validExtension) {
        toast('Choose a file in one of the listed formats.', 'bad');
        input.value = '';
        input._pendingImageFile = null;
        img.hidden = true;
        if (fileName) fileName.textContent = '';
        if (clearButton) clearButton.hidden = true;
        return;
      }
      var maxSizeMb = Number(input.dataset.maxSizeMb) || 4;
      if (file.size > maxSizeMb * 1024 * 1024) {
        toast("That file is over " + maxSizeMb + " MB. Choose a smaller one.", "bad");
        input.value = "";
        input._pendingImageFile = null;
        img.hidden = true;
        if (fileName) fileName.textContent = '';
        if (clearButton) clearButton.hidden = true;
        return;
      }
      if (fileType === 'application/pdf') {
        img.hidden = true;
        if (fileName) fileName.textContent = file.name;
        if (clearButton) clearButton.hidden = false;
        return;
      }
      input._previewUrl = URL.createObjectURL(file);
      img.src = input._previewUrl;
      img.hidden = false;
      if (fileName) fileName.textContent = file.name;
      if (clearButton) clearButton.hidden = false;
    });
    var field = input.closest('.field');
    var clearButton = field && field.querySelector('[data-clear-file]');
    if (clearButton) clearButton.addEventListener('click', function () {
      input.value = '';
      input._pendingImageFile = null;
      if (input._previewUrl) {
        URL.revokeObjectURL(input._previewUrl);
        input._previewUrl = null;
      }
      var image = document.getElementById(input.dataset.preview);
      if (image) image.hidden = true;
      var field = input.closest('.field');
      var fileName = field && field.querySelector('[data-file-name]');
      var clearButton = field && field.querySelector('[data-clear-file]');
      if (fileName) fileName.textContent = '';
      if (clearButton) clearButton.hidden = true;
      var fileName = field.querySelector('[data-file-name]');
      if (fileName) fileName.textContent = '';
      clearButton.hidden = true;
      input.focus();
    });

    var dropZone = input.closest("[data-image-dropzone]");
    if (dropZone) {
      dropZone.addEventListener("dragenter", function (event) {
        event.preventDefault();
        dropZone.classList.add("is-drag-over");
      });
      dropZone.addEventListener("dragover", function (event) {
        event.preventDefault();
        if (event.dataTransfer) event.dataTransfer.dropEffect = "copy";
        dropZone.classList.add("is-drag-over");
      });
      dropZone.addEventListener("dragleave", function (event) {
        if (event.relatedTarget && dropZone.contains(event.relatedTarget)) return;
        dropZone.classList.remove("is-drag-over");
      });
      dropZone.addEventListener("drop", function (event) {
        event.preventDefault();
        dropZone.classList.remove("is-drag-over");
        var files = event.dataTransfer && event.dataTransfer.files;
        if (!files || !files.length) return;
        if (files.length > 1) {
          toast("Choose one image at a time.", "bad");
          return;
        }
        setImageInputFile(input, files[0]);
      });
    }
  });

  document.addEventListener("paste", function (event) {
    var target = event.target instanceof Element ? event.target : event.target.parentElement;
    var form = target && target.closest("form[data-image-upload]");
    var input = form && form.querySelector('input[type="file"][data-image-paste]');
    var items = event.clipboardData && event.clipboardData.items;
    if (!input) return;
    if (!items) {
      toast("This browser did not provide a clipboard image. Use the image file picker instead.", "bad");
      return;
    }

    for (var index = 0; index < items.length; index++) {
      var item = items[index];
      if (item.kind !== "file" || item.type.indexOf("image/") !== 0) continue;
      var blob = item.getAsFile();
      if (!blob) continue;

      event.preventDefault();
      var extensions = {
        "image/jpeg": "jpg",
        "image/png": "png",
        "image/webp": "webp"
      };
      var mime = (blob.type || item.type).toLowerCase();
      var extension = extensions[mime];
      if (!extension) {
        toast("Paste a JPG, PNG, or WEBP image.", "bad");
        return;
      }

      var maxSizeMb = Number(input.dataset.maxSizeMb) || 4;
      if (blob.size > maxSizeMb * 1024 * 1024) {
        toast("The selected image is too large. Choose an image smaller than " + maxSizeMb + " MB.", "bad");
        return;
      }

      var pastedFile = new File([blob], "pasted-image." + extension, {
        type: mime,
        lastModified: Date.now()
      });
      setImageInputFile(input, pastedFile);
      return;
    }
    toast("No image was available in the clipboard. Copy an image or use the image file picker.", "bad");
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
      var field = input.closest('.field');
      var fileName = field && field.querySelector('[data-file-name]');
      var clearButton = field && field.querySelector('[data-clear-file]');
      if (fileName) fileName.textContent = '';
      if (clearButton) clearButton.hidden = true;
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
      if (form.dataset.submitting === "true") return;
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
      if (!validate(form)) { toast("Check the highlighted fields.", "bad"); return; }

      var fileUploadOk = true;
      form.querySelectorAll('input[type="file"]').forEach(function (input) {
        var selectedFile = input._pendingImageFile || (input.files && input.files[0]);
        if (input.required && !selectedFile) {
          setError(input, "Choose a document to upload.");
          fileUploadOk = false;
        }
      });
      if (!fileUploadOk) { toast("Choose the required document before uploading.", "bad"); return; }

      var button = form._submitButton || form.querySelector('button[type="submit"]');
      form._submitButton = null;
      var label = button ? button.innerHTML : "";
      form.dataset.submitting = "true";
      if (button) { button.disabled = true; button.innerHTML = '<span class="spinner"></span> Working…'; }

      ensureCsrfToken(form);
      var data = new FormData(form);
      data.set("csrf_token", window.CSRF || form.querySelector('input[name="csrf_token"]').value);
      form.querySelectorAll('input[type="file"]').forEach(function (input) {
        var selectedFile = input._pendingImageFile || (input.files && input.files[0]);
        if (selectedFile) {
          data.set(input.name, selectedFile, selectedFile.name);
        }
        if (input.name === "photo" && selectedFile) data.set("photo_expected", "1");
      });

      function sendFormData() {
        var endpoint = form.dataset.endpoint || form.getAttribute("action") || window.location.href;
        return fetch(portalApiUrl(endpoint), { method: "POST", body: data, credentials: "same-origin" })
        .then(function (r) {
          return r.json().catch(function () {
            throw new Error(r.status === 401
              ? "Your session has expired. Sign in again."
              : "The server returned an invalid response.");
          }).then(function (j) { return { status: r.status, body: j }; });
        });
      }
      function submitWithDuplicateReview(csrfRefreshAttempted) {
        return sendFormData().then(function (res) {
          if (form.matches(".identification-upload-form")
              && res.status === 403
              && res.body.error_code === "CSRF_INVALID"
              && !csrfRefreshAttempted) {
            return fetch(portalApiUrl(window.APP_URL + "/api/auth/csrf.php"), {
              credentials: "same-origin",
              cache: "no-store"
            }).then(function (response) {
              return response.json().then(function (body) {
                if (!response.ok || !body.ok || typeof body.csrf_token !== "string" || !body.csrf_token) {
                  throw new Error(body.error || "A fresh security token could not be obtained. Refresh the page and try again.");
                }
                window.CSRF = body.csrf_token;
                var csrfInput = form.querySelector('input[name="csrf_token"]');
                if (csrfInput) csrfInput.value = body.csrf_token;
                data.set("csrf_token", body.csrf_token);
                return submitWithDuplicateReview(true);
              });
            });
          }
          if (res.status === 409 && res.body.duplicate_warning) {
            var references = (res.body.existing_reports || []).map(function (item) {
              return item.reference_code + " — " + item.name;
            }).join("\n");
            var message = "Similar active reports were found:" + (references ? "\n" + references : "")
              + "\n\nReview these reports. Continue only if this is a genuinely separate incident.";
            if (!window.confirm(message)) throw new Error("Review the similar reports, then edit your report if needed.");
            data.set("confirm_similar", "1");
            return submitWithDuplicateReview(csrfRefreshAttempted);
          }
          if (res.status !== 401 && !res.body.ok) {
            throw new Error(res.body.error || "The request could not be completed.");
          }
          return res;
        });
      }
      submitWithDuplicateReview(false)
        .then(function (res) {
          if (res.status === 401) {
            var endpoint = form.dataset.endpoint || form.getAttribute("action") || "";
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
          if (form.hasAttribute("data-protect-unsaved")) markProtectedFormSaved(form);
          toast(res.body.message || "Saved.", "ok");
          if (form.dataset.reset !== "no") form.reset();
          clearFormPreviews(form);
          document.querySelectorAll(".preview").forEach(function (p) { p.hidden = true; });
          if (res.body.profile_picture_url) {
            document.querySelectorAll("img[data-account-avatar]").forEach(function (image) {
              var url = new URL(res.body.profile_picture_url, window.location.origin);
              url.searchParams.set("v", String(Date.now()));
              image.src = url.toString();
              image.hidden = false;
            });
          }
          var go = res.body.redirect || form.dataset.redirect;
          if (go) setTimeout(function () { window.location.href = go; }, 700);
          else if (form.dataset.reload === "yes") setTimeout(function () { window.location.reload(); }, 700);
        })
        .catch(function (err) {
          var slotMessage = form.matches("[data-slot-picker]")
            ? form.querySelector("[data-slot-message]")
            : null;
          var loginInline = form.matches("#loginForm")
            ? document.getElementById("loginError")
            : null;
          if (loginInline) {
            loginInline.textContent = err.message || "Sign-in could not be completed.";
            loginInline.hidden = false;
          } else if (slotMessage) {
            slotMessage.textContent = err.message || "The appointment could not be saved. Check availability and try again.";
            slotMessage.hidden = false;
            slotMessage.className = "alert alert-warn mt";
            slotMessage.setAttribute("role", "alert");
          } else {
            toast(err.message || "Network problem. Try again.", "bad");
          }
        })
        .finally(function () { delete form.dataset.submitting; if (button) { button.disabled = false; button.innerHTML = label; } });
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
      var promptValue = "";
      if (el.dataset.prompt) {
        promptValue = window.prompt(el.dataset.prompt, el.dataset.promptDefault || "");
        if (promptValue === null) return;
        if (String(promptValue).trim().length < 5 && el.dataset.promptOptional !== "true") {
          toast("Enter at least 5 characters.", "bad");
          return;
        }
      }
      if (protectedForm) protectedForm.dataset.discardConfirmed = "true";
      var payload = JSON.parse(el.dataset.payload || "{}");
      if (el.dataset.prompt && promptValue !== "") {
        payload.reason = String(promptValue).trim();
        payload.information_request = String(promptValue).trim();
        if (["receive", "transfer_receive"].indexOf(payload.action) !== -1) {
          payload.remarks = String(promptValue).trim();
        }
      }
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
        .then(function (r) {
          return r.json().catch(function () {
            throw new Error(r.status === 401
              ? "Your session has expired. Sign in again."
              : "The server returned an invalid response.");
          }).then(function (body) {
            if (r.status === 401) throw new Error(body.error || "Your session has expired. Sign in again.");
            if (r.status === 403) throw new Error(body.error || "You are not authorized to perform this action.");
            if (!r.ok && body.error) throw new Error(body.error);
            return body;
          });
        })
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
    var pendingRoutes = new Set((Array.isArray(body.pending_routes) ? body.pending_routes : []).map(function (route) {
      return normalizeRoutePath(route);
    }));
    document.querySelectorAll("[data-route-notification-dot]").forEach(function (dot) {
      var route = dot.dataset.notificationRoute || "";
      var normalizedRoute = normalizeRoutePath(route);
      var shouldShow = routes.has(normalizedRoute) || pendingRoutes.has(normalizedRoute);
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
