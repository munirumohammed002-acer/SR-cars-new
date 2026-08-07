<?php
session_start();
require_once '../db.php';
require_once __DIR__ . '/../includes/maintenance-check.php';
enforceMaintenanceMode($pdo);
require_once __DIR__ . '/../includes/security.php';

function ensureVehicleRatingColumns(PDO $pdo): void
{
    $columnCheck = $pdo->query("SHOW COLUMNS FROM Vehicles LIKE 'average_rating'");
    if ($columnCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN average_rating DECIMAL(3, 2) NOT NULL DEFAULT 0.00 AFTER status");
    }

    $countCheck = $pdo->query("SHOW COLUMNS FROM Vehicles LIKE 'rating_count'");
    if ($countCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN rating_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER average_rating");
    }
}

if (empty($_SESSION['user_id']) || empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Customer') {
    header('Location: login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: review.php');
    exit();
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'customer-review')) {
    $_SESSION['review_error'] = 'Security check failed. Please try again.';
    header('Location: review.php');
    exit();
}

$userId = (int) $_SESSION['user_id'];
$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
$rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
$cleanlinessScore = filter_input(INPUT_POST, 'cleanliness_score', FILTER_VALIDATE_INT);
$communicationScore = filter_input(INPUT_POST, 'communication_score', FILTER_VALIDATE_INT);
$reliabilityScore = filter_input(INPUT_POST, 'reliability_score', FILTER_VALIDATE_INT);
$locationScore = filter_input(INPUT_POST, 'location_score', FILTER_VALIDATE_INT);
$valueScore = filter_input(INPUT_POST, 'value_score', FILTER_VALIDATE_INT);
$comment = sanitizeReviewComment((string) ($_POST['review_message'] ?? ''));

if (!$bookingId || $rating === null || $cleanlinessScore === null || $communicationScore === null || $reliabilityScore === null || $locationScore === null || $valueScore === null || $comment === '') {
    $_SESSION['review_error'] = 'Please complete all review fields.';
    header('Location: review.php');
    exit();
}

if ($rating < 1 || $rating > 5 || $cleanlinessScore < 1 || $cleanlinessScore > 5 || $communicationScore < 1 || $communicationScore > 5 || $reliabilityScore < 1 || $reliabilityScore > 5 || $locationScore < 1 || $locationScore > 5 || $valueScore < 1 || $valueScore > 5) {
    $_SESSION['review_error'] = 'Please use a rating between 1 and 5 for each score.';
    header('Location: review.php');
    exit();
}

try {
    ensureVehicleRatingColumns($pdo);

    $bookingStmt = $pdo->prepare(
        'SELECT b.booking_id, b.customer_id, b.booking_status, b.vehicle_id, v.owner_id
         FROM Bookings b
         JOIN Vehicles v ON b.vehicle_id = v.vehicle_id
         WHERE b.booking_id = :booking_id AND b.customer_id = :customer_id
         LIMIT 1'
    );
    $bookingStmt->execute([
        'booking_id' => $bookingId,
        'customer_id' => $userId,
    ]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        throw new RuntimeException('Booking not found for this customer.');
    }

    if ($booking['booking_status'] !== 'Completed') {
        throw new RuntimeException('Reviews can only be submitted for completed bookings.');
    }

    if (mb_strlen($comment) < 20) {
        throw new RuntimeException('Please write at least 20 characters so the review is useful.');
    }

    if (containsReviewProfanity($comment)) {
        throw new RuntimeException('Please keep your review respectful and professional.');
    }

    $existingReviewStmt = $pdo->prepare(
        'SELECT review_id FROM Reviews WHERE booking_id = :booking_id LIMIT 1'
    );
    $existingReviewStmt->execute(['booking_id' => $bookingId]);
    if ($existingReviewStmt->fetch()) {
        throw new RuntimeException('A review for this booking has already been submitted.');
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO Reviews (
            booking_id,
            reviewer_id,
            subject_id,
            rating_score,
            cleanliness_score,
            communication_score,
            reliability_score,
            location_score,
            value_score,
            comment,
            is_published,
            review_status
        ) VALUES (
            :booking_id,
            :reviewer_id,
            :subject_id,
            :rating_score,
            :cleanliness_score,
            :communication_score,
            :reliability_score,
            :location_score,
            :value_score,
            :comment,
            :is_published,
            :review_status
        )'
    );
    $insertStmt->execute([
        'booking_id' => $bookingId,
        'reviewer_id' => $userId,
        'subject_id' => $booking['owner_id'],
        'rating_score' => $rating,
        'cleanliness_score' => $cleanlinessScore,
        'communication_score' => $communicationScore,
        'reliability_score' => $reliabilityScore,
        'location_score' => $locationScore,
        'value_score' => $valueScore,
        'comment' => $comment,
        'is_published' => 1,
        'review_status' => 'Published',
    ]);

    $vehicleRatingStmt = $pdo->prepare(
        'SELECT COUNT(*) AS review_count, AVG(rating_score) AS average_rating
         FROM Reviews r
         JOIN Bookings b ON b.booking_id = r.booking_id
         WHERE b.vehicle_id = :vehicle_id'
    );
    $vehicleRatingStmt->execute(['vehicle_id' => $booking['vehicle_id']]);
    $vehicleRating = $vehicleRatingStmt->fetch();

    $updatedRatingCount = max(0, (int) ($vehicleRating['review_count'] ?? 0));
    $updatedAverageRating = round((float) ($vehicleRating['average_rating'] ?? 0), 2);

    $vehicleUpdateStmt = $pdo->prepare(
        'UPDATE Vehicles
         SET average_rating = :average_rating, rating_count = :rating_count
         WHERE vehicle_id = :vehicle_id'
    );
    $vehicleUpdateStmt->execute([
        'average_rating' => $updatedAverageRating,
        'rating_count' => $updatedRatingCount,
        'vehicle_id' => $booking['vehicle_id'],
    ]);

    $_SESSION['review_success'] = 'Your review has been submitted successfully.';
    header('Location: review.php');
    exit();
} catch (Throwable $e) {
    error_log('Review submission failed: ' . $e->getMessage());
    $_SESSION['review_error'] = 'Unable to submit your review right now.';
    header('Location: review.php');
    exit();
}