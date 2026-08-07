(function () {
    'use strict';

    var ownerUiRegistry = {
        listeners: [],
        add: function (eventName, handler) {
            this.listeners.push({ eventName: eventName, handler: handler });
            document.addEventListener(eventName, handler);
        }
    };

    function ensureToastContainer() {
        var el = document.getElementById('owner-toast-container');
        if (!el) {
            el = document.createElement('div');
            el.id = 'owner-toast-container';
            el.style.position = 'fixed';
            el.style.right = '16px';
            el.style.top = '16px';
            el.style.zIndex = '9999';
            document.body.appendChild(el);
        }
        return el;
    }

    function showToast(type, message, timeout) {
        if (!message) {
            return;
        }
        var container = ensureToastContainer();
        var toast = document.createElement('div');
        toast.className = 'owner-toast';
        toast.style.minWidth = '240px';
        toast.style.marginTop = '8px';
        toast.style.padding = '12px 14px';
        toast.style.borderRadius = '10px';
        toast.style.boxShadow = '0 6px 18px rgba(0,0,0,0.08)';
        toast.style.color = '#fff';
        toast.style.fontFamily = "Segoe UI, Open Sans, system-ui, -apple-system, 'Helvetica Neue', Arial";
        toast.style.fontSize = '13px';
        toast.style.background = type === 'success' ? '#16a34a' : type === 'warning' ? '#f59e0b' : '#dc2626';
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(function () {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 220ms ease-in-out';
            setTimeout(function () { if (container.contains(toast)) container.removeChild(toast); }, 260);
        }, timeout || 4000);
    }

    function spinnerElement(size) {
        var span = document.createElement('span');
        span.style.display = 'inline-block';
        span.style.width = (size || 14) + 'px';
        span.style.height = (size || 14) + 'px';
        span.style.border = '2px solid rgba(255,255,255,0.35)';
        span.style.borderTopColor = 'rgba(255,255,255,1)';
        span.style.borderRadius = '50%';
        span.style.animation = 'owner-spin 800ms linear infinite';
        return span;
    }

    if (!document.getElementById('owner-ui-keyframes')) {
        var style = document.createElement('style');
        style.id = 'owner-ui-keyframes';
        style.textContent = '@keyframes owner-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }';
        document.head.appendChild(style);
    }

    function showButtonLoading(button) {
        if (!button) {
            return;
        }
        button._origDisabled = button.disabled;
        button.disabled = true;
        button._origContent = button.innerHTML;
        button.innerHTML = '';
        button.appendChild(spinnerElement(14));
        var text = document.createElement('span');
        text.style.marginLeft = '8px';
        text.style.fontWeight = '700';
        text.style.fontSize = '13px';
        text.textContent = 'Please wait';
        button.appendChild(text);
    }

    function hideButtonLoading(button) {
        if (!button) {
            return;
        }
        button.disabled = !!button._origDisabled;
        if (button._origContent !== undefined) {
            button.innerHTML = button._origContent;
        }
        button._origContent = undefined;
        button._origDisabled = undefined;
    }

    function initOwnerUi() {
        document.querySelectorAll('form').forEach(function (form) {
            var inputs = form.querySelectorAll('input, textarea, select');
            inputs.forEach(function (input) {
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                        form.submit();
                    }
                });
            });
        });

        document.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', function () {
                if (this.value) {
                    this.classList.add('font-semibold');
                }
            });
        });

        document.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                if (this.parentElement && this.parentElement.classList.contains('flex')) {
                    this.parentElement.classList.toggle('bg-blue-50');
                }
            });
        });
    }

    function attachBookingActions() {
        document.querySelectorAll('[data-owner-booking-action]').forEach(function (button) {
            if (button.dataset.ownerBookingAttached === '1') {
                return;
            }
            button.dataset.ownerBookingAttached = '1';
            button.addEventListener('click', function (event) {
                event.preventDefault();
                var form = button.closest('form');
                if (!form) {
                    return;
                }
                var bookingId = form.querySelector('input[name="booking_id"]');
                var csrf = form.querySelector('input[name="csrf_token"]');
                if (!bookingId || !csrf) {
                    return;
                }
                var fd = new FormData();
                fd.append('booking_id', bookingId.value || '');
                fd.append('booking_action', button.value || button.getAttribute('data-owner-booking-action') || 'accept');
                fd.append('csrf_token', csrf.value || '');

                showButtonLoading(button);
                fetch('booking-action.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    }
                }).then(function (response) {
                    if (!response.ok) throw new Error('Network error: ' + response.status);
                    var contentType = response.headers.get('content-type');
                    if (!contentType || !contentType.includes('application/json')) {
                        throw new Error('Server returned non-JSON response. Status: ' + response.status + ', Type: ' + contentType);
                    }
                    return response.json().then(function (payload) {
                        return { response: response, payload: payload };
                    }).catch(function (e) {
                        throw new Error('Failed to parse JSON response: ' + e.message);
                    });
                }).then(function (result) {
                    if (!result.payload || !result.payload.success) {
                        throw new Error(result.payload && result.payload.message ? result.payload.message : 'Action failed');
                    }
                    var row = button.closest('[data-owner-request-card]') || button.closest('.bg-white.rounded-2xl');
                    var statusBadge = row ? row.querySelector('[data-owner-status-badge]') : null;
                    var nextStatus = result.payload.new_status || (button.value === 'decline' ? 'Cancelled' : 'Confirmed');
                    if (statusBadge) {
                        statusBadge.textContent = nextStatus;
                        statusBadge.className = nextStatus === 'Cancelled' ? 'text-[10px] font-bold px-2.5 py-0.5 rounded-full border bg-rose-50 text-rose-600 border-rose-100' : 'text-[10px] font-bold px-2.5 py-0.5 rounded-full border bg-emerald-50 text-emerald-600 border-emerald-100';
                    }
                    var pendingCount = document.getElementById('owner-pending-count');
                    if (pendingCount) {
                        var current = parseInt(pendingCount.textContent || '0', 10);
                        pendingCount.textContent = Math.max(current - 1, 0).toString();
                    }
                    showToast('success', result.payload.message || 'Booking updated');
                }).catch(function (error) {
                    showToast('error', error.message || 'Network failure');
                }).finally(function () {
                    hideButtonLoading(button);
                });
            });
        });
    }

    function attachDispatchQueue() {
        var triggers = document.querySelectorAll('[data-owner-dispatch-trigger]');
        var drawer = document.getElementById('owner-dispatch-drawer');
        if (!triggers.length || !drawer) {
            return;
        }
        drawer.classList.add('transition-all');
        drawer.style.overflow = 'hidden';
        drawer.style.maxHeight = '0';
        drawer.style.opacity = '0';
        drawer.style.paddingTop = '0';
        drawer.style.paddingBottom = '0';

        function openDrawer() {
            drawer.classList.remove('hidden');
            drawer.style.maxHeight = '2000px';
            drawer.style.opacity = '1';
            drawer.style.paddingTop = '';
            drawer.style.paddingBottom = '';
        }

        function closeDrawer() {
            drawer.style.maxHeight = '0';
            drawer.style.opacity = '0';
            drawer.style.paddingTop = '0';
            drawer.style.paddingBottom = '0';
            setTimeout(function () {
                if (drawer.style.opacity === '0') {
                    drawer.classList.add('hidden');
                }
            }, 400);
        }

        triggers.forEach(function (trigger) {
            if (trigger.dataset.ownerDispatchAttached === '1') {
                return;
            }
            trigger.dataset.ownerDispatchAttached = '1';
            trigger.addEventListener('click', function (event) {
                event.preventDefault();
                var isVisible = !drawer.classList.contains('hidden') && drawer.style.opacity !== '0';
                if (isVisible) {
                    closeDrawer();
                    return;
                }
                openDrawer();
                    fetch('get-dispatch-queue.php', {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    }).then(function (response) {
                        if (!response.ok) throw new Error('Network error: ' + response.status);
                        var contentType = response.headers.get('content-type');
                        if (!contentType || !contentType.includes('application/json')) {
                            throw new Error('Server returned non-JSON response. Status: ' + response.status + ', Type: ' + contentType);
                        }
                        return response.json().then(function (payload) {
                            return { response: response, payload: payload };
                        }).catch(function (e) {
                            throw new Error('Failed to parse JSON response: ' + e.message);
                        });
                    }).then(function (result) {
                        if (!result.payload || !result.payload.success) {
                            throw new Error(result.payload && result.payload.message ? result.payload.message : 'Dispatch queue failed');
                        }
                        var container = document.getElementById('owner-dispatch-list');
                        if (!container) {
                            return;
                        }
                        var html = '';
                        if (!result.payload.dispatches || result.payload.dispatches.length === 0) {
                            html = '<div class="text-sm text-slate-500">No active or scheduled dispatches.</div>';
                        } else {
                            result.payload.dispatches.forEach(function (item) {
                                var statusLabel = item.status || 'Pending';
                                html += '<div class="rounded-xl border border-slate-200 p-3 bg-slate-50/70">' +
                                    '<div class="flex items-center justify-between gap-3">' +
                                    '<div class="text-sm font-semibold text-slate-800">' + (item.vehicle || 'Vehicle') + '</div>' +
                                    '<span class="text-[10px] font-bold px-2.5 py-0.5 rounded-full border bg-amber-50 text-amber-600 border-amber-100">' + statusLabel + '</span>' +
                                    '</div>' +
                                    '<div class="mt-2 text-xs text-slate-500">Renter: ' + (item.customer || 'Verified Renter') + '</div>' +
                                    '<div class="mt-1 text-xs text-slate-500">Window: ' + (item.start_date ? item.start_date.replace(' ', ' · ') : '') + ' to ' + (item.end_date ? item.end_date.replace(' ', ' · ') : '') + '</div>' +
                                    '</div>';
                            });
                        }
                        container.innerHTML = html;
                    }).catch(function (error) {
                        showToast('error', error.message || 'Dispatch queue unavailable');
                        var container = document.getElementById('owner-dispatch-list');
                        if (container) {
                            container.innerHTML = '<div class="text-sm text-rose-600">Unable to load dispatch queue right now.</div>';
                        }
                    });
                }
            });
        });
    }

    // Real-Time Booking Messaging System
    var messagePollingIntervals = {};

    function initBookingMessaging() {
        document.querySelectorAll('[data-booking-messages]').forEach(function (container) {
            if (container.dataset.messagingInitialized === '1') {
                return;
            }
            container.dataset.messagingInitialized = '1';
            var bookingId = parseInt(container.dataset.bookingMessages || '0', 10);
            if (bookingId <= 0) {
                return;
            }

            var form = container.querySelector('form[data-booking-message-form]');
            if (!form) {
                return;
            }

            var submitBtn = form.querySelector('button[type="submit"]');
            var textarea = form.querySelector('textarea[name="message_text"]');
            if (!submitBtn || !textarea) {
                return;
            }

            submitBtn.addEventListener('click', function (event) {
                event.preventDefault();
                var messageText = textarea.value.trim();
                var csrf = form.querySelector('input[name="csrf_token"]');
                if (!messageText || !csrf) {
                    showToast('warning', 'Please enter a message');
                    return;
                }

                var fd = new FormData();
                fd.append('booking_id', bookingId.toString());
                fd.append('message_text', messageText);
                fd.append('csrf_token', csrf.value);

                showButtonLoading(submitBtn);
                fetch('api/send-message.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                }).then(function (response) {
                    if (!response.ok) throw new Error('Network error: ' + response.status);
                    var contentType = response.headers.get('content-type');
                    if (!contentType || !contentType.includes('application/json')) {
                        throw new Error('Server returned non-JSON response');
                    }
                    return response.json();
                }).then(function (result) {
                    if (!result.success) {
                        throw new Error(result.message || 'Failed to send message');
                    }
                    textarea.value = '';
                    showToast('success', 'Message sent');
                    loadBookingMessages(container, bookingId);
                }).catch(function (error) {
                    showToast('error', error.message || 'Failed to send message');
                }).finally(function () {
                    hideButtonLoading(submitBtn);
                });
            });

            textarea.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                    submitBtn.click();
                }
            });

            // Initial load
            loadBookingMessages(container, bookingId);

            // Start polling for new messages
            if (messagePollingIntervals[bookingId]) {
                clearInterval(messagePollingIntervals[bookingId]);
            }
            messagePollingIntervals[bookingId] = setInterval(function () {
                loadBookingMessages(container, bookingId);
            }, 3000);
        });
    }

    function loadBookingMessages(container, bookingId) {
        var messagesArea = container.querySelector('[data-booking-messages-list]');
        if (!messagesArea) {
            return;
        }

        fetch('api/get-messages.php?booking_id=' + bookingId, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            if (!response.ok) throw new Error('Network error: ' + response.status);
            var contentType = response.headers.get('content-type');
            if (!contentType || !contentType.includes('application/json')) {
                throw new Error('Server returned non-JSON response');
            }
            return response.json();
        }).then(function (result) {
            if (!result.success || !result.messages) {
                return;
            }

            var html = '';
            result.messages.forEach(function (msg) {
                var isSender = msg.sender_role === 'Owner';
                var bgClass = isSender ? 'bg-blue-50' : 'bg-slate-50';
                var textClass = isSender ? 'text-blue-900' : 'text-slate-900';
                var alignClass = isSender ? 'justify-end' : 'justify-start';

                html += '<div class="flex ' + alignClass + ' gap-2 mb-3">' +
                    '<div class="max-w-xs lg:max-w-md ' + bgClass + ' rounded-lg px-4 py-2.5 shadow-sm">' +
                    '<div class="text-[10px] font-bold text-slate-500 uppercase tracking-wide mb-1">' + msg.sender_name + '</div>' +
                    '<div class="text-sm ' + textClass + ' break-words">' + escapeHtml(msg.message_text) + '</div>' +
                    '<div class="text-xs text-slate-400 mt-1">' + msg.time_formatted + '</div>' +
                    '</div>' +
                    '</div>';
            });

            messagesArea.innerHTML = html;
            messagesArea.scrollTop = messagesArea.scrollHeight;
        }).catch(function (error) {
            console.error('Error loading messages:', error);
        });
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    document.addEventListener('DOMContentLoaded', function () {
        initOwnerUi();
        attachBookingActions();
        attachDispatchQueue();
        initBookingMessaging();
        document.body.classList.add('sr-owner-ui-ready');
        document.dispatchEvent(new CustomEvent('smart-rental:owner-ui-ready', { detail: { registry: ownerUiRegistry } }));
    });

    ownerUiRegistry.add('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        var inspectionModal = document.getElementById('inspectionModal');
        if (inspectionModal && !inspectionModal.classList.contains('hidden')) {
            inspectionModal.classList.add('hidden');
        }

        var dispatchDrawer = document.getElementById('owner-dispatch-drawer');
        if (dispatchDrawer && !dispatchDrawer.classList.contains('hidden')) {
            dispatchDrawer.classList.add('hidden');
        }

        document.querySelectorAll('[id$="Modal"]').forEach(function (modal) {
            if (!modal.classList.contains('hidden')) {
                modal.classList.add('hidden');
            }
        });
    });

    window.SmartRentalOwnerUI = {
        init: initOwnerUi,
        registry: ownerUiRegistry,
        showToast: showToast,
        initMessaging: initBookingMessaging,
        loadMessages: loadBookingMessages
    };
})();
