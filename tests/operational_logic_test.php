<?php
require_once __DIR__ . '/../includes/operational-logic.php';

$bufferConflict = isBookingWindowConflicting('2026-07-05 10:00:00', '2026-07-05 12:00:00', '2026-07-05 08:00:00', '2026-07-05 10:00:00');
if ($bufferConflict !== true) {
    fwrite(STDERR, "Expected a booking that starts exactly at the existing end to respect the two-hour buffer\n");
    exit(1);
}

$bufferFallback = getBookingBufferHours();
if ($bufferFallback !== 2) {
    fwrite(STDERR, "Expected the booking buffer getter to fall back to the default of two hours\n");
    exit(1);
}

$bufferOverlap = isBookingWindowConflicting('2026-07-05 12:00:00', '2026-07-05 14:00:00', '2026-07-05 08:00:00', '2026-07-05 10:00:00');
if ($bufferOverlap !== false) {
    fwrite(STDERR, "Expected a booking that starts after the two-hour buffer to be allowed\n");
    exit(1);
}

$inside = evaluateGeofenceBreach(5.6037, -0.1870, 5.6037, -0.1870, 100);
if ($inside !== false) {
    fwrite(STDERR, "Expected the exact same coordinate to remain inside the geofence\n");
    exit(1);
}

$outside = evaluateGeofenceBreach(5.6100, -0.1870, 5.6037, -0.1870, 100);
if ($outside !== true) {
    fwrite(STDERR, "Expected a coordinate beyond 100m to be flagged as outside the geofence\n");
    exit(1);
}

$acceptedTransition = determineOwnerBookingTransition('accept', 'Pending');
if (($acceptedTransition['allowed'] ?? false) !== true || ($acceptedTransition['new_status'] ?? '') !== 'Confirmed') {
    fwrite(STDERR, "Expected pending bookings to transition to Confirmed when accepted\n");
    exit(1);
}

$completedTransition = determineOwnerBookingTransition('confirm_return', 'Active');
if (($completedTransition['allowed'] ?? false) !== true || ($completedTransition['new_status'] ?? '') !== 'Completed') {
    fwrite(STDERR, "Expected active bookings to transition to Completed when returned is confirmed\n");
    exit(1);
}

$deliveryTransition = determineOwnerBookingTransition('confirm_delivery', 'Confirmed');
if (($deliveryTransition['allowed'] ?? false) !== true || ($deliveryTransition['new_status'] ?? '') !== 'Active') {
    fwrite(STDERR, "Expected confirmed bookings to transition to Active when delivery is confirmed\n");
    exit(1);
}

$declineTransition = determineOwnerBookingTransition('decline', 'Pending');
if (($declineTransition['allowed'] ?? false) !== true || ($declineTransition['new_status'] ?? '') !== 'Cancelled') {
    fwrite(STDERR, "Expected pending bookings to transition to Cancelled when declined\n");
    exit(1);
}

$maintenanceStatus = normalizeVehicleStatusForStorage('Maintenance');
if ($maintenanceStatus !== 'Service') {
    fwrite(STDERR, "Expected vehicle maintenance states to map to Service for storage\n");
    exit(1);
}

$pendingStatus = normalizeVehicleStatusForStorage('Pending');
if ($pendingStatus !== 'Idle') {
    fwrite(STDERR, "Expected pending vehicle states to map to Idle for storage\n");
    exit(1);
}

$defaultListingStatus = getDefaultVehicleListingStatus();
if ($defaultListingStatus !== 'Idle') {
    fwrite(STDERR, "Expected owner-submitted vehicles to default to a hidden listing state\n");
    exit(1);
}

$defaultVerificationStatus = getDefaultVehicleVerificationStatus();
if ($defaultVerificationStatus !== 'Pending') {
    fwrite(STDERR, "Expected owner-submitted vehicles to default to a pending verification state\n");
    exit(1);
}

$pendingVisibility = isVehicleVisibleToCustomers('Idle', 'Pending');
if ($pendingVisibility !== false) {
    fwrite(STDERR, "Expected pending vehicles to remain hidden from the customer portal\n");
    exit(1);
}

$verifiedVisibility = isVehicleVisibleToCustomers('Idle', 'Verified');
if ($verifiedVisibility !== true) {
    fwrite(STDERR, "Expected verified vehicles to be visible to customers\n");
    exit(1);
}

echo "Operational logic tests passed\n";
