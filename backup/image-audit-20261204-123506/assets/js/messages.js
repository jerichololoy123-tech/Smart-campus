(function () {
  "use strict";

  var app = document.getElementById("messagingApp");
  if (!app) return;
  if (app.dataset.messagingInitialized === "1") return;
  app.dataset.messagingInitialized = "1";

  var list = document.getElementById("conversationList");
  var search = document.getElementById("conversationSearch");
  var messages = document.getElementById("chatMessages");
  var form = document.getElementById("messageForm");
  var input = document.getElementById("messageInput");
  var attachmentInput = document.getElementById("messageAttachment");
  var attachmentName = document.getElementById("messageAttachmentName");
  var clearAttachment = document.getElementById("clearMessageAttachment");
  var sendButton = form.querySelector('button[type="submit"]');
  var currentUserId = Number(app.dataset.userId);
  var pageChannel = app.dataset.channel;
  var selected = Number(app.dataset.conversationId) || 0;
  var archivedView = false;
  var activeFilter = "all";
  var startFound = Number(app.dataset.foundReportId) || 0;
  var startMatch = Number(app.dataset.matchId) || 0;
  var startLost = Number(app.dataset.lostReportId) || 0;
  var startMessageDraft = app.dataset.messageDraft || "";
  var startRecipient = Number(app.dataset.recipientUserId) || 0;
  var startType = app.dataset.startType || "";
  var startCaseType = app.dataset.caseType || "";
  var startCaseId = Number(app.dataset.caseId) || 0;
  var currentItems = [];
  var activeConversationDetails = null;
  var pollTimer = null;
  var errorCount = 0;
  var searchTimer = null;
  var peopleTimer = null;
  var peopleRequest = 0;
  var conversationRequest = 0;
  var conversationSummaryRequest = 0;
  var directoryRequest = 0;
  var lastAcknowledgedRange = "";
  var directoryPage = 1;
  var directoryTotalPages = 0;
  var officeContacts = [];
  var officeDirectoryLoaded = false;
  var officeDirectoryRequest = 0;
  var activeRequest = 0;
  var messageLoadController = null;
  var messageLoadTimeoutMs = 15000;
  var muted = false;
  var pinned = false;
  var archived = false;
  var staffInbox = pageChannel !== "student";
  var dialog = document.getElementById("newConversationDialog");
  var assigneeOptionsByOffice = {};
  var assigneeRequestsByOffice = {};
  var assignmentHistoryRequest = 0;
  var pendingSendRequestId = null;
  var pendingConversationRequestId = null;
  var pendingConversationSignature = "";
  var cachedMessages = [];
  var cachedConversationId = 0;
  var historyHasMore = false;
  var historyLoading = false;

  function newRequestId() {
    if (typeof crypto.randomUUID === "function") return crypto.randomUUID();
    return ([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g, function(c) {
      return (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16);
    });
  }

  function node(tag, className, text) {
    var element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined && text !== null) element.textContent = String(text);
    return element;
  }

  function openSupportComposer(conversationType) {
    if (!dialog) {
      notifyError("The new-message form is unavailable.");
      return;
    }
    var typeSelect = document.getElementById("newConversationType");
    typeSelect.value = conversationType;
    typeSelect.dispatchEvent(new Event("change"));
    if (typeof dialog.showModal === "function") dialog.showModal();
    else dialog.setAttribute("open", "");
    document.getElementById("newInitialMessage").focus();
  }

  function initials(name) {
    return String(name || "?").trim().split(/\s+/).slice(0, 2).map(function (part) {
      return part.charAt(0);
    }).join("").toUpperCase() || "?";
  }

  function roleLabel(role) {
    return ({
      student: "Student",
      staff: "Staff A · Lost & Found",
      security: "Campus Security",
      admin: "Administrator"
    })[role] || "Campus account";
  }

  function notifyError(message) {
    if (typeof window.toast === "function") window.toast(message, "bad");
  }

  function portalApiUrl(url) {
    var requestUrl = new URL(url, window.location.href);
    var apiPrefix = new URL(window.APP_URL + "/api/", window.location.origin).pathname;
    if (requestUrl.origin === window.location.origin
        && requestUrl.pathname.indexOf(apiPrefix) === 0
        && !requestUrl.searchParams.has("portal")
        && ["student", "staff", "security", "admin"].indexOf(window.PORTAL_CONTEXT) !== -1) {
      requestUrl.searchParams.set("portal", window.PORTAL_CONTEXT);
    }
    return requestUrl.toString();
  }

  function request(url, options) {
    return fetch(portalApiUrl(url), Object.assign({ credentials: "same-origin" }, options || {}))
      .then(function (response) {
        return response.json().catch(function (error) {
          if (error && error.name === "AbortError") throw error;
          return {};
        }).then(function (body) {
          if (!body || typeof body !== "object") body = {};
          if (response.status === 401) {
            var returnUrl = window.location.pathname + window.location.search;
            window.location.assign(window.APP_URL + "/login.php?expired=1&portal="
              + encodeURIComponent(window.PORTAL_CONTEXT) + "&return="
              + encodeURIComponent(returnUrl));
            throw new Error("Your session expired. Sign in again to continue.");
          }
          if (!response.ok || !body.ok) {
            throw new Error(body.error || "The messaging request failed (HTTP "
              + response.status + ").");
          }
          return body;
        });
      });
  }

  function jsonRequest(url, method, data) {
    return request(url, {
      method: method,
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(Object.assign({ csrf_token: window.CSRF }, data || {}))
    });
  }

  function avatar(target, name, userId, conversationId, large, contactScope, hasPicture) {
    target.replaceChildren();
    target.classList.add("chat-avatar");
    if (large) target.classList.add("chat-avatar-large");
    target.setAttribute("aria-hidden", "true");
    target.appendChild(node("span", "chat-avatar-initials", initials(name)));
    var isContact = typeof contactScope === "string" && contactScope !== "";
    if (!userId || (!conversationId && !isContact) || (isContact && !hasPicture)) return;

    var image = document.createElement("img");
    image.className = "chat-avatar-image";
    image.alt = "";
    image.src = window.APP_URL + "/api/files/message-avatar.php?user_id="
      + encodeURIComponent(userId) + (isContact
        ? "&scope=" + encodeURIComponent(contactScope)
        : "&conversation_id=" + encodeURIComponent(conversationId))
      + "&portal=" + encodeURIComponent(window.PORTAL_CONTEXT);
    image.addEventListener("error", function () { image.remove(); });
    target.appendChild(image);
  }

  function parseDate(value) {
    var date = new Date(String(value || "").replace(" ", "T"));
    return Number.isNaN(date.getTime()) ? null : date;
  }

  function dateKey(value) {
    var date = parseDate(value);
    if (!date) return "";
    return date.getFullYear() + "-" + date.getMonth() + "-" + date.getDate();
  }

  function formatTime(value) {
    var date = parseDate(value);
    return date
      ? new Intl.DateTimeFormat(undefined, { hour: "numeric", minute: "2-digit" }).format(date)
      : String(value || "");
  }

  function formatListTime(value) {
    var date = parseDate(value);
    if (!date) return "";
    var now = new Date();
    var midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    var messageDay = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
    var days = Math.round((midnight - messageDay) / 86400000);
    if (days === 0) return formatTime(value);
    if (days === 1) return "Yesterday";
    if (days < 7 && days > 0) {
      return new Intl.DateTimeFormat(undefined, { weekday: "short" }).format(date);
    }
    return new Intl.DateTimeFormat(undefined, { month: "short", day: "numeric" }).format(date);
  }

  function formatDateSeparator(value) {
    var date = parseDate(value);
    if (!date) return String(value || "");
    var now = new Date();
    var midnight = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    var messageDay = new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
    var days = Math.round((midnight - messageDay) / 86400000);
    if (days === 0) return "Today";
    if (days === 1) return "Yesterday";
    return new Intl.DateTimeFormat(undefined, {
      month: "long",
      day: "numeric",
      year: date.getFullYear() === now.getFullYear() ? undefined : "numeric"
    }).format(date);
  }

  function conversationLabel(conversation) {
    if (conversation.conversation_type === "OFFICE_A") {
      return staffInbox ? (conversation.peer_name || conversation.subject) : "Staff A · Lost & Found";
    }
    if (conversation.conversation_type === "OFFICE_B") {
      return staffInbox ? (conversation.peer_name || conversation.subject) : "Campus Security";
    }
    if (conversation.conversation_type === "ADMIN_SUPPORT") {
      return staffInbox ? (conversation.peer_name || conversation.subject) : "Admin Support";
    }
    return conversation.peer_name || conversation.subject || "Campus conversation";
  }

  function conversationSubtitle(conversation) {
    if (conversation.conversation_type === "STUDENT") return "Student conversation";
    if (conversation.conversation_type === "OFFICE_COORDINATION") {
      return roleLabel(conversation.peer_role || "") + " · Office coordination";
    }
    if (staffInbox && conversation.peer_student_id) {
      return "Student · " + (conversation.category || "Support");
    }
    if (conversation.conversation_type === "OFFICE_A") return "Staff A · Lost & Found support";
    if (conversation.conversation_type === "OFFICE_B") return "Campus Security support";
    return "Campus support";
  }

  function conversationAvatarUser(conversation) {
    if (conversation.conversation_type === "STUDENT"
        || conversation.conversation_type === "OFFICE_COORDINATION") {
      return conversation.peer_user_id;
    }
    return staffInbox && conversation.peer_student_id ? conversation.peer_user_id : null;
  }

  function matchesFilter(conversation) {
    if (activeFilter === "unread") return Number(conversation.unread_count) > 0;
    if (activeFilter === "students") {
      return staffInbox
        ? Number(conversation.peer_student_id) > 0 || conversation.peer_role === "student"
        : conversation.conversation_type === "STUDENT";
    }
    if (activeFilter === "offices") return conversation.conversation_type !== "STUDENT";
    if (activeFilter === "office_a") return conversation.conversation_type === "OFFICE_A";
    if (activeFilter === "office_b") return conversation.conversation_type === "OFFICE_B";
    if (activeFilter === "admin_support") return conversation.conversation_type === "ADMIN_SUPPORT";
    if (activeFilter === "staff") {
      return staffInbox && conversation.conversation_type === "OFFICE_COORDINATION"
        && conversation.peer_role === "staff";
    }
    if (activeFilter === "security") {
      return staffInbox && conversation.conversation_type === "OFFICE_COORDINATION"
        && conversation.peer_role === "security";
    }
    if (!staffInbox) return true;
    if (activeFilter === "new") {
      return conversation.status === "OPEN" && Number(conversation.unread_count) > 0;
    }
    if (activeFilter === "unassigned") return !conversation.assigned_to_user_id;
    if (activeFilter === "mine") return Number(conversation.assigned_to_user_id) === currentUserId;
    if (activeFilter === "pending") return conversation.status === "PENDING";
    if (activeFilter === "resolved") return conversation.status === "RESOLVED";
    if (activeFilter === "escalated") return conversation.status === "ESCALATED";
    return true;
  }

  function setListState(message, isError) {
    list.replaceChildren(node("p", "chat-list-state" + (isError ? " is-error" : ""), message));
    if (isError) {
      var retry = node("button", "btn btn-outline btn-sm", "Try again");
      retry.type = "button";
      retry.addEventListener("click", function () {
        refreshActiveList().catch(function (error) {
          setListState(error.message || "Unable to load messages.", true);
        });
      });
      list.appendChild(retry);
    }
  }

  function renderConversationList() {
    var visible = currentItems.filter(matchesFilter);
    var isOfficeDirectory = pageChannel === "student"
      && ["offices", "office_a", "office_b", "admin_support"].indexOf(activeFilter) !== -1;
    var officeDirectory = isOfficeDirectory
      ? officeContacts.filter(function (contact) {
          if (activeFilter !== "offices"
              && contact.conversation_type !== ({
                office_a: "OFFICE_A",
                office_b: "OFFICE_B",
                admin_support: "ADMIN_SUPPORT"
              })[activeFilter]) return false;
          var query = search.value.trim().toLowerCase();
          return !query || (contact.display_name + " " + contact.description).toLowerCase().indexOf(query) !== -1;
        })
      : [];
    list.replaceChildren();
    list.setAttribute("aria-busy", "false");
    if (!visible.length && !officeDirectory.length) {
      var text = search.value.trim().length >= 2
        ? "No matching conversations found."
        : (activeFilter === "unread" ? "You're all caught up."
          : (activeFilter === "archived" ? "No archived conversations." : "Your messages will appear here."));
      if (currentItems.length && activeFilter !== "all" && activeFilter !== "archived"
          && search.value.trim().length < 2) {
        text = "No conversations match this filter.";
      }
      if (isOfficeDirectory && officeDirectoryLoaded && !officeContacts.some(function (contact) {
        return contact.available;
      })) {
        text = "No campus support inbox is currently available.";
      }
      var state = node("div", "chat-list-empty", "");
      state.appendChild(node("span", "chat-list-empty-icon", "✉"));
      state.appendChild(node("strong", "", text));
      if (!currentItems.length && activeFilter === "all" && search.value.trim().length < 2) {
        state.appendChild(node("span", "tiny muted",
          "Start a conversation with a student or contact a campus office."));
      }
      list.appendChild(state);
    }

    officeDirectory.forEach(function (contact) {
      var row = node("article", "chat-directory-contact", "");
      var personAvatar = node("span", "chat-avatar", "");
      personAvatar.setAttribute("aria-hidden", "true");
      personAvatar.appendChild(node("span", "chat-avatar-initials", ({
        OFFICE_A: "OA",
        OFFICE_B: "OB",
        ADMIN_SUPPORT: "AS"
      })[contact.conversation_type] || "SC"));
      row.appendChild(personAvatar);

      var copy = node("span", "chat-conversation-copy", "");
      copy.appendChild(node("strong", "chat-directory-name", contact.display_name));
      copy.appendChild(node("span", "chat-conversation-subtitle", contact.description));
      row.appendChild(copy);

      var button = node("button", "btn btn-outline btn-sm chat-directory-message",
        contact.available ? "Message" : "Unavailable");
      button.type = "button";
      button.disabled = !contact.available;
      button.setAttribute("aria-label", contact.available
        ? "Message " + contact.display_name
        : contact.display_name + " is unavailable");
      if (contact.available) {
        button.addEventListener("click", function () {
          openSupportComposer(contact.conversation_type);
        });
      }
      row.appendChild(button);
      list.appendChild(row);
    });

    visible.forEach(function (conversation) {
      var conversationId = Number(conversation.conversation_id);
      var item = node("button",
        "chat-conversation" + (conversationId === selected ? " active" : ""), "");
      item.type = "button";
      item.setAttribute("aria-current", conversationId === selected ? "true" : "false");
      var conversationAvatarNode = node("span", "chat-avatar", "");
      avatar(conversationAvatarNode, conversationLabel(conversation), conversationAvatarUser(conversation),
        conversationId, false);
      item.appendChild(conversationAvatarNode);
      item.classList.add("chat-conversation-item");

      var copy = node("span", "chat-conversation-copy", "");
      var title = node("span", "chat-conversation-title", "");
      title.appendChild(node("strong", "", conversationLabel(conversation)));
      title.appendChild(node("time", "chat-conversation-time",
        formatListTime(conversation.last_message_at || conversation.updated_at)));
      copy.appendChild(title);
      copy.appendChild(node("span", "chat-conversation-subtitle", conversationSubtitle(conversation)));
      copy.appendChild(node("span", "chat-conversation-preview",
        conversation.last_message || conversation.subject || "No messages yet"));
      var metadata = [];
      if (staffInbox && conversation.assigned_to_name) metadata.push("Assigned: " + conversation.assigned_to_name);
      if (staffInbox && conversation.priority && conversation.priority !== "LOW") metadata.push(conversation.priority);
      if (!metadata.length && conversation.status && conversation.status !== "OPEN") metadata.push(conversation.status);
      if (metadata.length) copy.appendChild(node("span", "chat-conversation-meta", metadata.join(" · ")));
      item.appendChild(copy);
      if (Number(conversation.unread_count) > 0) {
        item.appendChild(node("span", "chat-unread-count",
          Number(conversation.unread_count) > 99 ? "99+" : conversation.unread_count));
      }
      item.addEventListener("click", function () { openConversation(conversationId); });
      list.appendChild(item);
    });
  }

  function refreshConversations() {
    var requestNumber = ++conversationRequest;
    var query = search.value.trim();
    var params = new URLSearchParams();
    if (archivedView) params.set("archived", "1");
    if (query.length >= 2) params.set("q", query.slice(0, 80));
    list.setAttribute("aria-busy", "true");
    var url = window.APP_URL + "/api/chat/conversations.php";
    if (params.toString()) url += "?" + params.toString();
    return request(url).then(function (body) {
      if (requestNumber !== conversationRequest
          || (pageChannel === "student" && activeFilter === "students")) return;
      currentItems = body.conversations || [];
      var activeItem = currentItems.find(function (item) {
        return Number(item.conversation_id) === selected;
      });
      if (activeItem) activeConversationDetails = activeItem;
      updateUnread();
      renderConversationList();
      errorCount = 0;
    });
  }

  function renderStudentDirectory(people) {
    list.replaceChildren();
    list.setAttribute("aria-busy", "false");
    if (!people.length) {
      var empty = node("div", "chat-list-empty", "");
      empty.appendChild(node("span", "chat-list-empty-icon", "⌕"));
      empty.appendChild(node("strong", "",
        search.value.trim().length >= 2
          ? "No eligible students match that search."
          : "No other eligible students are available yet."));
      list.appendChild(empty);
      return;
    }

    people.forEach(function (person) {
      var row = node("article", "chat-directory-contact", "");
      var personAvatar = node("span", "chat-avatar", "");
      avatar(personAvatar, person.display_name, Number(person.user_id), null, false,
        "directory", Boolean(Number(person.has_picture)));
      row.appendChild(personAvatar);

      var copy = node("span", "chat-conversation-copy", "");
      copy.appendChild(node("strong", "chat-directory-name", person.display_name));
      var details = ["Student", person.program, person.year_level ? "Year " + person.year_level : ""]
        .filter(Boolean).join(" · ");
      copy.appendChild(node("span", "chat-conversation-subtitle", details));
      row.appendChild(copy);

      var button = node("button", "btn btn-outline btn-sm chat-directory-message", "Message");
      button.type = "button";
      button.setAttribute("aria-label", "Message " + person.display_name);
      button.addEventListener("click", function () {
        button.disabled = true;
        startConversation({
          action: "start",
          conversation_type: "STUDENT",
          recipient_user_id: Number(person.user_id)
        }).catch(function (error) {
          notifyError(error.message);
          button.disabled = false;
        });
      });
      row.appendChild(button);
      list.appendChild(row);
    });

    if (directoryTotalPages > 1) {
      var pagination = node("nav", "chat-directory-pagination", "");
      pagination.setAttribute("aria-label", "Student directory pages");
      var previous = node("button", "btn btn-outline btn-sm", "Previous");
      previous.type = "button";
      previous.disabled = directoryPage <= 1;
      previous.addEventListener("click", function () {
        refreshStudentDirectory(directoryPage - 1).catch(function (error) {
          setListState(error.message || "Unable to load students.", true);
        });
      });
      var pageStatus = node("span", "tiny muted",
        "Page " + directoryPage + " of " + directoryTotalPages);
      var next = node("button", "btn btn-outline btn-sm", "Next");
      next.type = "button";
      next.disabled = directoryPage >= directoryTotalPages;
      next.addEventListener("click", function () {
        refreshStudentDirectory(directoryPage + 1).catch(function (error) {
          setListState(error.message || "Unable to load students.", true);
        });
      });
      pagination.append(previous, pageStatus, next);
      list.appendChild(pagination);
    }
  }

  function refreshStudentDirectory(page) {
    var query = search.value.trim();
    if (query.length === 1) {
      directoryRequest += 1;
      list.replaceChildren(node("p", "chat-list-state", "Type at least two characters to search students."));
      list.setAttribute("aria-busy", "false");
      return Promise.resolve();
    }
    var requestNumber = ++directoryRequest;
    directoryPage = page || 1;
    var params = new URLSearchParams({
      scope: pageChannel === "student" ? "directory" : "student_directory",
      page: String(directoryPage)
    });
    if (query.length >= 2) params.set("q", query.slice(0, 80));
    list.setAttribute("aria-busy", "true");
    return request(window.APP_URL + "/api/chat/people.php?" + params.toString()).then(function (body) {
      if (requestNumber !== directoryRequest
          || activeFilter !== "students"
          || pageChannel !== "student") return;
      directoryPage = Number(body.page) || 1;
      directoryTotalPages = Number(body.total_pages) || 0;
      renderStudentDirectory(body.people || []);
      errorCount = 0;
    });
  }

  function renderStaffDirectory(people) {
    list.replaceChildren();
    list.setAttribute("aria-busy", "false");
    if (!people.length) {
      var empty = node("div", "chat-list-empty", "");
      empty.appendChild(node("span", "chat-list-empty-icon", "⌕"));
      empty.appendChild(node("strong", "",
        search.value.trim().length >= 2
          ? "No authorized staff match that search."
          : "No other active staff accounts are available."));
      list.appendChild(empty);
      return;
    }

    people.forEach(function (person) {
      var row = node("article", "chat-directory-contact", "");
      var personAvatar = node("span", "chat-avatar", "");
      avatar(personAvatar, person.display_name, Number(person.user_id), null, false,
        "internal", Boolean(Number(person.has_picture)));
      row.appendChild(personAvatar);

      var copy = node("span", "chat-conversation-copy", "");
      copy.appendChild(node("strong", "chat-directory-name", person.display_name));
      copy.appendChild(node("span", "chat-conversation-subtitle", roleLabel(person.role_name)));
      row.appendChild(copy);

      var button = node("button", "btn btn-outline btn-sm chat-directory-message", "Message");
      button.type = "button";
      button.setAttribute("aria-label", "Message " + person.display_name);
      button.addEventListener("click", function () {
        button.disabled = true;
        startConversation({
          action: "start",
          conversation_type: "OFFICE_COORDINATION",
          recipient_user_id: Number(person.user_id)
        }).catch(function (error) {
          notifyError(error.message);
          button.disabled = false;
        });
      });
      row.appendChild(button);
      list.appendChild(row);
    });

    if (directoryTotalPages > 1) {
      var pagination = node("nav", "chat-directory-pagination", "");
      pagination.setAttribute("aria-label", "Staff directory pages");
      var previous = node("button", "btn btn-outline btn-sm", "Previous");
      previous.type = "button";
      previous.disabled = directoryPage <= 1;
      previous.addEventListener("click", function () {
        refreshStaffDirectory(directoryPage - 1).catch(function (error) {
          setListState(error.message || "Unable to load staff.", true);
        });
      });
      var pageStatus = node("span", "tiny muted",
        "Page " + directoryPage + " of " + directoryTotalPages);
      var next = node("button", "btn btn-outline btn-sm", "Next");
      next.type = "button";
      next.disabled = directoryPage >= directoryTotalPages;
      next.addEventListener("click", function () {
        refreshStaffDirectory(directoryPage + 1).catch(function (error) {
          setListState(error.message || "Unable to load staff.", true);
        });
      });
      pagination.append(previous, pageStatus, next);
      list.appendChild(pagination);
    }
  }

  function refreshStaffDirectory(page) {
    var query = search.value.trim();
    if (query.length === 1) {
      directoryRequest += 1;
      list.replaceChildren(node("p", "chat-list-state", "Type at least two characters to search staff."));
      list.setAttribute("aria-busy", "false");
      return Promise.resolve();
    }
    var requestNumber = ++directoryRequest;
    directoryPage = page || 1;
    var params = new URLSearchParams({
      scope: "internal_directory",
      page: String(directoryPage)
    });
    if (query.length >= 2) params.set("q", query.slice(0, 80));
    list.setAttribute("aria-busy", "true");
    return request(window.APP_URL + "/api/chat/people.php?" + params.toString()).then(function (body) {
      if (requestNumber !== directoryRequest
          || !staffInbox || activeFilter !== "staff") return;
      directoryPage = Number(body.page) || 1;
      directoryTotalPages = Number(body.total_pages) || 0;
      renderStaffDirectory(body.people || []);
      errorCount = 0;
    });
  }

  function refreshOfficeDirectory() {
    var requestNumber = ++officeDirectoryRequest;
    return request(window.APP_URL + "/api/chat/people.php?scope=offices").then(function (body) {
      if (requestNumber !== officeDirectoryRequest
          || pageChannel !== "student"
          || ["offices", "office_a", "office_b", "admin_support"].indexOf(activeFilter) === -1) return;
      officeContacts = body.offices || [];
      officeDirectoryLoaded = true;
      renderConversationList();
    });
  }

  function refreshConversationSummary() {
    var requestNumber = ++conversationSummaryRequest;
    return request(window.APP_URL + "/api/chat/conversations.php").then(function (body) {
      if (requestNumber !== conversationSummaryRequest) return;
      currentItems = body.conversations || [];
      var activeItem = currentItems.find(function (item) {
        return Number(item.conversation_id) === selected;
      });
      if (activeItem) activeConversationDetails = activeItem;
      updateUnread();
    });
  }

  function refreshActiveList(refreshUnread) {
    if (!staffInbox && activeFilter === "students") {
      var directory = refreshStudentDirectory(directoryPage);
      return refreshUnread
        ? Promise.all([directory, refreshConversationSummary()])
        : directory;
    }
    if (pageChannel === "student"
        && ["offices", "office_a", "office_b", "admin_support"].indexOf(activeFilter) !== -1) {
      return Promise.all([refreshConversations(), refreshOfficeDirectory()]);
    }
    return refreshConversations();
  }

  function updateFilterUi(filter) {
    var directoryTitles = {
      students: "Students",
      offices: "Offices",
      office_a: "Office A",
      office_b: "Office B",
      admin_support: "Admin Support",
      staff: "Staff A",
      security: "Campus Security"
    };
    var title = directoryTitles[filter];
    document.getElementById("chatListHeading").textContent =
      title || (pageChannel === "student" ? "Chats" : "Inbox");
    var searchLabel = filter === "students"
      ? "Search students by name or course"
      : (filter === "staff" ? "Search authorized staff" : "Search conversations or messages");
    search.placeholder = filter === "students"
      ? "Search students by name or course..."
      : (filter === "staff" ? "Search staff by name or office..." : "Search messages");
    document.getElementById("conversationSearchLabel").textContent = searchLabel;
    document.querySelectorAll("[data-conversation-filter]").forEach(function (button) {
      var active = button.dataset.conversationFilter === filter;
      button.classList.toggle("active", active);
      button.setAttribute("aria-pressed", String(active));
    });
  }

  function updateUnread() {
    if (archivedView) return;
    var total = currentItems.reduce(function (sum, item) {
      return sum + Number(item.unread_count || 0);
    }, 0);
    document.querySelectorAll("[data-message-unread-dot]").forEach(function (dot) {
      dot.hidden = total < 1;
    });
  }

  function setFilter(filter) {
    var directoryFilters = pageChannel === "student"
      ? ["students", "offices", "office_a", "office_b", "admin_support", "staff"]
      : [];
    var wasDirectory = directoryFilters.indexOf(activeFilter) !== -1;
    activeFilter = filter;
    archivedView = filter === "archived";
    var isDirectory = directoryFilters.indexOf(filter) !== -1;
    if (wasDirectory !== isDirectory) search.value = "";
    if (isDirectory) directoryPage = 1;
    updateFilterUi(filter);
    conversationRequest += 1;
    conversationSummaryRequest += 1;
    directoryRequest += 1;
    return refreshActiveList().catch(function (error) {
      setListState(error.message || "Unable to load messages.", true);
    });
  }

  function renderCase(conversation) {
    var panel = document.getElementById("messageCasePanel");
    panel.replaceChildren();
    if (!conversation.case) {
      panel.hidden = true;
      return;
    }
    var details = conversation.case;
    if (details.photo_url) {
      var photo = node("img", "message-case-photo", "");
      photo.src = details.photo_url;
      photo.alt = "Shared photo of " + (details.name || "the reported item");
      panel.appendChild(photo);
    }
    var copy = node("div", "message-case-copy", "");
    copy.appendChild(node("strong", "", "Linked case · " + (details.case_id || "Case")));
    copy.appendChild(node("span", "", (details.reference_code || "") + " · "
      + (details.name || "Lost & Found case") + " · " + (details.status || "")));
    panel.appendChild(copy);
    var caseUrl = "";
    if (details.case_type === "CLAIM" && details.claim_id) {
      if (pageChannel === "security") {
        caseUrl = window.APP_URL + "/staff/claim-details.php?claim_id="
          + encodeURIComponent(details.claim_id);
      } else if (pageChannel === "staff" || pageChannel === "admin") {
        caseUrl = window.APP_URL + "/admin/claims.php?q=" + encodeURIComponent(details.claim_id)
          + "&status=ALL&portal=" + encodeURIComponent(window.PORTAL_CONTEXT);
      } else if (pageChannel === "student") {
        caseUrl = window.APP_URL + "/student/my-claims.php#claim-" + encodeURIComponent(details.claim_id);
      }
    } else if (details.case_type === "FOUND_REPORT" && details.case_id) {
      caseUrl = pageChannel === "student"
        ? window.APP_URL + "/student/item.php?found=" + encodeURIComponent(details.case_id)
        : window.APP_URL + "/admin/reports.php?type=FOUND&q="
          + encodeURIComponent(details.reference_code || "");
    } else if (details.case_type === "LOST_REPORT" && details.case_id) {
      caseUrl = pageChannel === "student"
        ? window.APP_URL + "/student/lost-item.php?id=" + encodeURIComponent(details.case_id)
        : window.APP_URL + "/admin/reports.php?type=LOST&q="
          + encodeURIComponent(details.reference_code || "");
    }
    if (caseUrl) {
      var link = node("a", "tiny", "View item report");
      link.href = caseUrl;
      panel.appendChild(link);
    }
    panel.hidden = false;
  }

  function renderNotes(notes) {
    var target = document.getElementById("internalNotes");
    target.replaceChildren();
    if (!notes || !notes.length) {
      target.appendChild(node("p", "tiny muted", "No internal notes."));
      return;
    }
    notes.forEach(function (note) {
      var row = node("article", "message-internal-note", "");
      row.appendChild(node("strong", "", note.author_name));
      row.appendChild(node("p", "", note.note_body));
      row.appendChild(node("time", "tiny muted", formatTime(note.created_at)));
      target.appendChild(row);
    });
  }

  function applyAssigneeOptions(officeKey, assignedId, assignedName) {
    var select = document.getElementById("conversationAssignee");
    var options = assigneeOptionsByOffice[officeKey] || [];
    select.replaceChildren(node("option", "", "Unassigned"));
    select.options[0].value = "";
    var currentId = Number(assignedId) || 0;
    var currentIsListed = options.some(function (person) {
      return Number(person.user_id) === currentId;
    });
    if (currentId && !currentIsListed) {
      var unavailable = node("option", "", (assignedName || "Current assignee") + " (no longer eligible)");
      unavailable.value = String(currentId);
      unavailable.disabled = true;
      select.appendChild(unavailable);
    }
    options.forEach(function (person) {
      var option = node("option", "", person.display_name + " · " + roleLabel(person.role_name));
      option.value = String(person.user_id);
      select.appendChild(option);
    });
    select.value = currentId ? String(currentId) : "";
    select.disabled = false;
  }

  function loadAssignees(officeKey, assignedId, assignedName) {
    if (Object.prototype.hasOwnProperty.call(assigneeOptionsByOffice, officeKey)) {
      applyAssigneeOptions(officeKey, assignedId, assignedName);
      return;
    }
    if (assigneeRequestsByOffice[officeKey]) return;
    var conversationId = selected;
    var task = jsonRequest(window.APP_URL + "/api/chat/manage.php", "POST", {
      conversation_id: conversationId,
      action: "assignees"
    }).then(function (body) {
      assigneeOptionsByOffice[officeKey] = body.assignees || [];
      if (conversationId === selected && activeConversationDetails
          && activeConversationDetails.office_key === officeKey) {
        applyAssigneeOptions(officeKey, activeConversationDetails.assigned_to_user_id,
          activeConversationDetails.assigned_to_name);
      }
    }).catch(function (error) {
      notifyError(error.message);
    }).then(function () {
      delete assigneeRequestsByOffice[officeKey];
    });
    assigneeRequestsByOffice[officeKey] = task;
  }

  function renderAssignmentHistory(history) {
    var target = document.getElementById("assignmentHistory");
    target.replaceChildren();
    (history || []).forEach(function (entry) {
      var row = node("div", "message-assignment-event", "");
      var detail = entry.event_detail || "Assignment updated";
      if (detail.indexOf("previous=") === 0) {
        var previousId = (detail.match(/previous=([^;]+)/) || [])[1];
        var assignedId = (detail.match(/assigned=([^;]+)/) || [])[1];
        var previousName = entry.previous_assignee_name
          || (previousId === "none" ? "Unassigned" : "Former assignee");
        var assignedName = entry.assigned_name
          || (assignedId === "none" ? "Unassigned" : "Former assignee");
        detail = "Assignment changed: " + previousName + " → " + assignedName;
      }
      row.appendChild(node("span", "", entry.actor_name + " · " + detail));
      row.appendChild(node("time", "", formatTime(entry.created_at)));
      target.appendChild(row);
    });
  }

  function messageAttachment(attachment) {
    var wrapper = node("div", "message-attachment-wrap", "");
    var url = window.APP_URL + "/api/files/message-attachment.php?attachment_id="
      + encodeURIComponent(attachment.attachment_id) + "&portal="
      + encodeURIComponent(window.PORTAL_CONTEXT);
    if (String(attachment.mime_type || "").indexOf("image/") === 0) {
      var image = document.createElement("img");
      image.className = "message-attachment-preview";
      image.alt = "Image attachment: " + attachment.original_name;
      image.loading = "lazy";
      image.src = url + "&inline=1";
      image.addEventListener("error", function () { image.remove(); });
      wrapper.appendChild(image);
    }
    var link = node("a", "message-attachment", "");
    var originalName = String(attachment.original_name || "Attachment");
    var extension = originalName.indexOf(".") >= 0
      ? originalName.split(".").pop().slice(0, 5).toUpperCase()
      : (attachment.mime_type === "application/pdf" ? "PDF"
        : (String(attachment.mime_type || "").indexOf("image/") === 0 ? "IMAGE" : "FILE"));
    link.dataset.fileType = extension || "FILE";
    var fileDetails = node("span", "message-attachment-details", "");
    fileDetails.appendChild(node("strong", "message-attachment-name-text", originalName));
    var size = Number(attachment.size_bytes || 0);
    var sizeLabel = size >= 1048576 ? (size / 1048576).toFixed(1) + " MB"
      : (size >= 1024 ? Math.round(size / 1024) + " KB" : (size ? size + " B" : ""));
    var fileMeta = [extension || "FILE", sizeLabel].filter(Boolean).join(" · ");
    fileDetails.appendChild(node("small", "message-attachment-meta", fileMeta));
    link.appendChild(fileDetails);
    link.href = url;
    link.setAttribute("download", originalName);
    wrapper.appendChild(link);
    return wrapper;
  }

  function editOwnMessage(message, bubble) {
    var editor = document.createElement("textarea");
    editor.maxLength = 2000;
    editor.setAttribute("aria-label", "Edit your message");
    editor.value = message.message_body;
    var actions = node("div", "message-edit-actions", "");
    var save = node("button", "btn btn-primary btn-sm", "Save");
    save.type = "button";
    var cancel = node("button", "btn btn-outline btn-sm", "Cancel");
    cancel.type = "button";
    actions.append(save, cancel);
    var form = node("div", "message-edit-form", "");
    var saving = false;
    form.append(editor, actions);
    bubble.replaceChildren(form);
    editor.focus();
    cancel.addEventListener("click", function () {
      app.dataset.messageSignature = "";
      loadMessages().catch(function (error) { notifyError(error.message); });
    });
    save.addEventListener("click", function () {
      if (saving) return;
      var body = editor.value.trim();
      if (!body || body.length > 2000) {
        notifyError("Enter a message of 1 to 2,000 characters.");
        editor.focus();
        return;
      }
      saving = true;
      save.disabled = true;
      jsonRequest(window.APP_URL + "/api/chat/messages.php", "POST", {
        action: "edit",
        conversation_id: selected,
        message_id: Number(message.message_id),
        message: body
      }).then(function () {
        app.dataset.messageSignature = "";
        return loadMessages().then(function () {
          if (typeof window.toast === "function") window.toast("Message updated.", "good");
        }, function (error) {
          notifyError("Message updated, but the conversation could not refresh: " + error.message);
        });
      }, function (error) {
        notifyError(error.message);
        if (error.message === "The message edit window has expired.") {
          app.dataset.messageSignature = "";
          loadMessages().catch(function (refreshError) {
            notifyError("The message could not refresh after the edit was rejected: "
              + refreshError.message);
          });
          return;
        }
        saving = false;
        save.disabled = false;
      });
    });
  }

  function showMessageRemovalSheet(message, isOwnMessage) {
    var selectedMessage = message;
    var backdrop = node("div", "message-removal-backdrop", "");
    var sheet = node("div", "message-removal-sheet", "");
    var title = node("h3", "", "Remove message?");
    title.id = "message-removal-title";
    sheet.setAttribute("role", "dialog");
    sheet.setAttribute("aria-modal", "true");
    sheet.setAttribute("aria-labelledby", title.id);
    var list = node("div", "message-removal-options", "");
    var trigger = document.activeElement;
    var previousBodyOverflow = document.body.style.overflow;
    var closed = false;
    var submitting = false;

    function closeSheet() {
      if (closed) return;
      closed = true;
      window.removeEventListener("keydown", onKey);
      document.body.style.overflow = previousBodyOverflow;
      backdrop.remove();
      if (trigger && trigger.isConnected) trigger.focus();
      selectedMessage = null;
      trigger = null;
    }

    var closeOnBackdrop = function (event) {
      if (event.target === backdrop) closeSheet();
    };
    backdrop.addEventListener("click", closeOnBackdrop);
    backdrop.appendChild(sheet);
    document.body.appendChild(backdrop);
    document.body.style.overflow = "hidden";

    function submitRemoval(mode, button) {
      if (submitting || !selectedMessage) return;
      submitting = true;
      button.disabled = true;
      jsonRequest(window.APP_URL + "/api/chat/messages.php", "POST", {
        action: "delete",
        mode: mode,
        conversation_id: selected,
        message_id: Number(selectedMessage.message_id)
      }).then(function () {
        closeSheet();
        app.dataset.messageSignature = "";
        return loadMessages().catch(function (error) {
          notifyError("The message was removed, but the conversation could not refresh: " + error.message);
        });
      }).catch(function (error) {
        notifyError(error.message);
        if (error.message === "The message removal window has expired."
            || error.message === "Message removal for everyone is disabled.") {
          closeSheet();
          app.dataset.messageSignature = "";
          loadMessages().catch(function (refreshError) {
            notifyError("The conversation could not refresh after removal was rejected: "
              + refreshError.message);
          });
          return;
        }
        submitting = false;
        button.disabled = false;
      });
    }

    function showConfirmation(mode) {
      var everyone = mode === "for_everyone";
      var description = node("p", "message-removal-confirmation",
        everyone
          ? "All participants will see that this message was removed."
          : "This message will be hidden only for you.");
      var actions = node("div", "message-removal-confirm-actions", "");
      var confirm = node("button", "message-removal-option is-destructive",
        everyone ? "Remove for Everyone" : "Remove for You");
      confirm.type = "button";
      confirm.addEventListener("click", function () {
        submitRemoval(mode, confirm);
      });
      var cancelConfirmation = node("button", "message-removal-option message-removal-cancel", "Cancel");
      cancelConfirmation.type = "button";
      cancelConfirmation.addEventListener("click", closeSheet);
      actions.append(confirm, cancelConfirmation);
      sheet.replaceChildren(title, description, actions);
      confirm.focus();
    }

    function buildOption(label, mode, destructive, icon) {
      var button = node("button", "message-removal-option" + (destructive ? " is-destructive" : " is-secondary"), "");
      button.type = "button";
      button.setAttribute("aria-label", label);
      var content = node("span", "message-removal-option-content", "");
      content.appendChild(node("span", "message-removal-option-icon", icon || "🗑"));
      content.appendChild(node("span", "message-removal-option-label", label));
      button.appendChild(content);
      button.addEventListener("click", function () {
        showConfirmation(mode);
      });
      list.appendChild(button);
    }

    if (isOwnMessage) {
      buildOption("Remove for Everyone", "for_everyone", true, "🗑");
    }
    buildOption("Remove for You", "for_you", true, "⊘");

    var cancel = node("button", "message-removal-option message-removal-cancel", "Cancel");
    cancel.type = "button";
    cancel.addEventListener("click", closeSheet);
    sheet.appendChild(title);
    sheet.appendChild(node("p", "message-removal-confirmation",
      "Who do you want to remove this message for?"));
    sheet.appendChild(list);
    sheet.appendChild(cancel);

    var onKey = function (event) {
      if (event.key === "Escape") {
        event.preventDefault();
        closeSheet();
        return;
      }
      if (event.key === "Tab") {
        var focusable = Array.prototype.slice.call(
          sheet.querySelectorAll("button:not(:disabled)")
        );
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };
    window.addEventListener("keydown", onKey);
    requestAnimationFrame(function () {
      if (closed) return;
      sheet.classList.add("is-open");
      cancel.focus();
    });
    backdrop.setAttribute("aria-hidden", "false");
  }

  function deleteOwnMessage(message) {
    showMessageRemovalSheet(message, true);
  }

  function hideMessageForSelf(message) {
    showMessageRemovalSheet(message, false);
  }

  function currentConversation(conversation) {
    return currentItems.find(function (item) {
      return Number(item.conversation_id) === Number(conversation.conversation_id);
    }) || activeConversationDetails || conversation;
  }

  function renderMessages(body) {
    var conversation = body.conversation;
    var listItem = currentConversation(conversation);
    if (listItem.peer_name) activeConversationDetails = listItem;
    muted = Boolean(conversation.is_muted);
    pinned = Boolean(conversation.is_pinned);
    archived = Boolean(conversation.is_archived);
    var title = conversationLabel(listItem);
    document.getElementById("chatTitle").textContent = title;
    document.getElementById("chatReference").textContent =
      [conversationSubtitle(listItem), conversation.subject, conversation.status]
        .filter(Boolean).join(" · ");

    var avatarUser = conversationAvatarUser(listItem);
    avatar(document.getElementById("chatAvatar"), title, avatarUser,
      Number(conversation.conversation_id), true);
    renderCase(conversation);

    var staffToolsPanel = document.getElementById("staffTools");
    var canManage = staffInbox
      && !["STUDENT", "OFFICE_COORDINATION"].includes(conversation.conversation_type);
    staffToolsPanel.hidden = !canManage;
    document.getElementById("markUnreadConversation").hidden = false;
    document.getElementById("archiveConversation").hidden = false;
    document.getElementById("muteConversation").hidden = false;
    document.getElementById("pinConversation").hidden = false;
    document.getElementById("muteConversation").textContent = muted ? "Unmute" : "Mute";
    document.getElementById("pinConversation").textContent = pinned ? "Unpin" : "Pin";
    document.getElementById("archiveConversation").textContent = archived ? "Unarchive" : "Archive";
    document.getElementById("blockParticipant").hidden =
      pageChannel !== "student" || conversation.conversation_type !== "STUDENT";
    document.getElementById("conversationStatus").hidden = !canManage;
    document.getElementById("conversationPriority").hidden = !canManage;
    document.getElementById("conversationStatus").value = conversation.status;
    document.getElementById("conversationPriority").value = conversation.priority;
    document.getElementById("conversationSubject").value = conversation.subject || "";
    document.getElementById("conversationCategory").value = conversation.category || "GENERAL";
    if (canManage) {
      var assigneeSelect = document.getElementById("conversationAssignee");
      assigneeSelect.disabled = true;
      loadAssignees(conversation.office_key, conversation.assigned_to_user_id,
        listItem.assigned_to_name || "");
    }
    renderNotes(body.internal_notes);
    renderAssignmentHistory(body.assignment_history);
    document.getElementById("chatBack").hidden = false;
    app.classList.add("is-chat-open");

    var rows = body.messages || [];
    var signature = (body.has_more_messages ? "more:" : "end:") + rows.map(function (message) {
      return [message.message_id, message.read_at || "", message.delivered_at || "",
        message.message_body, message.edited_at || "", message.deleted_at || "",
        (message.attachments || []).length, Number(Boolean(message.can_edit)),
        Number(Boolean(message.can_delete)),
        Number(Boolean(message.can_remove_for_you))].join(":");
    }).join("|");
    if (signature === app.dataset.messageSignature) return;
    app.dataset.messageSignature = signature;
    var nearBottom = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 60;
    messages.replaceChildren();
    if (body.has_more_messages && rows.length) {
      var olderButton = node("button", "btn btn-outline btn-sm chat-load-older", "Load older messages");
      olderButton.type = "button";
      olderButton.disabled = historyLoading;
      if (historyLoading) olderButton.textContent = "Loading history…";
      olderButton.addEventListener("click", function () {
        if (!cachedMessages.length || historyLoading) return;
        historyLoading = true;
        olderButton.disabled = true;
        olderButton.textContent = "Loading history…";
        var oldHeight = messages.scrollHeight;
        var oldTop = messages.scrollTop;
        loadMessages({ beforeMessageId: Number(cachedMessages[0].message_id) })
          .then(function () {
            messages.scrollTop = oldTop + (messages.scrollHeight - oldHeight);
          }).catch(function (error) { notifyError(error.message || "Older messages could not be loaded."); })
          .finally(function () {
            historyLoading = false;
            var currentOlderButton = messages.querySelector(".chat-load-older");
            if (currentOlderButton) {
              currentOlderButton.disabled = false;
              currentOlderButton.textContent = "Load older messages";
            }
          });
      });
      messages.appendChild(olderButton);
    }
    if (!rows.length) {
      var empty = node("div", "chat-welcome chat-welcome-compact", "");
      empty.appendChild(node("p", "", "No messages yet. Start the conversation."));
      messages.appendChild(empty);
      return;
    }

    var priorDate = "";
    var priorSender = null;
    rows.forEach(function (message) {
      var messageDate = dateKey(message.sent_at);
      if (messageDate !== priorDate) {
        messages.appendChild(node("div", "chat-date-divider", formatDateSeparator(message.sent_at)));
      }
      var own = Number(message.sender_user_id) === currentUserId;
      var senderKey = message.sender_user_id === null ? "legacy" : String(message.sender_user_id);
      var grouped = senderKey === priorSender && messageDate === priorDate;
      var article = node("article", "chat-message" + (own ? " own" : " incoming")
        + (grouped ? " grouped" : ""));
      if (!own) {
        var senderAvatar = node("span", "chat-message-avatar", "");
        avatar(senderAvatar, message.sender_name, Number(message.sender_user_id),
          Number(conversation.conversation_id), false);
        article.appendChild(senderAvatar);
      }
      var content = node("div", "chat-message-content", "");
      if (!own && !grouped) {
        content.appendChild(node("strong", "chat-message-author", message.sender_name
          + (message.sender_role ? " · " + roleLabel(message.sender_role) : "")));
      }
      var deleted = Boolean(message.deleted_at);
      var bubble = node("div", "chat-message-bubble" + (deleted ? " is-deleted" : ""), "");
      if (deleted) {
        bubble.appendChild(node("p", "", "This message was removed."));
      } else {
        if (message.message_body) bubble.appendChild(node("p", "", message.message_body));
        (message.attachments || []).forEach(function (attachment) {
          bubble.appendChild(messageAttachment(attachment));
        });
        if (message.edited_at) bubble.appendChild(node("small", "message-edited-label", "Edited"));
      }
      content.appendChild(bubble);
      if (!deleted && (own || Boolean(message.can_remove_for_you))) {
        var messageMenu = node("details", "chat-message-menu", "");
        var menuTrigger = node("summary", "chat-message-menu-trigger", "⋯");
        menuTrigger.setAttribute("aria-label", "Message options");
        menuTrigger.title = "Message options";
        messageMenu.appendChild(menuTrigger);
        var actions = node("div", "chat-message-actions", "");
        if (own && message.can_edit) {
          var editButton = node("button", "", "Edit");
          editButton.type = "button";
          editButton.setAttribute("aria-label", "Edit your message");
          editButton.addEventListener("click", function () {
            editOwnMessage(message, bubble);
          });
          actions.appendChild(editButton);
        }
        if (own && message.can_delete) {
          var deleteButton = node("button", "", "Delete for Everyone");
          deleteButton.type = "button";
          deleteButton.setAttribute("aria-label", "Delete your message");
          deleteButton.addEventListener("click", function () {
            deleteOwnMessage(message);
          });
          actions.appendChild(deleteButton);
        }
        if ((!own || !message.can_delete) && Boolean(message.can_remove_for_you)) {
          var hideButton = node("button", "", "Remove for You");
          hideButton.type = "button";
          hideButton.setAttribute("aria-label", "Remove this message for you");
          hideButton.addEventListener("click", function () {
            hideMessageForSelf(message);
          });
          actions.appendChild(hideButton);
        }
        if (actions.childNodes.length) {
          messageMenu.appendChild(actions);
          actions.addEventListener("click", function () {
            window.setTimeout(function () { messageMenu.open = false; }, 0);
          });
          content.appendChild(messageMenu);
        }
      }
      var time = node("div", "chat-message-time", formatTime(message.sent_at));
      if (own) {
        time.appendChild(node("span", "message-delivery-status " + message.delivery_status,
          " · " + message.delivery_status));
      }
      content.appendChild(time);
      article.appendChild(content);
      messages.appendChild(article);
      priorSender = senderKey;
      priorDate = messageDate;
    });
    if (nearBottom) messages.scrollTop = messages.scrollHeight;
  }

  function showMessageLoadError(conversationId, error) {
    if (conversationId !== selected) return;
    var state = node("div", "chat-list-state is-error", "");
    state.appendChild(node("p", "", error.message || "This conversation could not be loaded."));
    var retry = node("button", "btn btn-outline btn-sm", "Retry");
    retry.type = "button";
    retry.addEventListener("click", function () {
      if (conversationId !== selected) return;
      messages.replaceChildren(node("p", "chat-list-state", "Loading messages…"));
      messages.setAttribute("aria-busy", "true");
      var retryRequest = loadMessages();
      var retryRequestNumber = activeRequest;
      retryRequest.catch(function (loadError) {
        if (retryRequestNumber === activeRequest) {
          showMessageLoadError(conversationId, loadError);
        }
      });
    });
    state.appendChild(retry);
    messages.replaceChildren(state);
    messages.setAttribute("aria-busy", "false");
  }

  function loadMessages(options) {
    if (!selected) return Promise.resolve();
    options = options || {};
    var conversationId = selected;
    var requestNumber = ++activeRequest;
    if (messageLoadController) messageLoadController.abort();
    var controller = new AbortController();
    var timedOut = false;
    messageLoadController = controller;
    var timeoutId = window.setTimeout(function () {
      timedOut = true;
      controller.abort();
    }, messageLoadTimeoutMs);

    var messageUrl = window.APP_URL + "/api/chat/messages.php?conversation_id="
      + encodeURIComponent(conversationId);
    if (options.beforeMessageId) messageUrl += "&before_message_id=" + encodeURIComponent(options.beforeMessageId);
    return request(messageUrl, { signal: controller.signal }).then(function (body) {
      if (requestNumber !== activeRequest || conversationId !== selected) return null;
      if (cachedConversationId !== conversationId) {
        cachedMessages = [];
        cachedConversationId = conversationId;
      }
      var byId = new Map(cachedMessages.map(function (message) { return [Number(message.message_id), message]; }));
      (body.messages || []).forEach(function (message) { byId.set(Number(message.message_id), message); });
      cachedMessages = Array.from(byId.values()).sort(function (a, b) {
        return Number(a.message_id) - Number(b.message_id);
      });
      historyHasMore = Boolean(body.has_more_messages);
      body.messages = cachedMessages;
      body.has_more_messages = historyHasMore;
      renderMessages(body);
      messages.setAttribute("aria-busy", "false");
      input.disabled = false;
      attachmentInput.disabled = false;
      sendButton.disabled = false;

      var rows = body.messages || [];
      var incoming = rows.filter(function (message) {
        return Number(message.sender_user_id) !== currentUserId && !message.read_at;
      });
      var rangeKey = rows.length
        ? conversationId + ":" + rows[0].message_id + ":" + rows[rows.length - 1].message_id
        : "";
      var shouldAcknowledge = rows.length > 0 && (incoming.length > 0 || rangeKey !== lastAcknowledgedRange);
      var readRequest = shouldAcknowledge
        ? jsonRequest(window.APP_URL + "/api/chat/messages.php", "POST", {
            action: "read",
            conversation_id: conversationId,
            first_message_id: rows[0].message_id,
            last_message_id: rows[rows.length - 1].message_id
          })
        : Promise.resolve(null);
      readRequest.then(function () {
        if (shouldAcknowledge) {
          lastAcknowledgedRange = rangeKey;
          if (typeof window.refreshSmartCampusNotifications === "function") {
            window.refreshSmartCampusNotifications();
          }
          if (typeof window.refreshSmartCampusMessageCount === "function") {
            window.refreshSmartCampusMessageCount();
          }
        }
        return refreshActiveList(true);
      }).catch(function (error) {
        if (requestNumber === activeRequest && conversationId === selected) {
          notifyError(error.message || "Message status could not be refreshed.");
        }
      });
      return body;
    }).catch(function (error) {
      if (requestNumber !== activeRequest || conversationId !== selected) return null;
      if (timedOut) {
        throw new Error("Loading messages timed out. Please retry.");
      }
      if (error && error.name === "AbortError") return null;
      throw error;
    }).finally(function () {
      window.clearTimeout(timeoutId);
      if (messageLoadController === controller) messageLoadController = null;
      if (requestNumber === activeRequest && conversationId === selected) {
        messages.setAttribute("aria-busy", "false");
      }
    });
  }

  function schedulePoll(delay) {
    if (pollTimer) window.clearTimeout(pollTimer);
    var wait = delay || (document.hidden ? 30000 : 8000);
    pollTimer = window.setTimeout(function () {
      if (selected && messageLoadController) {
        schedulePoll();
        return;
      }
      var task = selected ? loadMessages() : refreshActiveList(true);
      task.catch(function (error) {
        errorCount += 1;
        if (errorCount === 1) notifyError(error.message);
        schedulePoll(Math.min(60000, 8000 * Math.pow(2, Math.min(errorCount, 3))));
      }).then(function () {
        if (errorCount === 0) schedulePoll();
      });
    }, wait);
  }

  function removeConversationFromUrl() {
    var url = new URL(window.location.href);
    url.searchParams.delete("conversation");
    history.replaceState(null, "", url.pathname + url.search);
  }

  function showWelcome() {
    selected = 0;
    activeRequest += 1;
    if (messageLoadController) {
      messageLoadController.abort();
      messageLoadController = null;
    }
    app.dataset.messageSignature = "";
    app.dataset.openConversationId = "";
    activeConversationDetails = null;
    cachedMessages = [];
    cachedConversationId = 0;
    historyHasMore = false;
    app.classList.remove("is-chat-open");
    document.getElementById("chatBack").hidden = true;
    document.getElementById("chatTitle").textContent = "Your messages";
    document.getElementById("chatReference").textContent = "Select a conversation to start chatting.";
    avatar(document.getElementById("chatAvatar"), "Smart Campus", null, null, true);
    document.getElementById("messageCasePanel").hidden = true;
    document.getElementById("archiveConversation").hidden = true;
    document.getElementById("markUnreadConversation").hidden = true;
    document.getElementById("muteConversation").hidden = true;
    document.getElementById("pinConversation").hidden = true;
    document.getElementById("blockParticipant").hidden = true;
    document.getElementById("conversationStatus").hidden = true;
    document.getElementById("conversationPriority").hidden = true;
    document.getElementById("staffTools").hidden = true;
    input.disabled = true;
    attachmentInput.disabled = true;
    sendButton.disabled = true;
    input.value = "";
    attachmentInput.value = "";
    attachmentName.textContent = "";
    clearAttachment.hidden = true;
    messages.replaceChildren();
    messages.setAttribute("aria-busy", "false");
    var empty = node("div", "chat-welcome", "");
    empty.appendChild(node("span", "chat-welcome-icon", "✉"));
    empty.appendChild(node("h3", "", "Your messages"));
    empty.appendChild(node("p", "", "Select a conversation to continue or start a new message."));
    messages.appendChild(empty);
  }

  function openConversation(id, draftMessage) {
    if (!id) return;
    if (selected !== id) {
      cachedMessages = [];
      cachedConversationId = 0;
      historyHasMore = false;
      pendingSendRequestId = null;
      input.value = "";
      attachmentInput.value = "";
      attachmentName.textContent = "";
      clearAttachment.hidden = true;
    }
    selected = id;
    app.dataset.openConversationId = String(id);
    activeConversationDetails = currentItems.find(function (item) {
      return Number(item.conversation_id) === id;
    }) || activeConversationDetails;
    app.classList.add("is-chat-open");
    app.dataset.messageSignature = "loading:" + id;
    input.disabled = true;
    attachmentInput.disabled = true;
    sendButton.disabled = true;
    messages.replaceChildren(node("p", "chat-list-state", "Loading messages…"));
    messages.setAttribute("aria-busy", "true");
    renderConversationList();
    var url = new URL(window.location.href);
    url.searchParams.delete("found");
    url.searchParams.delete("match");
    url.searchParams.delete("lost");
    url.searchParams.delete("recipient");
    url.searchParams.delete("case_type");
    url.searchParams.delete("case_id");
    url.searchParams.set("conversation", String(id));
    history.replaceState(null, "", url.pathname + url.search);
    var messageRequest = loadMessages();
    var messageRequestNumber = activeRequest;
    messageRequest.then(function () {
      if (draftMessage && selected === id && !input.value) {
        input.value = draftMessage;
        input.dispatchEvent(new Event("input", { bubbles: true }));
        input.focus();
      }
    }).catch(function (error) {
      if (messageRequestNumber === activeRequest && selected === id) {
        showMessageLoadError(id, error);
      }
    });
    schedulePoll();
  }

  function startConversation(data) {
    var initialMessage = typeof data.initial_message === "string" ? data.initial_message.trim() : "";
    data = Object.assign({}, data);
    var draftMessage = typeof data.draft_message === "string" ? data.draft_message : "";
    delete data.draft_message;
    if (initialMessage && !data.client_request_id) data.client_request_id = newRequestId();
    return jsonRequest(window.APP_URL + "/api/chat/conversations.php", "POST", data)
      .then(function (body) {
        if (dialog && dialog.open) dialog.close();
        var initialMessageInput = document.getElementById("newInitialMessage");
        if (initialMessageInput) initialMessageInput.value = "";
        activeFilter = "all";
        archivedView = false;
        directoryPage = 1;
        search.value = "";
        conversationRequest += 1;
        conversationSummaryRequest += 1;
        directoryRequest += 1;
        updateFilterUi("all");
        return refreshConversations().then(function () {
          openConversation(Number(body.conversation_id), draftMessage);
          if (body.existing && initialMessage) {
            return jsonRequest(window.APP_URL + "/api/chat/messages.php", "POST", {
              action: "send",
              conversation_id: Number(body.conversation_id),
              client_request_id: data.client_request_id,
              message: initialMessage
            }).then(function () {
              app.dataset.messageSignature = "";
              return loadMessages();
            });
          }
        });
      });
  }

  function setAttachmentName() {
    var file = attachmentInput.files && attachmentInput.files[0];
    if (!file) {
      attachmentName.textContent = "";
      clearAttachment.hidden = true;
      return;
    }
    if (file.size > 8 * 1024 * 1024) {
      attachmentInput.value = "";
      attachmentName.textContent = "";
      clearAttachment.hidden = true;
      notifyError("Attachments must be 8 MB or smaller.");
      return;
    }
    attachmentName.textContent = file.name;
    clearAttachment.hidden = false;
  }

  attachmentInput.addEventListener("change", setAttachmentName);
  attachmentInput.addEventListener("change", function () { pendingSendRequestId = null; });
  input.addEventListener("input", function () { pendingSendRequestId = null; });
  clearAttachment.addEventListener("click", function () {
    attachmentInput.value = "";
    setAttachmentName();
  });
  input.addEventListener("keydown", function (event) {
    if (event.key === "Enter" && !event.shiftKey) {
      event.preventDefault();
      if (!sendButton.disabled) form.requestSubmit();
    }
  });

  form.addEventListener("submit", function (event) {
    event.preventDefault();
    if (!selected || (!input.value.trim() && !attachmentInput.files.length)) return;
    var data = new FormData();
    if (!pendingSendRequestId) {
      pendingSendRequestId = newRequestId();
    }
    data.append("csrf_token", window.CSRF);
    data.append("action", "send");
    data.append("conversation_id", String(selected));
    data.append("client_request_id", pendingSendRequestId);
    data.append("message", input.value.trim());
    if (attachmentInput.files.length) data.append("attachment", attachmentInput.files[0]);
    var sendingId = selected;
    var sendingRequestId = pendingSendRequestId;
    sendButton.disabled = true;
    input.disabled = true;
    attachmentInput.disabled = true;
    sendButton.textContent = "Sending…";
    request(window.APP_URL + "/api/chat/messages.php", { method: "POST", body: data })
      .then(function () {
        if (sendingId !== selected) {
          if (typeof window.refreshSmartCampusMessageCount === "function") {
            window.refreshSmartCampusMessageCount();
          }
          refreshActiveList(true).catch(function () {});
          return;
        }
        if (pendingSendRequestId === sendingRequestId) pendingSendRequestId = null;
        input.value = "";
        attachmentInput.value = "";
        setAttachmentName();
        app.dataset.messageSignature = "";
        loadMessages().catch(function (error) {
          showMessageLoadError(sendingId, error);
        });
      }).catch(function (error) {
        notifyError(error.message);
      }).finally(function () {
        sendButton.textContent = "Send";
        if (sendingId === selected) {
          sendButton.disabled = false;
          input.disabled = false;
          attachmentInput.disabled = false;
        }
      });
  });

  function manage(payload) {
    return jsonRequest(window.APP_URL + "/api/chat/manage.php", "POST",
      Object.assign({ conversation_id: selected }, payload))
      .then(function () {
        app.dataset.messageSignature = "";
        return Promise.all([loadMessages(), refreshConversations()]);
      });
  }

  document.getElementById("archiveConversation").addEventListener("click", function () {
    var shouldArchive = !archived;
    manage({ action: "archive", enabled: shouldArchive }).then(function () {
      if (shouldArchive) {
        showWelcome();
        removeConversationFromUrl();
        return refreshConversations();
      }
      return setFilter("all");
    }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("markUnreadConversation").addEventListener("click", function () {
    if (!selected) return;
    jsonRequest(window.APP_URL + "/api/chat/manage.php", "POST", {
      conversation_id: selected,
      action: "mark_unread"
    }).then(function () {
      showWelcome();
      removeConversationFromUrl();
      return refreshActiveList(true);
    }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("muteConversation").addEventListener("click", function () {
    manage({ action: "mute", enabled: !muted }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("pinConversation").addEventListener("click", function () {
    manage({ action: "pin", enabled: !pinned }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("blockParticipant").addEventListener("click", function () {
    if (!window.confirm("Block the other student from starting or continuing conversations with you?")) return;
    manage({ action: "block" }).then(function () {
      sendButton.disabled = true;
      input.disabled = true;
      attachmentInput.disabled = true;
      notifyError("This student is blocked.");
    }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("conversationStatus").addEventListener("change", function () {
    manage({ action: "status", status: this.value }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("conversationPriority").addEventListener("change", function () {
    manage({ action: "priority", priority: this.value }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("assignConversation").addEventListener("click", function () {
    manage({ action: "assign", assigned_to_user_id: document.getElementById("conversationAssignee").value })
      .catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("saveConversationDetails").addEventListener("click", function () {
    manage({
      action: "details",
      subject: document.getElementById("conversationSubject").value.trim(),
      category: document.getElementById("conversationCategory").value
    }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("resolveConversation").addEventListener("click", function () {
    document.getElementById("conversationStatus").value = "RESOLVED";
    manage({ action: "status", status: "RESOLVED" }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("internalNoteForm").addEventListener("submit", function (event) {
    event.preventDefault();
    var note = document.getElementById("internalNote");
    if (!selected || !note.value.trim()) return;
    manage({ action: "note", note: note.value.trim() }).then(function () {
      note.value = "";
      document.getElementById("staffTools").open = true;
    }).catch(function (error) { notifyError(error.message); });
  });
  document.getElementById("chatBack").addEventListener("click", function () {
    showWelcome();
    removeConversationFromUrl();
    schedulePoll();
  });

  document.querySelectorAll("[data-conversation-filter]").forEach(function (button) {
    button.addEventListener("click", function () {
      setFilter(button.dataset.conversationFilter);
    });
  });
  var refreshMessageList = document.getElementById("refreshMessageList");
  if (refreshMessageList) {
    refreshMessageList.addEventListener("click", function () {
      refreshMessageList.disabled = true;
      refreshActiveList(true)
        .catch(function (error) {
          setListState(error.message || "Unable to refresh messages.", true);
        })
        .then(function () {
          refreshMessageList.disabled = false;
        });
    });
  }
  search.addEventListener("input", function () {
    if (searchTimer) window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(function () {
      if (pageChannel === "student" && activeFilter === "students") directoryPage = 1;
      refreshActiveList().catch(function (error) {
        setListState(error.message || "Unable to search messages.", true);
      });
    }, 250);
  });
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden) {
      if (selected) loadMessages().catch(function (error) { notifyError(error.message); });
      else refreshActiveList(true).catch(function (error) {
        setListState(error.message || "Unable to load conversations.", true);
      });
      schedulePoll();
    }
  });

  if (dialog) {
    var startForm = document.getElementById("newConversationForm");
    var typeSelect = document.getElementById("newConversationType");
    var personSearch = document.getElementById("newPersonSearch");
    var recipientInput = document.getElementById("newRecipientId");
    var peopleResults = document.getElementById("newPeopleResults");
    var recipientLabel = document.getElementById("newRecipientLabel");
    var recipientSearchGroup = document.getElementById("recipientSearchGroup");
    var initialMessageInput = document.getElementById("newInitialMessage");
    var initialMessageLabel = document.getElementById("newInitialMessageLabel");

    document.getElementById("newMessageButton").addEventListener("click", function () {
      if (typeof dialog.showModal === "function") dialog.showModal();
      else dialog.setAttribute("open", "");
      typeSelect.focus();
    });
    document.getElementById("closeNewConversation").addEventListener("click", function () {
      dialog.close();
    });
    document.getElementById("cancelNewConversation").addEventListener("click", function () {
      dialog.close();
    });
    dialog.addEventListener("click", function (event) {
      if (event.target === dialog) dialog.close();
    });

    function updateStartForm() {
      var needsPerson = typeSelect.value === "STUDENT" || typeSelect.value === "OFFICE_COORDINATION";
      var isSupportRequest = pageChannel === "student"
        && ["OFFICE_A", "OFFICE_B", "ADMIN_SUPPORT"].indexOf(typeSelect.value) !== -1;
      recipientSearchGroup.hidden = !needsPerson;
      initialMessageInput.required = isSupportRequest;
      initialMessageLabel.textContent = isSupportRequest
        ? "Describe your support request (required)"
        : "Initial message (optional)";
      initialMessageInput.placeholder = isSupportRequest
        ? "Explain what help you need"
        : "Write an opening message";
      if (!needsPerson) {
        recipientInput.value = "";
        personSearch.value = "";
        peopleResults.replaceChildren();
      }
      recipientLabel.textContent = typeSelect.value === "OFFICE_COORDINATION"
        ? "Find a staff colleague"
        : "Find an eligible student";
      personSearch.placeholder = typeSelect.value === "OFFICE_COORDINATION"
        ? "Search by name or account name"
        : "Search by name or course";
    }
    typeSelect.addEventListener("change", updateStartForm);
    updateStartForm();
    if (startType) {
      typeSelect.value = startType;
      updateStartForm();
    }
    typeSelect.addEventListener("change", function () {
      recipientInput.value = "";
      personSearch.value = "";
      peopleResults.replaceChildren();
    });

    personSearch.addEventListener("input", function () {
      recipientInput.value = "";
      if (peopleTimer) window.clearTimeout(peopleTimer);
      var query = personSearch.value.trim();
      var type = typeSelect.value;
      var requestId = ++peopleRequest;
      if (query.length < 2) {
        peopleResults.replaceChildren();
        return;
      }
      peopleTimer = window.setTimeout(function () {
        var scope = type === "OFFICE_COORDINATION" ? "&scope=internal" : "";
        request(window.APP_URL + "/api/chat/people.php?q=" + encodeURIComponent(query) + scope)
          .then(function (body) {
            if (requestId !== peopleRequest || type !== typeSelect.value) return;
            peopleResults.replaceChildren();
            (body.people || []).forEach(function (person) {
              var button = node("button", "message-person-result", "");
              button.type = "button";
              var personAvatar = node("span", "chat-avatar", "");
              var contactScope = pageChannel === "student" && type === "STUDENT"
                ? "directory"
                : (type === "OFFICE_COORDINATION" ? "internal" : "");
              avatar(personAvatar, person.display_name, Number(person.user_id), null, false,
                contactScope, Boolean(Number(person.has_picture)));
              button.appendChild(personAvatar);
              var details = node("span", "message-person-copy", "");
              details.appendChild(node("strong", "", person.display_name));
              var subtitle = roleLabel(person.role_name);
              if (person.program) subtitle += " · " + person.program;
              if (person.year_level) subtitle += " · Year " + person.year_level;
              details.appendChild(node("span", "tiny muted", subtitle));
              button.appendChild(details);
              button.addEventListener("click", function () {
                recipientInput.value = String(person.user_id);
                personSearch.value = person.display_name;
                peopleResults.replaceChildren();
              });
              peopleResults.appendChild(button);
            });
            if (!body.people || !body.people.length) {
              peopleResults.appendChild(node("p", "tiny muted", "No eligible recipients found."));
            }
          }).catch(function (error) { notifyError(error.message); });
      }, 250);
    });

    startForm.addEventListener("submit", function (event) {
      event.preventDefault();
      var type = typeSelect.value;
      if ((type === "STUDENT" || type === "OFFICE_COORDINATION") && !recipientInput.value) {
        notifyError("Choose a recipient from the search results.");
        personSearch.focus();
        return;
      }
      var initialMessage = initialMessageInput.value.trim();
      if (pageChannel === "student"
          && ["OFFICE_A", "OFFICE_B", "ADMIN_SUPPORT"].indexOf(type) !== -1
          && !initialMessage) {
        notifyError("Describe your support request before starting the conversation.");
        initialMessageInput.focus();
        return;
      }
      var payload = {
        action: "start",
        conversation_type: type,
        recipient_user_id: recipientInput.value || null,
        category: document.getElementById("newCategory").value,
        subject: document.getElementById("newSubject").value.trim(),
        initial_message: initialMessage
      };
      if (initialMessage) {
        var signature = JSON.stringify(payload);
        if (!pendingConversationRequestId || signature !== pendingConversationSignature) {
          pendingConversationRequestId = newRequestId();
          pendingConversationSignature = signature;
        }
        payload.client_request_id = pendingConversationRequestId;
      }
      if (startCaseType && startCaseId) {
        payload.case_type = startCaseType;
        payload.case_id = startCaseId;
      }
      var submitButton = startForm.querySelector('button[type="submit"]');
      submitButton.disabled = true;
      startConversation(payload).then(function () {
        pendingConversationRequestId = null;
        pendingConversationSignature = "";
      }).catch(function (error) {
        notifyError(error.message);
      }).finally(function () {
        submitButton.disabled = false;
      });
    });
  }

  refreshActiveList().then(function () {
    var startData = null;
    if (startFound) {
      startData = { conversation_type: "STUDENT", found_report_id: startFound };
      if (startMatch) startData.match_id = startMatch;
    } else if (startLost) {
      startData = {
        conversation_type: "STUDENT",
        lost_report_id: startLost,
        draft_message: startMessageDraft
      };
    } else if (startRecipient) {
      startData = { conversation_type: "STUDENT", recipient_user_id: startRecipient };
    } else if (startType && startCaseType && startCaseId) {
      startData = {
        conversation_type: startType,
        case_type: startCaseType,
        case_id: startCaseId,
        initial_message: pageChannel === "student" ? "I need assistance with this linked case." : "",
        draft_message: pageChannel === "student"
          ? ""
          : "Hello, I am contacting you about this Lost & Found report. Please reply if you need assistance."
      };
    }
    if (startData) return startConversation(startData);
    if (selected) openConversation(selected);
    else {
      showWelcome();
      schedulePoll();
    }
  }).catch(function (error) {
    setListState(error.message || "Unable to load conversations.", true);
    notifyError(error.message);
    schedulePoll(20000);
  });

})();
