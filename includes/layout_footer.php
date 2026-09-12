        </main>
    </div>
</div>

<?php if (($currentPage ?? '') === 'bulk_create.php'): ?>
<link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>/assets/css/bulk-create.css">
<?php endif; ?>

<?php if (($currentPage ?? '') === 'accounts.php'): ?>
<script>
(function () {
    function fixBatchForm() {
        var form = document.getElementById('batch-form');
        if (!form) return;

        var action = form.querySelector('input[name="action"]');
        if (!action) {
            action = document.createElement('input');
            action.type = 'hidden';
            action.name = 'action';
            action.value = '';
            form.appendChild(action);
        }

        var messages = {
            renew: <?php echo json_encode(__('bulk_renew_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            assign: <?php echo json_encode(__('bulk_assign_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            selectPlan: <?php echo json_encode(__('please_select_plan'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            disable: <?php echo json_encode(__('bulk_disable_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            enable: <?php echo json_encode(__('bulk_enable_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            remove: <?php echo json_encode(__('bulk_delete_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
        };

        var buttons = form.querySelectorAll('button');
        buttons.forEach(function (button) {
            button.addEventListener('click', function (event) {
                if (button.textContent.trim() === <?php echo json_encode(__('deselect'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>) return;
                event.preventDefault();
                event.stopImmediatePropagation();

                var classes = button.className || '';
                var statusInput = form.querySelector('input[name="batch_status"]');

                if (classes.indexOf('btn-success') !== -1) {
                    action.value = 'batch_renew';
                    if (window.confirm(messages.renew)) form.requestSubmit();
                    return;
                }
                if (classes.indexOf('btn-primary') !== -1) {
                    var plan = form.querySelector('select[name="batch_plan_id"]');
                    if (!plan || !plan.value) { window.alert(messages.selectPlan); return; }
                    action.value = 'batch_assign_plan';
                    if (window.confirm(messages.assign)) form.requestSubmit();
                    return;
                }
                if (classes.indexOf('btn-warning') !== -1) {
                    action.value = 'batch_toggle';
                    if (!statusInput) { statusInput = document.createElement('input'); statusInput.type = 'hidden'; statusInput.name = 'batch_status'; form.appendChild(statusInput); }
                    statusInput.value = 'disabled';
                    if (window.confirm(messages.disable)) form.requestSubmit();
                    return;
                }
                if (classes.indexOf('btn-secondary') !== -1) {
                    action.value = 'batch_toggle';
                    if (!statusInput) { statusInput = document.createElement('input'); statusInput.type = 'hidden'; statusInput.name = 'batch_status'; form.appendChild(statusInput); }
                    statusInput.value = 'active';
                    if (window.confirm(messages.enable)) form.requestSubmit();
                    return;
                }
                if (classes.indexOf('btn-danger') !== -1) {
                    action.value = 'batch_delete';
                    if (window.confirm(messages.remove)) form.requestSubmit();
                }
            }, true);
        });

        form.addEventListener('submit', function () {
            var idsInput = document.getElementById('batch-ids-input');
            if (!idsInput) return;
            form.querySelectorAll('input[data-batch-account-id]').forEach(function (input) { input.remove(); });
            var ids = (idsInput.value || '').split(',').map(function (id) { return id.trim(); }).filter(Boolean);
            ids.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden'; input.name = 'account_ids[]'; input.value = id;
                input.setAttribute('data-batch-account-id', '1'); form.appendChild(input);
            });
            idsInput.disabled = true;
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fixBatchForm);
    else fixBatchForm();
})();
</script>
<?php endif; ?>

<?php if (($currentPage ?? '') === 'bulk_create.php'): ?>
<script>
(function () {
    // bulk_create.php contains a few legacy hard-coded Persian labels. Keep
    // the page fully bilingual by translating those nodes when English is active.
    if (document.documentElement.lang !== 'en') return;

    var translations = {
        'ساخت دسته‌جمعی اکانت': 'Bulk Account Creation',
        'ساخت خودکار': 'Automatic Creation',
        'ورود لیست': 'Import List',
        'تعداد اکانت': 'Account Count',
        'تعداد': 'Count',
        'پیشوند نام کاربری': 'Username Prefix',
        'پیشوند': 'Prefix',
        'استفاده از شماره': 'Use Number',
        'شماره شروع': 'Starting Number',
        'تعداد ارقام': 'Number of Digits',
        'نام کاربری': 'Username',
        'رمز عبور': 'Password',
        'تولید خودکار رمز': 'Generate Password Automatically',
        'نوع رمز': 'Password Type',
        'طول رمز': 'Password Length',
        'حروف': 'Letters',
        'اعداد': 'Numbers',
        'ترکیبی': 'Mixed',
        'گروه': 'Group',
        'پلن': 'Plan',
        'بدون گروه': 'No Group',
        'بدون پلن': 'No Plan',
        'ساخت اکانت‌ها': 'Create Accounts',
        'ساخت اکانت': 'Create Account',
        'ساخت': 'Create',
        'لغو': 'Cancel',
        'پاک کردن': 'Clear',
        'ورود از فایل': 'Import from File',
        'انتخاب فایل': 'Choose File',
        'فایل CSV': 'CSV File',
        'لیست کاربران': 'User List',
        'دانلود قالب': 'Download Template',
        'دانلود CSV': 'Download CSV',
        'دانلود Excel': 'Download Excel',
        'خروجی': 'Export',
        'ذخیره': 'Save',
        'اطلاعات': 'Information',
        'اکانت‌های ساخته‌شده': 'Created Accounts',
        'کاربران ساخته‌شده': 'Created Users',
        'کپی همه': 'Copy All',
        'دانلود': 'Download',
        'بستن': 'Close',
        'جستجو': 'Search',
        'تعداد کاربران': 'User Count',
        'رمز': 'Password',
        'نام کامل': 'Full Name',
        'موبایل': 'Mobile',
        'وضعیت': 'Status',
        'فعال': 'Active',
        'در حال ساخت...': 'Creating...',
        'در حال پردازش...': 'Processing...',
        'لطفاً صبر کنید': 'Please wait',
        'نام کاربری نمونه': 'Username example',
        'رمز عبور نمونه': 'Password example',
        'اینجا کلیک کنید': 'Click here',
        'هر خط یک اکانت': 'One account per line',
        'نام کاربری و رمز عبور را وارد کنید': 'Enter username and password',
        'تولید': 'Generate',
        'تعداد مورد نیاز': 'Required count',
        'نتیجه': 'Result'
    };

    function translateNode(node) {
        if (node.nodeType === Node.TEXT_NODE) {
            var value = node.nodeValue;
            var trimmed = value.trim();
            if (translations[trimmed]) node.nodeValue = value.replace(trimmed, translations[trimmed]);
            return;
        }
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        ['placeholder', 'title', 'aria-label'].forEach(function (attr) {
            var value = node.getAttribute(attr);
            if (value && translations[value]) node.setAttribute(attr, translations[value]);
        });
        node.childNodes.forEach(translateNode);
    }

    function apply() { translateNode(document.body); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', apply);
    else apply();
})();
</script>
<?php endif; ?>

<script src="<?php echo APP_BASE_URL; ?>/assets/vendor/toastr/toastr-vanilla.js"></script>
<script src="<?php echo APP_BASE_URL; ?>/assets/vendor/sweetalert/sweetalert.min.js"></script>
<script src="<?php echo APP_BASE_URL; ?>/assets/js/app.js"></script>
</body>
</html>
