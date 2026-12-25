const stallForm = document.querySelector('[data-stall-rental-preview]');

if (stallForm) {
    const fields = stallForm.elements;
    const category = fields.namedItem('stall_category_id');
    const parent = stallForm.querySelector('[data-stall-rental-parent]');
    const amount = stallForm.querySelector('[data-stall-rental-amount]');
    let pending;

    async function refresh() {
        pending?.abort();
        const payload = Object.fromEntries(['stall_category_id', 'location_type', 'area'].map(name => [name, fields.namedItem(name).value]));
        parent.textContent = category.selectedOptions[0]?.dataset.parent || '—';
        if (!payload.stall_category_id || !payload.location_type || Number(payload.area) <= 0) {
            amount.textContent = 'Choose a stall category, location and positive floor area to see the daily rent.';
            return;
        }
        const request = new AbortController();
        pending = request;
        amount.textContent = 'Calculating daily rent…';
        try {
            const response = await fetch(stallForm.dataset.stallRentalPreview, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': fields.namedItem('_token').value },
                body: JSON.stringify(payload),
                signal: request.signal,
            });
            const rent = await response.json();
            if (request.signal.aborted) return;
            amount.textContent = response.ok
                ? `${rent.location_type === 'inner' ? 'Inner minimum' : 'Outer maximum'} PHP ${rent.rental_rate_sqm}/sq. m × ${rent.floor_area} sq. m = PHP ${rent.daily_rental} per day.`
                : Object.values(rent.errors || {}).flat()[0] || 'Daily rent is unavailable.';
        } catch (error) {
            if (!request.signal.aborted) amount.textContent = 'Daily rent preview is unavailable.';
        }
    }

    for (const name of ['stall_category_id', 'location_type', 'area']) fields.namedItem(name).addEventListener('change', refresh);
    refresh();
}
