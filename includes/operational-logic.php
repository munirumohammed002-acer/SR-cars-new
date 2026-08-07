<?php

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));

const DEFAULT_BOOKING_BUFFER_HOURS = 2;

function getBookingBufferHours(?PDO $pdo = null): int
{
    $fallbackBufferHours = max(0, (int) DEFAULT_BOOKING_BUFFER_HOURS);

    if ($pdo instanceof PDO && function_exists('getGlobalSystemSettings')) {
        $settings = getGlobalSystemSettings($pdo);
        $configuredBufferHours = (int) ($settings['booking_buffer_hours'] ?? $fallbackBufferHours);
        return max(0, $configuredBufferHours);
    }

    return $fallbackBufferHours;
}

function normalizeDateTimeValue($value): DateTimeImmutable
{
    if ($value instanceof DateTimeInterface) {
        return new DateTimeImmutable($value->format('Y-m-d H:i:s'));
    }

    if (is_string($value) && $value !== '') {
        return new DateTimeImmutable($value);
    }

    return new DateTimeImmutable('now');
}

function normalizeVehicleStatusForStorage(string $status): string
{
    $normalizedStatus = trim($status);

    if ($normalizedStatus === '') {
        return 'Idle';
    }

    $statusMap = [
        'active' => 'Active',
        'idle' => 'Idle',
        'pending' => 'Idle',
        'inactive' => 'Idle',
        'maintenance' => 'Service',
        'service' => 'Service',
    ];

    return $statusMap[strtolower($normalizedStatus)] ?? 'Idle';
}

function getDefaultVehicleListingStatus(): string
{
    return 'Idle';
}

function getDefaultVehicleVerificationStatus(): string
{
    return 'Pending';
}

function isVehicleVisibleToCustomers(string $vehicleStatus, ?string $verificationStatus = null): bool
{
    $normalizedStatus = normalizeVehicleStatusForStorage($vehicleStatus);
    $normalizedVerification = trim((string) ($verificationStatus ?? ''));

    if ($normalizedStatus !== 'Active' && $normalizedStatus !== 'Idle') {
        return false;
    }

    if ($normalizedStatus === 'Active') {
        return true;
    }

    if ($normalizedVerification === '') {
        return false;
    }

    return in_array($normalizedVerification, ['Verified'], true);
}

function isBookingWindowConflicting($newStart, $newEnd, $existingStart, $existingEnd, ?int $bufferHours = null): bool
{
    $newStartDt = normalizeDateTimeValue($newStart);
    $newEndDt = normalizeDateTimeValue($newEnd);
    $existingStartDt = normalizeDateTimeValue($existingStart);
    $existingEndDt = normalizeDateTimeValue($existingEnd);

    if ($newEndDt <= $newStartDt) {
        return true;
    }

    $resolvedBufferHours = $bufferHours ?? getBookingBufferHours();
    $bufferInterval = new DateInterval('PT' . max(0, $resolvedBufferHours) . 'H');
    $bufferedExistingStart = $existingStartDt->sub($bufferInterval);
    $bufferedExistingEnd = $existingEndDt->add($bufferInterval);

    return $newStartDt < $bufferedExistingEnd && $newEndDt > $bufferedExistingStart;
}

function isVehicleBookingConflict(PDO $pdo, int $vehicleId, string $requestedStart, string $requestedEnd, int $bufferHours = 0): bool
{
    $bufferHours = max(0, $bufferHours);
    $sql = 'SELECT COUNT(*) AS conflicting
            FROM Bookings
            WHERE vehicle_id = :vehicle_id
              AND booking_status IN ("Confirmed", "Active")
              AND NOT (';

    if ($bufferHours > 0) {
        $sql .= 'DATE_ADD(end_date, INTERVAL ' . $bufferHours . ' HOUR) <= :start_date OR DATE_SUB(start_date, INTERVAL ' . $bufferHours . ' HOUR) >= :end_date)';
    } else {
        $sql .= 'end_date <= :start_date OR start_date >= :end_date)';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'vehicle_id' => $vehicleId,
        'start_date' => $requestedStart,
        'end_date' => $requestedEnd,
    ]);

    return (int) ($stmt->fetchColumn() ?? 0) > 0;
}

function ensureColumn(PDO $pdo, string $table, string $column, string $definition): void
{
    $check = $pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
    $check->execute(['column' => $column]);
    if ($check->rowCount() > 0) {
        return;
    }

    $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN ' . $definition);
}

