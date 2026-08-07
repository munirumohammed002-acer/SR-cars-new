<?php
require_once __DIR__ . '/includes/guard.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/operational-logic.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/file-upload.php';

$owner_error = $_SESSION['owner_error'] ?? '';
$owner_success = $_SESSION['owner_success'] ?? '';
unset($_SESSION['owner_error'], $_SESSION['owner_success']);
$vehicleTypeValue = isset($_POST['vehicle_type']) ? sanitizeVehicleValue((string) $_POST['vehicle_type']) : '';

function sanitizeVehicleValue(string $value): string
{
    return trim($value);
}

function ensureVehicleTypeColumn(PDO $pdo): void
{
    $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Vehicles' AND COLUMN_NAME = 'vehicle_type'");
    $columnCheck->execute();
    if ((int) $columnCheck->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE Vehicles ADD COLUMN vehicle_type VARCHAR(100) DEFAULT 'Any'");
    }
}

function storeVehicleUploadFile(array $file, string $uploadDir, string $prefix, array $allowedExtensions, array $allowedMimeTypes, int $maxSize = 5 * 1024 * 1024): ?array
{
    return secureUploadFile($file, [
        'destination_dir' => $uploadDir,
        'prefix' => $prefix,
        'allowed_extensions' => $allowedExtensions,
        'allowed_mime_types' => $allowedMimeTypes,
        'max_size' => $maxSize,
        'process_image' => true,
        'project_root' => dirname(__DIR__),
    ]);
}

