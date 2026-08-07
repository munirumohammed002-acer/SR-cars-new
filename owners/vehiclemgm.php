<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/file-upload.php';
require_once __DIR__ . '/../includes/operational-logic.php';
require_once __DIR__ . '/../includes/asset-helper.php';

$ownerId = (int) ($_SESSION['owner_id'] ?? 0);
$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);
$vehicles = [];
ensureVehicleTypeColumn($pdo);

function vehicleMetadataFromLog($maintenanceHistoryLog): array
{
    if (is_string($maintenanceHistoryLog) && $maintenanceHistoryLog !== '') {
        $decoded = json_decode($maintenanceHistoryLog, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

function ensureVehicleTypeColumn(PDO $pdo): void
{
    $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Vehicles' AND COLUMN_NAME = 'vehicle_type'");
    $columnCheck->execute();
    if ((int) $columnCheck->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN vehicle_type VARCHAR(100) DEFAULT 'Any'");
    }
}

function storeOwnerVehicleUpload(array $file, string $uploadDir, string $prefix, array $allowedExtensions, array $allowedMimeTypes, int $maxSize = 5 * 1024 * 1024, bool $returnErrors = false): ?array
{
    return secureUploadFile($file, [
        'destination_dir' => $uploadDir,
        'prefix' => $prefix,
        'allowed_extensions' => $allowedExtensions,
        'allowed_mime_types' => $allowedMimeTypes,
        'max_size' => $maxSize,
        'process_image' => false,
        'project_root' => dirname(__DIR__),
        'return_errors' => $returnErrors,
    ]);
}

function storeOwnerVehicleImageUpload(array $file, string $uploadDir, bool $returnErrors = false): ?array
{
    return secureUploadFile($file, [
        'destination_dir' => $uploadDir,
        'prefix' => 'vehicle-main',
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_size' => 5 * 1024 * 1024,
        'process_image' => true,
        'project_root' => dirname(__DIR__),
        'return_errors' => $returnErrors,
    ]);
}

function storeVehicleGalleryUploads(array $files, string $uploadDir): array
{
    $savedPaths = [];
    $errors = [];

    if (!is_array($files)) {
        return ['stored_paths' => $savedPaths, 'errors' => $errors];
    }

    $fileItems = [];
    if (isset($files['tmp_name']) && is_array($files['tmp_name'])) {
        $count = max(
            count($files['tmp_name'] ?? []),
            count($files['name'] ?? []),
            count($files['error'] ?? []),
            count($files['size'] ?? [])
        );

        for ($index = 0; $index < $count; $index++) {
            $fileItems[] = [
                'name' => $files['name'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }
    } else {
        $fileItems[] = [
            'name' => $files['name'] ?? '',
            'tmp_name' => $files['tmp_name'] ?? '',
            'error' => $files['error'] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'] ?? 0,
        ];
    }

    foreach ($fileItems as $fileItem) {
        if (!is_array($fileItem)) {
            continue;
        }

        $uploadedFile = storeOwnerVehicleImageUpload($fileItem, $uploadDir, true);
        if (is_array($uploadedFile) && isset($uploadedFile['stored_path'])) {
            $savedPaths[] = $uploadedFile['stored_path'];
        } elseif (is_array($uploadedFile) && !empty($uploadedFile['error'])) {
            $errors[] = $uploadedFile['error'];
        }
    }

    return ['stored_paths' => array_values(array_unique($savedPaths)), 'errors' => array_values(array_unique($errors))];
}

function verifyOwnerVehicleAccess(PDO $pdo, int $ownerId, int $vehicleId): bool
{
    if ($ownerId <= 0 || $vehicleId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM Vehicles WHERE vehicle_id = :vehicle_id AND owner_id = :owner_id LIMIT 1');
    $stmt->execute(['vehicle_id' => $vehicleId, 'owner_id' => $ownerId]);

    return $stmt->fetchColumn() !== false;
}

function safeUnlinkStoredVehicleFile(?string $path): void
{
    if ($path === null || $path === '') {
        return;
    }

    $normalizedPath = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, (string) $path);
    $projectRoot = dirname(__DIR__);
    $absolutePath = $projectRoot . DIRECTORY_SEPARATOR . ltrim($normalizedPath, DIRECTORY_SEPARATOR);

    if (!str_starts_with($absolutePath, $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR)) {
        return;
    }

    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function deleteOwnerVehicle(PDO $pdo, int $ownerId, int $vehicleId): void
{
    $bookingCountStmt = $pdo->prepare('SELECT COUNT(*) FROM Bookings WHERE vehicle_id = :vehicle_id');
    $bookingCountStmt->execute(['vehicle_id' => $vehicleId]);
    if ((int) $bookingCountStmt->fetchColumn() > 0) {
        throw new RuntimeException('This vehicle cannot be deleted while it has existing bookings.');
    }

    $verificationStmt = $pdo->prepare('SELECT ownership_doc_url, validation_photos_url, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id LIMIT 1');
    $verificationStmt->execute(['vehicle_id' => $vehicleId]);
    $verificationRow = $verificationStmt->fetch(PDO::FETCH_ASSOC);

    $metadata = vehicleMetadataFromLog($verificationRow['maintenance_history_log'] ?? '');
    foreach (['main_photo_url', 'inspection_photo_url', 'ownership_doc_url', 'validation_photos_url'] as $metadataKey) {
        if (isset($metadata[$metadataKey]) && is_string($metadata[$metadataKey]) && $metadata[$metadataKey] !== '') {
            safeUnlinkStoredVehicleFile($metadata[$metadataKey]);
        }
    }

    if (isset($metadata['gallery_images']) && is_array($metadata['gallery_images'])) {
        foreach ($metadata['gallery_images'] as $galleryPath) {
            if (is_string($galleryPath) && $galleryPath !== '') {
                safeUnlinkStoredVehicleFile($galleryPath);
            }
        }
    }

    safeUnlinkStoredVehicleFile($verificationRow['ownership_doc_url'] ?? null);
    safeUnlinkStoredVehicleFile($verificationRow['validation_photos_url'] ?? null);

    $relatedTables = ['Vehicle_Verifications', 'Insurance_Policies', 'GPS_Telemetry', 'Vehicle_Inspection_Notes', 'Cart_Items', 'Vehicle_Blocked_Dates', 'Vehicle_Seasonal_Rates'];
    foreach ($relatedTables as $tableName) {
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM $tableName WHERE vehicle_id = :vehicle_id");
            $deleteStmt->execute(['vehicle_id' => $vehicleId]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Base table or view not found') || str_contains($e->getMessage(), "doesn't exist")) {
                continue;
            }
            throw $e;
        }
    }

    $deleteVehicleStmt = $pdo->prepare('DELETE FROM Vehicles WHERE vehicle_id = :vehicle_id AND owner_id = :owner_id');
    $deleteVehicleStmt->execute([
        'vehicle_id' => $vehicleId,
        'owner_id' => $ownerId,
    ]);

    if ($deleteVehicleStmt->rowCount() !== 1) {
        throw new RuntimeException('The vehicle record could not be removed.');
    }
}

// Handle AJAX request for vehicle details
if (isset($_GET['view_vehicle'])) {
    $vehicleId = filter_input(INPUT_GET, 'view_vehicle', FILTER_VALIDATE_INT);
    if ($vehicleId && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId)) {
        try {
            $stmt = $pdo->prepare('SELECT v.*, vv.verification_status, vv.maintenance_history_log FROM Vehicles v LEFT JOIN Vehicle_Verifications vv ON vv.vehicle_id = v.vehicle_id WHERE v.vehicle_id = :vehicle_id');
            $stmt->execute(['vehicle_id' => $vehicleId]);
            $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($vehicle) {
                $metadata = vehicleMetadataFromLog($vehicle['maintenance_history_log']);
                $vehiclePhotoUrl = srVehiclePhotoFromDatabase($pdo, (int) ($vehicle['vehicle_id'] ?? 0), (string) ($vehicle['make'] ?? ''), (string) ($vehicle['model'] ?? ''));
                ob_start();
                ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-2">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-6">
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-5 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#1b4b4b]"></span> Core Specifications
                        </p>
                        <?php if ($vehiclePhotoUrl !== ''): ?>
                            <div class="mb-5 overflow-hidden rounded-xl border border-slate-200 bg-white">
                                <img src="<?= htmlspecialchars($vehiclePhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="h-48 w-full object-cover">
                            </div>
                        <?php endif; ?>
                        <div class="space-y-4">
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Make & Model</p><p class="text-sm font-bold text-slate-900 mt-1"><?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model'], ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Production Year</p><p class="text-sm font-bold text-slate-900 mt-1"><?= (int) $vehicle['year'] ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Chassis / VIN</p><p class="text-sm font-mono font-medium text-slate-700 mt-1"><?= htmlspecialchars($vehicle['vin'], ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Transmission</p><p class="text-sm font-semibold text-slate-800 mt-1"><?= htmlspecialchars($vehicle['transmission'], ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Fuel Type</p><p class="text-sm font-semibold text-slate-800 mt-1"><?= htmlspecialchars($vehicle['fuel_type'], ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Vehicle Type</p><p class="text-sm font-semibold text-slate-800 mt-1"><?= htmlspecialchars((string) ($vehicle['vehicle_type'] ?? 'Any'), ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div><p class="text-xs text-slate-500 font-medium">Daily Rate</p><p class="text-lg font-black text-slate-900 mt-1">GHS <?= number_format((float) $vehicle['base_rate'], 2) ?><span class="text-xs font-medium text-slate-400">/day</span></p></div>
                        </div>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-6">
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-5 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-[#facd05]"></span> Availability & Status
                        </p>
                        <div class="space-y-4">
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Current Status</p><p class="text-sm font-bold text-slate-900 mt-1"><?= htmlspecialchars($vehicle['status'], ENT_QUOTES, 'UTF-8') ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Booking Type</p><p class="text-sm font-semibold text-slate-800 mt-1"><?= (int) $vehicle['instant_book_enabled'] === 1 ? 'Instant Booking' : 'Manual Approval' ?></p></div>
                            <div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Verification Status</p><p class="text-sm font-bold text-slate-800 mt-1"><?= htmlspecialchars($vehicle['verification_status'] ?? 'Pending', ENT_QUOTES, 'UTF-8') ?></p></div>
                            <?php if (!empty($metadata['plate_number'])): ?><div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">License Plate</p><p class="text-sm font-bold text-slate-900 mt-1"><?= htmlspecialchars($metadata['plate_number'], ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?>
                            <?php if (!empty($metadata['available_from'])): ?><div class="border-b border-slate-200 pb-3"><p class="text-xs text-slate-500 font-medium">Available From</p><p class="text-sm font-semibold text-slate-700 mt-1"><?= htmlspecialchars($metadata['available_from'], ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?>
                            <?php if (!empty($metadata['available_until'])): ?><div><p class="text-xs text-slate-500 font-medium">Available Until</p><p class="text-sm font-semibold text-slate-700 mt-1"><?= htmlspecialchars($metadata['available_until'], ENT_QUOTES, 'UTF-8') ?></p></div><?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php
                $html = ob_get_clean();
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'html' => $html]);
                exit;
            }
        } catch (PDOException $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Database error']);
            exit;
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_vehicle'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-delete-vehicle')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }

    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId)) {
        try {
            $pdo->beginTransaction();
            deleteOwnerVehicle($pdo, $ownerId, $vehicleId);
            $pdo->commit();
            $_SESSION['owner_success'] = 'Vehicle deleted successfully.';
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Vehicle deletion failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Vehicle deletion failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not delete that vehicle right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'That vehicle could not be verified as part of your fleet.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_vehicle_gallery_primary'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-gallery-management')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }

    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $photoToSetPrimary = trim((string) ($_POST['gallery_image_path'] ?? ''));

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId) && $photoToSetPrimary !== '') {
        try {
            $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id LIMIT 1');
            $verificationStmt->execute(['vehicle_id' => $vehicleId]);
            $verificationRow = $verificationStmt->fetch();

            $metadata = vehicleMetadataFromLog($verificationRow['maintenance_history_log'] ?? '');
            $galleryPaths = [];
            if (isset($metadata['gallery_images']) && is_array($metadata['gallery_images'])) {
                foreach ($metadata['gallery_images'] as $galleryPath) {
                    if (is_string($galleryPath) && $galleryPath !== '') {
                        $galleryPaths[] = $galleryPath;
                    }
                }
            }

            $reorderedGalleryPaths = srSetVehicleGalleryPrimaryPath($galleryPaths, $photoToSetPrimary);
            if ($reorderedGalleryPaths !== $galleryPaths) {
                $metadata['gallery_images'] = $reorderedGalleryPaths;
                $metadata['main_photo_url'] = $reorderedGalleryPaths[0] ?? $photoToSetPrimary;
                $metadata['inspection_photo_url'] = $reorderedGalleryPaths[0] ?? $photoToSetPrimary;

                if ($verificationRow) {
                    $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log, verification_status = "Pending" WHERE vehicle_id = :vehicle_id')->execute([
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'vehicle_id' => $vehicleId,
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, verification_status) VALUES (:vehicle_id, :maintenance_history_log, "Pending")')->execute([
                        'vehicle_id' => $vehicleId,
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                    ]);
                }

                $_SESSION['owner_success'] = 'The main vehicle photo was updated successfully.';
            } else {
                $_SESSION['owner_error'] = 'That photo could not be found in the vehicle gallery.';
            }
        } catch (PDOException $e) {
            error_log('Vehicle gallery primary update failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not update the main vehicle photo right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please select a valid photo to set as the main image.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_vehicle_gallery_image'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-gallery-management')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }

    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $photoToRemove = trim((string) ($_POST['gallery_image_path'] ?? ''));

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId) && $photoToRemove !== '') {
        try {
            $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log, validation_photos_url FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id LIMIT 1');
            $verificationStmt->execute(['vehicle_id' => $vehicleId]);
            $verificationRow = $verificationStmt->fetch();

            $metadata = vehicleMetadataFromLog($verificationRow['maintenance_history_log'] ?? '');
            $galleryPaths = [];
            if (isset($metadata['gallery_images']) && is_array($metadata['gallery_images'])) {
                foreach ($metadata['gallery_images'] as $galleryPath) {
                    if (is_string($galleryPath) && $galleryPath !== '') {
                        $galleryPaths[] = $galleryPath;
                    }
                }
            }

            $remainingGalleryPaths = srRemoveVehicleGalleryPath($galleryPaths, $photoToRemove);
            if ($remainingGalleryPaths !== $galleryPaths) {
                $metadata['gallery_images'] = $remainingGalleryPaths;
                $firstRemainingImage = $remainingGalleryPaths[0] ?? '';

                if (($metadata['main_photo_url'] ?? '') === $photoToRemove || ($metadata['main_photo_url'] ?? '') === '') {
                    $metadata['main_photo_url'] = $firstRemainingImage;
                }

                if (($metadata['inspection_photo_url'] ?? '') === $photoToRemove || ($metadata['inspection_photo_url'] ?? '') === '') {
                    $metadata['inspection_photo_url'] = $firstRemainingImage;
                }

                if (($verificationRow['validation_photos_url'] ?? '') === $photoToRemove || ($verificationRow['validation_photos_url'] ?? '') === '') {
                    $validationPhotosPath = $firstRemainingImage;
                } else {
                    $validationPhotosPath = $verificationRow['validation_photos_url'] ?? '';
                }

                safeUnlinkStoredVehicleFile($photoToRemove);

                if ($verificationRow) {
                    $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log, validation_photos_url = :validation_photos_url, verification_status = "Pending" WHERE vehicle_id = :vehicle_id')->execute([
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'validation_photos_url' => $validationPhotosPath,
                        'vehicle_id' => $vehicleId,
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, validation_photos_url, verification_status) VALUES (:vehicle_id, :maintenance_history_log, :validation_photos_url, "Pending")')->execute([
                        'vehicle_id' => $vehicleId,
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'validation_photos_url' => $validationPhotosPath,
                    ]);
                }

                $_SESSION['owner_success'] = 'Selected vehicle photo was removed successfully.';
            } else {
                $_SESSION['owner_error'] = 'That photo could not be found in the vehicle gallery.';
            }
        } catch (PDOException $e) {
            error_log('Vehicle gallery removal failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not remove that vehicle photo right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please select a valid photo to remove.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_vehicle_image'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-upload-vehicle-image')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }

    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $uploadDir = dirname(__DIR__) . '/uploads/cars/' . $ownerId . '/' . $vehicleId . '/';

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId)) {
        $uploadResult = storeVehicleGalleryUploads($_FILES['vehicle_image_file'] ?? [], $uploadDir);
        $uploadedFiles = $uploadResult['stored_paths'] ?? [];
        $uploadErrors = $uploadResult['errors'] ?? [];

        if (count($uploadedFiles) > 0) {
            try {
                $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id');
                $verificationStmt->execute(['vehicle_id' => $vehicleId]);
                $verificationRow = $verificationStmt->fetch();

                $metadata = vehicleMetadataFromLog($verificationRow['maintenance_history_log'] ?? '');
                $existingGalleryPaths = [];
                if (isset($metadata['gallery_images']) && is_array($metadata['gallery_images'])) {
                    foreach ($metadata['gallery_images'] as $galleryPath) {
                        if (is_string($galleryPath) && $galleryPath !== '') {
                            $existingGalleryPaths[] = $galleryPath;
                        }
                    }
                }

                $primaryPhoto = $uploadedFiles[0];
                $mergedGalleryPaths = array_values(array_unique(array_merge($existingGalleryPaths, $uploadedFiles)));
                $metadata['gallery_images'] = $mergedGalleryPaths;
                $metadata['main_photo_url'] = $mergedGalleryPaths[0] ?? $primaryPhoto;
                $metadata['inspection_photo_url'] = $mergedGalleryPaths[0] ?? $primaryPhoto;
                $validationPhotosPath = $mergedGalleryPaths[0] ?? $primaryPhoto;

                if ($verificationRow) {
                    $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log, validation_photos_url = :validation_photos_url, verification_status = "Pending" WHERE vehicle_id = :vehicle_id')->execute([
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'validation_photos_url' => $validationPhotosPath,
                        'vehicle_id' => $vehicleId,
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, validation_photos_url, verification_status) VALUES (:vehicle_id, :maintenance_history_log, :validation_photos_url, "Pending")')->execute([
                        'vehicle_id' => $vehicleId,
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'validation_photos_url' => $validationPhotosPath,
                    ]);
                }

                $_SESSION['owner_success'] = 'Vehicle gallery uploaded successfully and will appear on customer pages.';
                if (!empty($uploadErrors)) {
                    $_SESSION['owner_success'] .= ' Some files were not uploaded: ' . implode(' ', $uploadErrors);
                }
            } catch (PDOException $e) {
                error_log('Vehicle image upload failed: ' . $e->getMessage());
                $_SESSION['owner_error'] = 'We could not upload that vehicle image right now.';
            }
        } else {
            $_SESSION['owner_error'] = !empty($uploadErrors)
                ? implode(' ', $uploadErrors)
                : 'Please select at least one valid image to upload in JPG, PNG, or WEBP format.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please select a valid vehicle to update.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_vehicle_document'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-upload-vehicle-document')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }

    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $documentType = trim($_POST['document_type'] ?? 'ownership');
    $allowedDocumentTypes = ['ownership', 'inspection', 'insurance'];
    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
    $allowedMimeTypes = ['application/pdf', 'image/jpeg', 'image/png'];
    $uploadDir = dirname(__DIR__) . '/uploads/documents/' . $ownerId . '/' . $vehicleId . '/';

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId) && in_array($documentType, $allowedDocumentTypes, true)) {
        $uploadedFile = storeOwnerVehicleUpload($_FILES['vehicle_document_file'] ?? [], $uploadDir, $documentType, $allowedExtensions, $allowedMimeTypes, 5 * 1024 * 1024, true);
        if (is_array($uploadedFile) && isset($uploadedFile['stored_path'])) {
            try {
                $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id');
                $verificationStmt->execute(['vehicle_id' => $vehicleId]);
                $verificationRow = $verificationStmt->fetch();

                $metadata = vehicleMetadataFromLog($verificationRow['maintenance_history_log'] ?? '');
                if ($documentType === 'ownership') {
                    $metadata['ownership_doc_url'] = $uploadedFile['stored_path'];
                } elseif ($documentType === 'inspection') {
                    $metadata['inspection_doc_url'] = $uploadedFile['stored_path'];
                } elseif ($documentType === 'insurance') {
                    $metadata['insurance_doc_url'] = $uploadedFile['stored_path'];
                }

                if ($verificationRow) {
                    $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log, verification_status = "Pending" WHERE vehicle_id = :vehicle_id')->execute([
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                        'vehicle_id' => $vehicleId,
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, verification_status) VALUES (:vehicle_id, :maintenance_history_log, "Pending")')->execute([
                        'vehicle_id' => $vehicleId,
                        'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                    ]);
                }
                $_SESSION['owner_success'] = 'Document uploaded successfully and queued for review.';
            } catch (PDOException $e) {
                error_log('Vehicle document upload failed: ' . $e->getMessage());
                $_SESSION['owner_error'] = 'We could not upload that document right now.';
            }
        } else {
            $_SESSION['owner_error'] = is_array($uploadedFile) && !empty($uploadedFile['error'])
                ? $uploadedFile['error']
                : 'Please select a valid document to upload in an allowed format.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please select a valid document to upload.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_vehicle_details'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-update-vehicle-details')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }
    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $make = trim($_POST['make'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $year = (int) ($_POST['year'] ?? 0);
    $vehicleType = trim($_POST['vehicle_type'] ?? 'Any');
    $transmission = trim($_POST['transmission'] ?? '');
    $fuelType = trim($_POST['fuel_type'] ?? '');
    $baseRate = (float) ($_POST['base_rate'] ?? 0);
    $plateNumber = trim($_POST['plate_number'] ?? '');
    $insuranceTier = trim($_POST['insurance_tier'] ?? '');
    $gpsTracking = trim($_POST['gps_tracking'] ?? '');
    $chauffeurOption = isset($_POST['chauffeur_option']) ? '1' : '0';

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId) && $make !== '' && $model !== '' && $year >= 2000 && $baseRate > 0 && ($transmission === 'Automatic' || $transmission === 'Manual') && $fuelType !== '') {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('UPDATE Vehicles SET make = :make, model = :model, vehicle_type = :vehicle_type, year = :year, transmission = :transmission, fuel_type = :fuel_type, base_rate = :base_rate WHERE vehicle_id = :vehicle_id AND owner_id = :owner_id');
            $stmt->execute([
                'make' => $make,
                'model' => $model,
                'vehicle_type' => $vehicleType !== '' ? $vehicleType : 'Any',
                'year' => $year,
                'transmission' => $transmission,
                'fuel_type' => $fuelType,
                'base_rate' => $baseRate,
                'vehicle_id' => $vehicleId,
                'owner_id' => $ownerId,
            ]);

            $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id');
            $verificationStmt->execute(['vehicle_id' => $vehicleId]);
            $verificationRow = $verificationStmt->fetch();

            $metadata = [];
            if ($verificationRow && !empty($verificationRow['maintenance_history_log'])) {
                $decodedMetadata = json_decode((string) $verificationRow['maintenance_history_log'], true);
                if (is_array($decodedMetadata)) {
                    $metadata = $decodedMetadata;
                }
            }

            $metadata['plate_number'] = $plateNumber;
            $metadata['insurance_tier'] = $insuranceTier;
            $metadata['gps_tracking'] = $gpsTracking;
            $metadata['chauffeur_option'] = $chauffeurOption;

            if ($verificationRow) {
                $updateVerification = $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log WHERE vehicle_id = :vehicle_id');
                $updateVerification->execute([
                    'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                    'vehicle_id' => $vehicleId,
                ]);
            } else {
                $insertVerification = $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, verification_status) VALUES (:vehicle_id, :maintenance_history_log, "Pending")');
                $insertVerification->execute([
                    'vehicle_id' => $vehicleId,
                    'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                ]);
            }

            $pdo->commit();
            $_SESSION['owner_success'] = 'Vehicle details updated successfully.';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Vehicle detail update failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not update that vehicle right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please complete the required vehicle details before saving changes.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_vehicle_status'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-update-vehicle-status')) {
        $_SESSION['owner_error'] = 'Security check failed. Please try again.';
        header('Location: vehiclemgm.php');
        exit;
    }
    $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
    $vehicleStatus = normalizeVehicleStatusForStorage(trim($_POST['vehicle_status'] ?? ''));
    $instantBookEnabled = isset($_POST['instant_book_enabled']) ? 1 : 0;
    $availableFrom = trim($_POST['available_from'] ?? '');
    $availableUntil = trim($_POST['available_until'] ?? '');
    $allowedStatuses = ['Active', 'Idle', 'Service'];

    if ($availableFrom !== '' && $availableUntil !== '' && strtotime($availableUntil) < strtotime($availableFrom)) {
        $_SESSION['owner_error'] = 'The availability end date cannot be earlier than the start date.';
        header('Location: vehiclemgm.php');
        exit;
    }

    if ($ownerId > 0 && $vehicleId > 0 && verifyOwnerVehicleAccess($pdo, $ownerId, $vehicleId) && in_array($vehicleStatus, $allowedStatuses, true)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('UPDATE Vehicles SET status = :status, instant_book_enabled = :instant_book_enabled WHERE vehicle_id = :vehicle_id AND owner_id = :owner_id');
            $stmt->execute([
                'status' => $vehicleStatus,
                'instant_book_enabled' => $instantBookEnabled,
                'vehicle_id' => $vehicleId,
                'owner_id' => $ownerId,
            ]);

            $verificationStmt = $pdo->prepare('SELECT vehicle_v_id, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id');
            $verificationStmt->execute(['vehicle_id' => $vehicleId]);
            $verificationRow = $verificationStmt->fetch();

            $metadata = [];
            if ($verificationRow && !empty($verificationRow['maintenance_history_log'])) {
                $decodedMetadata = json_decode((string) $verificationRow['maintenance_history_log'], true);
                if (is_array($decodedMetadata)) {
                    $metadata = $decodedMetadata;
                }
            }

            $metadata['available_from'] = $availableFrom !== '' ? $availableFrom : null;
            $metadata['available_until'] = $availableUntil !== '' ? $availableUntil : null;

            $gpsLatitude = trim($_POST['gps_latitude'] ?? '');
            $gpsLongitude = trim($_POST['gps_longitude'] ?? '');
            if ($gpsLatitude !== '' && $gpsLongitude !== '' && is_numeric($gpsLatitude) && is_numeric($gpsLongitude)) {
                $telemetryStmt = $pdo->prepare('SELECT telemetry_id FROM GPS_Telemetry WHERE vehicle_id = :vehicle_id LIMIT 1');
                $telemetryStmt->execute(['vehicle_id' => $vehicleId]);
                $telemetryRow = $telemetryStmt->fetch();
                if ($telemetryRow) {
                    $pdo->prepare('UPDATE GPS_Telemetry SET current_latitude = :latitude, current_longitude = :longitude, route_history = :route_history, geofence_violation = 0 WHERE vehicle_id = :vehicle_id')->execute([
                        'latitude' => (float) $gpsLatitude,
                        'longitude' => (float) $gpsLongitude,
                        'route_history' => json_encode([['lat' => (float) $gpsLatitude, 'lng' => (float) $gpsLongitude, 'captured_at' => date('c')]], JSON_UNESCAPED_SLASHES),
                        'vehicle_id' => $vehicleId,
                    ]);
                } else {
                    $pdo->prepare('INSERT INTO GPS_Telemetry (vehicle_id, current_latitude, current_longitude, route_history, geofence_violation) VALUES (:vehicle_id, :latitude, :longitude, :route_history, 0)')->execute([
                        'vehicle_id' => $vehicleId,
                        'latitude' => (float) $gpsLatitude,
                        'longitude' => (float) $gpsLongitude,
                        'route_history' => json_encode([['lat' => (float) $gpsLatitude, 'lng' => (float) $gpsLongitude, 'captured_at' => date('c')]], JSON_UNESCAPED_SLASHES),
                    ]);
                }
            }

            if ($verificationRow) {
                $updateVerification = $pdo->prepare('UPDATE Vehicle_Verifications SET maintenance_history_log = :maintenance_history_log WHERE vehicle_id = :vehicle_id');
                $updateVerification->execute([
                    'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                    'vehicle_id' => $vehicleId,
                ]);
            } else {
                $insertVerification = $pdo->prepare('INSERT INTO Vehicle_Verifications (vehicle_id, maintenance_history_log, verification_status) VALUES (:vehicle_id, :maintenance_history_log, "Pending")');
                $insertVerification->execute([
                    'vehicle_id' => $vehicleId,
                    'maintenance_history_log' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                ]);
            }

            $pdo->commit();

            if ($stmt->rowCount() > 0 || $verificationRow !== false || $verificationStmt->rowCount() > 0) {
                $_SESSION['owner_success'] = 'Vehicle availability and status updated successfully.';
            } else {
                $_SESSION['owner_error'] = 'No changes were saved for that vehicle.';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Vehicle management update failed: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'We could not update that vehicle right now.';
        }
    } else {
        $_SESSION['owner_error'] = 'Please choose a valid vehicle status.';
    }

    header('Location: vehiclemgm.php');
    exit;
}

