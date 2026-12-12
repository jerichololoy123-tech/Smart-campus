(() => {
  const api = `${window.APP_URL || ''}/api/collection`;
  const formatDate = value => new Date(`${value}T12:00:00`).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' });
  const localDate = date => `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
  document.querySelectorAll('[data-collection-card]').forEach(card => {
    const claimId = card.dataset.claimId;
    const method = card.querySelector('[data-method]');
    const date = card.querySelector('[data-date]');
    const dateWrap = card.querySelector('[data-date-wrap]');
    const slotWrap = card.querySelector('[data-slot-wrap]');
    const slots = card.querySelector('[data-slot]');
    const summary = card.querySelector('[data-summary]');
    const error = card.querySelector('[data-error]');
    const success = card.querySelector('[data-success]');
    const description = card.querySelector('[data-method-description]');
    const location = card.querySelector('[data-location]');
    const submit = card.querySelector('[data-submit]');
    let availability = null;
    const showError = message => { error.textContent = message; error.hidden = !message; };
    const load = async () => {
      showError(''); slots.innerHTML = '<option value="">Loading available times…</option>';
      try {
        const params = new URLSearchParams({ claim_id: claimId, date: date.value });
        const response = await fetch(`${api}/availability.php?${params}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error || 'Availability could not be loaded.');
        availability = data; location.textContent = data.collection_location;
        date.min = data.today;
        const maxDate = new Date(`${data.today}T12:00:00`); maxDate.setDate(maxDate.getDate() + data.maximum_advance_days); date.max = localDate(maxDate);
        slots.innerHTML = '';
        if (!data.slots.length) slots.add(new Option('No available times for this date', ''));
        else { slots.add(new Option('Select a time', '')); data.slots.forEach(slot => slots.add(new Option(slot.label, slot.value))); }
        const selected = method.value;
        if (selected === 'WALK_IN') {
          description.textContent = data.walkin.available ? 'Fastest option. Office B must confirm before you travel.' : (data.walkin.reason || 'Walk-in collection is unavailable right now.');
          submit.disabled = !data.walkin.available || data.active_collection;
        } else {
          description.textContent = selected === 'SAME_DAY' ? 'Choose an available time today.' : 'Choose a date and a currently available time.';
          submit.disabled = !data.slots.length || data.active_collection;
        }
        if (data.active_collection) { description.textContent = 'An active collection request already exists for this handover. Follow its status below.'; submit.disabled = true; }
      } catch (err) { showError(err.message); submit.disabled = true; }
      summary.hidden = true;
    };
    const update = () => {
      const value = method.value;
      dateWrap.hidden = value === 'WALK_IN'; slotWrap.hidden = value === 'WALK_IN';
      if (value === 'SAME_DAY' && availability) date.value = availability.today;
      if (value === 'SAME_DAY' && availability && !availability.same_day_enabled) { showError('Same-day appointments are temporarily disabled. Choose another date.'); submit.disabled = true; return; }
      load();
    };
    method.addEventListener('change', update);
    date.addEventListener('change', () => { if (method.value === 'SAME_DAY' && availability && date.value !== availability.today) date.value = availability.today; load(); });
    slots.addEventListener('change', () => { summary.hidden = !slots.value; if (slots.value) summary.textContent = `Confirm ${formatDate(slots.value.slice(0, 10))} at ${slots.options[slots.selectedIndex].text} · ${location.textContent}. Bring your active campus ID.`; submit.disabled = !slots.value; });
    submit.addEventListener('click', async () => {
      const isWalkin = method.value === 'WALK_IN';
      const selectedSlot = slots.value;
      if (!isWalkin && !selectedSlot) { showError('Select an available appointment time first.'); return; }
      const summaryText = isWalkin ? `Request walk-in collection at ${location.textContent}. Wait for Office B confirmation before travelling.` : `Book ${formatDate(selectedSlot.slice(0, 10))} at ${slots.options[slots.selectedIndex].text} at ${location.textContent}.`;
      summary.textContent = summaryText; summary.hidden = false;
      if (!window.confirm(`${summaryText}\n\nContinue?`)) return;
      submit.disabled = true; showError('');
      try {
        const response = await fetch(`${api}/request.php`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ csrf_token: window.CSRF, claim_id: claimId, method: isWalkin ? 'WALK_IN' : 'APPOINTMENT', scheduled_at: isWalkin ? '' : selectedSlot }) });
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error || 'Request could not be saved.');
        success.textContent = `${data.message} Reference: ${data.reference}. ${data.location}.`;
        success.hidden = false; submit.hidden = true; method.disabled = true; date.disabled = true; slots.disabled = true;
      } catch (err) { showError(err.message); submit.disabled = false; }
    });
    date.min = new Date().toLocaleDateString('en-CA');
    update();
  });
})();
