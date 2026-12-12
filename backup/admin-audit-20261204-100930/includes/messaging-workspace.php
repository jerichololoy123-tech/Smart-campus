<?php
$MESSAGE_START_TYPE = $MESSAGE_START_TYPE ?? '';
$MESSAGE_CASE_TYPE = $MESSAGE_CASE_TYPE ?? '';
$MESSAGE_CASE_ID = $MESSAGE_CASE_ID ?? 0;
?>
<section class="card">
  <div class="chat-layout" id="messagingApp"
       data-channel="<?= e($MESSAGE_CHANNEL) ?>"
       data-user-id="<?= (int)$U['user_id'] ?>"
       data-conversation-id="<?= (int)$MESSAGE_CONVERSATION_ID ?>"
       data-found-report-id="<?= (int)$MESSAGE_FOUND_REPORT_ID ?>"
       data-match-id="<?= (int)($MESSAGE_MATCH_ID ?? 0) ?>"
       data-lost-report-id="<?= (int)($MESSAGE_LOST_REPORT_ID ?? 0) ?>"
       data-message-draft="<?= e($MESSAGE_DRAFT ?? '') ?>"
       data-start-type="<?= e($MESSAGE_START_TYPE) ?>"
       data-case-type="<?= e($MESSAGE_CASE_TYPE) ?>"
       data-case-id="<?= (int)$MESSAGE_CASE_ID ?>"
       data-recipient-user-id="<?= (int)$MESSAGE_RECIPIENT_USER_ID ?>">
    <aside class="chat-conversations" aria-label="Conversations and contacts">
      <div class="chat-list-header">
        <div>
          <p class="chat-eyebrow"><?= $MESSAGE_CHANNEL === 'student' ? 'CAMPUS MESSAGES' : 'STAFF MESSAGES' ?></p>
          <h2 id="chatListHeading"><?= $MESSAGE_CHANNEL === 'student' ? 'Chats' : 'Inbox' ?></h2>
        </div>
        <div class="chat-list-actions">
          <button class="btn btn-outline btn-sm" id="refreshMessageList" type="button"
            aria-label="Refresh conversations or contact directory">Refresh</button>
          <?php if ($MESSAGE_CAN_START): ?>
            <button class="btn btn-primary btn-sm" id="newMessageButton" type="button" aria-haspopup="dialog">
              <span class="inline-icon" aria-hidden="true"><?= smart_campus_icon('plus') ?></span> New message
            </button>
          <?php endif; ?>
        </div>
      </div>
      <label class="chat-search">
        <span class="search-icon" aria-hidden="true"><?= smart_campus_icon('search') ?></span>
        <span class="sr-only" id="conversationSearchLabel">Search conversations or messages</span>
        <input id="conversationSearch" type="search" placeholder="Search messages" aria-labelledby="conversationSearchLabel">
      </label>
      <div class="chat-filter-tabs" role="group" aria-label="Filter conversations and contacts">
        <?php if ($MESSAGE_CHANNEL === 'student'): ?>
          <button type="button" class="chat-filter active" data-conversation-filter="all" aria-pressed="true">All</button>
          <button type="button" class="chat-filter" data-conversation-filter="students" aria-pressed="false">Students</button>
          <button type="button" class="chat-filter" data-conversation-filter="offices" aria-pressed="false">Offices</button>
          <button type="button" class="chat-filter" data-conversation-filter="staff" aria-pressed="false">Lost &amp; Found Office</button>
          <button type="button" class="chat-filter" data-conversation-filter="security" aria-pressed="false">Campus Security Office</button>
          <button type="button" class="chat-filter" data-conversation-filter="admin_support" aria-pressed="false">Admin Support</button>
          <button type="button" class="chat-filter" data-conversation-filter="unread" aria-pressed="false">Unread</button>
          <button type="button" class="chat-filter" data-conversation-filter="archived" aria-pressed="false">Archived</button>
        <?php else: ?>
          <button type="button" class="chat-filter active" data-conversation-filter="all" aria-pressed="true">All</button>
          <button type="button" class="chat-filter" data-conversation-filter="students" aria-pressed="false">Students</button>
          <?php if (user_has_permission('messages.internal')): ?>
            <button type="button" class="chat-filter" data-conversation-filter="staff" aria-pressed="false">Staff A</button>
            <button type="button" class="chat-filter" data-conversation-filter="security" aria-pressed="false">Campus Security</button>
          <?php endif; ?>
          <button type="button" class="chat-filter" data-conversation-filter="new" aria-pressed="false">New</button>
          <button type="button" class="chat-filter" data-conversation-filter="unread" aria-pressed="false">Unread</button>
          <button type="button" class="chat-filter" data-conversation-filter="unassigned" aria-pressed="false">Unassigned</button>
          <button type="button" class="chat-filter" data-conversation-filter="mine" aria-pressed="false">Assigned to me</button>
          <button type="button" class="chat-filter" data-conversation-filter="pending" aria-pressed="false">Pending</button>
          <button type="button" class="chat-filter" data-conversation-filter="resolved" aria-pressed="false">Resolved</button>
          <button type="button" class="chat-filter" data-conversation-filter="escalated" aria-pressed="false">Escalated</button>
          <button type="button" class="chat-filter" data-conversation-filter="archived" aria-pressed="false">Archived</button>
        <?php endif; ?>
      </div>
      <div id="conversationList" class="chat-conversation-list" aria-live="polite" aria-busy="true">
        <p class="chat-list-state">Loading your conversations…</p>
      </div>
    </aside>
    <section class="chat-main" aria-label="Selected conversation">
      <header class="chat-header">
        <div class="chat-header-person">
          <button class="chat-back" id="chatBack" type="button" aria-label="Back to conversations" hidden><?= smart_campus_icon('arrow-left') ?></button>
          <span class="chat-avatar" id="chatAvatar" aria-hidden="true"><span>SC</span></span>
          <div class="chat-header-copy">
            <h2 id="chatTitle">Your messages</h2>
            <p class="tiny muted" id="chatReference">Select a conversation to start chatting.</p>
          </div>
        </div>
        <div class="message-actions">
          <button class="btn btn-outline btn-sm" id="markUnreadConversation" type="button" hidden>Mark unread</button>
          <button class="btn btn-outline btn-sm" id="archiveConversation" type="button" hidden>Archive</button>
          <button class="btn btn-outline btn-sm" id="muteConversation" type="button" hidden>Mute</button>
          <button class="btn btn-outline btn-sm" id="pinConversation" type="button" hidden>Pin</button>
          <button class="btn btn-outline btn-sm" id="blockParticipant" type="button" hidden>Block</button>
          <label class="sr-only" for="conversationStatus">Conversation status</label>
          <select id="conversationStatus" class="btn btn-outline btn-sm" hidden>
            <option value="OPEN">Open</option><option value="PENDING">Pending</option>
            <option value="RESOLVED">Resolved</option><option value="ESCALATED">Escalated</option>
          </select>
          <label class="sr-only" for="conversationPriority">Conversation priority</label>
          <select id="conversationPriority" class="btn btn-outline btn-sm" hidden>
            <option value="LOW">Low</option><option value="MEDIUM">Medium</option><option value="HIGH">High</option>
          </select>
        </div>
      </header>
      <div class="message-case-panel" id="messageCasePanel" hidden></div>
      <div class="chat-messages" id="chatMessages" aria-live="polite" aria-relevant="additions text">
        <div class="chat-welcome">
          <span class="chat-welcome-icon" aria-hidden="true"><?= smart_campus_icon('message-square') ?></span>
          <h3>Your Campus Conversations</h3>
          <p>Select a conversation to message students, staff, and campus offices.</p>
        </div>
      </div>
      <form class="chat-compose" id="messageForm">
        <div class="chat-compose-box">
          <label class="sr-only" for="messageInput">Write a message</label>
          <textarea id="messageInput" maxlength="2000" rows="1" placeholder="Write a message…" disabled></textarea>
          <div class="chat-compose-tools">
            <label class="message-attachment-label" for="messageAttachment" title="Attach JPG, PNG, WEBP, or PDF" aria-label="Attach a file"><?= smart_campus_icon('plus') ?></label>
            <input id="messageAttachment" class="sr-only" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" disabled>
            <span id="messageAttachmentName" class="message-attachment-name" aria-live="polite"></span>
            <button id="clearMessageAttachment" class="message-attachment-clear" type="button" aria-label="Remove attachment" hidden><?= smart_campus_icon('x') ?></button>
            <button class="btn btn-primary" type="submit" disabled>Send</button>
          </div>
        </div>
      </form>
      <details id="staffTools" class="message-staff-tools" hidden>
        <summary>Inbox tools and internal notes</summary>
        <div class="message-staff-tools-body">
          <div class="message-actions">
            <label for="conversationAssignee">Assign to authorized staff</label>
            <select id="conversationAssignee"><option value="">Unassigned</option></select>
            <button class="btn btn-outline btn-sm" id="assignConversation" type="button">Assign</button>
            <button class="btn btn-outline btn-sm" id="resolveConversation" type="button">Resolve</button>
          </div>
          <div class="message-actions message-conversation-details">
            <label for="conversationSubject">Subject</label>
            <input id="conversationSubject" type="text" maxlength="160">
            <label for="conversationCategory">Category</label>
            <select id="conversationCategory">
              <option value="GENERAL">General assistance</option>
              <option value="REPORT_STATUS">Report status</option>
              <option value="CLAIM">Ownership claim</option>
              <option value="IDENTITY">Identity verification</option>
              <option value="COLLECTION">Collection or handover</option>
              <option value="LOGIN">Login problem</option>
              <option value="REGISTRATION">Registration problem</option>
              <option value="EMAIL">Email verification</option>
              <option value="PROFILE">Profile or account</option>
              <option value="MESSAGING">Messaging problem</option>
              <option value="NOTIFICATIONS">Notification problem</option>
              <option value="TECHNICAL">Technical issue</option>
              <option value="OTHER">Other concern</option>
            </select>
            <button class="btn btn-outline btn-sm" id="saveConversationDetails" type="button">Save details</button>
          </div>
          <div id="assignmentHistory" class="message-assignment-history" aria-live="polite"></div>
          <form id="internalNoteForm">
            <label for="internalNote">Internal note (visible to authorized staff only)</label>
            <textarea id="internalNote" maxlength="2000" rows="2"></textarea>
            <button class="btn btn-outline btn-sm" type="submit">Add internal note</button>
          </form>
          <div id="internalNotes" aria-live="polite"></div>
        </div>
      </details>
    </section>
  </div>
  <?php if ($MESSAGE_CAN_START): ?>
    <dialog class="message-dialog" id="newConversationDialog" aria-labelledby="newConversationTitle">
      <div class="message-dialog-head">
        <div><p class="chat-eyebrow">NEW CHAT</p><h2 id="newConversationTitle">Start a conversation</h2></div>
        <button class="message-dialog-close" id="closeNewConversation" type="button" aria-label="Close dialog"><?= smart_campus_icon('x') ?></button>
      </div>
      <form id="newConversationForm" class="message-start-form">
        <label for="newConversationType">Who would you like to contact?</label>
        <select id="newConversationType">
          <?php if ($MESSAGE_CHANNEL === 'student'): ?>
            <option value="STUDENT">A student</option>
            <option value="OFFICE_A">Lost &amp; Found Office</option>
            <option value="OFFICE_B">Campus Security Office</option>
            <option value="ADMIN_SUPPORT">Admin Support</option>
          <?php else: ?>
            <option value="OFFICE_COORDINATION">A colleague in another office</option>
          <?php endif; ?>
        </select>
        <div class="field">
          <label for="newInitialMessage" id="newInitialMessageLabel">Initial message <span class="muted">(optional for student or staff chats)</span></label>
          <textarea id="newInitialMessage" maxlength="2000" rows="3" placeholder="Describe what you need help with"></textarea>
        </div>
        <div id="recipientSearchGroup" class="recipient-search-group">
          <label for="newPersonSearch" id="newRecipientLabel">Find a student</label>
          <input id="newPersonSearch" type="search" autocomplete="off" placeholder="Search by name or course">
          <input id="newRecipientId" type="hidden">
          <div id="newPeopleResults" class="message-people-results" aria-live="polite"></div>
        </div>
        <div class="grid grid-2">
          <div class="field">
            <label for="newCategory">Topic</label>
            <select id="newCategory">
              <option value="GENERAL">General assistance</option>
              <option value="REPORT_STATUS">Report status</option>
              <option value="CLAIM">Ownership claim</option>
              <option value="IDENTITY">Identity verification</option>
              <option value="COLLECTION">Collection or handover</option>
              <option value="LOGIN">Login problem</option>
              <option value="REGISTRATION">Registration problem</option>
              <option value="EMAIL">Email verification</option>
              <option value="PROFILE">Profile or account</option>
              <option value="MESSAGING">Messaging problem</option>
              <option value="NOTIFICATIONS">Notification problem</option>
              <option value="TECHNICAL">Technical issue</option>
              <option value="OTHER">Other concern</option>
            </select>
          </div>
          <div class="field">
            <label for="newSubject">Subject <span class="muted">(optional)</span></label>
            <input id="newSubject" type="text" maxlength="160" placeholder="Briefly describe the topic">
          </div>
        </div>
        <div class="message-dialog-actions">
          <button class="btn btn-outline" id="cancelNewConversation" type="button">Cancel</button>
          <button class="btn btn-primary" type="submit">Start conversation</button>
        </div>
      </form>
    </dialog>
  <?php endif; ?>
</section>
<script src="<?= APP_URL ?>/assets/js/messages.js?v=<?= filemtime(APP_ROOT . '/assets/js/messages.js') ?>"></script>
