<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';
$U = current_user();
$PAGE_TITLE = 'Browse found items';
$finderFilter = filter_var($_GET['finder_id'] ?? 0, FILTER_VALIDATE_INT);
$finderFilter = $finderFilter === false || $finderFilter < 0 ? 0 : (int)$finderFilter;
$categories = $pdo->query("SELECT category_id, name FROM categories WHERE is_active=1 ORDER BY name")->fetchAll();
$locations  = $pdo->query("SELECT location_id, name FROM locations WHERE is_active=1 ORDER BY name")->fetchAll();
$possibleMatches = [];
if ($U['role_name'] === 'student') {
    $matchStmt = $pdo->prepare(
        "SELECT m.match_id, m.score, li.name AS lost_name,
                fr.found_report_id, fi.name AS found_name, fi.reference_code,
                (SELECT p.file_reference FROM item_photos p
                  WHERE p.item_id=fi.item_id AND p.visibility='PUBLIC'
                    AND fi.status<>'READY_FOR_RELEASE'
                  ORDER BY p.photo_id LIMIT 1) AS photo
           FROM matches m
           JOIN lost_reports lr ON lr.lost_report_id=m.lost_report_id
           JOIN items li ON li.item_id=lr.item_id
           JOIN found_reports fr ON fr.found_report_id=m.found_report_id
           JOIN items fi ON fi.item_id=fr.item_id
          WHERE lr.reporter_user_id=? AND m.status<>'REJECTED'
            AND fr.status IN ('OPEN','MATCHED')
            AND fr.publicly_available_at IS NOT NULL
            AND fi.status IN ('UNDER_REVIEW','POSSIBLE_MATCH','CLAIM_PENDING','READY_FOR_RELEASE')
            AND EXISTS (SELECT 1 FROM custody_records cu
                         WHERE cu.item_id=fi.item_id AND cu.status='IN_CUSTODY')
          ORDER BY m.score DESC, fr.found_at DESC LIMIT 3"
    );
    $matchStmt->execute([$U['user_id']]);
    $possibleMatches = $matchStmt->fetchAll();
}
require __DIR__ . '/../includes/header.php';
?>
<nav class="browse-tabs" aria-label="Find items">
  <a href="<?= e(portal_context_url(APP_URL . '/student/browse-lost.php', 'student')) ?>">Lost Items</a>
  <a href="<?= e(portal_context_url(APP_URL . '/student/browse.php', 'student')) ?>" aria-current="page">Found Items</a>
