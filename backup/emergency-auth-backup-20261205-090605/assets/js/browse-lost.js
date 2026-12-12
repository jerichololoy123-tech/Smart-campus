(function () {
  'use strict';
  var form = document.getElementById('browseLostFilters');
  var results = document.getElementById('lostResults');
  var empty = document.getElementById('lostEmpty');
  var count = document.getElementById('lostResultCount');
  var more = document.getElementById('moreLostBtn');
  var page = 1;
  var loading = false;
  var requestId = 0;
  var activeController = null;

  function text(tag, className, value) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = value || '';
    return node;
  }
  function makeCard(item) {
    var card = document.createElement('article');
    card.className = 'item-card browse-lost';
    var thumb = document.createElement('div');
    thumb.className = 'thumb';
    if (item.photo_url) {
      var image = document.createElement('img');
      image.src = item.photo_url;
      image.alt = 'Shared photo of ' + item.name;
      image.loading = 'lazy';
      image.onerror = function () { thumb.replaceChildren(text('span', 'ph', 'Shared photo unavailable')); };
      thumb.appendChild(image);
    } else {
      var photoMessage = item.photo_state === 'not_shared'
        ? 'Photo uploaded but kept private'
        : (item.photo_state === 'missing'
          ? 'Shared photo file unavailable'
          : 'No photo uploaded');
      thumb.appendChild(text('span', 'ph', photoMessage));
    }
    card.appendChild(thumb);
    var body = document.createElement('div');
    body.className = 'body';
    body.appendChild(text('span', 'item-type item-type-lost', 'LOST'));
    body.appendChild(text('span', 'ref', item.reference_code));
    body.appendChild(text('h3', '', item.name));
    body.appendChild(text('p', 'muted tiny', 'Category: ' + item.category));
    body.appendChild(text('p', 'muted tiny', 'Last known area: ' + item.location));
    body.appendChild(text('p', 'muted tiny', 'Lost: ' + item.lost_at_label));
    body.appendChild(text('p', 'tiny muted', item.public_summary));
    body.appendChild(text('span', 'badge badge-info', item.status_label));
    var reporter = document.createElement('section');
    reporter.className = 'reporter-card';
    reporter.appendChild(text('span', 'reporter-label', item.reporter_name ? 'REPORTED BY' : 'STUDENT REPORTER'));
    var reporterLine = document.createElement('div');
    reporterLine.className = 'reporter-line';
    if (item.reporter_student_id && item.reporter_name) {
      var profileUrl = window.APP_URL + '/student/profile-view.php?student_id='
        + encodeURIComponent(item.reporter_student_id)
        + '&lost_report_id=' + encodeURIComponent(item.lost_report_id);
      var initials = item.reporter_name.split(/\s+/).slice(0, 2)
        .map(function (part) { return part.charAt(0); }).join('').toUpperCase();
      var avatarLink = text('a', '', '');
      avatarLink.href = profileUrl;
      avatarLink.setAttribute('aria-label', 'View profile of ' + item.reporter_name);
      if (item.has_reporter_picture) {
        var avatar = document.createElement('img');
        avatar.className = 'student-avatar';
        avatar.src = window.APP_URL + '/api/files/profile-picture.php?student_id='
          + encodeURIComponent(item.reporter_student_id) + '&portal='
          + encodeURIComponent(window.PORTAL_CONTEXT);
        avatar.alt = '';
        avatar.loading = 'lazy';
        avatar.onerror = function () {
          avatarLink.replaceChildren(text('span', 'student-avatar', initials));
        };
        avatarLink.appendChild(avatar);
      } else {
        avatarLink.appendChild(text('span', 'student-avatar', initials));
      }
      reporterLine.appendChild(avatarLink);
      var identity = document.createElement('div');
      identity.className = 'reporter-identity';
      var nameLink = text('a', 'reporter-name', item.reporter_name);
      nameLink.href = profileUrl;
      identity.appendChild(nameLink);
      var study = (item.reporter_program || 'Program not provided')
        + (item.reporter_year_level ? ' · Year ' + item.reporter_year_level : '');
      identity.appendChild(text('span', 'tiny muted', study));
      if (item.reporter_student_number_masked) {
        identity.appendChild(text('span', 'tiny muted',
          'Student ID ' + item.reporter_student_number_masked));
      }
      reporterLine.appendChild(identity);
      reporter.appendChild(reporterLine);
      reporter.appendChild(text('span', 'badge badge-ok mt',
        item.reporter_verified ? 'Verified student' : 'Enrolled student'));
      var profileButton = text('a', 'btn btn-outline btn-sm mt', 'View Student Profile');
      profileButton.href = profileUrl;
      reporter.appendChild(profileButton);
    } else {
      reporterLine.appendChild(text('strong', '', 'Student reporter'));
      reporter.appendChild(reporterLine);
    }
    body.appendChild(reporter);
    card.appendChild(body);
    var foot = document.createElement('div');
    foot.className = 'foot action-area';
    var details = text('a', 'btn btn-outline btn-sm', 'View Details');
    details.href = window.APP_URL + '/student/lost-item.php?id=' + encodeURIComponent(item.lost_report_id);
    foot.appendChild(details);
    if (Number(item.can_report_found) === 1) {
      var found = text('a', 'btn btn-primary btn-sm', 'I Found This Item');
      found.href = window.APP_URL + '/student/report-found.php?lost_report_id='
        + encodeURIComponent(item.lost_report_id);
      foot.appendChild(found);
    } else if (Number(item.has_found_response) === 1) {
      foot.appendChild(text('span', 'badge badge-info', 'Response submitted'));
    }
    if (Number(item.can_message_reporter) === 1) {
      var message = text('a', 'btn btn-outline btn-sm', 'Message Student');
      message.href = window.APP_URL + '/student/chat.php?lost='
        + encodeURIComponent(item.lost_report_id);
      foot.appendChild(message);
    }
    card.appendChild(foot);
    return card;
  }
  function load(reset) {
    if (reset) {
      page = 1;
      if (activeController) activeController.abort();
      results.replaceChildren();
      empty.hidden = true;
      more.hidden = true;
    } else {
      if (loading) return;
      page += 1;
    }
    var thisRequest = ++requestId;
    var requestedPage = page;
    activeController = new AbortController();
    loading = true;
    more.disabled = true;
    count.textContent = 'Searching…';
    var params = new URLSearchParams(new FormData(form));
    params.set('page', String(page));
    var hasFilters = ['q', 'category_id', 'location_id', 'date_from', 'date_to', 'with_photo']
      .some(function (key) { return Boolean(params.get(key)); });
    fetch(window.APP_URL + '/api/lost/search.php?' + params.toString(), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: activeController.signal
    })
      .then(function (response) {
        return response.json().then(function (body) {
          if (!response.ok || !body.ok) {
            var details = body.errors ? Object.values(body.errors).join(' ') : '';
            throw new Error(details || body.error || 'Could not load lost reports.');
          }
          if (!Array.isArray(body.items) || !Number.isFinite(Number(body.total))) {
            throw new Error('The server returned an unexpected lost-report response.');
          }
          return body;
        });
      })
      .then(function (body) {
        if (thisRequest !== requestId) return;
        body.items.forEach(function (item) { results.appendChild(makeCard(item)); });
        count.textContent = body.total + (body.total === 1 ? ' active lost report' : ' active lost reports');
        more.hidden = !body.has_more;
        empty.hidden = body.total > 0;
        if (!body.total) {
          var title = hasFilters ? 'No lost reports match those filters.' : 'No lost items have been reported yet.';
          var message = hasFilters ? 'Try changing or clearing the filters.' : 'If you lost something on campus, submit a report to get started.';
          var report = text('a', 'btn btn-primary mt', 'Report a Lost Item');
          report.href = window.APP_URL + '/student/report-lost.php';
          empty.replaceChildren(text('h3', '', title), text('p', 'muted', message), report);
        }
      })
      .catch(function (error) {
        if (error.name === 'AbortError' || thisRequest !== requestId) return;
        console.error('Browse Lost request failed:', error);
        count.textContent = 'Lost reports could not be loaded.';
        if (!reset) page = Math.max(1, requestedPage - 1);
        window.toast(error.message || 'Could not load lost reports.', 'bad');
      })
      .finally(function () {
        if (thisRequest !== requestId) return;
        loading = false;
        more.disabled = false;
      });
  }
  form.addEventListener('submit', function (event) { event.preventDefault(); load(true); });
  form.querySelectorAll('select,input[type="date"],input[type="checkbox"]').forEach(function (field) { field.addEventListener('change', function () { load(true); }); });
  document.getElementById('lostQuery').addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); load(true); } });
  document.getElementById('clearLostFilters').addEventListener('click', function () { form.reset(); load(true); });
  more.addEventListener('click', function () { load(false); });
  load(true);
}());
