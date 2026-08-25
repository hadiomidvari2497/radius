/**
 * assets/js/app.js
 * رفتارهای ساده‌ی UI: سایدبار موبایل، مودال‌ها، تایید عملیات با SweetAlert2
 *
 * نکته‌ی مهم: تمام listener ها با event delegation (روی document) ثبت شده‌اند،
 * نه روی هر عنصر تک‌تک. این یعنی برای محتوایی که بعداً با innerHTML اضافه می‌شود
 * (مثل جداول لایو در accounts.php/online.php) هم بدون نیاز به کد اضافه کار می‌کند.
 */

(function () {
    // ---- Sidebar toggle (موبایل) ----
    document.addEventListener('DOMContentLoaded', function () {
        var menuToggle = document.querySelector('.menu-toggle');
        var sidebar = document.querySelector('.sidebar');
        var overlay = document.querySelector('.sidebar-overlay');

        if (menuToggle && sidebar && overlay) {
            menuToggle.addEventListener('click', function () {
                sidebar.classList.toggle('open');
                overlay.classList.toggle('open');
            });
            overlay.addEventListener('click', function () {
                sidebar.classList.remove('open');
                overlay.classList.remove('open');
            });
        }
    });

    // ---- Modal handling (delegation) ----
    document.addEventListener('click', function (e) {
        var openBtn = e.target.closest('[data-modal-open]');
        if (openBtn) {
            var modal = document.getElementById(openBtn.getAttribute('data-modal-open'));
            if (modal) modal.classList.add('open');
            return;
        }

        var closeBtn = e.target.closest('[data-modal-close]');
        if (closeBtn) {
            var modalToClose = closeBtn.closest('.modal-overlay');
            if (modalToClose) modalToClose.classList.remove('open');
            return;
        }

        if (e.target.classList.contains('modal-overlay')) {
            e.target.classList.remove('open');
        }
    });

    // ---- تایید قبل از حذف/عملیات حساس با SweetAlert2 (delegation برای فرم‌های استاتیک و داینامیک) ----
    // data-confirm می‌تواند روی خود <form> یا روی یک دکمه/لینک باشد.
    var confirmedForms = new WeakSet();

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!form.hasAttribute('data-confirm')) return;
        if (confirmedForms.has(form)) return; // اجازه‌ی عبور submit واقعی بعد از تأیید

        e.preventDefault();
        runConfirm(form.getAttribute('data-confirm'), function () {
            confirmedForms.add(form);
            form.submit();
        });
    }, true);

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-confirm]');
        if (!trigger || trigger.tagName === 'FORM') return; // فرم‌ها از طریق submit handler بالا مدیریت می‌شوند

        e.preventDefault();
        var form = trigger.closest('form');
        runConfirm(trigger.getAttribute('data-confirm'), function () {
            if (form) {
                confirmedForms.add(form);
                form.submit();
            } else {
                trigger.removeAttribute('data-confirm');
                trigger.click();
            }
        });
    });

    function runConfirm(message, onConfirmed) {
        message = message || 'آیا مطمئن هستید؟';

        if (typeof Swal === 'undefined') {
            // fallback ایمن در صورت بار نشدن SweetAlert2 به هر دلیلی
            if (confirm(message)) onConfirmed();
            return;
        }

        Swal.fire({
            title: 'تأیید عملیات',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'تأیید',
            cancelButtonText: 'انصراف',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) onConfirmed();
        });
    }

    // در دسترس قرار دادن runConfirm برای استفاده‌ی مستقیم از کدهای دیگر در صورت نیاز
    window.appConfirm = runConfirm;

    // ---- سوییچ تم (dark/light) ----
    window.toggleTheme = function () {
        var html = document.documentElement;
        var currentTheme = html.getAttribute('data-theme') || 'dark';
        var newTheme = currentTheme === 'dark' ? 'light' : 'dark';

        // اعمال فوری روی صفحه (بدون انتظار برای پاسخ سرور)
        html.setAttribute('data-theme', newTheme);

        // به‌روزرسانی آیکون و متن دکمه
        var iconEl = document.getElementById('theme-toggle-icon');
        var labelEl = document.getElementById('theme-toggle-label');
        if (iconEl && labelEl) {
            if (newTheme === 'light') {
                iconEl.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="icon-svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454z"/></svg>';
                labelEl.textContent = window.__t ? window.__t('theme_dark') : 'تم تیره';
            } else {
                iconEl.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="icon-svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7"/></svg>';
                labelEl.textContent = window.__t ? window.__t('theme_light') : 'تم روشن';
            }
        }

        // ذخیره در سرور (async، بدون انتظار)
        var formData = new FormData();
        formData.append('theme', newTheme);
        fetch((window.APP_BASE_URL || '') + '/api/set_theme.php', {
            method: 'POST',
            body: formData
        }).catch(function (err) {
            console.error('خطا در ذخیره تم:', err);
        });
    };

    // ---- سوییچ زبان (fa/en) ----
    window.toggleLang = function () {
        var current = document.documentElement.getAttribute('lang') || 'fa';
        var next = current === 'fa' ? 'en' : 'fa';

        fetch((window.APP_BASE_URL || '') + '/api/set_lang.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ lang: next })
        }).then(function (r) { return r.json(); })
          .then(function (data) {
              if (data.success) {
                  window.location.reload();
              }
          }).catch(function (err) {
              console.error('خطا در تغییر زبان:', err);
          });
    };
})();

// ---- Tab switching (فرم‌های چند تب‌ه) ----
window.switchFormTab = function (tabId, groupPrefix) {
    // groupPrefix: پیشوند id گروه تب‌ها (برای فرم‌های مجزا در یک صفحه)
    var prefix = groupPrefix || '';
    // غیرفعال‌کردن همه دکمه‌ها و پنل‌های این گروه
    var btns = document.querySelectorAll('.form-tab-btn[data-tab-group="' + prefix + '"]');
    var panels = document.querySelectorAll('.form-tab-panel[data-tab-group="' + prefix + '"]');
    btns.forEach(function (b) { b.classList.remove('active'); });
    panels.forEach(function (p) { p.classList.remove('active'); });

    var btn = document.querySelector('.form-tab-btn[data-tab-group="' + prefix + '"][data-tab="' + tabId + '"]');
    var panel = document.getElementById(tabId);
    if (btn) btn.classList.add('active');
    if (panel) panel.classList.add('active');
};
