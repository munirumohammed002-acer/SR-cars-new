<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/asset-helper.php';
require_once __DIR__ . '/../includes/operational-logic.php';

// Security Route Guard: Kick unauthenticated guests back to login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$customerName = $_SESSION['user_name'] ?? 'Customer';

$profileStmt = $pdo->prepare('SELECT full_name, profile_photo_url FROM User_Profiles WHERE user_id = :user_id LIMIT 1');
$profileStmt->execute(['user_id' => $userId]);
$profile = $profileStmt->fetch();
if ($profile && !empty($profile['full_name'])) {
    $customerName = $profile['full_name'];
}

$customerName = $customerName ?: 'Customer';

ensureOperationalTables($pdo);

$activeBookingStmt = $pdo->prepare(
    'SELECT b.booking_id, b.booking_status, b.start_date, b.end_date, v.make, v.model,
            u.email AS owner_email,
            p.full_name AS owner_name
     FROM Bookings b
     JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
     JOIN Users u ON v.owner_id = u.user_id
     LEFT JOIN User_Profiles p ON p.user_id = v.owner_id
     WHERE b.customer_id = :customer_id AND b.booking_status IN ("Pending", "Confirmed", "Active", "Picked Up")
     ORDER BY b.booking_id DESC
     LIMIT 1'
);
$activeBookingStmt->execute(['customer_id' => $userId]);
$activeBooking = $activeBookingStmt->fetch();

$activeVehicleName = $activeBooking ? trim($activeBooking['make'] . ' ' . $activeBooking['model']) : 'Your vehicle';
$activeOwnerName = $activeBooking ? $activeBooking['owner_name'] : 'Vehicle Owner';
$activeBookingId = $activeBooking ? (int) $activeBooking['booking_id'] : null;

$notifStmt = $pdo->prepare(
    'SELECT notification_id, title, message, notification_type, is_read, created_at, related_entity_type, related_entity_id
     FROM Notifications
     WHERE recipient_user_id = :user_id
     ORDER BY created_at DESC
     LIMIT 20'
);
$notifStmt->execute(['user_id' => $userId]);
$notifications = $notifStmt->fetchAll(PDO::FETCH_ASSOC);

$unreadCountStmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt FROM Notifications WHERE recipient_user_id = :user_id AND is_read = 0'
);
$unreadCountStmt->execute(['user_id' => $userId]);
$unreadCountResult = $unreadCountStmt->fetch();
$unreadCount = (int) $unreadCountResult['cnt'];

