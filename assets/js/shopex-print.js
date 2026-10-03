/**
 * Shop Explorer Print Controller Client Scripts
 */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        var applyTop = document.getElementById('doaction');
        var applyBottom = document.getElementById('doaction2');

        function handlePrintBulk(selectId, e) {
            var select = document.getElementById(selectId);
            if (!select) return;

            var action = select.value;
            if (action !== 'shopex_bulk_print_order_sheet' && action !== 'shopex_bulk_print_packing_slip') {
                return;
            }

            var checked = document.querySelectorAll('input[name="id[]"]:checked, input[name="post[]"]:checked');
            if (!checked || checked.length === 0) {
                alert('Please select at least one order to print.');
                e.preventDefault();
                return;
            }

            // Let native form submit proceed so WordPress handle_bulk_actions filter handles it cleanly
        }

        if (applyTop) {
            applyTop.addEventListener('click', function(e) {
                handlePrintBulk('bulk-action-selector-top', e);
            });
        }
        if (applyBottom) {
            applyBottom.addEventListener('click', function(e) {
                handlePrintBulk('bulk-action-selector-bottom', e);
            });
        }
    });
})();