if ($ownerId > 0) {
    try {
        $stmt = $pdo->prepare(
            'SELECT v.vehicle_id, v.make, v.model, v.year, v.vin, v.transmission, v.fuel_type, v.base_rate, v.status, v.instant_book_enabled, vv.verification_status, vv.maintenance_history_log 
             FROM Vehicles v 
             LEFT JOIN Vehicle_Verifications vv ON vv.vehicle_id = v.vehicle_id 
             WHERE v.owner_id = :owner_id 
             ORDER BY v.vehicle_id DESC'
        );
        $stmt->execute(['owner_id' => $ownerId]);
        $vehicles = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Fleet extraction query failure: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fleet Management | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root {
            --brand-primary: #1b4b4b;
            --brand-accent: #facd05;
        }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex flex-col">

    <?php $sidebarActive = 'vehicles'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>
    
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        
        <div>
            <header class="bg-white/80 backdrop-blur-md border-b border-slate-200/80 h-20 px-6 lg:px-10 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-sm font-extrabold uppercase tracking-widest text-slate-500">Fleet Management</h2>
                    <p class="text-xs text-slate-400 font-medium mt-0.5">Manage and monitor your vehicle assets</p>
                </div>
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-4 py-2 rounded-lg shadow-sm">
                        <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse"></span>
                        System Online
                    </div>
                </div>
            </header>

            <main class="p-6 lg:p-10 max-w-7xl mx-auto w-full">
                
                <div class="mb-8 flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-slate-200 pb-6">
                    <div>
                        <h2 class="text-3xl font-black text-slate-900 tracking-tight">Active Fleet</h2>
                        <p class="text-slate-500 text-sm font-medium mt-2">
                            Total Vehicles: <span class="text-[#1b4b4b] font-bold bg-slate-100 px-2 py-1 rounded-md"><?= count($vehicles) ?> Registered</span>
                        </p>
                    </div>
                    <a href="add-vehicle.php" class="bg-[#1b4b4b] text-white px-6 py-3 rounded-xl font-bold text-sm tracking-wide shadow-md shadow-[#1b4b4b]/10 hover:bg-slate-800 transition-all transform hover:-translate-y-0.5 flex items-center gap-2.5">
                        <svg class="w-5 h-5 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add New Vehicle 
                    </a>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 mb-6">
                    <div class="flex bg-slate-200/60 p-1 rounded-xl border border-slate-200 shadow-inner self-start">
                        <button onclick="filterVehicles('all')" id="filter-all" class="px-4 py-2 bg-[#1b4b4b] text-white rounded-lg text-xs font-bold tracking-wide shadow transition-all">All Vehicles</button>
                        <button onclick="filterVehicles('active')" id="filter-active" class="px-4 py-2 text-slate-600 hover:text-[#1b4b4b] rounded-lg text-xs font-bold tracking-wide transition-all">Active</button>
                        <button onclick="filterVehicles('inactive')" id="filter-inactive" class="px-4 py-2 text-slate-600 hover:text-[#1b4b4b] rounded-lg text-xs font-bold tracking-wide transition-all">Inactive / Service</button>
                    </div>
                    <div class="relative w-full sm:w-96">
                        <input type="text" id="vehicleSearch" placeholder="Search vehicles by make, model, or VIN..." onkeyup="searchVehicles()" class="w-full pl-10 pr-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm outline-none focus:border-[#1b4b4b] focus:ring-2 focus:ring-[#1b4b4b]/10 transition-all shadow-sm">
                        <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </span>
                    </div>
                </div>

                <?php if ($owner_error !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-sm font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2.5 h-2.5 rounded-full bg-rose-500 shrink-0 animate-ping"></span>
                        <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 text-sm font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <div id="fleetList" class="space-y-6">
                    <div id="galleryLightbox" class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-950/80 backdrop-blur-sm px-4">
                        <div class="relative w-full max-w-4xl rounded-3xl bg-white p-3 shadow-2xl">
                            <button type="button" onclick="closeGalleryLightbox()" class="absolute right-3 top-3 z-10 rounded-full bg-white/90 p-2 text-slate-700 shadow-sm hover:bg-slate-100">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <img id="galleryLightboxImage" src="" alt="Vehicle gallery preview" class="max-h-[80vh] w-full rounded-2xl object-contain bg-slate-50">
                        </div>
                    </div>
                    <?php if (!empty($vehicles)): ?>
                        <?php foreach ($vehicles as $vehicle): ?>
                            <?php 
                            $vehicleStatus = normalizeVehicleStatusForStorage((string) ($vehicle['status'] ?? 'Idle')); 
                            $availabilityMetadata = [];
                            if (!empty($vehicle['maintenance_history_log'])) {
                                $decodedMetadata = json_decode((string) $vehicle['maintenance_history_log'], true);
                                if (is_array($decodedMetadata)) {
                                    $availabilityMetadata = $decodedMetadata;
                                }
                            }
                            $availabilityFromValue = trim((string) ($availabilityMetadata['available_from'] ?? ''));
                            $availabilityUntilValue = trim((string) ($availabilityMetadata['available_until'] ?? ''));
                            $plateNumberValue = trim((string) ($availabilityMetadata['plate_number'] ?? ''));
                            $insuranceTierValue = trim((string) ($availabilityMetadata['insurance_tier'] ?? ''));
                            $gpsTrackingValue = trim((string) ($availabilityMetadata['gps_tracking'] ?? ''));
                            $chauffeurValue = ((string) ($availabilityMetadata['chauffeur_option'] ?? '0')) === '1' ? '1' : '0';
                            $vehiclePhotoUrl = srVehiclePhotoFromDatabase($pdo, (int) ($vehicle['vehicle_id'] ?? 0), (string) ($vehicle['make'] ?? ''), (string) ($vehicle['model'] ?? ''));
                            $vehicleGallery = srVehicleGalleryFromDatabase($pdo, (int) ($vehicle['vehicle_id'] ?? 0), (string) ($vehicle['make'] ?? ''), (string) ($vehicle['model'] ?? ''));
                            if ($vehicleGallery === []) {
                                $vehicleGallery = srVehicleGallery((string) ($vehicle['make'] ?? ''), (string) ($vehicle['model'] ?? ''));
                            }
                            ?>
                            
                            <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col xl:flex-row items-stretch gap-6 hover:shadow-md transition-shadow duration-200" data-vehicle-status="<?= htmlspecialchars($vehicleStatus, ENT_QUOTES, 'UTF-8') ?>" data-vehicle-id="<?= (int) $vehicle['vehicle_id'] ?>">
                                
                                <div class="w-full xl:w-56 bg-slate-50 border border-slate-100 rounded-xl shrink-0 flex flex-col items-center justify-center p-4 relative">
                                    <div class="absolute left-4 top-4 rounded-full bg-[#1b4b4b] px-3 py-1 text-[10px] font-bold uppercase tracking-[0.25em] text-white shadow-sm">Primary Image</div>
                                    <?php if ($vehiclePhotoUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($vehiclePhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="w-full h-32 object-cover rounded-lg border border-slate-200 shadow-sm">
                                    <?php else: ?>
                                        <div class="w-16 h-16 rounded-xl bg-slate-100 flex items-center justify-center text-slate-400 mb-2 border border-slate-200/50">
                                            <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.129-1.125V11.25c0-.446-.13-.863-.353-1.214l-1.35-2.026a1.125 1.125 0 00-.936-.51H9.075a1.125 1.125 0 00-.936.51l-1.35 2.026c-.223.351-.353.768-.353 1.214v1.575m4.125 5.4h5.625c.621 0 1.125-.504 1.125-1.125v-1.575M8.25 14.25h11.25m-11.25 0V11.25c0-.621.504-1.125 1.125-1.125h8.25c.621 0 1.125.504 1.125 1.125v3M5.25 14.25h3m11.25 0h-3"/></svg>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (count($vehicleGallery) > 1): ?>
                                        <div class="mt-3 grid grid-cols-3 gap-1 w-full">
                                            <?php for ($galleryIndex = 0; $galleryIndex < min(3, count($vehicleGallery)); $galleryIndex++): ?>
                                                <img src="<?= htmlspecialchars($vehicleGallery[$galleryIndex], ENT_QUOTES, 'UTF-8') ?>" alt="Vehicle gallery thumbnail" class="h-8 w-full cursor-pointer object-cover rounded border border-slate-200 hover:border-[#1b4b4b] transition" onclick="openGalleryLightbox('<?= htmlspecialchars($vehicleGallery[$galleryIndex], ENT_QUOTES, 'UTF-8') ?>')">
                                            <?php endfor; ?>
                                        </div>
                                    <?php endif; ?>
                                    <span class="text-xs font-mono font-bold tracking-wider text-slate-500 bg-white border border-slate-200 px-2 py-1 rounded mt-3 shadow-sm">ID: <?= (int) $vehicle['vehicle_id'] ?></span>
                                </div>
                                
                                <div class="flex-grow grid grid-cols-1 md:grid-cols-4 gap-6 items-start self-center min-w-0">
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1">Make & Model</p>
                                        <h4 class="text-lg font-bold text-slate-900 truncate"><?= htmlspecialchars($vehicle['make'] . ' ' . $vehicle['model'], ENT_QUOTES, 'UTF-8') ?></h4>
                                        <p class="text-sm font-mono font-medium text-slate-500 mt-1 flex items-center gap-2">
                                            <span class="px-2 py-0.5 bg-slate-100 rounded"><?= htmlspecialchars($vehicle['year'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="text-slate-300">|</span>
                                            <span class="truncate" title="<?= htmlspecialchars($vehicle['vin'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($vehicle['vin'], ENT_QUOTES, 'UTF-8') ?></span>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1">Pricing</p>
                                        <p class="text-lg font-black text-slate-900">GHS <?= number_format((float) $vehicle['base_rate'], 2) ?></p>
                                        <p class="text-xs text-emerald-600 font-semibold mt-1 flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Daily Rate
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1">Booking Type</p>
                                        <div class="mt-1 flex items-center gap-2 text-sm font-semibold text-slate-800">
                                            <span class="w-2.5 h-2.5 rounded-full <?= (int) $vehicle['instant_book_enabled'] === 1 ? 'bg-[#facd05]' : 'bg-slate-300' ?>"></span>
                                            <?= (int) $vehicle['instant_book_enabled'] === 1 ? 'Instant Booking' : 'Manual Approval' ?>
                                        </div>
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1">Verification Status</p>
                                        <?php 
                                            $badgeStyle = 'bg-amber-50 text-amber-700 border-amber-200';
                                            $dotStyle = 'bg-amber-500';
                                            if ($vehicle['verification_status'] === 'Verified') {
                                                $badgeStyle = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                                $dotStyle = 'bg-emerald-500';
                                            } elseif ($vehicle['verification_status'] === 'Rejected') {
                                                $badgeStyle = 'bg-rose-50 text-rose-700 border-rose-200';
                                                $dotStyle = 'bg-rose-500';
                                            }
                                        ?>
                                        <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-bold border <?= $badgeStyle ?> mt-1 shadow-sm">
                                            <span class="w-2 h-2 rounded-full <?= $dotStyle ?>"></span> 
                                            <?= htmlspecialchars($vehicle['verification_status'] ?? 'Awaiting Review', ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="xl:w-[500px] shrink-0 border-t xl:border-t-0 xl:border-l border-slate-100 pt-6 xl:pt-0 xl:pl-6 flex flex-col justify-between gap-4">
                                    
                                    <form method="POST" class="space-y-4">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-update-vehicle-status'), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                                        
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="text-xs font-bold text-slate-500 block mb-1.5">Vehicle Status</label>
                                                <select name="vehicle_status" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#1b4b4b] transition-colors">
                                                    <?php $selectedStatus = normalizeVehicleStatusForStorage((string) ($vehicle['status'] ?? 'Idle')); ?>
                                                    <option value="Active" <?= $selectedStatus === 'Active' ? 'selected' : '' ?>>Active</option>
                                                    <option value="Idle" <?= $selectedStatus === 'Idle' ? 'selected' : '' ?>>Idle / Hidden</option>
                                                    <option value="Service" <?= $selectedStatus === 'Service' ? 'selected' : '' ?>>In Maintenance</option>
                                                </select>
                                            </div>
                                            <div class="flex items-center pt-5">
                                                <label class="flex items-center gap-2.5 text-sm font-bold text-slate-700 cursor-pointer select-none">
                                                    <input type="checkbox" name="instant_book_enabled" value="1" class="w-4 h-4 rounded text-[#1b4b4b] focus:ring-[#1b4b4b] border-slate-300" <?= (int) ($vehicle['instant_book_enabled'] ?? 0) === 1 ? 'checked' : '' ?>>
                                                    Allow Instant Book
                                                </label>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="text-xs font-bold text-slate-500 block mb-1.5">Available From</label>
                                                <input type="date" name="available_from" value="<?= htmlspecialchars($availabilityFromValue, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#1b4b4b] transition-colors">
                                            </div>
                                            <div>
                                                <label class="text-xs font-bold text-slate-500 block mb-1.5">Available Until</label>
                                                <input type="date" name="available_until" value="<?= htmlspecialchars($availabilityUntilValue, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-semibold text-slate-700 outline-none focus:bg-white focus:border-[#1b4b4b] transition-colors">
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="text-xs font-bold text-slate-500 block mb-1.5">GPS Latitude</label>
                                                <input type="number" step="0.000001" name="gps_latitude" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-mono font-medium text-slate-700 outline-none focus:bg-white focus:border-[#1b4b4b] transition-colors" placeholder="5.6037">
                                            </div>
                                            <div>
                                                <label class="text-xs font-bold text-slate-500 block mb-1.5">GPS Longitude</label>
                                                <input type="number" step="0.000001" name="gps_longitude" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-mono font-medium text-slate-700 outline-none focus:bg-white focus:border-[#1b4b4b] transition-colors" placeholder="-0.1870">
                                            </div>
                                        </div>
                                        
                                        <div class="flex items-center gap-3 pt-2">
                                            <button type="button" onclick="viewVehicleDetails(<?= (int) $vehicle['vehicle_id'] ?>)" class="flex-1 px-4 py-2.5 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold tracking-wide transition-all shadow-sm">
                                                View Details
                                            </button>
                                            <button type="submit" name="update_vehicle_status" class="flex-1 px-4 py-2.5 bg-[#1b4b4b] text-white hover:bg-slate-800 rounded-xl text-xs font-bold tracking-wide transition-all shadow-sm text-center">
                                                Save Changes
                                            </button>
                                        </div>
                                    </form>

                                    <div class="border-t border-slate-100 pt-4 mt-2">
                                        <details class="group rounded-xl border border-slate-200 bg-slate-50 overflow-hidden transition-all duration-300">
                                            <summary class="cursor-pointer text-xs font-bold text-slate-600 hover:text-[#1b4b4b] hover:bg-slate-100 flex items-center justify-between p-3 select-none transition-colors">
                                                <span class="flex items-center gap-2">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                    Advanced Vehicle Settings
                                                </span>
                                                <svg class="w-4 h-4 transform group-open:rotate-180 transition-transform text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                            </summary>
                                            
                                            <div class="p-4 border-t border-slate-200 bg-white space-y-6 custom-scrollbar max-h-[400px] overflow-y-auto">
                                                
                                                <form method="POST" class="space-y-4">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-update-vehicle-details'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                                                    
                                                    <h5 class="text-xs font-bold uppercase text-slate-400 border-b border-slate-100 pb-2">Vehicle Information</h5>
                                                    <div class="grid grid-cols-2 gap-3">
                                                        <input type="text" name="make" value="<?= htmlspecialchars($vehicle['make'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Make">
                                                        <input type="text" name="model" value="<?= htmlspecialchars($vehicle['model'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Model">
                                                    </div>
                                                    <div class="grid grid-cols-3 gap-3">
                                                        <input type="number" name="year" value="<?= (int) ($vehicle['year'] ?? 0) ?>" min="2000" max="2027" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Year">
                                                        <select name="transmission" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white">
                                                            <option value="Automatic" <?= (($vehicle['transmission'] ?? '') === 'Automatic') ? 'selected' : '' ?>>Auto</option>
                                                            <option value="Manual" <?= (($vehicle['transmission'] ?? '') === 'Manual') ? 'selected' : '' ?>>Manual</option>
                                                        </select>
                                                        <select name="fuel_type" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white">
                                                            <option value="Petrol" <?= (($vehicle['fuel_type'] ?? '') === 'Petrol') ? 'selected' : '' ?>>Petrol</option>
                                                            <option value="Diesel" <?= (($vehicle['fuel_type'] ?? '') === 'Diesel') ? 'selected' : '' ?>>Diesel</option>
                                                            <option value="Hybrid" <?= (($vehicle['fuel_type'] ?? '') === 'Hybrid') ? 'selected' : '' ?>>Hybrid</option>
                                                            <option value="Electric" <?= (($vehicle['fuel_type'] ?? '') === 'Electric') ? 'selected' : '' ?>>EV</option>
                                                        </select>
                                                    </div>
                                                    <div class="grid grid-cols-2 gap-3">
                                                        <input type="number" name="base_rate" value="<?= number_format((float) ($vehicle['base_rate'] ?? 0), 2, '.', '') ?>" min="100" step="0.01" required class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-mono font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Base Rate">
                                                        <input type="text" name="plate_number" value="<?= htmlspecialchars($plateNumberValue, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="License Plate">
                                                    </div>
                                                    <div class="grid grid-cols-1 gap-3">
                                                        <input type="text" name="vehicle_type" value="<?= htmlspecialchars((string) ($vehicle['vehicle_type'] ?? 'Any'), ENT_QUOTES, 'UTF-8') ?>" list="vehicleTypeOptionsOwner" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Vehicle Type / Category">
                                                        <datalist id="vehicleTypeOptionsOwner">
                                                            <option value="Sedan"></option>
                                                            <option value="SUV"></option>
                                                            <option value="Hatchback"></option>
                                                            <option value="Pickup"></option>
                                                            <option value="Van"></option>
                                                            <option value="Jeep"></option>
                                                            <option value="Luxury"></option>
                                                            <option value="Convertible"></option>
                                                            <option value="Bus"></option>
                                                        </datalist>
                                                    </div>
                                                    <div class="grid grid-cols-2 gap-3">
                                                        <input type="text" name="insurance_tier" value="<?= htmlspecialchars($insuranceTierValue, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="Insurance Tier">
                                                        <input type="text" name="gps_tracking" value="<?= htmlspecialchars($gpsTrackingValue, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b] focus:bg-white" placeholder="GPS Tracker ID">
                                                    </div>
                                                    <div class="flex items-center justify-between gap-4 bg-slate-50 p-3 rounded-lg border border-slate-200">
                                                        <label class="flex items-center gap-2 text-sm font-bold text-slate-700 cursor-pointer">
                                                            <input type="checkbox" name="chauffeur_option" value="1" class="w-4 h-4 rounded text-[#1b4b4b] focus:ring-[#1b4b4b] border-slate-300" <?= $chauffeurValue === '1' ? 'checked' : '' ?>>
                                                            Includes Chauffeur
                                                        </label>
                                                        <button type="submit" name="update_vehicle_details" class="px-4 py-2 bg-[#facd05] text-[#1b4b4b] rounded-lg text-xs font-bold tracking-wide shadow-sm transition-all hover:bg-[#ebd04d]">Save Details</button>
                                                    </div>
                                                </form>

                                                <?php $galleryEntries = []; if (isset($availabilityMetadata['gallery_images']) && is_array($availabilityMetadata['gallery_images'])) { foreach ($availabilityMetadata['gallery_images'] as $galleryEntry) { if (is_string($galleryEntry) && trim($galleryEntry) !== '') { $galleryEntries[] = trim($galleryEntry); } } } ?>
                                                <?php if ($galleryEntries !== []): ?>
                                                <form method="POST" class="space-y-3 border-t border-slate-100 pt-4" id="gallery-management-form-<?= (int) $vehicle['vehicle_id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-gallery-management'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                                                    <input type="hidden" name="gallery_image_path" id="selectedGalleryImagePath-<?= (int) $vehicle['vehicle_id'] ?>" value="<?= htmlspecialchars($galleryEntries[0] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                                                    <h5 class="text-xs font-bold uppercase text-slate-400">Manage Gallery</h5>
                                                    <div class="flex flex-col gap-3">
                                                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3">
                                                            <p class="text-xs font-semibold uppercase tracking-[0.15em] text-slate-500 mb-3">Gallery Preview</p>
                                                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                                                <?php foreach ($galleryEntries as $galleryEntry): ?>
                                                                    <?php $galleryImageUrl = srVehicleImageUrl($vehicle['make'] ?? '', $vehicle['model'] ?? '', $galleryEntry); ?>
                                                                    <button type="button" onclick="selectGalleryThumbnail(this, '<?= htmlspecialchars($galleryEntry, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($galleryImageUrl, ENT_QUOTES, 'UTF-8') ?>', <?= (int) $vehicle['vehicle_id'] ?>)" class="gallery-thumbnail overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 shadow-sm transition-shadow hover:shadow-md focus:outline-none" aria-label="Select gallery photo">
                                                                        <img src="<?= htmlspecialchars($galleryImageUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Vehicle gallery preview" class="h-16 w-full object-cover">
                                                                    </button>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                        <div class="flex flex-col sm:flex-row gap-2">
                                                            <button type="submit" name="set_vehicle_gallery_primary" class="flex-1 px-4 py-2 bg-[#1b4b4b] text-white hover:bg-slate-800 rounded-md text-xs font-bold tracking-wide transition-all">Set as Main Photo</button>
                                                            <button type="submit" name="remove_vehicle_gallery_image" class="flex-1 px-4 py-2 bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 rounded-md text-xs font-bold tracking-wide transition-all">Remove Selected Photo</button>
                                                        </div>
                                                    </div>
                                                </form>
                                                <?php endif; ?>

                                                <form method="POST" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 pt-4">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-upload-vehicle-image'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">

                                                    <h5 class="text-xs font-bold uppercase text-slate-400">Vehicle Photo</h5>
                                                    <div class="flex flex-col gap-2">
                                                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 bg-slate-50 border border-slate-200 rounded-lg p-1">
                                                            <input type="file" name="vehicle_image_file[]" accept="image/jpeg,image/png,image/webp" multiple class="flex-1 text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-slate-700 hover:file:bg-slate-300 cursor-pointer" required>
                                                            <button type="submit" name="upload_vehicle_image" class="px-4 py-2 bg-[#1b4b4b] text-white hover:bg-slate-800 rounded-md text-xs font-bold tracking-wide transition-all">Upload Photo</button>
                                                        </div>
                                                        <p class="text-[11px] text-slate-500 font-medium">You can upload several photos; the first one becomes the main preview image.</p>
                                                    </div>
                                                </form>

                                                <form method="POST" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 pt-4">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-upload-vehicle-document'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                                                    
                                                    <h5 class="text-xs font-bold uppercase text-slate-400">Vehicle Documents</h5>
                                                    <div class="flex flex-col gap-3">
                                                        <select name="document_type" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm font-medium outline-none focus:border-[#1b4b4b]">
                                                            <option value="ownership">Title Deed / Registration Document</option>
                                                            <option value="inspection">Physical Inspection Report</option>
                                                            <option value="insurance">Insurance Validation Document</option>
                                                        </select>
                                                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 bg-slate-50 border border-slate-200 rounded-lg p-1">
                                                            <input type="file" name="vehicle_document_file" accept=".pdf,.jpg,.jpeg,.png" class="flex-1 text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-slate-700 hover:file:bg-slate-300 cursor-pointer" required>
                                                            <button type="submit" name="upload_vehicle_document" class="px-4 py-2 bg-slate-800 text-white hover:bg-slate-900 rounded-md text-xs font-bold tracking-wide transition-all">Upload</button>
                                                        </div>
                                                    </div>
                                                </form>

                                                <form method="POST" class="border-t border-slate-100 pt-4 flex justify-end">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-delete-vehicle'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                                                    <button type="submit" name="delete_vehicle" onclick="return confirm('Permanently delete this vehicle and its related records? This action cannot be undone.')" class="w-full text-center px-4 py-2.5 bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 hover:border-rose-300 rounded-lg text-xs font-bold tracking-wide transition-all">
                                                        Delete Vehicle Permanently
                                                    </button>
                                                </form>
                                            </div>
                                        </details>
                                    </div>
                                    
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="bg-white p-16 rounded-2xl border border-slate-200 text-center shadow-sm">
                            <div class="w-20 h-20 rounded-full bg-slate-50 border border-slate-100 flex items-center justify-center mx-auto mb-6">
                                <svg class="w-10 h-10 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.129-1.125V11.25c0-.446-.13-.863-.353-1.214l-1.35-2.026a1.125 1.125 0 00-.936-.51H9.075a1.125 1.125 0 00-.936.51l-1.35 2.026c-.223.351-.353.768-.353 1.214v1.575m4.125 5.4h5.625c.621 0 1.125-.504 1.125-1.125v-1.575M8.25 14.25h11.25m-11.25 0V11.25c0-.621.504-1.125 1.125-1.125h8.25c.621 0 1.125.504 1.125 1.125v3M5.25 14.25h3m11.25 0h-3"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-slate-800">No Vehicles Found</h3>
                            <p class="text-sm text-slate-500 max-w-sm mx-auto mt-2">You haven't added any vehicles to your fleet yet. Click "Add New Vehicle" to get started.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mt-12 bg-[#1b4b4b] rounded-2xl p-6 md:p-8 flex flex-col lg:flex-row items-center justify-between gap-6 shadow-xl text-white">
                    <div class="flex items-center gap-5">
                        <div class="w-14 h-14 bg-white/10 rounded-2xl flex items-center justify-center text-2xl font-black shrink-0 border border-white/20">
                            <svg class="w-7 h-7 text-[#facd05]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </div>
                        <div>
                            <h5 class="text-lg font-bold tracking-wide">Predictive Pricing Optimization</h5>
                            <p class="text-sm text-slate-300 mt-1 max-w-xl">Dynamically adjust your fleet's daily rates based on regional market demand and historical seasonal trends across Ghana to maximize revenue.</p>
                        </div>
                    </div>
                    <button class="w-full lg:w-auto bg-[#facd05] text-[#1b4b4b] hover:bg-[#ebd04d] px-6 py-3 rounded-xl font-bold text-sm tracking-wide transition-all shadow-md shrink-0">Enable Smart Pricing</button>
                </div>

            </main>
        </div>

        <footer class="bg-white border-t border-slate-200 py-6 px-6 lg:px-10 mt-auto">
            <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-4 text-center md:text-left">
                <p class="text-xs font-semibold text-slate-500">&copy; 2026 Smart Rental Partner Network. All rights reserved.</p>
                <div class="flex gap-6 text-xs font-semibold text-slate-500">
                    <a href="#" class="hover:text-[#1b4b4b] transition-colors">Terms of Service</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition-colors">Privacy Policy</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition-colors">Support</a>
                </div>
            </div>
        </footer>
    </div>

    <!-- <script src="js/owner-app.js"></script> -->
    <script src="js/owner-ui.js"></script>
    <script>
    function openGalleryLightbox(imageUrl) {
        const lightbox = document.getElementById('galleryLightbox');
        const image = document.getElementById('galleryLightboxImage');
        if (!lightbox || !image) {
            return;
        }
        image.src = imageUrl;
        lightbox.classList.remove('hidden');
        lightbox.classList.add('flex');
    }

    function closeGalleryLightbox() {
        const lightbox = document.getElementById('galleryLightbox');
        if (!lightbox) {
            return;
        }
        lightbox.classList.add('hidden');
        lightbox.classList.remove('flex');
    }

    function selectGalleryThumbnail(button, imagePath, imageUrl, vehicleId) {
        const formInput = document.getElementById('selectedGalleryImagePath-' + vehicleId);
        if (!formInput) {
            return;
        }
        formInput.value = imagePath;

        const galleryForm = document.getElementById('gallery-management-form-' + vehicleId);
        if (!galleryForm) {
            return;
        }
        galleryForm.querySelectorAll('.gallery-thumbnail').forEach(el => {
            el.classList.remove('ring-2', 'ring-[#1b4b4b]', 'ring-offset-2', 'ring-offset-white');
        });
        button.classList.add('ring-2', 'ring-[#1b4b4b]', 'ring-offset-2', 'ring-offset-white');

        const lightbox = document.getElementById('galleryLightbox');
        if (lightbox) {
            const image = document.getElementById('galleryLightboxImage');
            if (image) {
                image.src = imageUrl;
            }
            lightbox.classList.remove('hidden');
            lightbox.classList.add('flex');
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeGalleryLightbox();
        }
    });

    function filterVehicles(filterType) {
        const cards = document.querySelectorAll('#fleetList > div[data-vehicle-id]');
        const allBtn = document.getElementById('filter-all');
        const activeBtnEl = document.getElementById('filter-active');
        const inactiveBtn = document.getElementById('filter-inactive');
        
        [allBtn, activeBtnEl, inactiveBtn].forEach(btn => {
            if (!btn) return;
            btn.className = "px-4 py-2 text-slate-600 hover:text-[#1b4b4b] rounded-lg text-xs font-bold tracking-wide transition-all";
        });
        
        let activeBtn = null;
        if (filterType === 'all') activeBtn = document.getElementById('filter-all');
        else if (filterType === 'active') activeBtn = document.getElementById('filter-active');
        else if (filterType === 'inactive') activeBtn = document.getElementById('filter-inactive');
        
        if (activeBtn) {
            activeBtn.className = "px-4 py-2 bg-[#1b4b4b] text-white rounded-lg text-xs font-bold tracking-wide shadow transition-all";
        }
        
        cards.forEach(card => {
            const status = card.getAttribute('data-vehicle-status');
            if (filterType === 'all') {
                card.style.display = '';
            } else if (filterType === 'active') {
                card.style.display = status === 'Active' ? '' : 'none';
            } else if (filterType === 'inactive') {
                card.style.display = status !== 'Active' ? '' : 'none';
            }
        });
    }
    
    function searchVehicles() {
        const search = document.getElementById('vehicleSearch').value.toLowerCase();
        const cards = document.querySelectorAll('#fleetList > div[data-vehicle-id]');
        
        cards.forEach(card => {
            const text = card.textContent.toLowerCase();
            card.style.display = text.includes(search) ? '' : 'none';
        });
    }
    
    function viewVehicleDetails(vehicleId) {
        const modal = document.createElement('div');
        modal.id = 'vehicleDetailModal';
        modal.className = 'fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all duration-300';
        modal.innerHTML = `
            <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[90vh] overflow-y-auto border border-slate-100">
                <div class="p-6 md:p-8">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-6">
                        <div>
                            <h3 class="text-xl font-bold text-slate-900">Vehicle Details</h3>
                            <p class="text-sm text-slate-500 mt-1">Full specification and current status</p>
                        </div>
                        <button onclick="document.getElementById('vehicleDetailModal').remove()" class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/60 text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div id="vehicleDetailContent">
                        <div class="flex items-center justify-center py-12">
                            <div class="w-8 h-8 border-4 border-slate-200 border-t-[#1b4b4b] rounded-full animate-spin"></div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(modal);
        
        fetch('vehiclemgm.php?view_vehicle=' + vehicleId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('vehicleDetailContent').innerHTML = data.html;
                } else {
                    document.getElementById('vehicleDetailContent').innerHTML = `
                        <div class="p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-700 text-sm font-bold text-center">
                            Failed to load vehicle details. ${data.message}
                        </div>`;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('vehicleDetailContent').innerHTML = `
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-700 text-sm font-bold text-center">
                        An error occurred while fetching the vehicle details.
                    </div>`;
            });
    }
    </script>
</body>
</html>