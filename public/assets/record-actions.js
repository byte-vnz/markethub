const icons = document.querySelector('#record-action-icons')?.content;

if (icons) {
    const tooltip = document.createElement('div');
    tooltip.className = 'record-action-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    document.body.append(tooltip);
    let tipAnchor;
    let timer;
    let dismissTimer;
    let opened;
    let serial = 0;

    function icon(name) {
        return icons.querySelector('[data-icon="' + name + '"]').firstElementChild.cloneNode(true);
    }

    function showLayer(layer) {
        layer.hidden = false;
        if (typeof layer.showPopover === 'function') {
            layer.setAttribute('popover', 'manual');
            layer.showPopover();
        }
    }

    function hideLayer(layer) {
        if (layer.hasAttribute('popover')) layer.hidePopover();
        layer.hidden = true;
    }

    function position(layer, trigger, above) {
        const anchor = trigger.getBoundingClientRect();
        const width = document.documentElement.clientWidth;
        const height = document.documentElement.clientHeight;
        const box = layer.getBoundingClientRect();
        const left = above ? anchor.left + (anchor.width - box.width) / 2 : anchor.right - box.width;
        const topFits = anchor.top >= box.height + 14;
        const bottomFits = height - anchor.bottom >= box.height + 14;
        const useTop = above ? topFits : !bottomFits && (topFits || anchor.top > height - anchor.bottom);
        const top = useTop ? anchor.top - box.height - 6 : anchor.bottom + 6;
        layer.style.left = Math.max(8, Math.min(left, width - box.width - 8)) + 'px';
        layer.style.top = Math.max(8, Math.min(top, height - box.height - 8)) + 'px';
    }

    function hideTip() {
        clearTimeout(timer);
        clearTimeout(dismissTimer);
        tipAnchor = null;
        hideLayer(tooltip);
    }

    function scheduleTip(control) {
        if (control === tipAnchor) clearTimeout(dismissTimer);
        if (control === tipAnchor || !control?.classList.contains('record-action-icon') || control.getAttribute('aria-expanded') === 'true') return;
        hideTip();
        tipAnchor = control;
        timer = setTimeout(() => {
            if (!control.isConnected) return hideTip();
            tooltip.textContent = control.dataset.actionTip;
            showLayer(tooltip);
            position(tooltip, control, true);
        }, 250);
    }

    function closeOverflow(restoreFocus = false) {
        if (!opened) return;
        const { panel, trigger } = opened;
        opened = null;
        hideLayer(panel);
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus && trigger.isConnected) trigger.focus();
    }

    function enhance(group) {
        if (group.dataset.enhanced) return;
        const actions = [...group.querySelectorAll('[data-action-icon]')]
            .filter(control => control.closest('[data-record-actions]') === group);
        if (!actions.length) return;
        group.dataset.enhanced = 'true';
        actions.sort((first, second) => Number(first.dataset.actionPriority || 50) - Number(second.dataset.actionPriority || 50));
        const overflow = actions.length > 3;
        const panel = document.createElement('div');
        panel.className = 'record-action-overflow';
        panel.id = 'record-overflow-' + ++serial;
        panel.hidden = true;
        const items = actions.map((control, index) => {
            const visualLabel = control.cloneNode(true);
            visualLabel.querySelectorAll('.sr-only').forEach(node => node.remove());
            const label = control.dataset.actionLabel || visualLabel.textContent.trim().replace(/\s+/g, ' ');
            const name = control.getAttribute('aria-label') || control.textContent.trim().replace(/\s+/g, ' ');
            const original = document.createElement('span');
            original.className = 'record-action-label';
            original.append(...control.childNodes);
            control.append(icon(control.dataset.actionIcon), original);
            control.setAttribute('aria-label', name === visualLabel.textContent.trim() ? label : name);
            control.dataset.actionTip = label;
            control.classList.add('record-action', overflow && index >= 3 ? 'record-action-text' : 'record-action-icon');
            if (control.dataset.actionDanger !== undefined || control.classList.contains('danger')) control.classList.add('record-action-danger');
            const container = control.matches('summary') ? control.parentElement : control.closest('form, [data-action-wrapper]');
            return container && group.contains(container) ? container : control;
        });
        items.forEach((item, index) => (overflow && index >= 3 ? panel : group).append(item));
        if (!overflow) return;
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'record-action record-action-icon';
        trigger.dataset.actionTip = 'More actions';
        trigger.setAttribute('aria-label', 'More actions');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-controls', panel.id);
        trigger.append(icon('more'));
        group.append(trigger, panel);
        trigger.addEventListener('click', () => {
            hideTip();
            if (opened?.trigger === trigger) return closeOverflow();
            closeOverflow();
            opened = { panel, trigger };
            trigger.setAttribute('aria-expanded', 'true');
            showLayer(panel);
            position(panel, trigger, false);
            panel.querySelector('.record-action:not(:disabled)')?.focus();
        });
    }

    document.querySelectorAll('[data-record-actions]').forEach(enhance);
    new MutationObserver(mutations => {
        mutations.forEach(mutation => mutation.addedNodes.forEach(node => {
            if (!(node instanceof Element)) return;
            if (node.matches('[data-record-actions]')) enhance(node);
            node.querySelectorAll('[data-record-actions]').forEach(enhance);
        }));
        if (opened && !opened.trigger.isConnected) closeOverflow();
        if (tipAnchor && !tipAnchor.isConnected) hideTip();
    }).observe(document.body, { childList: true, subtree: true });

    document.addEventListener('pointerover', event => {
        if (event.pointerType === 'mouse') scheduleTip(event.target.closest('[data-action-tip]'));
    });
    document.addEventListener('pointerout', event => {
        if (tipAnchor?.contains(event.target) && !tipAnchor.contains(event.relatedTarget) &&
            !tipAnchor.matches(':focus-visible')) {
            dismissTimer = setTimeout(hideTip, 175);
        }
    });
    tooltip.addEventListener('pointerenter', () => clearTimeout(dismissTimer));
    tooltip.addEventListener('pointerleave', () => {
        if (!tipAnchor?.matches(':focus-visible')) dismissTimer = setTimeout(hideTip, 175);
    });
    document.addEventListener('focusin', event => {
        if (opened && event.target !== opened.trigger && !opened.panel.contains(event.target)) closeOverflow();
        scheduleTip(event.target.closest('[data-action-tip]'));
    });
    document.addEventListener('focusout', event => {
        if (tipAnchor === event.target) hideTip();
    });
    document.addEventListener('pointerdown', event => {
        hideTip();
        if (opened && !opened.trigger.contains(event.target) && !opened.panel.contains(event.target)) closeOverflow();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || (!opened && !tipAnchor) || event.defaultPrevented) return;
        event.preventDefault();
        closeOverflow(true);
        hideTip();
    });
    function reposition() {
        if (opened) position(opened.panel, opened.trigger, false);
        if (tipAnchor && !tooltip.hidden) position(tooltip, tipAnchor, true);
    }
    window.addEventListener('resize', reposition);
    window.addEventListener('scroll', reposition, true);
}
