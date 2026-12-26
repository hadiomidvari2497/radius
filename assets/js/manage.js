(() => {
    'use strict';

    // Copy (works on plain-HTTP LAN installs too).
    document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', () => {
        const area = document.createElement('textarea');
        area.value = button.dataset.copy;
        document.body.append(area);
        area.select();
        if (document.execCommand('copy')) button.textContent = '✓';
        area.remove();
    }));

    // Account history tabs.
    const tabs = [...document.querySelectorAll('[role="tab"]')];
    const show = (active) => tabs.forEach((tab) => {
        tab.setAttribute('aria-selected', String(tab === active));
        document.getElementById(tab.getAttribute('aria-controls')).hidden = tab !== active;
    });
    tabs.forEach((tab) => tab.addEventListener('click', () => show(tab)));
    if (tabs.length) show(tabs[0]);

    // Plan search and status filter.
    const search = document.getElementById('mx-plan-search');
    if (!search) return;
    let status = '';
    const buttons = [...document.querySelectorAll('[data-filter]')];
    const apply = () => {
        const term = search.value.trim().toLowerCase();
        document.querySelectorAll('.mx-plan').forEach((card) => {
            card.hidden = !card.dataset.name.includes(term) || (status !== '' && card.dataset.active !== status);
        });
    };
    search.addEventListener('input', apply);
    buttons.forEach((button) => button.addEventListener('click', () => {
        status = button.dataset.filter;
        buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
        apply();
    }));

    // Duplicate: fill the create form from an existing plan's edit form.
    document.querySelectorAll('[data-clone]').forEach((button) => button.addEventListener('click', () => {
        const source = document.querySelector(`#${button.dataset.clone} form`);
        const modal = document.getElementById('modal-create-plan');
        if (!source || !modal) return;
        ['name', 'description', 'duration_days', 'simultaneous_use', 'limit_mode', 'upload_limit_gb', 'download_limit_gb', 'total_limit_gb']
            .forEach((name) => { modal.querySelector(`[name="${name}"]`).value = source.querySelector(`[name="${name}"]`).value; });
        modal.querySelector('[name="name"]').value += ' ' + button.dataset.suffix;
        modal.querySelector('[name="limit_mode"]').dispatchEvent(new Event('change'));
        modal.classList.add('open');
    }));
})();
