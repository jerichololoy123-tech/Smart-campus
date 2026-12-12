(() => {
  const dateOnly = value => new Date(`${value}T12:00:00`).toLocaleDateString('en-CA');
  const localDate = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

  document.querySelectorAll('[data-slot-picker]').forEach(form => {
    const claimId = form.dataset.claimId;
    const date = form.querySelector('[data-slot-date]');
    const select = form.querySelector('[data-slot-select]');
    const hidden = form.querySelector('[data-slot-value]');
    const message = form.querySelector('[data-slot-message]');
    const actionField = form.querySelector('[name="action"]');
    const gatedButtons = [
      ...form.querySelectorAll('button[type="submit"]'),
      ...form.querySelectorAll('[data-submit-value="SCHEDULE"]')
    ];
    let loadSequence = 0;
    let loadedDate = '';

    const setScheduleEnabled = enabled => {
      gatedButtons.forEach(button => { button.disabled = !enabled; });
    };

    const load = async () => {
      const sequence = ++loadSequence;
      loadedDate = '';
      hidden.value = '';
      select.disabled = true;
      setScheduleEnabled(false);
      message.hidden = false;
      message.textContent = 'Loading available times…';
      message.className = 'tiny muted';
      message.setAttribute('role', 'status');
      select.innerHTML = '<option value="">Loading available times…</option>';

      try {
        const query = new URLSearchParams({ claim_id: claimId, date: date.value });
        const response = await fetch(`${window.APP_URL}/api/collection/availability.php?${query}`, {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' }
        });
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.error || 'Availability could not be loaded.');
        if (sequence !== loadSequence) return;

        select.innerHTML = '';
        if (!data.slots.length) {
          select.add(new Option('No available times for this date', ''));
        } else {
          select.add(new Option('Choose an available time', ''));
          data.slots.forEach(slot => select.add(new Option(slot.label, slot.value)));
        }
        date.min = data.today;
        const maximum = new Date(`${data.today}T12:00:00`);
        maximum.setDate(maximum.getDate() + Number(data.maximum_advance_days));
        date.max = dateOnly(localDate(maximum));
        loadedDate = date.value;
        message.textContent = data.slots.length
          ? `Available at ${data.collection_location} · ${data.timezone}`
          : `No collection times are available for ${date.value}. Choose another date.`;
        message.className = data.slots.length ? 'tiny muted' : 'alert alert-warn mt';
        select.disabled = false;
      } catch (error) {
        if (sequence !== loadSequence) return;
        select.innerHTML = '<option value="">Availability unavailable</option>';
        message.textContent = error.message || 'Availability could not be loaded.';
        message.className = 'alert alert-warn mt';
        message.setAttribute('role', 'alert');
        loadedDate = '';
      }
    };

    date.addEventListener('change', load);
    select.addEventListener('change', () => {
      // Keep the backend's canonical local ISO value, e.g. 2026-11-19T09:00.
      // The PHP endpoint normalizes it to a Manila DATETIME for database checks.
      hidden.value = select.value;
      message.hidden = false;
      message.className = select.value ? 'tiny muted' : 'alert alert-warn mt';
      message.textContent = select.value
        ? `Selected ${select.options[select.selectedIndex].text} for ${date.value}.`
        : 'Choose an available appointment time.';
      setScheduleEnabled(Boolean(select.value) && loadedDate === date.value);
    });

    form.addEventListener('submit', event => {
      const action = (actionField?.value || '').toUpperCase();
      const schedules = ['SCHEDULE', 'CREATE', 'EDIT', 'RESCHEDULE', 'RESTORE'].includes(action);
      if (schedules && (!hidden.value || loadedDate !== date.value || hidden.value !== select.value)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        message.className = 'alert alert-warn mt';
        message.textContent = loadedDate !== date.value
          ? 'Wait for availability to load for the selected date.'
          : 'Choose an available time before saving this appointment.';
        message.hidden = false;
      }
    }, true);

    load();
  });
})();
