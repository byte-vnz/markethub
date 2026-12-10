import { selectCategoryRates } from './assignment-rates.js';

const form = document.querySelector('[data-assignment-preview]');
if (form) {
    const status = form.querySelector('[data-rent-preview]');
    const stallRows = [...form.querySelectorAll('[data-stall-row]')];
    const businessSelect = form.elements.namedItem('business_id');
    let pending;

    form.querySelectorAll('[data-filter-control]').forEach(control => { control.hidden = false; });
    form.querySelector('[data-stall-filter]')?.addEventListener('input', event => {
        const search = event.target.value.trim().toLowerCase();
        stallRows.forEach(row => { row.hidden = !row.textContent.toLowerCase().includes(search); });
    });
    form.querySelector('[data-business-filter]')?.addEventListener('input', event => {
        const search = event.target.value.trim().toLowerCase();
        for (const option of businessSelect.options) {
            option.hidden = !!option.value && !option.selected && !option.textContent.toLowerCase().includes(search);
        }
    });

    async function updateRent() {
        const fields = form.elements;
        const business = businessSelect.selectedOptions[0];
        const rate = selectCategoryRates(form, business.dataset.category);
        pending?.abort();
        const selected = stallRows.filter(row => row.querySelector('input').checked).map(row => ({
            id: row.querySelector('input').value,
            label: row.querySelector('span').textContent.trim(),
        }));
        const single = fields.namedItem('stall_id');
        if (single?.value) selected.push({ id: single.value, label: single.selectedOptions[0].textContent.trim() });
        status.hidden = !selected.length || !business.value;
        if (status.hidden) return;
        if (selected.length > 50) {
            status.textContent = 'Select no more than 50 stalls per save.';
            return;
        }

        const payload = { category_rate_id: rate || null };
        for (const name of ['business_id', 'start_date', 'end_date', 'billing_interval_days', 'daily_cusa']) {
            const field = fields.namedItem(name);
            if (field) payload[name] = field.value || null;
        }
        status.textContent = 'Calculating rent…';
        const request = new AbortController();
        pending = request;
        const results = await Promise.all(selected.map(async ({ id, label }) => {
            const fallback = 'Rent preview unavailable. The rate will be checked on save.';
            try {
                const response = await fetch(form.dataset.assignmentPreview, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': fields.namedItem('_token').value,
                    },
                    body: JSON.stringify({ ...payload, stall_id: id }),
                    signal: request.signal,
                });
                const rent = await response.json();
                if (response.ok) {
                    const location = rent.location_type === 'inner' ? 'Inner minimum' : 'Outer maximum';
                    const period = rent.billing_cycle === 'fixed_days' ? `every ${rent.billing_days} days` : 'for the starting month';
                    return `${label}: ${location} PHP ${rent.rental_rate_sqm}/sqm × ${rent.floor_area} sqm = PHP ${rent.daily_rental}/day. Base rent PHP ${rent.monthly_rental} ${period}.`;
                }
                return `${label}: ${Object.values(rent.errors || {}).flat()[0] || fallback}`;
            } catch (error) {
                return `${label}: ${fallback}`;
            }
        }));
        if (request.signal.aborted) return;
        const summary = document.createElement('ul');
        summary.className = 'list-disc pl-5';
        for (const result of results) {
            const item = document.createElement('li');
            item.textContent = result;
            summary.append(item);
        }
        status.replaceChildren(document.createTextNode(`Selected stalls (${selected.length})`), summary);
    }

    form.addEventListener('change', updateRent);
    updateRent();
}