function determineOwnerBookingTransition(string $action, string $currentStatus): array
{
    $normalizedAction = strtolower(trim($action));
    $normalizedStatus = trim($currentStatus);

    if ($normalizedAction === 'accept') {
        if (in_array($normalizedStatus, ['Pending', 'Confirmed'], true)) {
            return [
                'allowed' => true,
                'new_status' => 'Confirmed',
                'success_message' => 'Booking accepted successfully.',
                'error_message' => '',
            ];
        }

        return [
            'allowed' => false,
            'new_status' => null,
            'success_message' => '',
            'error_message' => 'Only pending or confirmed bookings can be accepted.',
        ];
    }

    if ($normalizedAction === 'decline') {
        if (in_array($normalizedStatus, ['Pending', 'Confirmed'], true)) {
            return [
                'allowed' => true,
                'new_status' => 'Cancelled',
                'success_message' => 'Booking declined successfully.',
                'error_message' => '',
            ];
        }

        return [
            'allowed' => false,
            'new_status' => null,
            'success_message' => '',
            'error_message' => 'Only active booking requests can be declined.',
        ];
    }

    if ($normalizedAction === 'confirm_delivery') {
        if ($normalizedStatus === 'Confirmed') {
            return [
                'allowed' => true,
                'new_status' => 'Active',
                'success_message' => 'Vehicle handover confirmed. The booking is now active.',
                'error_message' => '',
            ];
        }

        return [
            'allowed' => false,
            'new_status' => null,
            'success_message' => '',
            'error_message' => 'Only confirmed bookings can be marked as delivered.',
        ];
    }

    if ($normalizedAction === 'confirm_return') {
        if ($normalizedStatus === 'Active') {
            return [
                'allowed' => true,
                'new_status' => 'Completed',
                'success_message' => 'Booking completed and settlement moved to Paid.',
                'error_message' => '',
            ];
        }

        return [
            'allowed' => false,
            'new_status' => null,
            'success_message' => '',
            'error_message' => 'Only active rentals can be marked as returned.',
        ];
    }

    return [
        'allowed' => false,
        'new_status' => null,
        'success_message' => '',
        'error_message' => 'Unsupported booking action.',
    ];
}

