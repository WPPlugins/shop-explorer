/**
 * Shop Explorer Bulk Tracking Controller
 */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        var modal = document.getElementById('shopex-bulk-tracking-modal');
        if (!modal) {
            return;
        }

        var nonce = modal.getAttribute('data-nonce');
        var closeBtn = modal.querySelector('.shopex-modal-close-btn');
        var cancelBtn = modal.querySelector('.shopex-modal-cancel-btn');
        var saveBtn = modal.querySelector('.shopex-bulk-save-btn');
        var tbody = document.getElementById('shopex-bulk-orders-tbody');
        var carrierSelect = document.getElementById('shopex_bulk_carrier');
        var customCarrierFields = document.getElementById('shopex-bulk-custom-carrier-fields');

        function openModal() {
            modal.style.display = 'flex';
        }

        function closeModal() {
            modal.style.display = 'none';
        }

        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        if (carrierSelect) {
            carrierSelect.addEventListener('change', function() {
                if (carrierSelect.value === 'custom') {
                    customCarrierFields.style.display = 'block';
                } else {
                    customCarrierFields.style.display = 'none';
                }
            });
        }

        // Intercept bulk action apply buttons
        var applyTop = document.getElementById('doaction');
        var applyBottom = document.getElementById('doaction2');

        function handleBulkAction(selectId, e) {
            var select = document.getElementById(selectId);
            if (!select || select.value !== 'shopex_add_bulk_tracking') {
                return;
            }

            e.preventDefault();

            // Find checked orders
            var checked = document.querySelectorAll('input[name="id[]"]:checked, input[name="post[]"]:checked');
            if (!checked || checked.length === 0) {
                alert('Please select at least one order from the list.');
                return;
            }

            // Build rows
            tbody.innerHTML = '';
            checked.forEach(function(chk) {
                var orderId = chk.value;
                var tr = chk.closest('tr');
                var orderTitle = '#' + orderId;
                var customerName = 'Customer';

                if (tr) {
                    var orderNumEl = tr.querySelector('.order_number a, .order-number, strong');
                    if (orderNumEl) {
                        orderTitle = orderNumEl.textContent.trim();
                    }
                    var customerEl = tr.querySelector('.customer, .order_customer, .customer-name');
                    if (customerEl) {
                        customerName = customerEl.textContent.trim();
                    }
                }

                var row = document.createElement('tr');
                row.setAttribute('data-order-id', orderId);
                row.innerHTML =
                    '<td><strong>' + orderTitle + '</strong></td>' +
                    '<td>' + customerName + '</td>' +
                    '<td>' +
                        '<input type="text" class="shopex-bulk-input regular-text" style="width:100%;" placeholder="Tracking / AWB #" />' +
                        '<span class="shopex-row-status"></span>' +
                    '</td>';
                tbody.appendChild(row);
            });

            openModal();
        }

        if (applyTop) {
            applyTop.addEventListener('click', function(e) {
                handleBulkAction('bulk-action-selector-top', e);
            });
        }
        if (applyBottom) {
            applyBottom.addEventListener('click', function(e) {
                handleBulkAction('bulk-action-selector-bottom', e);
            });
        }

        // Handle Save All
        if (saveBtn) {
            saveBtn.addEventListener('click', function() {
                var carrier = carrierSelect ? carrierSelect.value : '';
                var carrierName = document.getElementById('shopex_bulk_carrier_name').value.trim();
                var trackingUrl = document.getElementById('shopex_bulk_tracking_url').value.trim();
                var shipDate = document.getElementById('shopex_bulk_ship_date').value;

                var rows = [];
                var rowElements = tbody.querySelectorAll('tr');

                rowElements.forEach(function(rowEl) {
                    var orderId = rowEl.getAttribute('data-order-id');
                    var input = rowEl.querySelector('.shopex-bulk-input');
                    var num = input ? input.value.trim() : '';

                    // Clear previous status
                    var statusSpan = rowEl.querySelector('.shopex-row-status');
                    if (statusSpan) statusSpan.innerHTML = '';

                    if (orderId && num) {
                        rows.push({
                            order_id: orderId,
                            tracking_number: num
                        });
                    }
                });

                if (rows.length === 0) {
                    alert('Please enter at least one tracking number.');
                    return;
                }

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';

                var payload = new URLSearchParams();
                payload.append('action', 'shopex_bulk_save_tracking');
                payload.append('nonce', nonce);
                payload.append('carrier', carrier);
                payload.append('carrier_name', carrierName);
                payload.append('tracking_url', trackingUrl);
                payload.append('ship_date', shipDate);

                rows.forEach(function(item, idx) {
                    payload.append('rows[' + idx + '][order_id]', item.order_id);
                    payload.append('rows[' + idx + '][tracking_number]', item.tracking_number);
                });

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: payload.toString()
                })
                .then(function(res) { return res.json(); })
                .then(function(res) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save All Tracking';

                    if (res && res.success) {
                        var successIds = res.data.success_ids || [];
                        var errors = res.data.errors || [];

                        successIds.forEach(function(id) {
                            var rowEl = tbody.querySelector('tr[data-order-id="' + id + '"]');
                            if (rowEl) {
                                var input = rowEl.querySelector('.shopex-bulk-input');
                                if (input) input.disabled = true;
                                var statusSpan = rowEl.querySelector('.shopex-row-status');
                                if (statusSpan) {
                                    statusSpan.innerHTML = '<span class="shopex-row-success">✓ Saved</span>';
                                }
                            }
                        });

                        errors.forEach(function(err) {
                            var rowEl = tbody.querySelector('tr[data-order-id="' + err.order_id + '"]');
                            if (rowEl) {
                                var statusSpan = rowEl.querySelector('.shopex-row-status');
                                if (statusSpan) {
                                    statusSpan.innerHTML = '<span class="shopex-row-error">' + (err.message || 'Error saving') + '</span>';
                                }
                            }
                        });

                        if (errors.length === 0) {
                            setTimeout(function() {
                                closeModal();
                                window.location.reload();
                            }, 1200);
                        } else {
                            alert(res.data.message || 'Some tracking numbers could not be saved. Check errors indicated in red.');
                        }
                    } else {
                        alert((res && res.data && res.data.message) ? res.data.message : 'Error saving tracking.');
                    }
                })
                .catch(function() {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save All Tracking';
                    alert('Network error while saving tracking.');
                });
            });
        }
    });
})();
