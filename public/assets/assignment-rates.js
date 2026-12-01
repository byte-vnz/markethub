export function selectCategoryRates(container, category) {
    const select = container.querySelector('[data-category-rate]');
    const matches = Array.from(select.options).filter(option => option.value && option.dataset.category === category);
    for (const option of select.options) {
        option.hidden = Boolean(option.value && option.dataset.category !== category);
        option.disabled = option.hidden;
    }
    if (matches.length === 1) {
        select.value = matches[0].value;
    } else if (!matches.some(option => option.value === select.value)) {
        select.value = '';
    }
    select.closest('[data-rate-field]').hidden = matches.length < 2 && select.getAttribute('aria-invalid') !== 'true';
    return select.value;
}