</nav>
<?php if ($possibleMatches): ?>
<section class="card">
  <div class="card-head"><h2>Possible matches for your lost reports</h2><a href="<?= APP_URL ?>/student/my-reports.php">Review all matches</a></div>
  <p class="muted">These are suggestions based on your lost-item reports, not proof of ownership.</p>
  <div class="items">
    <?php foreach ($possibleMatches as $match): ?>
      <article class="card">
        <?php if ($match['photo'] && item_photo_available($match['photo'])): ?><img class="claim-thumb" src="<?= e(item_photo_url($match['photo'])) ?>" alt="Photo of <?= e($match['found_name']) ?>">
        <?php elseif ($match['photo']): ?><div class="thumb"><span class="ph">Photograph unavailable</span></div>
        <?php else: ?><div class="thumb"><span class="ph">No item photo available</span></div><?php endif; ?>
        <p><span class="badge badge-warn">Possible match · <?= (int)$match['score'] ?>/100</span></p>
        <h3><?= e($match['found_name']) ?></h3>
        <p class="tiny muted">May match your report: <?= e($match['lost_name']) ?> · <?= e($match['reference_code']) ?></p>
        <a class="btn btn-primary btn-sm" href="<?= APP_URL ?>/student/item.php?found=<?= (int)$match['found_report_id'] ?>&amp;match=<?= (int)$match['match_id'] ?>">View Item Details</a>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="card">
  <h2>Browse found items</h2>
  <p class="muted">Explore items reported found within the campus. View item details, see the student or office that reported it, and contact the reporter when permitted. If you recognize an item as yours, submit an official ownership claim for verification.</p>
  <p class="tiny muted">Seeing a possible match does not establish ownership. Staff reviews every claim before an item can be released.</p>
  <p class="tiny muted">Report status, physical office custody, and ownership-claim eligibility are shown separately. Private ownership details and contact information are not shown.</p>
  <?php if ($finderFilter): ?><p class="badge badge-info">Showing this student's found reports</p><?php endif; ?>
  <form id="browseFilters" class="filters browse-filters">
    <?php if ($finderFilter): ?><input type="hidden" name="finder_id" value="<?= $finderFilter ?>"><?php endif; ?>
    <div class="field"><label for="q">Search items</label>
      <input type="search" id="q" name="q" maxlength="120" placeholder="Name or reference"
        title="Search names, descriptions, references, brands, models, colors, categories, or locations"></div>
    <div class="field">
      <label for="category">Category</label>
      <select id="category" name="category_id"><option value="">All categories</option>
        <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="location">Location found</label>
      <select id="location" name="location_id"><option value="">All campus locations</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['location_id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="dateFrom">Found from</label><input type="date" id="dateFrom" name="date_from">
    </div>
    <div class="field">
      <label for="dateTo">Found through</label><input type="date" id="dateTo" name="date_to">
    </div>
    <div class="field">
      <label for="sort">Sort by</label>
      <select id="sort" name="sort">
        <option value="newest">Recently found</option>
        <option value="oldest">Oldest found</option>
        <option value="name">Item name A–Z</option>
        <option value="relevant">Most relevant to my lost reports</option>
      </select>
    </div>
    <div class="field">
      <label for="availability">Ownership-claim status</label>
      <select id="availability" name="claim_availability">
        <option value="">All listed items</option>
        <option value="open">Open for ownership claims</option>
        <option value="not_open">Not open for ownership claims</option>
      </select>
    </div>
    <div class="field">
      <label for="source">Reporting source</label>
      <select id="source" name="source">
        <option value="">All reporting sources</option>
        <option value="student">Student reporter</option>
        <option value="anonymous">Anonymous student reporter</option>
        <option value="office">Office reporter</option>
      </select>
    </div>
    <div class="browse-filter-checks">
      <label class="check"><input type="checkbox" id="withPhoto" name="with_photo" value="1"> With photos</label>
      <label class="check"><input type="checkbox" id="received" name="received" value="1"> Confirmed office custody</label>
    </div>
    <div class="filters-actions btn-row">
      <button class="btn btn-primary" type="submit">Search</button>
      <button class="btn btn-outline" id="clearFilters" type="button">Clear filters</button>
    </div>
  </form>
</section>

<div class="card"><strong id="resultCount" aria-live="polite">Loading items…</strong></div>
<div id="results" class="items" aria-live="polite"></div>
<div id="resultsNote" class="card empty" hidden></div>
<div class="btn-row mt"><button class="btn btn-outline" id="moreBtn" type="button" hidden>Show more</button></div>

<section class="card mt">
  <p class="muted">Found something similar to your lost belonging? Review the item details and submit an official ownership claim through the system.</p>
  <a class="btn btn-outline btn-sm" href="<?= APP_URL ?>/student/report-lost.php">Report a lost item</a>
</section>

<script>
(function () {
  var page = 1;
  var form = document.getElementById('browseFilters');
  var results = document.getElementById('results');
  var note = document.getElementById('resultsNote');
  var more = document.getElementById('moreBtn');
  var resultCount = document.getElementById('resultCount');

  function makeText(tag, className, value) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = value || '';
    return node;
  }

  function card(item) {
    var el = document.createElement('article');
    el.className = 'item-card browse-found';
    var thumb = document.createElement('div');
    thumb.className = 'thumb';
    if (item.photo_url) {
      var image = document.createElement('img');
      image.src = item.photo_url;
      image.alt = 'Photo of ' + item.name;
      image.loading = 'lazy';
      image.onerror = function () {
        thumb.replaceChildren(makeText('span', 'ph', 'Photograph unavailable'));
      };
      thumb.appendChild(image);
    } else {
      thumb.appendChild(makeText('span', 'ph', 'No item photo available'));
    }
    el.appendChild(thumb);

    var body = document.createElement('div');
    body.className = 'body';
    body.appendChild(makeText('span', 'item-type item-type-found', 'FOUND'));
    body.appendChild(makeText('span', 'badge badge-info', item.report_status_label));
    if (item.review_status_label) body.appendChild(makeText('span', 'badge badge-info', 'Review: ' + item.review_status_label));
    body.appendChild(makeText('span', 'ref', item.reference_code));
    body.appendChild(makeText('h3', '', item.name));
    body.appendChild(makeText('p', 'muted tiny', 'Category: ' + item.category));
    if (item.description_excerpt) body.appendChild(makeText('p', 'muted tiny', item.description_excerpt));
    var identifyingSummary = [item.brand, item.model, item.color].filter(Boolean);
    if (identifyingSummary.length) {
      body.appendChild(makeText('p', 'muted tiny', 'Item details: ' + identifyingSummary.join(' · ')));
    }
    body.appendChild(makeText('p', 'muted tiny', 'Found location: ' + item.location));
    body.appendChild(makeText('p', 'muted tiny', 'Date found: ' + item.found_at_h));
    if (item.receiving_office) {
      body.appendChild(makeText('span', 'badge badge-ok', 'IN CUSTODY · Received by ' + item.receiving_office));
      if (item.received_at_h) {
        body.appendChild(makeText('p', 'muted tiny', 'Received by ' + item.receiving_office + ' · ' + item.received_at_h));
      }
    } else {
      body.appendChild(makeText('span', 'badge badge-warn', item.custody_status_label.toUpperCase()));
    }
    if (item.next_action) body.appendChild(makeText('p', 'tiny muted', 'Next: ' + item.next_action));
    var reporter = document.createElement('section');
    reporter.className = 'reporter-card';
    reporter.appendChild(makeText('span', 'reporter-label', item.reporter_name ? 'FOUND BY' : 'REPORTING SOURCE'));
    var reporterLine = document.createElement('div');
    reporterLine.className = 'reporter-line';
    if (item.reporter_student_id) {
      var profileUrl = window.APP_URL + '/student/profile-view.php?student_id='
        + encodeURIComponent(item.reporter_student_id);
      var avatarLink = document.createElement('a');
      avatarLink.href = profileUrl;
      avatarLink.setAttribute('aria-label', 'View profile of ' + item.reporter_name);
      var reporterInitials = item.reporter_name.split(/\s+/).slice(0, 2)
        .map(function (part) { return part.charAt(0); }).join('').toUpperCase();
      if (item.has_reporter_picture) {
        var avatar = document.createElement('img');
        avatar.className = 'student-avatar';
        avatar.src = window.APP_URL + '/api/files/profile-picture.php?student_id='
          + encodeURIComponent(item.reporter_student_id) + '&portal='
          + encodeURIComponent(window.PORTAL_CONTEXT);
        avatar.alt = '';
        avatar.loading = 'lazy';
        avatar.onerror = function () {
          avatarLink.replaceChildren(makeText('span', 'student-avatar', reporterInitials));
        };
        avatarLink.appendChild(avatar);
      } else {
        avatarLink.appendChild(makeText('span', 'student-avatar', reporterInitials));
      }
      reporterLine.appendChild(avatarLink);
      var reporterIdentity = document.createElement('div');
      reporterIdentity.className = 'reporter-identity';
      var nameLink = makeText('a', 'reporter-name', item.reporter_name);
      nameLink.href = profileUrl;
      reporterIdentity.appendChild(nameLink);
      reporterIdentity.appendChild(makeText('span', 'tiny muted',
        (item.reporter_program || 'Program not provided')
        + (item.reporter_year_level ? ' · Year ' + item.reporter_year_level : '')));
      reporterLine.appendChild(reporterIdentity);
    } else {
      reporterLine.appendChild(makeText('strong', '', item.finder_source));
    }
    reporter.appendChild(reporterLine);
    if (item.reporter_student_id) {
      var profileButton = document.createElement('a');
      profileButton.className = 'btn btn-outline btn-sm mt';
      profileButton.href = profileUrl;
      profileButton.textContent = 'View Student Profile';
      reporter.appendChild(profileButton);
    }
    body.appendChild(reporter);
    if (item.claim_status_label) {
      body.appendChild(makeText('span', 'badge ' +
        (item.claim_status_label === 'Awaiting Identity Verification' ? 'badge-muted' : 'badge-warn'),
        item.claim_status_label));
    }
    if (Number(item.open_for_claims) === 1) {
      body.appendChild(makeText('span', 'badge badge-ok', 'OPEN FOR OWNERSHIP CLAIMS'));
      body.appendChild(makeText('p', 'tiny muted', 'This item is recorded in office custody and is eligible for ownership claims. Office verification is required before release.'));
    } else if (Number(item.has_approved_claim) === 1) {
      body.appendChild(makeText('span', 'badge badge-muted', 'RESERVED FOR APPROVED CLAIMANT'));
    } else if (item.custody_status_label === 'Awaiting Physical Submission') {
      body.appendChild(makeText('span', 'badge badge-warn', 'AWAITING PHYSICAL SUBMISSION'));
    } else {
      var reviewLabel = item.review_status_label || 'Submitted';
      var reviewTone = reviewLabel === 'Verified' ? 'badge-ok'
        : (reviewLabel === 'Rejected' || reviewLabel === 'Awaiting Clarification' ? 'badge-warn' : 'badge-info');
      body.appendChild(makeText('span', 'badge ' + reviewTone,
        reviewLabel === 'Submitted' ? 'AWAITING STAFF REVIEW' : reviewLabel.toUpperCase()));
    }
    if (item.match_score !== null && item.match_score !== '') {
      body.appendChild(makeText('p', 'tiny', 'Possible match to your lost report · ' + item.match_score + '/100'));
    }
    el.appendChild(body);

    var foot = document.createElement('div');
    foot.className = 'foot action-area';
    var details = document.createElement('a');
    details.className = 'btn btn-outline btn-sm';
    details.href = window.APP_URL + '/student/item.php?found=' + encodeURIComponent(item.found_report_id);
    details.textContent = 'View Item Details';
    foot.appendChild(details);
    if (Number(item.can_message_reporter) === 1) {
      var message = document.createElement('a');
      message.className = 'btn btn-outline btn-sm';
      message.href = window.APP_URL + '/student/chat.php?found=' + encodeURIComponent(item.found_report_id);
      message.textContent = 'Message Student';
      foot.appendChild(message);
    }
    if (Number(item.can_claim) === 1) {
      var claim = document.createElement('a');
      claim.className = 'btn btn-primary btn-sm';
      claim.href = details.href + '#claim-form';
      claim.textContent = 'Submit Ownership Claim';
      foot.appendChild(claim);
    }
    el.appendChild(foot);
    return el;
  }

  var activeSearch = null;
  var searchSequence = 0;
  var isLoading = false;

  function load(reset) {
    if (reset) {
      searchSequence++;
      if (activeSearch) activeSearch.abort();
      page = 1;
      results.replaceChildren(makeText('div', 'skeleton', ''));
      resultCount.textContent = 'Searching…';
      note.hidden = true;
      more.hidden = true;
    } else if (isLoading) {
      return;
    }
    var sequence = searchSequence;
    var requestedPage = reset ? 1 : page + 1;
    var params = new URLSearchParams(new FormData(form));
    params.set('page', String(requestedPage));
    activeSearch = new AbortController();
    isLoading = true;
    more.disabled = true;
    fetch(window.APP_URL + '/api/items/search.php?' + params.toString(), {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'Accept': 'application/json' },
      signal: activeSearch.signal
    })
      .then(function (response) {
        var contentType = response.headers.get('content-type') || '';
        if (contentType.toLowerCase().indexOf('application/json') === -1) {
          throw new Error(response.status === 401
            ? 'Your session has expired. Sign in again.'
            : 'The server returned an invalid response.');
        }
        return response.json().then(function (body) {
          if (!body || typeof body !== 'object' || Array.isArray(body)
              || !response.ok || body.ok !== true
              || !Array.isArray(body.items)
              || !Number.isFinite(Number(body.total))
              || typeof body.has_more !== 'boolean') {
            throw new Error(body && typeof body.error === 'string'
              ? body.error
              : 'The server returned an invalid response.');
          }
          return body;
        });
      })
      .then(function (body) {
        if (sequence !== searchSequence) return;
        if (reset) results.replaceChildren();
        body.items.forEach(function (item) { results.appendChild(card(item)); });
        page = requestedPage;
        resultCount.textContent = body.total + (body.total === 1 ? ' matching item' : ' matching items');
        more.hidden = !body.has_more;
        note.hidden = body.total > 0;
        if (!body.total) {
          note.replaceChildren(
            makeText('h3', '', 'No found items match your search.'),
            makeText('p', 'muted', 'Try another category or check back later.')
          );
        }
      })
      .catch(function (error) {
        if (error.name === 'AbortError' || sequence !== searchSequence) return;
        if (reset) results.replaceChildren();
        resultCount.textContent = 'Unable to load found items.';
        note.hidden = false;
        var message = error.message === 'Your session has expired. Sign in again.'
          ? error.message
          : 'Unable to load found items. Please try again.';
        var retry = document.createElement('button');
        retry.type = 'button';
        retry.className = 'btn btn-outline btn-sm mt';
        retry.textContent = 'Retry';
        retry.addEventListener('click', function () { load(true); });
        note.replaceChildren(
          makeText('p', 'muted', message),
          retry
        );
      })
      .finally(function () {
        if (sequence !== searchSequence) return;
        isLoading = false;
        activeSearch = null;
        more.disabled = false;
      });
  }

  form.addEventListener('submit', function (event) { event.preventDefault(); load(true); });
  form.querySelectorAll('select, input[type="date"], input[type="checkbox"]').forEach(function (field) {
    field.addEventListener('change', function () { load(true); });
  });
  document.getElementById('q').addEventListener('keydown', function (event) {
    if (event.key === 'Enter') { event.preventDefault(); load(true); }
  });
  document.getElementById('clearFilters').addEventListener('click', function () {
    form.reset();
    load(true);
  });
  more.addEventListener('click', function () { load(false); });
  load(true);
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
