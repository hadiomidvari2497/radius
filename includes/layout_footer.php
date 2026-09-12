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

        // The original page used PHP's __() directly inside onclick="...".
        // That is not a JavaScript function, so those handlers throw before
        // submitting the form. Handle all batch buttons here instead.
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
                // Deselect button is intentionally left to the page's existing handler.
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
                    if (!plan || !plan.value) {
                        window.alert(messages.selectPlan);
                        return;
                    }
                    action.value = 'batch_assign_plan';
                    if (window.confirm(messages.assign)) form.requestSubmit();
                    return;
                }

                if (classes.indexOf('btn-warning') !== -1) {
                    action.value = 'batch_toggle';
                    if (statusInput) statusInput.value = 'disabled';
                    else {
                        statusInput = document.createElement('input');
                        statusInput.type = 'hidden';
                        statusInput.name = 'batch_status';
                        statusInput.value = 'disabled';
                        form.appendChild(statusInput);
                    }
                    if (window.confirm(messages.disable)) form.requestSubmit();
                    return;
                }

                if (classes.indexOf('btn-secondary') !== -1) {
                    action.value = 'batch_toggle';
                    if (statusInput) statusInput.value = 'active';
                    else {
                        statusInput = document.createElement('input');
                        statusInput.type = 'hidden';
                        statusInput.name = 'batch_status';
                        statusInput.value = 'active';
                        form.appendChild(statusInput);
                    }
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
