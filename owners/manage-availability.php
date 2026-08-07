<?php
/**
 * Vehicle Availability Calendar & Seasonal Pricing Manager
 * Complete interface for managing vehicle availability and setting seasonal rates
 */

require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';

$owner_id = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);

$vehicle_id = (int) ($_GET['vehicle_id'] ?? 0);
if ($vehicle_id <= 0) {
    header('Location: vehiclemgm.php');
    exit;
}

// Verify vehicle belongs to owner
$vehicleCheck = $pdo->prepare(
    'SELECT v.vehicle_id, v.make, v.model, v.year, v.base_rate FROM Vehicles v 
     WHERE v.vehicle_id = :vehicle_id AND v.owner_id = :owner_id LIMIT 1'
);
$vehicleCheck->execute(['vehicle_id' => $vehicle_id, 'owner_id' => $owner_id]);
$vehicle = $vehicleCheck->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    header('Location: vehiclemgm.php');
    exit;
}

$month = (int) ($_GET['month'] ?? date('m'));
$year = (int) ($_GET['year'] ?? date('Y'));

// Validate month and year
if ($month < 1 || $month > 12) $month = (int) date('m');
if ($year < 2020 || $year > 2099) $year = (int) date('Y');

// Ensure tables exist
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS Vehicle_Seasonal_Rates (
        seasonal_rate_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        vehicle_id BIGINT UNSIGNED NOT NULL,
        season_name VARCHAR(100) NOT NULL,
        season_type ENUM('Peak', 'Regular', 'Off-Season') DEFAULT 'Regular',
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        base_rate_multiplier DECIMAL(5, 2) DEFAULT 1.00,
        description VARCHAR(255),
        is_active TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_seasonal_rate_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
        KEY idx_vehicle_id (vehicle_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS Vehicle_Blocked_Dates (
        blocked_date_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        vehicle_id BIGINT UNSIGNED NOT NULL,
        blocked_date DATE NOT NULL,
        reason VARCHAR(255),
        created_by BIGINT UNSIGNED NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_blocked_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
        CONSTRAINT fk_blocked_created_by FOREIGN KEY (created_by) REFERENCES Users(user_id) ON DELETE CASCADE,
        UNIQUE KEY uq_vehicle_date (vehicle_id, blocked_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability Calendar | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .calendar-day {
            aspect-ratio: 1;
            min-height: 60px;
            cursor: pointer;
            transition: all 200ms ease-in-out;
        }
        .calendar-day:hover {
            transform: scale(1.05);
        }
        .calendar-day.booked {
            background-color: #dbeafe;
            border-color: #3b82f6;
        }
        .calendar-day.pending {
            background-color: #fef3c7;
            border-color: #f59e0b;
        }
        .calendar-day.blocked {
            background-color: #fee2e2;
            border-color: #ef4444;
            cursor: not-allowed;
        }
        .calendar-day.available:hover {
            background-color: #e0f2fe;
        }
        /* Shared empty-state for owner pages */
        .empty-state {
            border: 1px dashed rgba(148,163,184,0.18);
            background: linear-gradient(180deg, rgba(249,250,251,0.7), rgba(255,255,255,0.6));
            padding: 1.75rem;
            border-radius: 1rem;
            text-align: center;
            color: #6b7280;
        }
        .empty-state .es-icon { font-size: 1.75rem; opacity: 0.9; margin-bottom: 0.5rem; }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen">
    <div class="flex flex-col h-screen">
        <!-- Header -->
        <header class="bg-white border-b border-slate-200 px-6 py-4 shadow-sm">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900"><?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model'] . ' (' . $vehicle['year'] . ')', ENT_QUOTES, 'UTF-8') ?></h1>
                    <p class="text-sm text-slate-500 mt-1">Base Rate: $<?= number_format((float) $vehicle['base_rate'], 2) ?>/day</p>
                </div>
                <a href="vehiclemgm.php" class="px-4 py-2 bg-slate-200 text-slate-700 rounded-lg font-semibold text-sm hover:bg-slate-300 transition">Back to Vehicles</a>
            </div>
        </header>

        <!-- Error/Success Messages -->
        <div class="px-6 pt-6">
            <?php if ($owner_error): ?>
                <div class="mb-4 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm font-medium">
                    <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <?php if ($owner_success): ?>
                <div class="mb-4 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-medium">
                    <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto px-6 py-6">
            <div class="grid lg:grid-cols-3 gap-6 max-w-7xl">
                <!-- Calendar Section -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Calendar Navigation -->
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold text-slate-900"><?= date('F Y', mktime(0, 0, 0, $month, 1, $year)) ?></h2>
                            <div class="flex gap-2">
                                <form method="GET" class="flex gap-2">
                                    <input type="hidden" name="vehicle_id" value="<?= $vehicle_id ?>">
                                    <select name="month" class="px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" onchange="this.form.submit()">
                                        <?php for ($m = 1; $m <= 12; $m++): ?>
                                            <option value="<?= $m ?>" <?= $m == $month ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <select name="year" class="px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400" onchange="this.form.submit()">
                                        <?php for ($y = (int) date('Y'); $y <= (int) date('Y') + 2; $y++): ?>
                                            <option value="<?= $y ?>" <?= $y == $year ? 'selected' : '' ?>><?= $y ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </form>
                            </div>
                        </div>

                        <!-- Legend -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6 pb-6 border-b border-slate-200">
                            <div class="flex items-center gap-2">
                                <div class="w-4 h-4 bg-emerald-100 border border-emerald-300 rounded"></div>
                                <span class="text-xs font-medium text-slate-600">Available</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-4 h-4 bg-yellow-100 border border-yellow-400 rounded"></div>
                                <span class="text-xs font-medium text-slate-600">Pending</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-4 h-4 bg-blue-100 border border-blue-400 rounded"></div>
                                <span class="text-xs font-medium text-slate-600">Booked</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-4 h-4 bg-red-100 border border-red-400 rounded"></div>
                                <span class="text-xs font-medium text-slate-600">Blocked</span>
                            </div>
                        </div>

                        <!-- Calendar Grid -->
                        <div class="bg-slate-50 rounded-lg p-4">
                            <!-- Day headers -->
                            <div class="grid grid-cols-7 gap-2 mb-3">
                                <?php $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']; ?>
                                <?php foreach ($days as $day): ?>
                                    <div class="text-center font-bold text-xs text-slate-600 py-2"><?= $day ?></div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Days -->
                            <div class="grid grid-cols-7 gap-2" id="calendar-grid">
                                <?php
                                $firstDay = new DateTime("$year-$month-01");
                                $lastDay = new DateTime("$year-$month-01");
                                $lastDay->modify('last day of this month');
                                $monthStart = $firstDay->format('Y-m-d');
                                $monthEnd = $lastDay->format('Y-m-d');

                                // Fetch bookings
                                $bookingsStmt = $pdo->prepare(
                                    'SELECT booking_id, DATE(start_date) AS start_date, DATE(end_date) AS end_date, booking_status 
                                     FROM Bookings 
                                     WHERE vehicle_id = :vehicle_id AND booking_status IN ("Confirmed", "Pending", "Active")
                                     AND DATE(end_date) >= :month_start AND DATE(start_date) <= :month_end'
                                );
                                $bookingsStmt->execute([
                                    'vehicle_id' => $vehicle_id,
                                    'month_start' => $monthStart,
                                    'month_end' => $monthEnd,
                                ]);
                                $bookings = $bookingsStmt->fetchAll(PDO::FETCH_ASSOC);

                                // Fetch blocked dates
                                $blockedStmt = $pdo->prepare(
                                    'SELECT blocked_date, reason 
                                     FROM Vehicle_Blocked_Dates 
                                     WHERE vehicle_id = :vehicle_id 
                                     AND blocked_date >= :month_start AND blocked_date <= :month_end'
                                );
                                $blockedStmt->execute([
                                    'vehicle_id' => $vehicle_id,
                                    'month_start' => $monthStart,
                                    'month_end' => $monthEnd,
                                ]);
                                $blockedDates = $blockedStmt->fetchAll(PDO::FETCH_ASSOC);

                                // Build calendar
                                $startingDayOfWeek = (int) $firstDay->format('w');
                                for ($i = 0; $i < $startingDayOfWeek; $i++) {
                                    echo '<div class="calendar-day bg-slate-200 border border-slate-300 rounded-lg"></div>';
                                }

                                $current = clone $firstDay;
                                while ($current <= $lastDay) {
                                    $dateStr = $current->format('Y-m-d');
                                    $dayNum = $current->format('d');
                                    $status = 'available';
                                    $tooltipText = 'Available';

                                    // Check if blocked
                                    foreach ($blockedDates as $blocked) {
                                        if ($blocked['blocked_date'] === $dateStr) {
                                            $status = 'blocked';
                                            $tooltipText = 'Blocked: ' . ($blocked['reason'] ?: 'No reason');
                                            break;
                                        }
                                    }

                                    // Check if booked
                                    if ($status === 'available') {
                                        foreach ($bookings as $booking) {
                                            $bookStart = new DateTime($booking['start_date']);
                                            $bookEnd = new DateTime($booking['end_date']);
                                            if ($current >= $bookStart && $current < $bookEnd) {
                                                $status = $booking['booking_status'] === 'Pending' ? 'pending' : 'booked';
                                                $tooltipText = ucfirst(strtolower($booking['booking_status'])) . ' Booking';
                                                break;
                                            }
                                        }
                                    }

                                    $isFuture = $current >= new DateTime('today');
                                    $clickable = $isFuture && ($status === 'available' || $status === 'blocked');

                                    $classes = "calendar-day border-2 rounded-lg flex items-center justify-center font-bold text-sm transition";
                                    $classes .= " " . $status;
                                    if ($status === 'available') $classes .= " bg-emerald-50 border-emerald-200";
                                    elseif ($status === 'pending') $classes .= " bg-yellow-50 border-yellow-300 cursor-not-allowed";
                                    elseif ($status === 'booked') $classes .= " bg-blue-50 border-blue-300 cursor-not-allowed";
                                    elseif ($status === 'blocked') $classes .= " bg-red-50 border-red-300 cursor-not-allowed";

                                    if ($clickable) {
                                        echo "<button type='button' class='$classes' data-date='$dateStr' data-status='$status' title='$tooltipText' onclick='toggleDate(this, \"$dateStr\", \"" . htmlspecialchars(csrfToken('owner-availability-calendar'), ENT_QUOTES, 'UTF-8') . "\")'>$dayNum</button>";
                                    } else {
                                        echo "<div class='$classes' title='$tooltipText'>$dayNum</div>";
                                    }

                                    $current->modify('+1 day');
                                }

                                // Fill remaining cells
                                $endingDayOfWeek = (int) $lastDay->format('w');
                                for ($i = $endingDayOfWeek + 1; $i < 7; $i++) {
                                    echo '<div class="calendar-day bg-slate-200 border border-slate-300 rounded-lg"></div>';
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sidebar: Seasonal Rates -->
                <div class="space-y-6">
                    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6">
                        <h3 class="text-lg font-bold text-slate-900 mb-4">Seasonal Rates</h3>
                        
                        <div id="seasonal-rates-list" class="space-y-4 mb-4">
                            <!-- Loaded via JavaScript -->
                        </div>

                        <button type="button" onclick="showSeasonalRateForm()" class="w-full px-4 py-2.5 bg-blue-600 text-white rounded-lg font-semibold text-sm hover:bg-blue-700 transition">+ Add Season</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Seasonal Rate Form Modal -->
    <div id="seasonalRateModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl max-w-md w-full max-h-[90vh] overflow-y-auto">
            <div class="sticky top-0 bg-white border-b border-slate-200 px-6 py-4 flex justify-between items-center">
                <h3 class="text-lg font-bold text-slate-900">Add Seasonal Rate</h3>
                <button type="button" onclick="closeSeasonalRateForm()" class="text-slate-400 hover:text-slate-600 text-2xl">&times;</button>
            </div>
            <form id="seasonalRateForm" method="POST" class="p-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-seasonal-pricing'), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="vehicle_id" value="<?= $vehicle_id ?>">
                <input type="hidden" name="seasonal_rate_id" value="0">

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Season Name</label>
                    <input type="text" name="season_name" placeholder="e.g., Holiday Peak" required class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Season Type</label>
                    <select name="season_type" required class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                        <option value="Peak">Peak</option>
                        <option value="Regular">Regular</option>
                        <option value="Off-Season">Off-Season</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Start Date</label>
                    <input type="date" name="start_date" required class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">End Date</label>
                    <input type="date" name="end_date" required class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Price Multiplier</label>
                    <div class="flex items-center gap-2">
                        <input type="number" name="base_rate_multiplier" step="0.1" min="0.1" max="10" value="1.5" required class="flex-1 px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                        <span class="text-xs font-medium text-slate-500">(e.g., 1.5 = 50% increase)</span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-700 mb-2">Description (Optional)</label>
                    <textarea name="description" placeholder="Additional details..." rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"></textarea>
                </div>

                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeSeasonalRateForm()" class="flex-1 px-4 py-2 bg-slate-100 text-slate-700 rounded-lg font-bold text-sm hover:bg-slate-200 transition">Cancel</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg font-bold text-sm hover:bg-blue-700 transition">Save</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const vehicleId = <?= $vehicle_id ?>;

        function loadSeasonalRates() {
            fetch('api/get-seasonal-rates.php?vehicle_id=' + vehicleId, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => {
                if (!data.success) return;
                const container = document.getElementById('seasonal-rates-list');
                if (data.seasonal_rates.length === 0) {
                    container.innerHTML = '<div class="empty-state"><div class="es-icon">📅</div><p class="text-sm font-bold text-slate-700">No seasonal rates configured yet</p><p class="text-xs mt-1 text-slate-500">Create seasonal pricing to handle peak and off-season demand.</p></div>';
                    return;
                }
                container.innerHTML = data.seasonal_rates.map(rate => `
                    <div class="border border-slate-200 rounded-lg p-3 bg-slate-50">
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <div>
                                <p class="font-semibold text-xs text-slate-900">${escapeHtml(rate.season_name)}</p>
                                <p class="text-[10px] text-slate-500">${rate.start_date} to ${rate.end_date}</p>
                            </div>
                            <span class="px-2 py-1 bg-blue-100 text-blue-700 text-[10px] font-bold rounded">${rate.season_type}</span>
                        </div>
                        <p class="text-xs text-slate-700 mb-2">Multiplier: <strong>×${rate.base_rate_multiplier}</strong></p>
                        ${rate.description ? `<p class="text-[10px] text-slate-600 mb-2">${escapeHtml(rate.description)}</p>` : ''}
                        <div class="flex gap-1">
                            <button type="button" class="flex-1 text-[10px] px-2 py-1 bg-blue-50 text-blue-600 rounded hover:bg-blue-100 transition">Edit</button>
                            <button type="button" class="flex-1 text-[10px] px-2 py-1 bg-red-50 text-red-600 rounded hover:bg-red-100 transition">Delete</button>
                        </div>
                    </div>
                `).join('');
            });
        }

        function showSeasonalRateForm() {
            document.getElementById('seasonalRateForm').reset();
            document.getElementById('seasonalRateModal').classList.remove('hidden');
        }

        function closeSeasonalRateForm() {
            document.getElementById('seasonalRateModal').classList.add('hidden');
        }

        function toggleDate(btn, dateStr, csrf) {
            const status = btn.dataset.status;
            const action = status === 'blocked' ? 'unblock' : 'block';

            const fd = new FormData();
            fd.append('vehicle_id', vehicleId);
            fd.append('blocked_date', dateStr);
            fd.append('action', action);
            fd.append('csrf_token', csrf);

            fetch('api/toggle-blocked-date.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    btn.dataset.status = data.status;
                    location.reload();
                }
            }).catch(err => console.error('Error:', err));
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        document.getElementById('seasonalRateForm')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const fd = new FormData(this);
            fetch('api/save-seasonal-rate.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(r => r.json()).then(data => {
                if (data.success) {
                    closeSeasonalRateForm();
                    loadSeasonalRates();
                    if (window.SmartRentalOwnerUI && typeof window.SmartRentalOwnerUI.showToast === 'function') {
                        window.SmartRentalOwnerUI.showToast('success', 'Seasonal rate saved successfully!');
                    } else {
                        var fb = document.createElement('div');
                        fb.textContent = 'Seasonal rate saved successfully!';
                        fb.style.position = 'fixed'; fb.style.right = '16px'; fb.style.top = '16px'; fb.style.background = '#16a34a'; fb.style.color = '#fff'; fb.style.padding = '10px 14px'; fb.style.borderRadius = '8px'; fb.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)'; fb.style.zIndex = 99999;
                        document.body.appendChild(fb);
                        setTimeout(function () { fb.remove(); }, 4200);
                    }
                } else {
                    if (window.SmartRentalOwnerUI && typeof window.SmartRentalOwnerUI.showToast === 'function') {
                        window.SmartRentalOwnerUI.showToast('error', data.message || 'Unknown error');
                    } else {
                        var fbErr = document.createElement('div');
                        fbErr.textContent = 'Error: ' + (data.message || 'Unknown error');
                        fbErr.style.position = 'fixed'; fbErr.style.right = '16px'; fbErr.style.top = '16px'; fbErr.style.background = '#dc2626'; fbErr.style.color = '#fff'; fbErr.style.padding = '10px 14px'; fbErr.style.borderRadius = '8px'; fbErr.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)'; fbErr.style.zIndex = 99999;
                        document.body.appendChild(fbErr);
                        setTimeout(function () { fbErr.remove(); }, 4200);
                    }
                }
            });
        });

        // Load on page load
        document.addEventListener('DOMContentLoaded', loadSeasonalRates);
    </script>
</body>
</html>
