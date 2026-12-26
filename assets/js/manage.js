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
})();