ensureVehicleTypeColumn($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_vehicle'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null, 'owner-add-vehicle')) {
        $owner_error = 'Security check failed. Please try again.';
    } else {
    $ownerId = (int) ($_SESSION['owner_id'] ?? 0);

    $make = sanitizeVehicleValue($_POST['make'] ?? '');
    $model = sanitizeVehicleValue($_POST['model'] ?? '');
    $vehicleType = sanitizeVehicleValue($_POST['vehicle_type'] ?? 'Any');
    $year = (int) ($_POST['year'] ?? 0);
    $vin = sanitizeVehicleValue($_POST['vin'] ?? '');
    $transmission = sanitizeVehicleValue($_POST['transmission'] ?? '');
    $fuelType = sanitizeVehicleValue($_POST['fuel_type'] ?? '');
    $plateNumber = sanitizeVehicleValue($_POST['plate_number'] ?? '');
    $baseRate = (float) ($_POST['base_rate'] ?? 0);
    $insuranceTier = sanitizeVehicleValue($_POST['insurance_tier'] ?? '');
    $gpsTracking = sanitizeVehicleValue($_POST['gps_tracking'] ?? '');
    $chauffeurOption = isset($_POST['chauffeur_option']) ? '1' : '0';
    $availableFrom = sanitizeVehicleValue($_POST['available_from'] ?? '');
    $availableUntil = sanitizeVehicleValue($_POST['available_until'] ?? '');

    $errors = [];

    if ($ownerId <= 0) {
        $errors[] = 'Your owner session is no longer valid.';
    }
    if ($make === '' || $model === '' || $year < 2000 || $vin === '' || $baseRate <= 0) {
        $errors[] = 'Please complete the required vehicle details.';
    }
    if ($transmission !== 'Automatic' && $transmission !== 'Manual') {
        $errors[] = 'Please select a valid transmission.';
    }
    if ($fuelType === '') {
        $errors[] = 'Please select a fuel type.';
    }
    if ($availableFrom !== '' && $availableUntil !== '' && strtotime($availableUntil) < strtotime($availableFrom)) {
        $errors[] = 'The availability end date cannot be earlier than the start date.';
    }

    $uploadRoot = dirname(__DIR__) . '/uploads/cars/' . $ownerId . '/';
    $mainPhotoUploads = [];
    $uploadedMainFiles = $_FILES['main_photo'] ?? [];
    if (isset($uploadedMainFiles['tmp_name']) && is_array($uploadedMainFiles['tmp_name'])) {
        $mainPhotoUploadCount = max(count($uploadedMainFiles['tmp_name'] ?? []), count($uploadedMainFiles['name'] ?? []), count($uploadedMainFiles['error'] ?? []), count($uploadedMainFiles['size'] ?? []));
        for ($index = 0; $index < $mainPhotoUploadCount; $index++) {
            $singleMainFile = [
                'name' => $uploadedMainFiles['name'][$index] ?? '',
                'tmp_name' => $uploadedMainFiles['tmp_name'][$index] ?? '',
                'error' => $uploadedMainFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $uploadedMainFiles['size'][$index] ?? 0,
            ];
            $uploadedMainPhoto = storeVehicleUploadFile($singleMainFile, $uploadRoot, 'main', ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp'], 5 * 1024 * 1024);
            if ($uploadedMainPhoto !== null) {
                $mainPhotoUploads[] = $uploadedMainPhoto['stored_path'];
            }
        }
    } else {
        $mainPhotoUpload = storeVehicleUploadFile($uploadedMainFiles, $uploadRoot, 'main', ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp'], 5 * 1024 * 1024);
        if ($mainPhotoUpload !== null) {
            $mainPhotoUploads[] = $mainPhotoUpload['stored_path'];
        }
    }

    $registrationDocUpload = storeVehicleUploadFile($_FILES['registration_doc'] ?? [], $uploadRoot, 'registration', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], 5 * 1024 * 1024);
    $inspectionPhotoUploads = [];
    $uploadedInspectionFiles = $_FILES['inspection_photos'] ?? [];
    if (isset($uploadedInspectionFiles['tmp_name']) && is_array($uploadedInspectionFiles['tmp_name'])) {
        $inspectionUploadCount = max(count($uploadedInspectionFiles['tmp_name'] ?? []), count($uploadedInspectionFiles['name'] ?? []), count($uploadedInspectionFiles['error'] ?? []), count($uploadedInspectionFiles['size'] ?? []));
        for ($index = 0; $index < $inspectionUploadCount; $index++) {
            $singleInspectionFile = [
                'name' => $uploadedInspectionFiles['name'][$index] ?? '',
                'tmp_name' => $uploadedInspectionFiles['tmp_name'][$index] ?? '',
                'error' => $uploadedInspectionFiles['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $uploadedInspectionFiles['size'][$index] ?? 0,
            ];
            $uploadedInspectionPhoto = storeVehicleUploadFile($singleInspectionFile, $uploadRoot, 'inspection', ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp'], 5 * 1024 * 1024);
            if ($uploadedInspectionPhoto !== null) {
                $inspectionPhotoUploads[] = $uploadedInspectionPhoto['stored_path'];
            }
        }
    } else {
        $inspectionPhotoUpload = storeVehicleUploadFile($uploadedInspectionFiles, $uploadRoot, 'inspection', ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp'], 5 * 1024 * 1024);
        if ($inspectionPhotoUpload !== null) {
            $inspectionPhotoUploads[] = $inspectionPhotoUpload['stored_path'];
        }
    }

    $galleryImages = array_values(array_unique(array_merge($mainPhotoUploads, $inspectionPhotoUploads)));
    if ($registrationDocUpload === null || $galleryImages === []) {
        $errors[] = 'Please upload the required vehicle photo and ownership documents in an allowed format.';
    }

    if (!empty($errors)) {
        $owner_error = implode(' ', $errors);
    } else {
        try {
            $pdo->beginTransaction();

            $vehicleInsert = $pdo->prepare(
                'INSERT INTO Vehicles (owner_id, make, model, vehicle_type, year, vin, transmission, fuel_type, base_rate, status, instant_book_enabled) 
                 VALUES (:owner_id, :make, :model, :vehicle_type, :year, :vin, :transmission, :fuel_type, :base_rate, :status, :instant_book)'
            );
            $vehicleInsert->execute([
                'owner_id' => $ownerId,
                'make' => $make,
                'model' => $model,
                'vehicle_type' => $vehicleType !== '' ? $vehicleType : 'Any',
                'year' => $year,
                'vin' => $vin,
                'transmission' => $transmission,
                'fuel_type' => $fuelType,
                'base_rate' => $baseRate,
                'status' => getDefaultVehicleListingStatus(),
                'instant_book' => 0,
            ]);

            $newVehicleId = (int) $pdo->lastInsertId();

            $primaryGalleryImage = $galleryImages[0] ?? null;
            $metadata = json_encode([
                'plate_number' => $plateNumber,
                'insurance_tier' => $insuranceTier,
                'gps_tracking' => $gpsTracking,
                'chauffeur_option' => $chauffeurOption,
                'available_from' => $availableFrom !== '' ? $availableFrom : null,
                'available_until' => $availableUntil !== '' ? $availableUntil : null,
                'gallery_images' => $galleryImages,
                'main_photo_url' => $primaryGalleryImage,
                'inspection_photo_url' => $primaryGalleryImage,
            ], JSON_UNESCAPED_SLASHES);

            $ownershipDocUrl = $registrationDocUpload['stored_path'] ?? null;
            $validationPhotosUrl = $primaryGalleryImage;

            $verifyInsert = $pdo->prepare(
                'INSERT INTO Vehicle_Verifications (vehicle_id, ownership_doc_url, maintenance_history_log, validation_photos_url, verification_status) 
                 VALUES (:vehicle_id, :ownership_doc_url, :maintenance_history_log, :validation_photos_url, :verification_status)'
            );
            $verifyInsert->execute([
                'vehicle_id' => $newVehicleId,
                'ownership_doc_url' => $ownershipDocUrl,
                'maintenance_history_log' => $metadata,
                'validation_photos_url' => $validationPhotosUrl,
                'verification_status' => getDefaultVehicleVerificationStatus(),
            ]);

            $telemetryInsert = $pdo->prepare(
                'INSERT INTO GPS_Telemetry (vehicle_id, current_latitude, current_longitude, route_history, geofence_violation) VALUES (:vehicle_id, NULL, NULL, :route_history, 0)'
            );
            $telemetryInsert->execute([
                'vehicle_id' => $newVehicleId,
                'route_history' => json_encode([], JSON_UNESCAPED_SLASHES),
            ]);

            $pdo->commit();
            $_SESSION['owner_success'] = 'Vehicle asset records submitted successfully and are pending admin verification before they appear on the customer portal.';
            header('Location: vehiclemgm.php');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Owner transaction registration error: ' . $e->getMessage());
            $_SESSION['owner_error'] = 'Could not initialize vehicle parameters inside database registries.';
            $owner_error = $_SESSION['owner_error'];
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Add Vehicle | Smart Rental Partner</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        :root { --brand-primary: #1b4b4b; --brand-accent: #facd05; }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-900 antialiased min-h-screen flex">

    <?php $sidebarActive = 'vehicles'; require_once __DIR__ . '/includes/owner-sidebar.php'; ?>

    <!-- Content Workspace Box Wrapper Structure -->
    <div class="flex-grow lg:ml-64 min-h-screen flex flex-col justify-between">
        <div>
            <!-- Desktop Layout Integrated Header Component -->
            <header class="bg-white border-b border-slate-200 h-20 px-6 lg:px-10 flex items-center justify-between sticky top-0 z-40 shadow-sm">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400">Asset Provisioning Console</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Upload asset configurations and telemetry compliance documents</p>
                </div>
                <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2 text-[10px] font-bold uppercase text-emerald-600 bg-emerald-50 border border-emerald-100 px-3 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                        Channel Online
                    </div>
                </div>
            </header>

            <!-- Responsive Mobile Dashboard Header Component Wrapper -->
            <header class="flex lg:hidden items-center justify-between p-4 bg-white border-b border-slate-200 sticky top-0 z-40 shadow-sm shrink-0">
                <div>
                    <h1 class="text-lg font-extrabold uppercase tracking-tight text-[#1b4b4b]">Smart<span class="text-[#facd05]">Rental</span></h1>
                    <p class="text-[8px] font-bold opacity-60 tracking-wider">PROVISION ENGINE</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="logout.php" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition" title="Sign Out">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </a>
                </div>
            </header>

            <main class="p-6 lg:p-10">
                <?php
                $owner_error = $_SESSION['owner_error'] ?? '';
                $owner_success = $_SESSION['owner_success'] ?? '';
                unset($_SESSION['owner_error'], $_SESSION['owner_success']);
                ?>
                <?php if ($owner_error !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if ($owner_success !== ''): ?>
                    <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-800 text-xs font-semibold flex items-center gap-3 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                        <?= htmlspecialchars($owner_success, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <div class="mb-10">
                    <h1 class="text-2xl font-extrabold text-slate-900 uppercase tracking-tight mb-2">Initialize New Fleet Asset</h1>
                    <p class="text-xs text-slate-500 font-medium">Complete the configuration architecture sequence to register your asset node into our active matching database layers.</p>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200/60 shadow-sm p-6 lg:p-8" data-flow-container="vehicleFlow" data-flow-default="1">
                    <!-- Progress Sequence Steps Indicators -->
                    <div class="flex flex-wrap gap-2.5 mb-10 text-[10px] font-bold uppercase tracking-wider">
                        <button class="px-4 py-2 rounded-lg bg-[#1b4b4b] text-white shadow-sm" data-flow-step="1" data-flow-container="vehicleFlow" data-step-indicator="1">1. Metrics Shell</button>
                        <button class="px-4 py-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-400" data-flow-step="2" data-flow-container="vehicleFlow" data-step-indicator="2">2. Compliance Files</button>
                        <button class="px-4 py-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-400" data-flow-step="3" data-flow-container="vehicleFlow" data-step-indicator="3">3. Parameter Rules</button>
                        <button class="px-4 py-2 rounded-lg bg-slate-50 border border-slate-200 text-slate-400" data-flow-step="4" data-flow-container="vehicleFlow" data-step-indicator="4">4. Final Verification</button>
                    </div>

                    <form action="add-vehicle.php" method="POST" enctype="multipart/form-data" class="space-y-8 text-xs font-semibold text-slate-700">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken('owner-add-vehicle'), ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <!-- STEP 1: ENGINE SPECS MODULE -->
                        <div data-step="1" class="space-y-6">
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Asset Manufacturer (Make)</label>
                                    <input type="text" name="make" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium" placeholder="e.g. Honda">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Model Specification</label>
                                    <input type="text" name="model" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium" placeholder="e.g. Accord Sport">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Vehicle Type / Category</label>
                                    <input type="text" name="vehicle_type" list="vehicleTypeOptions" value="<?= htmlspecialchars($vehicleTypeValue, ENT_QUOTES, 'UTF-8'); ?>" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium" placeholder="e.g. Sedan, SUV, Hatchback">
                                    <datalist id="vehicleTypeOptions">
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
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Production Year</label>
                                    <input type="number" name="year" min="2000" max="2027" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono" placeholder="2025">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Chassis Number / VIN</label>
                                    <input type="text" name="vin" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono" placeholder="e.g. 1HGCR2F8...">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Transmission Configuration</label>
                                    <select name="transmission" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium">
                                        <option>Automatic</option>
                                        <option>Manual</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Propulsion Fuel Type</label>
                                    <select name="fuel_type" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium">
                                        <option>Petrol</option>
                                        <option>Diesel</option>
                                        <option>Hybrid</option>
                                        <option>Electric</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">DVLA Registration Plate Number</label>
                                    <input type="text" name="plate_number" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono" placeholder="e.g. GX 4205-26">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Base Day Rate (GHS Yield Parameters)</label>
                                    <input type="number" name="base_rate" min="100" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono" placeholder="1200">
                                </div>
                            </div>

                            <div class="flex justify-end pt-4 border-t border-slate-100">
                                <button type="button" class="bg-[#1b4b4b] text-white px-5 h-10 rounded-xl font-bold uppercase tracking-wider shadow-sm" data-flow-step="2" data-flow-container="vehicleFlow">Continue &rarr;</button>
                            </div>
                        </div>

                        <!-- STEP 2: REPOSITORY FILES UPLOAD MODULE -->
                        <div data-step="2" class="hidden space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <label class="block p-4 rounded-xl border border-slate-200 bg-slate-50/50 cursor-pointer hover:border-[#1b4b4b] transition">
                                    <span class="text-[10px] font-bold uppercase text-slate-400 tracking-wide">1. Primary Asset Image</span>
                                    <div id="mainPhotoPreview" class="mt-3 p-3 rounded-lg bg-white text-center border border-dashed border-slate-200 text-slate-400 text-xs font-medium min-h-[120px] flex items-center justify-center">
                                        <span class="text-slate-400">No file selected yet</span>
                                    </div>
                                    <input type="file" name="main_photo[]" id="mainPhoto" accept="image/jpeg,image/png,image/webp" class="hidden" multiple required>
                                </label>
                                <label class="block p-4 rounded-xl border border-slate-200 bg-slate-50/50 cursor-pointer hover:border-[#1b4b4b] transition">
                                    <span class="text-[10px] font-bold uppercase text-slate-400 tracking-wide">2. Ownership Log (Logbook)</span>
                                    <div id="registrationDocPreview" class="mt-3 p-3 rounded-lg bg-white text-center border border-dashed border-slate-200 text-slate-400 text-xs font-medium min-h-[120px] flex items-center justify-center">
                                        <span class="text-slate-400">No file selected yet</span>
                                    </div>
                                    <input type="file" name="registration_doc" id="registrationDoc" accept="image/jpeg,image/png,image/webp,application/pdf" class="hidden" required>
                                </label>
                                <label class="block p-4 rounded-xl border border-slate-200 bg-slate-50/50 cursor-pointer hover:border-[#1b4b4b] transition">
                                    <span class="text-[10px] font-bold uppercase text-slate-400 tracking-wide">3. Multi-Angle Verification Pack</span>
                                    <div id="inspectionPhotoPreview" class="mt-3 p-3 rounded-lg bg-white text-center border border-dashed border-slate-200 text-slate-400 text-xs font-medium min-h-[120px] flex items-center justify-center">
                                        <span class="text-slate-400">No file selected yet</span>
                                    </div>
                                    <input type="file" name="inspection_photos[]" id="inspectionPhotos" accept="image/jpeg,image/png,image/webp" class="hidden" multiple required>
                                </label>
                            </div>

                            <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-4 text-emerald-800">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 mb-2 flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Compliance File Specifications Checklist
                                </p>
                                <ul class="text-[11px] font-medium space-y-1 opacity-90">
                                    <li>• Photographic captures must render vehicle metrics under uncompressed daylight exposures</li>
                                    <li>• Proof of ownership text rows must capture clear vehicle identifying tags mapped to your profile matrix name</li>
                                    <li>• Dynamic inspection logs must match within a current 30-day timeline profile array</li>
                                </ul>
                            </div>

                            <div class="flex justify-between pt-4 border-t border-slate-100 gap-4">
                                <button type="button" class="bg-white border border-slate-200 text-slate-600 px-5 h-10 rounded-xl font-bold uppercase tracking-wider transition hover:bg-slate-50" data-flow-step="1" data-flow-container="vehicleFlow">&larr; Back</button>
                                <button type="button" class="bg-[#1b4b4b] text-white px-5 h-10 rounded-xl font-bold uppercase tracking-wider transition shadow-sm" data-flow-step="3" data-flow-container="vehicleFlow">Continue &rarr;</button>
                            </div>
                        </div>

                        <!-- STEP 3: PLATFORM DISPATCH MANAGEMENT RULES -->
                        <div data-step="3" class="hidden space-y-6">
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Insurance Tier Allocation</label>
                                    <select name="insurance_tier" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium">
                                        <option>Standard Comprehensive Coverage</option>
                                        <option>Premium Protection Ledger</option>
                                        <option>Commercial Fleet Underwriting</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">GPS Telemetry Track Status</label>
                                    <select name="gps_tracking" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium">
                                        <option>System Hardware Enabled</option>
                                        <option>External Gateway Override</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Chauffeur Service Provisioning</label>
                                    <div class="flex items-center gap-2.5 h-11 px-3 bg-slate-50 border border-slate-200 rounded-xl">
                                        <input type="checkbox" name="chauffeur_option" class="w-4 h-4 accent-[#1b4b4b] rounded border-none">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Available For Dispatch</span>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Availability Horizon (Start Date)</label>
                                    <input type="date" name="available_from" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-slate-400 tracking-wide mb-1.5">Availability Horizon (Termination Date)</label>
                                    <input type="date" name="available_until" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-[#1b4b4b] transition font-medium font-mono">
                                </div>
                            </div>

                            <div class="flex justify-between pt-4 border-t border-slate-100 gap-4">
                                <button type="button" class="bg-white border border-slate-200 text-slate-600 px-5 h-10 rounded-xl font-bold uppercase tracking-wider transition hover:bg-slate-50" data-flow-step="2" data-flow-container="vehicleFlow">&larr; Back</button>
                                <button type="button" class="bg-[#1b4b4b] text-white px-5 h-10 rounded-xl font-bold uppercase tracking-wider transition shadow-sm" data-flow-step="4" data-flow-container="vehicleFlow">Continue &rarr;</button>
                            </div>
                        </div>

                        <!-- STEP 4: REGULATORY REVIEW DECLARATION -->
                        <div data-step="4" class="hidden space-y-6">
                            <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-5 text-slate-700">
                                <h2 class="text-base font-bold uppercase text-slate-800 tracking-tight flex items-center gap-2">
                                    <svg class="w-4 h-4 text-[#1b4b4b]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.907c.961 0 1.36 1.254.588 1.81l-3.97 2.883a1 1 0 00-.364 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.971-2.883a1 1 0 00-1.175 0l-3.97 2.883c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.364-1.118l-3.97-2.883c-.772-.556-.373-1.81.588-1.81h4.906a1 1 0 00.95-.69l1.519-4.674z"/></svg>
                                    Execute Compliance Filing Review
                                </h2>
                                <p class="text-xs font-medium text-slate-500 mt-1 leading-relaxed">Ensure all technical indices align strictly with local vehicle parameters. Underwriting structures validate parameters dynamically before dispatch channels map the node live.</p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs font-medium text-slate-600 leading-normal">
                                <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Asset Parameter Targets</p>
                                    <ul class="space-y-1.5">
                                        <li>• Structural Configuration Profile: Managed Node</li>
                                        <li>• Dynamic Day Yield Parameter: Pending Commitment</li>
                                        <li>• DVLA Local Plate Link: Multi-Angle Bound</li>
                                    </ul>
                                </div>
                                <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Validation Readiness Logs</p>
                                    <ul class="space-y-1.5">
                                        <li>• Proof of Ownership: Stream Buffered</li>
                                        <li>• Telemetry Tracking Hardware: Active Setup</li>
                                        <li>• Insurance Endorsement Tier: Confirmed Mapping</li>
                                    </ul>
                                </div>
                            </div>

                            <div class="flex justify-between pt-4 border-t border-slate-100 gap-4">
                                <button type="button" class="bg-white border border-slate-200 text-slate-600 px-5 h-10 rounded-xl font-bold uppercase tracking-wider transition hover:bg-slate-50" data-flow-step="3" data-flow-container="vehicleFlow">&larr; Back</button>
                                <button type="submit" name="submit_vehicle" class="bg-[#facd05] text-[#1b4b4b] hover:bg-yellow-400 px-6 h-10 rounded-xl font-bold uppercase tracking-wider transition shadow-md">Dispatch to Admin Queue</button>
                            </div>
                        </div>
                    </form>
                </div>
            </main>
        </div>

        <!-- Global Dashboard Unified Sticky Footer Layout component -->
        <footer class="bg-white border-t border-slate-200 h-16 flex items-center px-6 lg:px-10 shrink-0">
            <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2 text-center md:text-left">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">&copy; 2026 Smart Rental Trust Network • Institutional Governance Node</p>
                <div class="flex gap-4 text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                    <a href="#" class="hover:text-[#1b4b4b] transition">Terms</a>
                    <a href="#" class="hover:text-[#1b4b4b] transition">Insurance Core</a>
                </div>
            </div>
        </footer>
    </div>
    <script src="./js/owner-app.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-flow-container="vehicleFlow"]').forEach((container) => {
                const steps = Array.from(container.querySelectorAll('[data-step]'));
                const stepButtons = Array.from(container.querySelectorAll('[data-flow-step]'));
                const defaultStep = container.dataset.flowDefault || '1';

                const clearErrors = (step) => {
                    step.querySelectorAll('input, select, textarea').forEach((field) => {
                        field.classList.remove('border-rose-500', 'ring-2', 'ring-rose-200');
                    });
                };

                const validateCurrentStep = () => {
                    const activeStep = container.querySelector('[data-step]:not(.hidden)');
                    if (!activeStep) {
                        return true;
                    }

                    clearErrors(activeStep);
                    const requiredFields = activeStep.querySelectorAll('input[required], select[required], textarea[required]');
                    let isValid = true;

                    requiredFields.forEach((field) => {
                        const rawValue = field.type === 'file' ? field.files && field.files.length > 0 : field.value;
                        const value = typeof rawValue === 'string' ? rawValue.trim() : rawValue;

                        if (!value) {
                            isValid = false;
                            field.classList.add('border-rose-500', 'ring-2', 'ring-rose-200');
                        }
                    });

                    if (!isValid) {
                        // Use owner UI toast if available
                        if (window.SmartRentalOwnerUI && typeof window.SmartRentalOwnerUI.showToast === 'function') {
                            window.SmartRentalOwnerUI.showToast('warning', 'Please complete every required field in this step before continuing.');
                        } else {
                            // Minimal DOM toast fallback when Owner UI isn't initialized yet
                            var fb = document.createElement('div');
                            fb.textContent = 'Please complete every required field in this step before continuing.';
                            fb.style.position = 'fixed';
                            fb.style.right = '16px';
                            fb.style.top = '16px';
                            fb.style.background = '#f59e0b';
                            fb.style.color = '#000';
                            fb.style.padding = '10px 14px';
                            fb.style.borderRadius = '8px';
                            fb.style.boxShadow = '0 8px 24px rgba(0,0,0,0.12)';
                            document.body.appendChild(fb);
                            setTimeout(function () { fb.remove(); }, 4200);
                        }
                    }

                    return isValid;
                };

                const showStep = (stepNumber) => {
                    steps.forEach((step) => {
                        step.classList.toggle('hidden', String(step.dataset.step) !== String(stepNumber));
                    });

                    stepButtons.forEach((button) => {
                        const isActive = String(button.dataset.flowStep) === String(stepNumber);
                        button.classList.toggle('bg-[#1b4b4b]', isActive);
                        button.classList.toggle('text-white', isActive);
                        button.classList.toggle('shadow-sm', isActive);
                        button.classList.toggle('bg-slate-50', !isActive);
                        button.classList.toggle('border', !isActive);
                        button.classList.toggle('border-slate-200', !isActive);
                        button.classList.toggle('text-slate-400', !isActive);
                    });
                };

                stepButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        const targetStep = button.dataset.flowStep;
                        if (!targetStep) {
                            return;
                        }

                        const currentStepNumber = container.querySelector('[data-step]:not(.hidden)')?.dataset.step;
                        const shouldValidate = Number(targetStep) > Number(currentStepNumber || 0);

                        if (shouldValidate && !validateCurrentStep()) {
                            return;
                        }

                        showStep(targetStep);
                    });
                });

                showStep(defaultStep);
            });

            const previewUpload = (inputId, previewId) => {
                const input = document.getElementById(inputId);
                const preview = document.getElementById(previewId);

                if (!input || !preview) {
                    return;
                }

                input.addEventListener('change', () => {
                    const files = input.files || [];
                    preview.innerHTML = '';

                    if (files.length === 0) {
                        preview.innerHTML = '<span class="text-slate-400">No file selected yet</span>';
                        return;
                    }

                    const collection = document.createElement('div');
                    collection.className = 'space-y-3';

                    const header = document.createElement('p');
                    header.className = 'text-[11px] font-semibold text-slate-700';
                    header.textContent = `${files.length} file${files.length === 1 ? '' : 's'} selected`;
                    collection.appendChild(header);

                    const grid = document.createElement('div');
                    grid.className = 'grid gap-3';

                    Array.from(files).forEach((file) => {
                        const item = document.createElement('div');
                        item.className = 'rounded-2xl border border-slate-200 bg-slate-50 p-3 flex items-start gap-3';

                        if (file.type.startsWith('image/')) {
                            const img = document.createElement('img');
                            img.className = 'w-24 h-20 object-cover rounded-lg border border-slate-200 flex-shrink-0';
                            const reader = new FileReader();
                            reader.onload = (event) => {
                                img.src = event.target.result;
                            };
                            reader.readAsDataURL(file);
                            item.appendChild(img);
                        }

                        const info = document.createElement('div');
                        info.className = 'min-w-0';

                        const name = document.createElement('p');
                        name.className = 'text-[11px] font-semibold text-slate-700 break-all';
                        name.textContent = file.name;
                        info.appendChild(name);

                        const meta = document.createElement('p');
                        meta.className = 'text-[10px] text-slate-500 mt-1';
                        const sizeKb = (file.size / 1024).toFixed(1);
                        meta.textContent = `${file.type || 'Unknown type'} · ${sizeKb} KB`;
                        info.appendChild(meta);

                        item.appendChild(info);
                        grid.appendChild(item);
                    });

                    collection.appendChild(grid);
                    preview.appendChild(collection);
                });
            };

            previewUpload('mainPhoto', 'mainPhotoPreview');
            previewUpload('registrationDoc', 'registrationDocPreview');
            previewUpload('inspectionPhotos', 'inspectionPhotoPreview');
            // VIN validation
            (function(){
                const vinField = document.querySelector('input[name="vin"]');
                if (!vinField) return;
                function validateVIN() {
                    const vin = (vinField.value || '').trim();
                    if (vin === '') {
                        vinField.classList.remove('border-rose-500', 'ring-2', 'ring-rose-200');
                        return true;
                    }
                    if (vin.length !== 17) {
                        vinField.classList.add('border-rose-500', 'ring-2', 'ring-rose-200');
                        return false;
                    }
                    vinField.classList.remove('border-rose-500', 'ring-2', 'ring-rose-200');
                    return true;
                }
                vinField.addEventListener('blur', validateVIN);
                vinField.addEventListener('input', function(){ if (vinField.classList.contains('border-rose-500')) validateVIN(); });
            })();
        });
    </script>
</body>
</html>