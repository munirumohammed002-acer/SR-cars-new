<?php

declare(strict_types=1);

function srPortalBasePath(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));

    if (preg_match('#/(customer|owners|admin)/#', $script) === 1) {
        return '../';
    }

    return './';
}

function srAsset(string $relativePath): string
{
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');

    return srPortalBasePath() . 'assets/' . $relativePath;
}

function srVehicleImageUrl(string $make = '', string $model = '', ?string $uploadPath = null): string
{
    if (is_string($uploadPath) && $uploadPath !== '') {
        $normalizedUpload = str_replace('\\', '/', $uploadPath);

        if (str_starts_with($normalizedUpload, 'http://') || str_starts_with($normalizedUpload, 'https://')) {
            return $normalizedUpload;
        }

        if (str_starts_with($normalizedUpload, 'assets/') || str_starts_with($normalizedUpload, 'uploads/')) {
            return srPortalBasePath() . ltrim($normalizedUpload, '/');
        }

        return srPortalBasePath() . ltrim($normalizedUpload, '/');
    }

    $makeKey = strtolower(trim($make));

    if (str_contains($makeKey, 'kia')) {
        return srAsset('images/Cars/SEDAN/kiak5-1.jpg');
    }

    if (str_contains($makeKey, 'honda')) {
        return srAsset('images/Cars/SEDAN/honda-accord.jpg');
    }

    if (str_contains($makeKey, 'toyota')) {
        return srAsset('images/Cars/SUVs/toyota-highlander.jpg');
    }

    if (str_contains($makeKey, 'mercedes')) {
        return srAsset('images/Cars/LUXURY/mercedes-c-class.jpg');
    }

    if (str_contains($makeKey, 'ford')) {
        return srAsset('images/Cars/SUVs/ford-explorer.jpg');
    }

    return srAsset('images/Cars/SUVs/ford-explorer.jpg');
}

function srVehicleGallery(string $make = '', string $model = '', ?string $uploadPath = null): array
{
    $primary = srVehicleImageUrl($make, $model, $uploadPath);
    $makeKey = strtolower(trim($make));

    if (str_contains($makeKey, 'kia')) {
        return [
            $primary,
            srAsset('images/Cars/SEDAN/kiak5-2.jpg'),
            srAsset('images/Cars/SEDAN/kiak5-3.jpg'),
        ];
    }

    if (str_contains($makeKey, 'honda')) {
        return [
            $primary,
            srAsset('images/Cars/SEDAN/honda-accord-2.jpg'),
            srAsset('images/Cars/SEDAN/honda-accord-3.jpg'),
        ];
    }

    return [
        $primary,
        srAsset('images/Cars/SUVs/ford-explorer-2.jpg'),
        srAsset('images/Cars/SUVs/ford-explorer-3.jpg'),
    ];
}

function srRemoveVehicleGalleryPath(array $galleryPaths, string $pathToRemove): array
{
    $normalizedTarget = ltrim(str_replace('\\', '/', trim($pathToRemove)), './');
    if ($normalizedTarget === '') {
        return array_values(array_filter($galleryPaths, static fn ($value): bool => is_string($value) && trim($value) !== ''));
    }

    $remaining = [];
    foreach ($galleryPaths as $galleryPath) {
        if (!is_string($galleryPath)) {
            continue;
        }

        $normalizedCurrent = ltrim(str_replace('\\', '/', trim($galleryPath)), './');
        if ($normalizedCurrent === $normalizedTarget) {
            continue;
        }

        $remaining[] = $galleryPath;
    }

    return array_values(array_unique($remaining));
}

function srSetVehicleGalleryPrimaryPath(array $galleryPaths, string $pathToSetPrimary): array
{
    $normalizedTarget = ltrim(str_replace('\\', '/', trim($pathToSetPrimary)), './');
    if ($normalizedTarget === '') {
        return array_values(array_filter($galleryPaths, static fn ($value): bool => is_string($value) && trim($value) !== ''));
    }

    $remaining = [];
    foreach ($galleryPaths as $galleryPath) {
        if (!is_string($galleryPath)) {
            continue;
        }

        $normalizedCurrent = ltrim(str_replace('\\', '/', trim($galleryPath)), './');
        if ($normalizedCurrent === $normalizedTarget) {
            $remaining[] = $galleryPath;
            continue;
        }

        $remaining[] = $galleryPath;
    }

    $primaryMatch = null;
    foreach ($remaining as $galleryPath) {
        if (!is_string($galleryPath)) {
            continue;
        }

        $normalizedCurrent = ltrim(str_replace('\\', '/', trim($galleryPath)), './');
        if ($normalizedCurrent === $normalizedTarget) {
            $primaryMatch = $galleryPath;
            break;
        }
    }

    if ($primaryMatch === null) {
        return $remaining;
    }

    $ordered = [$primaryMatch];
    foreach ($remaining as $galleryPath) {
        if (!is_string($galleryPath)) {
            continue;
        }

        $normalizedCurrent = ltrim(str_replace('\\', '/', trim($galleryPath)), './');
        if ($normalizedCurrent === $normalizedTarget) {
            continue;
        }

        $ordered[] = $galleryPath;
    }

    return array_values(array_unique($ordered));
}

