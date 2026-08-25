/*!
 * toastr-vanilla.js
 * یک پیاده‌سازی سبک و معادل کتابخانه‌ی Toastr، بدون نیاز به jQuery.
 * API این نسخه دقیقاً مطابق toastr اصلی است (toastr.success/error/warning/info)
 * و از همان کلاس‌های CSS استفاده می‌کند (toastr.min.css هم بدون تغییر کار می‌کند)
 * تا اگر بعداً نیاز شد، با نسخه‌ی jQuery-محور قابل جایگزینی باشد.
 *
 * این فایل به‌جای دانلود/وابستگی خارجی، مستقیماً در پروژه نوشته شده است.
 */
(function (window) {
    'use strict';

    var defaultOptions = {
        containerId: 'toast-container',
        positionClass: 'toast-top-right',
        timeOut: 5000,
        extendedTimeOut: 1000,
        closeButton: true,
        progressBar: false,
        newestOnTop: true,
        preventDuplicates: false,
        tapToDismiss: true,
        iconClasses: {
            error: 'toast-error',
            info: 'toast-info',
            success: 'toast-success',
            warning: 'toast-warning'
        }
    };

    var lastMessage = null;

    function getOptions() {
        var merged = {};
        for (var k in defaultOptions) merged[k] = defaultOptions[k];
        for (var k2 in toastr.options) merged[k2] = toastr.options[k2];
        return merged;
    }

    function getContainer(create) {
        var options = getOptions();
        var container = document.getElementById(options.containerId);
        if (container) return container;
        if (!create) return null;

        container = document.createElement('div');
        container.id = options.containerId;
        container.className = options.positionClass;
        container.setAttribute('aria-live', 'polite');
        container.setAttribute('role', 'alert');
        document.body.appendChild(container);
        return container;
    }

    function removeToast(toastEl) {
        if (!toastEl || !toastEl.parentNode) return;
        toastEl.style.transition = 'opacity 0.3s, transform 0.3s';
        toastEl.style.opacity = '0';
        toastEl.style.transform = 'translateX(20px)';
        setTimeout(function () {
            if (toastEl.parentNode) toastEl.parentNode.removeChild(toastEl);
            var container = getContainer(false);
            if (container && container.children.length === 0) {
                container.parentNode && container.parentNode.removeChild(container);
                lastMessage = null;
            }
        }, 300);
    }

    function notify(type, iconClass, message, title) {
        var options = getOptions();

        if (options.preventDuplicates) {
            if (message === lastMessage) return null;
            lastMessage = message;
        }

        var container = getContainer(true);

        var toastEl = document.createElement('div');
        toastEl.className = 'toast ' + iconClass;
        toastEl.style.opacity = '0';
        toastEl.style.transform = 'translateX(20px)';
        toastEl.style.transition = 'opacity 0.3s, transform 0.3s';
        toastEl.style.cursor = options.tapToDismiss ? 'pointer' : 'default';

        if (options.closeButton) {
            var closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'toast-close-button';
            closeBtn.setAttribute('role', 'button');
            closeBtn.innerHTML = '&times;';
            closeBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                removeToast(toastEl);
            });
            toastEl.appendChild(closeBtn);
        }

        if (title) {
            var titleEl = document.createElement('div');
            titleEl.className = 'toast-title';
            titleEl.textContent = title;
            toastEl.appendChild(titleEl);
        }

        var msgEl = document.createElement('div');
        msgEl.className = 'toast-message';
        msgEl.textContent = message;
        toastEl.appendChild(msgEl);

        if (options.tapToDismiss) {
            toastEl.addEventListener('click', function () { removeToast(toastEl); });
        }

        if (options.newestOnTop) {
            container.insertBefore(toastEl, container.firstChild);
        } else {
            container.appendChild(toastEl);
        }

        // اجرای transition با یک فریم تاخیر تا مرورگر استایل اولیه را register کند
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                toastEl.style.opacity = '1';
                toastEl.style.transform = 'translateX(0)';
            });
        });

        if (options.timeOut > 0) {
            var hideTimer = setTimeout(function () { removeToast(toastEl); }, options.timeOut);

            toastEl.addEventListener('mouseenter', function () {
                clearTimeout(hideTimer);
            });
            toastEl.addEventListener('mouseleave', function () {
                if (options.extendedTimeOut > 0) {
                    hideTimer = setTimeout(function () { removeToast(toastEl); }, options.extendedTimeOut);
                }
            });
        }

        return toastEl;
    }

    var toastr = {
        options: {},
        success: function (message, title) { return notify('success', defaultOptions.iconClasses.success, message, title); },
        error:   function (message, title) { return notify('error',   defaultOptions.iconClasses.error,   message, title); },
        warning: function (message, title) { return notify('warning', defaultOptions.iconClasses.warning, message, title); },
        info:    function (message, title) { return notify('info',    defaultOptions.iconClasses.info,    message, title); },
        clear: function () {
            var container = getContainer(false);
            if (container) {
                Array.prototype.slice.call(container.children).forEach(removeToast);
            }
        }
    };

    window.toastr = toastr;
})(window);
