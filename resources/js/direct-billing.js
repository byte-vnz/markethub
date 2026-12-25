const form = document.querySelector('[data-direct-billing]');

if (form) {
    const fields = form.elements;
    const final = fields.namedItem('final_amount');
    const particulars = fields.namedItem('particulars');
    const details = form.querySelector('[data-billing-details]');
    const message = form.querySelector('[data-quote-message]');
    const lines = form.querySelector('[data-quote-lines]');
    const warnings = form.querySelector('[data-quote-warnings]');
    const reset = form.querySelector('[data-reset-billing-amount]');
    const manual = form.querySelector('[data-custom-billing-amount]');
    const save = form.querySelector('[data-save-billing]');
    let pending;
    let suggestion;
    let lastComputedAmount;

    function updateAmount() {
        const deposit = particulars.value === 'security_deposit';
        manual.hidden = deposit || !final.value;
        reset.hidden = deposit || !suggestion || !final.value;
        final.placeholder = deposit ? '' : suggestion || '';
        final.required = deposit;
    }

    function listItem(text) {
        const item = document.createElement('li');
        item.textContent = text;
        return item;
    }

    async function refresh() {
        pending?.abort();
        const payload = Object.fromEntries(['assignment_id', 'particulars', 'period_from', 'period_to'].map(name => [name, fields.namedItem(name).value]));
        const request = new AbortController();
        pending = request;
        lines.replaceChildren();
        warnings.replaceChildren();
        details.hidden = true;
        updateAmount();
        if (!payload.assignment_id) {
            suggestion = null;
            message.textContent = '';
            updateAmount();
            return;
        }
        message.textContent = 'Retrieving the stall and rental details…';
        // Retrieve the stall even while the operator is entering the date pair.
        if (!payload.period_from || !payload.period_to) {
            payload.period_from = '';
            payload.period_to = '';
        }

        try {
            const response = await fetch(form.dataset.previewUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': fields.namedItem('_token').value },
                body: JSON.stringify(payload),
                signal: request.signal,
            });
            const quote = await response.json();
            if (request.signal.aborted) return;
            suggestion = quote.computed_amount || null;
            if (quote.basis) {
                for (const field of details.querySelectorAll('[data-basis]')) {
                    const value = quote.basis[field.dataset.basis];
                    field.textContent = field.dataset.basis === 'location_type' && value
                        ? value[0].toUpperCase() + value.slice(1) : value ?? '—';
                }
                details.hidden = false;
            }
            if (!response.ok || quote.issue) {
                message.textContent = quote.issue || Object.values(quote.errors || {}).flat()[0] || 'The rental details could not be retrieved.';
            } else if (suggestion !== null) {
                const changed = lastComputedAmount !== undefined && lastComputedAmount !== suggestion && final.value;
                lastComputedAmount = suggestion;
                message.textContent = `${quote.billing_days} billing days. Computed Billing Amount PHP ${suggestion}.${changed ? ' The computed amount changed. Your manual amount is still entered.' : ''}`;
                lines.replaceChildren(...quote.segments.map(segment => listItem(
                    `${segment.from} to ${segment.to} · ${segment.days} days × PHP ${segment.daily_rental} · ${segment.override_id ? 'Approved rental override' : 'Base rent'} · PHP ${segment.amount}`
                )));
            } else {
                message.textContent = payload.particulars === 'security_deposit' ? 'Enter the security deposit amount.' : 'Enter both dates to calculate the rental amount.';
            }
            warnings.replaceChildren(...(quote.warnings || []).map(text => {
                const item = listItem(text);
                item.className = 'notice';
                return item;
            }));
        } catch (error) {
            if (request.signal.aborted) return;
            suggestion = null;
            message.textContent = 'Preview unavailable. MarketHub will verify the billing details on save.';
        }
        updateAmount();
    }

    for (const name of ['assignment_id', 'particulars', 'period_from', 'period_to']) {
        fields.namedItem(name).addEventListener('change', refresh);
    }
    final.addEventListener('input', updateAmount);
    reset.addEventListener('click', () => {
        final.value = '';
        updateAmount();
        final.focus();
    });
    form.addEventListener('submit', () => { save.disabled = true; });
    window.addEventListener('pageshow', () => { save.disabled = false; });
    refresh();
}
