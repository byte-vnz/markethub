import { selectCategoryRates } from './assignment-rates.js';

const form = document.querySelector('[data-assignment-preview]');
if (form) {
    const status = form.querySelector('[data-rent-preview]');
    let pending;

    async function updateRent() {
        const fields = form.elements;
        const business = fields.namedItem('business_id').selectedOptions[0];
        const rate = selectCategoryRates(form, business.dataset.category);
        pending?.abort();
        status.hidden = !fields.namedItem('stall_id').value || !business.value;
        if (status.hidden) return;

        const payload = { category_rate_id: rate || null };
        for (const name of ['stall_id', 'business_id', 'start_date', 'end_date', 'billing_interval_days', 'daily_cusa']) {
            const field = fields.namedItem(name);
            if (field) payload[name] = field.value || null;
        }
        status.textContent = 'Calculating rent…';
        const request = new AbortController();
        pending = request;
        try {
            const response = await fetch(form.dataset.assignmentPreview, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': fields.namedItem('_token').value,
                },
                body: JSON.stringify(payload),
                signal: request.signal,
            });
            const rent = await response.json();
            if (request.signal.aborted) return;
            if (response.ok) {
                const location = rent.location_type === 'inner' ? 'Inner minimum' : 'Outer maximum';
                const period = rent.billing_cycle === 'fixed_days' ? `every ${rent.billing_days} days` : 'for the starting month';
                status.textContent = `${rent.business_category_name} · ${location} PHP ${rent.rental_rate_sqm}/sqm × ${rent.floor_area} sqm = PHP ${rent.daily_rental}/day. Base rent PHP ${rent.monthly_rental} ${period}.`;
            } else {
                status.textContent = Object.values(rent.errors || {}).flat()[0] || 'Rent preview is unavailable. The rate will be checked when you assign the stall.';
            }
        } catch (error) {
            if (!request.signal.aborted) status.textContent = 'Rent preview is unavailable. The rate will be checked when you assign the stall.';
        }
    }

    form.addEventListener('change', updateRent);
    updateRent();
}
