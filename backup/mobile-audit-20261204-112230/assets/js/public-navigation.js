(function () {
  "use strict";

  var nav = document.querySelector(".public-nav");
  if (!nav) return;

  var toggle = nav.querySelector(".nav-toggle");
  var menu = nav.querySelector("#public-nav-links");
  if (!toggle || !menu) return;

  function setOpen(open, restoreFocus) {
    nav.classList.toggle("menu-open", open);
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
    toggle.setAttribute("aria-label", open ? "Close navigation menu" : "Open navigation menu");
    if (!open && restoreFocus) toggle.focus();
  }

  toggle.addEventListener("click", function () {
    setOpen(toggle.getAttribute("aria-expanded") !== "true", false);
  });

  menu.querySelectorAll("a").forEach(function (link) {
    link.addEventListener("click", function () {
      setOpen(false, false);
    });
  });

  document.addEventListener("click", function (event) {
    if (toggle.getAttribute("aria-expanded") === "true" && !nav.contains(event.target)) {
      setOpen(false, false);
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && toggle.getAttribute("aria-expanded") === "true") {
      setOpen(false, true);
    }
  });

  function syncActiveLink() {
    var activeHash = window.location.hash;
    menu.querySelectorAll('.links a[href^="#"]').forEach(function (link) {
      if (link.getAttribute("href") === activeHash && activeHash) {
        link.setAttribute("aria-current", "location");
      } else {
        link.removeAttribute("aria-current");
      }
    });
    var home = menu.querySelector('.links a[href$="/index.php"]');
    if (home) {
      if (!activeHash || activeHash === "#") home.setAttribute("aria-current", "page");
      else home.removeAttribute("aria-current");
    }
  }

  window.addEventListener("hashchange", syncActiveLink);
  syncActiveLink();
}());
