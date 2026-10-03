/**
 * Shop Explorer Tracking Metabox Controller
 */
(function() {
    'use strict';

    document.addEventListener('DOMContentLoaded', function() {
        var wrap = document.getElementById('shopex-tracking-metabox');
        if (!wrap) {
            return;
        }

        var orderId = wrap.getAttribute('data-order-id');
        var nonce = wrap.getAttribute('data-nonce');
        var displayBox = wrap.querySelector('.shopex-tracking-display');
        var emptyBox = wrap.querySelector('.shopex-tracking-empty');
        var formBox = wrap.querySelector('.shopex-tracking-form-wrap');

        var carrierSelect = document.getElementById('shopex_carrier_select');
        var customCarrierWrap = wrap.querySelector('.shopex-custom-carrier-fields');
        var customCarrierName = document.getElementById('shopex_carrier_name');
        var customTrackingUrl = document.getElementById('shopex_tracking_url_custom');
        var trackingNumberInput = document.getElementById('shopex_tracking_number');
        var shipDateInput = document.getElementById('shopex_ship_date');
        var liveUrlText = wrap.querySelector('.shopex-live-url');

        var addBtn = wrap.querySelector('.shopex-add-tracking-btn');
        var editBtn = wrap.querySelector('.shopex-edit-tracking-btn');
        var deleteBtn = wrap.querySelector('.shopex-delete-tracking-btn');
        var saveBtn = wrap.querySelector('.shopex-save-tracking-btn');
        var cancelBtn = wrap.querySelector('.shopex-cancel-tracking-btn');
        var trackLink = wrap.querySelector('.shopex-track-link');

        function updateLivePreview() {
            if (!liveUrlText) return;
            var carrier = carrierSelect.value;
            var number = trackingNumberInput.value.trim();
            var template = '';

            if (carrier === 'custom') {
                template = customTrackingUrl ? customTrackingUrl.value.trim() : '';
            } else {
                var selectedOption = carrierSelect.options[carrierSelect.selectedIndex];
                template = selectedOption ? (selectedOption.getAttribute('data-url') || '') : '';
            }

            if (!template) {
                liveUrlText.textContent = '(No tracking link template configured)';
                return;
            }

            if (!number) {
                liveUrlText.textContent = template;
                return;
            }

            var resolved = template.replace(/\{tracking_number\}/g, encodeURIComponent(number))
                                   .replace(/\{number\}/g, encodeURIComponent(number));
            liveUrlText.textContent = resolved;
        }

        if (carrierSelect) {
            carrierSelect.addEventListener('change', function() {
                if (carrierSelect.value === 'custom') {
                    if (customCarrierWrap) customCarrierWrap.style.display = 'block';
                } else {
                    if (customCarrierWrap) customCarrierWrap.style.display = 'none';
                }
                updateLivePreview();
            });
        }

        if (trackingNumberInput) {
            trackingNumberInput.addEventListener('input', updateLivePreview);
        }
        if (customTrackingUrl) {
            customTrackingUrl.addEventListener('input', updateLivePreview);
        }

        if (addBtn) {
            addBtn.addEventListener('click', function() {
                emptyBox.style.display = 'none';
                formBox.style.display = 'block';
                updateLivePreview();
            });
        }

        if (editBtn) {
            editBtn.addEventListener('click', function() {
                displayBox.style.display = 'none';
                formBox.style.display = 'block';
                updateLivePreview();
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function() {
                formBox.style.display = 'none';
                // Check if we have tracking saved
                var numSpan = wrap.querySelector('.shopex-val-number');
                if (numSpan && numSpan.textContent.trim()) {
                    displayBox.style.display = 'block';
                } else {
                    emptyBox.style.display = 'block';
                }
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', function() {
                var carrier = carrierSelect.value;
                var carrierName = customCarrierName ? customCarrierName.value.trim() : '';
                var number = trackingNumberInput.value.trim();
                var customUrl = customTrackingUrl ? customTrackingUrl.value.trim() : '';
                var shipDate = shipDateInput ? shipDateInput.value : '';

                if (!number) {
                    alert('Please enter a valid tracking number.');
                    trackingNumberInput.focus();
                    return;
                }

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';

                var data = new URLSearchParams();
                data.append('action', 'shopex_save_tracking');
                data.append('nonce', nonce);
                data.append('order_id', orderId);
                data.append('carrier', carrier);
                data.append('carrier_name', carrierName);
                data.append('tracking_number', number);
                data.append('tracking_url', customUrl);
                data.append('ship_date', shipDate);

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: data.toString()
                })
                .then(function(res) { return res.json(); })
                .then(function(res) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Tracking';

                    if (res && res.success) {
                        // Update display labels
                        wrap.querySelector('.shopex-val-carrier').textContent = res.data.carrier_label || carrier;
                        wrap.querySelector('.shopex-val-number').textContent = number;
                        wrap.querySelector('.shopex-val-date').textContent = shipDate;

                        if (trackLink) {
                            if (res.data.tracking_url) {
                                trackLink.href = res.data.tracking_url;
                                trackLink.style.display = 'inline-block';
                            } else {
                                trackLink.style.display = 'none';
                            }
                        }

                        formBox.style.display = 'none';
                        emptyBox.style.display = 'none';
                        displayBox.style.display = 'block';
                    } else {
                        alert((res && res.data && res.data.message) ? res.data.message : 'Error saving tracking.');
                    }
                })
                .catch(function(err) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Tracking';
                    alert('Network error while saving tracking.');
                });
            });
        }

        if (deleteBtn) {
            deleteBtn.addEventListener('click', function() {
                if (!confirm('Are you sure you want to remove tracking? The customer will stop seeing tracking information immediately.')) {
                    return;
                }

                deleteBtn.disabled = true;

                var data = new URLSearchParams();
                data.append('action', 'shopex_delete_tracking');
                data.append('nonce', nonce);
                data.append('order_id', orderId);

                fetch(ajaxurl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: data.toString()
                })
                .then(function(res) { return res.json(); })
                .then(function(res) {
                    deleteBtn.disabled = false;
                    if (res && res.success) {
                        wrap.querySelector('.shopex-val-number').textContent = '';
                        displayBox.style.display = 'none';
                        formBox.style.display = 'none';
                        emptyBox.style.display = 'block';
                        trackingNumberInput.value = '';
                    } else {
                        alert((res && res.data && res.data.message) ? res.data.message : 'Error removing tracking.');
                    }
                })
                .catch(function() {
                    deleteBtn.disabled = false;
                    alert('Network error while removing tracking.');
                });
            });
        }
    });
})();