$csrfToken = csrfToken('customer-messages');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <title>Messages & Notifications | Smart Rental</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;700&family=Segoe+UI:wght@400;700&display=swap');
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .logo h1 {
            font-size: 24px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: -1px;
            color: #1b4b4b;
            margin: 0;
        }
        .logo span { color: #facd05; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f1f1; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #1b4b4b; border-radius: 10px; }
        .notification-item {
            transition: all 220ms ease;
        }
        .notification-item.unread {
            background: #f0f9ff;
            border-left: 4px solid #1b4b4b;
        }
    </style>
</head>
<body class="font-['Segoe_UI',Tahoma,Geneva,Verdana,sans-serif] bg-[#f9f9f8] text-[#1b4b4b] h-screen overflow-hidden flex flex-col">

    <?php require_once 'includes/header.php'; ?>

    <main class="flex-grow flex overflow-hidden">
        
        <aside class="w-full md:w-80 lg:w-96 bg-white border-r border-gray-100 flex flex-col shrink-0">
            <div class="p-6 border-b border-gray-50">
                <h2 class="text-lg font-black uppercase tracking-tight">Activity Feed</h2>
                <div class="flex gap-2 mt-4">
                    <button class="px-4 py-1.5 bg-[#1b4b4b] text-white rounded-full text-[10px] font-bold uppercase" id="filter-all">All (<span id="count-all"><?php echo count($notifications); ?></span>)</button>
                    <button class="px-4 py-1.5 bg-gray-100 text-gray-500 rounded-full text-[10px] font-bold uppercase hover:bg-gray-200" id="filter-unread">Unread (<span id="count-unread"><?php echo $unreadCount; ?></span>)</button>
                </div>
            </div>

            <div class="flex-grow overflow-y-auto custom-scrollbar" id="notifications-list">
                <?php foreach ($notifications as $notif):
                    $createdTime = new DateTime($notif['created_at']);
                    $now = new DateTime('now');
                    $interval = $now->diff($createdTime);
                    
                    if ($interval->d > 0) {
                        $timeDisplay = $interval->d . 'd ago';
                    } elseif ($interval->h > 0) {
                        $timeDisplay = $interval->h . 'h ago';
                    } else {
                        $timeDisplay = max(1, $interval->i) . 'm ago';
                    }

                    $notifClass = $notif['is_read'] ? '' : 'unread';
                    $bgClass = $notif['is_read'] ? 'hover:bg-gray-50' : 'bg-blue-50';
                ?>
                <div class="notification-item <?php echo $notifClass; ?> p-4 border-b border-gray-50 <?php echo $bgClass; ?> cursor-pointer transition hover:bg-opacity-70" data-notification-id="<?php echo htmlspecialchars((string) $notif['notification_id']); ?>" data-is-read="<?php echo (int) $notif['is_read']; ?>">
                    <div class="flex justify-between items-start mb-1">
                        <span class="text-xs font-black uppercase <?php echo $notif['is_read'] ? 'text-gray-500' : 'text-[#1b4b4b]'; ?>"><?php echo htmlspecialchars($notif['notification_type']); ?></span>
                        <span class="text-[9px] font-bold text-gray-400"><?php echo htmlspecialchars($timeDisplay); ?></span>
                    </div>
                    <p class="text-xs font-bold text-gray-800 line-clamp-2"><?php echo htmlspecialchars($notif['title']); ?></p>
                    <p class="text-[10px] text-gray-600 mt-1 line-clamp-2"><?php echo htmlspecialchars($notif['message']); ?></p>
                    <?php if (!$notif['is_read']): ?>
                    <div class="mt-2 text-[9px] font-bold text-blue-600 uppercase">Mark as read</div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <?php if (empty($notifications)): ?>
                <div class="empty-state mx-6 my-8">
                    <div class="es-icon">🔔</div>
                    <p class="text-sm font-bold">No notifications yet</p>
                    <p class="text-xs">Activity will appear here as it happens</p>
                    <div class="es-cta">
                        <a href="browse.php" class="mt-4 inline-block bg-[#1b4b4b] text-white px-5 py-2 rounded-full text-sm font-semibold hover:bg-[#143a3a] transition">Browse Vehicles</a>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="p-4 border-t border-gray-50 flex gap-2">
                <button id="mark-all-read" class="flex-1 px-3 py-2 bg-gray-100 text-gray-600 text-[10px] font-bold uppercase rounded hover:bg-gray-200 transition">Mark All Read</button>
                <button id="refresh-notif" class="flex-1 px-3 py-2 bg-[#1b4b4b] text-white text-[10px] font-bold uppercase rounded hover:bg-gray-800 transition">Refresh</button>
            </div>
        </aside>

        <section class="flex-grow flex flex-col bg-[#f9f9f8] overflow-hidden">
            
            <div class="bg-white px-8 py-4 flex items-center justify-between border-b border-gray-100 shadow-sm shrink-0">
                <div class="flex items-center gap-4">
                    <div class="w-10 h-10 bg-gray-100 rounded-xl overflow-hidden">
                        <img src="<?php echo htmlspecialchars(srVehicleImageUrl(), ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover">
                    </div>
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-tight"><?php echo htmlspecialchars($activeOwnerName); ?></h3>
                        <p class="text-[10px] font-bold text-green-500"><?php echo $activeBooking ? htmlspecialchars('Active Booking: ' . $activeVehicleName . ' (#' . $activeBookingId . ')') : 'No active booking'; ?></p>
                    </div>
                </div>
                <div class="flex gap-2">
                    <button class="p-2 hover:bg-gray-100 rounded-lg text-gray-400" title="Help">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </button>
                    <button class="px-4 py-2 bg-red-50 text-red-600 text-[10px] font-black uppercase rounded-lg hover:bg-red-100">Report Issue</button>
                </div>
            </div>

            <div class="flex-grow overflow-y-auto p-8 flex flex-col gap-6 custom-scrollbar" id="notifications-detail">
                <?php if (!$activeBooking): ?>
                <div class="flex flex-col items-center justify-center h-full">
                    <svg class="w-16 h-16 text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 21l-4.35-4.35m0 0A7.5 7.5 0 103.505 3.505a7.5 7.5 0 0010.145 10.145z"></path></svg>
                    <p class="text-lg font-bold text-gray-400">No Active Booking</p>
                    <p class="text-sm text-gray-500 mt-2">You don't have an active rental at the moment.</p>
                    <a href="browse.php" class="mt-4 bg-[#1b4b4b] text-white px-6 py-3 rounded-xl font-bold text-sm uppercase hover:bg-gray-800 transition">Browse Vehicles</a>
                </div>
                <?php else: ?>
                <div class="flex justify-center">
                    <span class="bg-white px-4 py-1 rounded-full text-[9px] font-black text-gray-400 uppercase border border-gray-100 shadow-sm">
                        <?php echo htmlspecialchars($activeBooking['booking_status']); ?> - <?php echo htmlspecialchars((new DateTime($activeBooking['start_date']))->format('M d, Y')); ?>
                    </span>
                </div>

                <div class="flex items-end gap-3 max-w-[80%]">
                    <div class="w-8 h-8 bg-[#1b4b4b] rounded-lg shrink-0 flex items-center justify-center text-white text-[10px] font-bold">SR</div>
                    <div class="bg-white p-4 rounded-2xl rounded-bl-none shadow-sm border border-gray-100">
                        <p class="text-sm text-gray-700 leading-relaxed">Hello <?php echo htmlspecialchars(explode(' ', $customerName)[0]); ?>! Welcome to your rental management dashboard. You can track all your notifications and messages here in real-time.</p>
                        <p class="text-[9px] font-bold text-gray-400 mt-2 uppercase tracking-widest">Just now</p>
                    </div>
                </div>

                <div class="flex items-end gap-3 max-w-[80%] self-end flex-row-reverse">
                    <div class="w-8 h-8 bg-[#facd05] rounded-lg shrink-0 flex items-center justify-center text-[#1b4b4b] text-[10px] font-bold">YOU</div>
                    <div class="bg-[#1b4b4b] p-4 rounded-2xl rounded-br-none shadow-md">
                        <p class="text-sm text-white leading-relaxed">Thanks! Looking forward to my rental of the <?php echo htmlspecialchars($activeVehicleName); ?>.</p>
                        <p class="text-[9px] font-bold text-white/50 mt-2 uppercase tracking-widest text-right">12 hours ago</p>
                    </div>
                </div>

                <div class="flex items-end gap-3 max-w-[80%]">
                    <div class="w-8 h-8 bg-[#1b4b4b] rounded-lg shrink-0 flex items-center justify-center text-white text-[10px] font-bold">SR</div>
                    <div class="bg-white p-4 rounded-2xl rounded-bl-none shadow-sm border border-gray-100">
                        <p class="text-sm text-gray-700 leading-relaxed">Great! Your vehicle is ready for pickup. Please check your dashboard for the QR code and pickup instructions.</p>
                        <p class="text-[9px] font-bold text-gray-400 mt-2 uppercase tracking-widest">11 hours ago</p>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($activeBooking): ?>
                <div id="booking-thread" class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm hidden"></div>
                <?php endif; ?>
            </div>

            <?php if ($activeBooking): ?>
            <div class="p-6 bg-white border-t border-gray-100 shrink-0">
                <form class="flex gap-4 items-center" id="message-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="booking_id" value="<?php echo (int) $activeBookingId; ?>">
                    <button type="button" class="p-2 text-gray-400 hover:text-[#1b4b4b]" title="Attach file">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                    </button>
                    <input type="text" placeholder="Type your message here..." class="flex-grow p-4 bg-gray-50 border border-gray-100 rounded-xl outline-none focus:border-[#1b4b4b] transition text-sm" id="message-input">
                    <button type="submit" class="bg-[#1b4b4b] text-white px-6 py-4 rounded-xl font-bold uppercase text-xs tracking-widest hover:bg-gray-800 transition shadow-lg">Send</button>
                </form>
            </div>
            <?php endif; ?>

        </section>
    </main>

    <script src="./js/cust-ui.js"></script>
    <script>
    (function() {
        'use strict';

        const threadContainer = document.getElementById('booking-thread');
        const bookingId = document.querySelector('input[name="booking_id"]')?.value || '';

        function renderMessages(messages) {
            if (!threadContainer) return;
            if (!messages.length) {
                threadContainer.classList.add('hidden');
                return;
            }
            threadContainer.classList.remove('hidden');
            threadContainer.innerHTML = '<div class="text-[10px] font-black uppercase tracking-wider text-gray-400 mb-3">Live conversation</div>' + messages.map(function (message) {
                const fromMe = message.sender_role === 'Customer';
                return '<div class="flex ' + (fromMe ? 'justify-end' : 'justify-start') + ' mb-2"><div class="max-w-[80%] rounded-2xl px-4 py-3 ' + (fromMe ? 'bg-[#1b4b4b] text-white' : 'bg-gray-50 text-gray-700') + '"><div class="text-[10px] font-bold uppercase tracking-wider ' + (fromMe ? 'text-white/70' : 'text-gray-400') + '">' + (message.sender_name || message.sender_role) + '</div><div class="mt-1 text-sm">' + (message.message_text || '') + '</div><div class="mt-2 text-[9px] ' + (fromMe ? 'text-white/60' : 'text-gray-400') + '">' + (message.created_at || '') + '</div></div></div>';
            }).join('');
        }

        function loadMessages() {
            if (!bookingId) return;
            fetch('api/get-messages.php?booking_id=' + encodeURIComponent(bookingId), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(res => res.json()).then(payload => {
                if (payload && payload.success) {
                    renderMessages(payload.messages || []);
                }
            }).catch(err => console.warn('Failed to load conversation:', err));
        }

        function getNotifications() {
            fetch('api/get-notifications.php?limit=50', {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(res => {
                if (!res.ok) throw new Error('Network error');
                const contentType = res.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) throw new Error('Invalid response');
                return res.json();
            }).then(payload => {
                if (payload && payload.success && payload.data) {
                    updateNotificationsList(payload.data.notifications);
                    updateUnreadCount(payload.data.unread_count);
                }
            }).catch(err => console.warn('Failed to fetch notifications:', err.message));
        }

        document.getElementById('message-form')?.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!bookingId) return;
            const input = document.getElementById('message-input');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const payload = new FormData();
            payload.append('csrf_token', csrf);
            payload.append('booking_id', bookingId);
            payload.append('message_text', input?.value || '');

            fetch('api/send-message.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: payload
            }).then(res => res.json()).then(result => {
                if (result && result.success) {
                    if (input) input.value = '';
                    loadMessages();
                }
            }).catch(err => console.warn('Failed to send message:', err));
        });

        function updateNotificationsList(notifications) {
            const list = document.getElementById('notifications-list');
            if (!list) return;

            if (notifications.length === 0) {
                list.innerHTML = '<div class="p-8 text-center text-gray-400 mt-8"><svg class="w-12 h-12 mx-auto mb-2 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg><p class="text-sm font-bold">No notifications yet</p><p class="text-xs">Activity will appear here as it happens</p></div>';
                return;
            }

            list.innerHTML = notifications.map(n => {
                const notifClass = n.is_read ? '' : 'unread';
                const bgClass = n.is_read ? 'hover:bg-gray-50' : 'bg-blue-50';
                return `<div class="notification-item ${notifClass} p-4 border-b border-gray-50 ${bgClass} cursor-pointer transition hover:bg-opacity-70" data-notification-id="${n.notification_id}" data-is-read="${n.is_read ? 1 : 0}">
                    <div class="flex justify-between items-start mb-1">
                        <span class="text-xs font-black uppercase ${n.is_read ? 'text-gray-500' : 'text-[#1b4b4b]'}">${n.type}</span>
                        <span class="text-[9px] font-bold text-gray-400">${n.time_display}</span>
                    </div>
                    <p class="text-xs font-bold text-gray-800 line-clamp-2">${n.title}</p>
                    <p class="text-[10px] text-gray-600 mt-1 line-clamp-2">${n.message}</p>
                    ${!n.is_read ? '<div class="mt-2 text-[9px] font-bold text-blue-600 uppercase">Mark as read</div>' : ''}
                </div>`;
            }).join('');

            setupNotificationClickHandlers();
        }

        function updateUnreadCount(count) {
            const unreadBadge = document.getElementById('count-unread');
            const totalBadge = document.getElementById('count-all');
            if (unreadBadge) unreadBadge.textContent = count;
            if (totalBadge) totalBadge.textContent = count;
        }

        function setupNotificationClickHandlers() {
            document.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', async () => {
                    const notifId = item.getAttribute('data-notification-id');
                    const isRead = item.getAttribute('data-is-read');
                    
                    if (isRead === '0') {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const fd = new FormData();
                        fd.append('csrf_token', csrf);
                        fd.append('notification_id', notifId);

                        try {
                            const res = await fetch('api/mark-notification-read.php', {
                                method: 'POST',
                                credentials: 'same-origin',
                                body: fd
                            });
                            if (res.ok) {
                                const contentType = res.headers.get('content-type');
                                if (contentType && contentType.includes('application/json')) {
                                    const result = await res.json();
                                    if (result.success) {
                                        item.setAttribute('data-is-read', '1');
                                        item.classList.remove('unread');
                                        getNotifications();
                                    }
                                }
                            }
                        } catch (err) {
                            console.warn('Failed to mark notification as read:', err.message);
                        }
                    }
                });
            });
        }

        document.getElementById('mark-all-read')?.addEventListener('click', async () => {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const fd = new FormData();
            fd.append('csrf_token', csrf);
            fd.append('mark_all', '1');

            try {
                const res = await fetch('api/mark-notification-read.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                });
                if (res.ok) {
                    const contentType = res.headers.get('content-type');
                    if (contentType && contentType.includes('application/json')) {
                        const result = await res.json();
                        if (result.success) {
                            getNotifications();
                            CustUI.showToast('success', 'All notifications marked as read');
                        }
                    }
                }
            } catch (err) {
                console.warn('Failed to mark all notifications as read:', err.message);
            }
        });

        document.getElementById('refresh-notif')?.addEventListener('click', () => {
            getNotifications();
        });

        document.getElementById('filter-all')?.addEventListener('click', () => {
            getNotifications();
        });

        document.getElementById('filter-unread')?.addEventListener('click', () => {
            fetch('api/get-notifications.php?limit=50&unread_only=true', {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(res => {
                if (!res.ok) throw new Error('Network error');
                const contentType = res.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) throw new Error('Invalid response');
                return res.json();
            }).then(payload => {
                if (payload && payload.success && payload.data) {
                    updateNotificationsList(payload.data.notifications);
                }
            }).catch(err => console.warn('Failed to fetch unread notifications:', err.message));
        });

        document.getElementById('message-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            if (!bookingId) return;
            const input = document.getElementById('message-input');
            const msg = input?.value?.trim();
            if (!msg) return;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const payload = new FormData();
            payload.append('csrf_token', csrf);
            payload.append('booking_id', bookingId);
            payload.append('message_text', msg);

            fetch('api/send-message.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: payload
            }).then(res => res.json()).then(result => {
                if (result && result.success) {
                    if (input) input.value = '';
                    loadMessages();
                    if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                        window.CustUI.showToast('success', 'Message sent successfully');
                    }
                } else if (result && result.message) {
                    if (window.CustUI && typeof window.CustUI.showToast === 'function') {
                        window.CustUI.showToast('error', result.message);
                    }
                }
            }).catch(err => console.warn('Failed to send message:', err));
        });

        setupNotificationClickHandlers();
        getNotifications();
        loadMessages();
        setInterval(getNotifications, 60000);
        setInterval(loadMessages, 30000);
    })();
    </script>

</body>
</html>