function srVehicleGalleryFromDatabase(PDO $pdo, int $vehicleId, string $make = '', string $model = ''): array
{
    $queries = [
        'SELECT maintenance_history_log, validation_photos_url FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id ORDER BY vehicle_v_id DESC LIMIT 1',
        'SELECT maintenance_history_log, validation_photos_url FROM vehicle_verifications WHERE vehicle_id = :vehicle_id ORDER BY vehicle_v_id DESC LIMIT 1',
    ];

    foreach ($queries as $query) {
        try {
            $stmt = $pdo->prepare($query);
            $stmt->execute(['vehicle_id' => $vehicleId]);
            $verification = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($verification)) {
                continue;
            }

            $metadataJson = $verification['maintenance_history_log'] ?? null;
            $galleryImages = [];

            if (is_string($metadataJson) && $metadataJson !== '') {
                $metadata = json_decode($metadataJson, true);
                if (is_array($metadata)) {
                    $galleryImages = array_values(array_filter(array_map(static function ($value): ?string {
                        if (!is_string($value) || trim($value) === '') {
                            return null;
                        }
                        return trim($value);
                    }, $metadata['gallery_images'] ?? []), static fn (?string $value): bool => $value !== null));

                    if ($galleryImages === []) {
                        foreach (['main_photo_url', 'inspection_photo_url'] as $metadataKey) {
                            $metadataPhoto = $metadata[$metadataKey] ?? null;
                            if (is_string($metadataPhoto) && trim($metadataPhoto) !== '') {
                                $galleryImages[] = trim($metadataPhoto);
                            }
                        }
                    }
                }
            }

            if ($galleryImages === []) {
                $photoPath = $verification['validation_photos_url'] ?? null;
                if (is_string($photoPath) && trim($photoPath) !== '') {
                    $galleryImages[] = trim($photoPath);
                }
            }

            if ($galleryImages !== []) {
                return array_values(array_unique(array_map(static fn (string $path): string => srVehicleImageUrl($make, $model, $path), $galleryImages)));
            }
        } catch (PDOException $e) {
            error_log('Unable to resolve vehicle gallery: ' . $e->getMessage());
            continue;
        }
    }

    $baseGallery = srVehicleGallery($make, $model);
    return array_values(array_unique($baseGallery));
}

function srVehiclePhotoFromDatabase(PDO $pdo, int $vehicleId, string $make = '', string $model = ''): string
{
    $queries = [
        'SELECT validation_photos_url, maintenance_history_log FROM Vehicle_Verifications WHERE vehicle_id = :vehicle_id ORDER BY vehicle_v_id DESC LIMIT 1',
        'SELECT validation_photos_url, maintenance_history_log FROM vehicle_verifications WHERE vehicle_id = :vehicle_id ORDER BY vehicle_v_id DESC LIMIT 1',
    ];

    foreach ($queries as $query) {
        try {
            $stmt = $pdo->prepare($query);
            $stmt->execute(['vehicle_id' => $vehicleId]);
            $verification = $stmt->fetch(PDO::FETCH_ASSOC);

            if (is_array($verification)) {
                $metadataJson = $verification['maintenance_history_log'] ?? null;
                if (is_string($metadataJson) && $metadataJson !== '') {
                    $metadata = json_decode($metadataJson, true);
                    if (is_array($metadata)) {
                        foreach (['main_photo_url', 'inspection_photo_url'] as $metadataKey) {
                            $metadataPhoto = $metadata[$metadataKey] ?? null;
                            if (is_string($metadataPhoto) && $metadataPhoto !== '') {
                                return srVehicleImageUrl($make, $model, $metadataPhoto);
                            }
                        }
                    }
                }

                $photoPath = $verification['validation_photos_url'] ?? null;
                if (is_string($photoPath) && $photoPath !== '') {
                    return srVehicleImageUrl($make, $model, $photoPath);
                }
            }
        } catch (PDOException $e) {
            error_log('Unable to resolve vehicle photo: ' . $e->getMessage());
            continue;
        }
    }

    return srVehicleImageUrl($make, $model);
}
