(() => {
    'use strict';

    const copy = async (text) => {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return;
        }
        // The panel may be served over plain HTTP on a LAN.
        const field = document.createElement('textarea');
        field.value = text;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        const ok = document.execCommand('copy');
        field.remove();
        if (!ok) throw new Error('copy failed');
    };

    document.querySelectorAll('[data-reveal]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = button.previousElementSibling;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'پنهان' : 'نمایش';
            button.setAttribute('aria-pressed', String(show));
        });
    });

    document.querySelectorAll('.sec-action').forEach((item) => {
        item.addEventListener('toggle', () => { if (item.open) item.querySelector('input[type="password"]')?.focus(); });
    });

    document.querySelectorAll('[data-digits]').forEach((input) => {
        const clean = (value) => value
            .replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x06f0)
            .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x0660)
            .replace(/\D/g, '').slice(0, 6);
        input.addEventListener('input', () => { input.value = clean(input.value); });
    });

    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            try { await copy(button.dataset.copy); button.textContent = 'کپی شد'; }
            catch (e) { button.textContent = 'کپی نشد'; }
        });
    });

    // Rendered locally: the TOTP secret never leaves the browser.
    document.querySelectorAll('[data-qr]').forEach((box) => {
        if (typeof window.qrcode !== 'function') return;
        const qr = window.qrcode(0, 'M');
        qr.addData(box.dataset.qr);
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
        box.hidden = false;
    });

    const codes = [...document.querySelectorAll('#mfa-recovery-codes code')].map((el) => el.textContent.trim());
    if (codes.length) {
        const status = document.getElementById('copy-recovery-status');
        document.getElementById('copy-recovery-codes').addEventListener('click', async () => {
            try { await copy(codes.join('\n')); status.textContent = 'همه کدها کپی شدند.'; }
            catch (e) { status.textContent = 'کپی خودکار انجام نشد؛ کدها را دستی انتخاب کنید.'; }
        });
        document.getElementById('download-recovery-codes').addEventListener('click', () => {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([codes.join('\r\n') + '\r\n'], { type: 'text/plain' }));
            link.download = 'hd-radius-recovery-codes.txt';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        });
        document.getElementById('print-recovery-codes').addEventListener('click', () => window.print());
    }
})();