function ensureOperationalTables(PDO $pdo): void
{
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS Vehicle_Geofences (
                geofence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                vehicle_id BIGINT UNSIGNED NOT NULL,
                center_latitude DECIMAL(10, 8) NULL,
                center_longitude DECIMAL(11, 8) NULL,
                radius_meters INT UNSIGNED NULL DEFAULT 100,
                boundary_type VARCHAR(20) NOT NULL DEFAULT "radius",
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_vehicle_geofence_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS Notifications (
                notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                recipient_user_id BIGINT UNSIGNED NULL,
                recipient_role VARCHAR(50) NULL,
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                notification_type VARCHAR(50) NOT NULL DEFAULT "System",
                channel VARCHAR(50) NOT NULL DEFAULT "in_app",
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                related_entity_type VARCHAR(50) NULL,
                related_entity_id BIGINT UNSIGNED NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_notification_user FOREIGN KEY (recipient_user_id) REFERENCES Users(user_id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS Messages (
                message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                booking_id BIGINT UNSIGNED NOT NULL,
                sender_id BIGINT UNSIGNED NOT NULL,
                sender_role VARCHAR(20) NOT NULL,
                receiver_id BIGINT UNSIGNED NOT NULL,
                receiver_role VARCHAR(20) NOT NULL,
                message_text LONGTEXT NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_messages_booking FOREIGN KEY (booking_id) REFERENCES Bookings(booking_id) ON DELETE CASCADE,
                CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES Users(user_id) ON DELETE CASCADE,
                CONSTRAINT fk_messages_receiver FOREIGN KEY (receiver_id) REFERENCES Users(user_id) ON DELETE CASCADE,
                INDEX idx_messages_booking (booking_id),
                INDEX idx_messages_sender (sender_id),
                INDEX idx_messages_receiver (receiver_id),
                INDEX idx_messages_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        ensureColumn($pdo, 'Messages', 'attachment_path', 'VARCHAR(255) NULL');
        ensureColumn($pdo, 'Messages', 'attachment_name', 'VARCHAR(255) NULL');
        ensureColumn($pdo, 'Messages', 'attachment_type', 'VARCHAR(100) NULL');
        ensureColumn($pdo, 'Messages', 'is_archived', 'TINYINT(1) NOT NULL DEFAULT 0');
        ensureColumn($pdo, 'Messages', 'is_deleted', 'TINYINT(1) NOT NULL DEFAULT 0');

        ensureColumn($pdo, 'Reviews', 'location_score', 'INT NOT NULL DEFAULT 0');
        ensureColumn($pdo, 'Reviews', 'value_score', 'INT NOT NULL DEFAULT 0');
        ensureColumn($pdo, 'Reviews', 'is_published', 'TINYINT(1) NOT NULL DEFAULT 1');
        ensureColumn($pdo, 'Reviews', 'review_status', 'VARCHAR(20) NOT NULL DEFAULT "Published"');
        ensureColumn($pdo, 'Reviews', 'owner_response', 'TEXT NULL');
        ensureColumn($pdo, 'Reviews', 'owner_response_at', 'DATETIME NULL');
        ensureColumn($pdo, 'Reviews', 'helpful_votes', 'INT UNSIGNED NOT NULL DEFAULT 0');
    } catch (PDOException $e) {
        error_log('Failed to ensure operational tables: ' . $e->getMessage());
    }
}

function sanitizeReviewComment(string $comment): string
{
    $comment = strip_tags($comment);
    $comment = preg_replace('/\s+/', ' ', $comment) ?? '';
    $comment = trim($comment);

    return $comment;
}

function containsReviewProfanity(string $comment): bool
{
    $profanityTerms = ['damn', 'hell', 'shit', 'bitch', 'asshole', 'idiot', 'crap', 'stupid'];
    $normalized = strtolower($comment);

    foreach ($profanityTerms as $term) {
        if (str_contains($normalized, $term)) {
            return true;
        }
    }

    return false;
}

function insertConversationMessage(PDO $pdo, int $bookingId, int $senderId, string $senderRole, int $receiverId, string $receiverRole, string $messageText): int
{
    ensureOperationalTables($pdo);

    $stmt = $pdo->prepare(
        'INSERT INTO Messages (booking_id, sender_id, sender_role, receiver_id, receiver_role, message_text, is_read)
         VALUES (:booking_id, :sender_id, :sender_role, :receiver_id, :receiver_role, :message_text, 0)'
    );
    $stmt->execute([
        'booking_id' => $bookingId,
        'sender_id' => $senderId,
        'sender_role' => $senderRole,
        'receiver_id' => $receiverId,
        'receiver_role' => $receiverRole,
        'message_text' => trim($messageText),
    ]);

    return (int) $pdo->lastInsertId();
}

function getConversationMessages(PDO $pdo, int $bookingId, int $userId, int $peerUserId, string $peerRole = 'Owner'): array
{
    ensureOperationalTables($pdo);

    $stmt = $pdo->prepare(
        'SELECT m.message_id, m.booking_id, m.sender_id, m.sender_role, m.receiver_id, m.receiver_role, m.message_text, m.is_read, m.created_at,
                up.full_name AS sender_name
         FROM Messages m
         LEFT JOIN User_Profiles up ON up.user_id = m.sender_id
         WHERE m.booking_id = :booking_id
           AND ((m.sender_id = :user_id AND m.receiver_id = :peer_user_id) OR (m.sender_id = :peer_user_id AND m.receiver_id = :user_id))
         ORDER BY m.created_at ASC'
    );
    $stmt->execute([
        'booking_id' => $bookingId,
        'user_id' => $userId,
        'peer_user_id' => $peerUserId,
    ]);

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $formatted = [];
    foreach ($messages as $message) {
        $formatted[] = [
            'message_id' => (int) ($message['message_id'] ?? 0),
            'booking_id' => (int) ($message['booking_id'] ?? $bookingId),
            'sender_id' => (int) ($message['sender_id'] ?? 0),
            'sender_role' => (string) ($message['sender_role'] ?? ''),
            'receiver_id' => (int) ($message['receiver_id'] ?? 0),
            'receiver_role' => (string) ($message['receiver_role'] ?? ''),
            'message_text' => (string) ($message['message_text'] ?? ''),
            'is_read' => (int) ($message['is_read'] ?? 0),
            'created_at' => (string) ($message['created_at'] ?? ''),
            'sender_name' => trim((string) ($message['sender_name'] ?? '')) !== '' ? trim((string) $message['sender_name']) : ((string) ($message['sender_role'] ?? '')),
            'peer_role' => $peerRole,
        ];
    }

    return $formatted;
}

function markConversationMessagesRead(PDO $pdo, int $bookingId, int $userId, int $peerUserId): void
{
    ensureOperationalTables($pdo);

    $stmt = $pdo->prepare(
        'UPDATE Messages
         SET is_read = 1
         WHERE booking_id = :booking_id
           AND sender_id = :sender_id
           AND receiver_id = :receiver_id
           AND is_read = 0'
    );
    $stmt->execute([
        'booking_id' => $bookingId,
        'sender_id' => $peerUserId,
        'receiver_id' => $userId,
    ]);
}

function getVehicleGeofenceConfig(PDO $pdo, int $vehicleId): ?array
{
    ensureOperationalTables($pdo);

    try {
        $stmt = $pdo->prepare('SELECT * FROM Vehicle_Geofences WHERE vehicle_id = :vehicle_id ORDER BY geofence_id DESC LIMIT 1');
        $stmt->execute(['vehicle_id' => $vehicleId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'vehicle_id' => (int) $vehicleId,
            'center_latitude' => isset($row['center_latitude']) ? (float) $row['center_latitude'] : null,
            'center_longitude' => isset($row['center_longitude']) ? (float) $row['center_longitude'] : null,
            'radius_meters' => isset($row['radius_meters']) ? (int) $row['radius_meters'] : null,
            'boundary_type' => (string) ($row['boundary_type'] ?? 'radius'),
        ];
    } catch (PDOException $e) {
        error_log('Failed to load vehicle geofence config: ' . $e->getMessage());
        return null;
    }
}

function upsertVehicleGeofenceConfig(PDO $pdo, int $vehicleId, array $config): ?array
{
    ensureOperationalTables($pdo);

    $centerLatitude = isset($config['center_latitude']) ? (float) $config['center_latitude'] : null;
    $centerLongitude = isset($config['center_longitude']) ? (float) $config['center_longitude'] : null;
    $radiusMeters = isset($config['radius_meters']) ? (int) $config['radius_meters'] : 100;
    $boundaryType = trim((string) ($config['boundary_type'] ?? 'radius')) !== '' ? trim((string) $config['boundary_type']) : 'radius';

    try {
        $existing = getVehicleGeofenceConfig($pdo, $vehicleId);
        if ($existing === null) {
            $stmt = $pdo->prepare(
                'INSERT INTO Vehicle_Geofences (vehicle_id, center_latitude, center_longitude, radius_meters, boundary_type)
                 VALUES (:vehicle_id, :center_latitude, :center_longitude, :radius_meters, :boundary_type)'
            );
        } else {
            $stmt = $pdo->prepare(
                'UPDATE Vehicle_Geofences
                 SET center_latitude = :center_latitude,
                     center_longitude = :center_longitude,
                     radius_meters = :radius_meters,
                     boundary_type = :boundary_type
                 WHERE vehicle_id = :vehicle_id'
            );
        }

        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'center_latitude' => $centerLatitude,
            'center_longitude' => $centerLongitude,
            'radius_meters' => $radiusMeters,
            'boundary_type' => $boundaryType,
        ]);

        return getVehicleGeofenceConfig($pdo, $vehicleId);
    } catch (PDOException $e) {
        error_log('Failed to save vehicle geofence config: ' . $e->getMessage());
        return null;
    }
}

function evaluateGeofenceBreach(float $currentLatitude, float $currentLongitude, ?float $centerLatitude, ?float $centerLongitude, ?float $radiusMeters): bool
{
    if ($centerLatitude === null || $centerLongitude === null || $radiusMeters === null || $radiusMeters <= 0.0) {
        return false;
    }

    $earthRadiusMeters = 6371000.0;
    $dLat = deg2rad($currentLatitude - $centerLatitude);
    $dLng = deg2rad($currentLongitude - $centerLongitude);
    $a = sin($dLat / 2) * sin($dLat / 2) + cos(deg2rad($centerLatitude)) * cos(deg2rad($currentLatitude)) * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $distanceMeters = $earthRadiusMeters * $c;

    return $distanceMeters > $radiusMeters;
}

function evaluateGeofenceBoxBreach(float $currentLatitude, float $currentLongitude, ?array $bounds): bool
{
    if (!is_array($bounds) || $bounds === []) {
        return false;
    }

    $south = (float) ($bounds['south'] ?? $bounds['min_lat'] ?? 0.0);
    $north = (float) ($bounds['north'] ?? $bounds['max_lat'] ?? 0.0);
    $west = (float) ($bounds['west'] ?? $bounds['min_lng'] ?? 0.0);
    $east = (float) ($bounds['east'] ?? $bounds['max_lng'] ?? 0.0);

    if ($north < $south) {
        [$south, $north] = [$north, $south];
    }

    if ($east < $west) {
        [$west, $east] = [$east, $west];
    }

    return $currentLatitude < $south || $currentLatitude > $north || $currentLongitude < $west || $currentLongitude > $east;
}
