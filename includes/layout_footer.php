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

        // The batch action buttons use f.elements['action']; make sure that
        // hidden field exists before any inline button handler runs.
        var action = form.querySelector('input[name="action"]');
        if (!action) {
            action = document.createElement('input');
            action.type = 'hidden';
            action.name = 'action';
            action.value = '';
            form.appendChild(action);
        }

        // PHP expects account_ids as an array. The page's selection UI stores
        // the IDs as a comma-separated string, so convert it at submit time.
        form.addEventListener('submit', function () {
            var idsInput = document.getElementById('batch-ids-input');
            if (!idsInput) return;

            form.querySelectorAll('input[data-batch-account-id]').forEach(function (input) {
                input.remove();
            });

            var ids = (idsInput.value || '').split(',').map(function (id) {
                return id.trim();
            }).filter(Boolean);

            ids.forEach(function (id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'account_ids[]';
                input.value = id;
                input.setAttribute('data-batch-account-id', '1');
                form.appendChild(input);
            });

            idsInput.disabled = true;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fixBatchForm);
    } else {
        fixBatchForm();
    }
})();
</script>
<?php endif; ?>

<script src="<?php echo APP_BASE_URL; ?>/assets/vendor/toastr/toastr-vanilla.js"></script>
<script src="<?php echo APP_BASE_URL; ?>/assets/vendor/sweetalert/sweetalert.min.js"></script>
<script src="<?php echo APP_BASE_URL; ?>/assets/js/app.js"></script>
</body>
</html>
