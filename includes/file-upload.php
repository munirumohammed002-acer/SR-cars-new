<?php

declare(strict_types=1);

if (!function_exists('detectUploadMimeType')) {
    function detectUploadMimeType(string $filePath): ?string
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if (is_string($detectedMime) && $detectedMime !== '') {
                return $detectedMime;
            }
        }

        $detectedMime = function_exists('mime_content_type') ? @mime_content_type($filePath) : null;
        if (is_string($detectedMime) && $detectedMime !== '') {
            return $detectedMime;
        }

        $header = @file_get_contents($filePath, false, null, 0, 12);
        if ($header === false || $header === '') {
            return null;
        }

        if (strncmp($header, "\xFF\xD8\xFF", 3) === 0) {
            return 'image/jpeg';
        }

        if (strncmp($header, "\x89PNG\r\n\x1a\n", 8) === 0) {
            return 'image/png';
        }

        if (strncmp($header, 'RIFF', 4) === 0 && strncmp(substr($header, 8, 4), 'WEBP', 4) === 0) {
            return 'image/webp';
        }

        if (strncmp($header, '%PDF', 4) === 0) {
            return 'application/pdf';
        }

        return null;
    }
}

if (!function_exists('mimeTypeToExtension')) {
    function mimeTypeToExtension(string $mimeType): ?string
    {
        return match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => null,
        };
    }
}

if (!function_exists('getUploadErrorMessage')) {
    function getUploadErrorMessage(int $errorCode): string
    {
        return match ($errorCode) {
            UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the server limit.',
            UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the submitted form limit.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing the temporary upload folder on the server.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write the uploaded file to disk.',
            UPLOAD_ERR_EXTENSION => 'A server extension prevented the upload.',
            default => 'An unknown upload error occurred.',
        };
    }
}

if (!function_exists('processUploadedImage')) {
    function processUploadedImage(string $sourcePath, string $targetPath, string $mimeType): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecopyresampled')) {
            return @copy($sourcePath, $targetPath) ? $targetPath : null;
        }

        if ($mimeType === 'image/webp' && !function_exists('imagewebp')) {
            return @copy($sourcePath, $targetPath) ? $targetPath : null;
        }

        $imageData = @file_get_contents($sourcePath);
        if ($imageData === false || $imageData === '') {
            return null;
        }

        $imageResource = @imagecreatefromstring($imageData);
        if ($imageResource === false) {
            return null;
        }

        $sourceWidth = imagesx($imageResource);
        $sourceHeight = imagesy($imageResource);
        if ($sourceWidth <= 0 || $sourceHeight <= 0) {
            imagedestroy($imageResource);
            return null;
        }

        $maxDimension = 1200;
        $scale = min(1.0, $maxDimension / max($sourceWidth, $sourceHeight));
        $targetWidth = (int) max(1, round($sourceWidth * $scale));
        $targetHeight = (int) max(1, round($sourceHeight * $scale));

        $processedImage = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($processedImage === false) {
            imagedestroy($imageResource);
            return null;
        }

        if ($mimeType === 'image/png') {
            imagealphablending($processedImage, false);
            imagesavealpha($processedImage, true);
            $transparent = imagecolorallocatealpha($processedImage, 255, 255, 255, 127);
            imagefilledrectangle($processedImage, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagecopyresampled($processedImage, $imageResource, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        if ($mimeType === 'image/jpeg') {
            imageinterlace($processedImage, true);
            $saved = imagejpeg($processedImage, $targetPath, 80);
        } elseif ($mimeType === 'image/png') {
            $saved = imagepng($processedImage, $targetPath, 8);
        } elseif ($mimeType === 'image/webp' && function_exists('imagewebp')) {
            $saved = imagewebp($processedImage, $targetPath, 80);
        } else {
            $saved = imagepng($processedImage, $targetPath, 8);
        }

        imagedestroy($imageResource);
        imagedestroy($processedImage);

        if ($saved === false || !is_file($targetPath)) {
            return null;
        }

        @chmod($targetPath, 0644);

        return $targetPath;
    }
}

if (!function_exists('secureUploadFile')) {
    function secureUploadFile(array $file, array $options): ?array
    {
        $tmpName = (string) ($file['tmp_name'] ?? '');
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $fileSize = (int) ($file['size'] ?? 0);
        $bypassUploadedCheck = (bool) ($options['bypass_uploaded_check'] ?? false);
        $destinationDir = (string) ($options['destination_dir'] ?? '');
        $prefix = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($options['prefix'] ?? 'upload')) ?: 'upload';
        $allowedMimeTypes = array_values(array_unique(array_filter(array_map('strval', $options['allowed_mime_types'] ?? []), static fn ($value): bool => $value !== '')));
        $allowedMimeTypes = array_map('strtolower', $allowedMimeTypes);
        $allowedExtensions = array_values(array_unique(array_filter(array_map('strval', $options['allowed_extensions'] ?? []), static fn ($value): bool => $value !== '')));
        $allowedExtensions = array_map(static fn ($value): string => strtolower(ltrim(trim($value), '.')), $allowedExtensions);
        $maxSize = (int) ($options['max_size'] ?? 5 * 1024 * 1024);
        $processImage = (bool) ($options['process_image'] ?? false);
        $projectRoot = rtrim((string) ($options['project_root'] ?? dirname(__DIR__)), DIRECTORY_SEPARATOR);
        $returnErrors = (bool) ($options['return_errors'] ?? false);

        if ($tmpName === '' || ($errorCode !== UPLOAD_ERR_OK && !$bypassUploadedCheck)) {
            return $returnErrors ? ['error' => getUploadErrorMessage($errorCode)] : null;
        }

        if ($fileSize <= 0 || $fileSize > $maxSize) {
            return $returnErrors ? ['error' => sprintf('File size must be between 1 byte and %d bytes.', $maxSize)] : null;
        }

        if (!is_dir($destinationDir)) {
            if (!mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
                return $returnErrors ? ['error' => 'Upload directory could not be created.'] : null;
            }
        }

        if ($destinationDir !== '' && !is_dir($destinationDir)) {
            return $returnErrors ? ['error' => 'Upload destination directory is invalid.'] : null;
        }

        $detectedMime = detectUploadMimeType($tmpName);
        if (!is_string($detectedMime) || $detectedMime === '' || !in_array(strtolower($detectedMime), $allowedMimeTypes, true)) {
            return $returnErrors ? ['error' => 'Unsupported or unrecognized file type.'] : null;
        }

        $extension = mimeTypeToExtension($detectedMime);
        if ($extension === null) {
            return $returnErrors ? ['error' => 'Unsupported file type.'] : null;
        }

        if ($allowedExtensions !== [] && !in_array(strtolower($extension), $allowedExtensions, true)) {
            return $returnErrors ? ['error' => 'File extension is not allowed.'] : null;
        }

        try {
            $uniqueName = sprintf('%s_%s.%s', $prefix, bin2hex(random_bytes(16)), $extension);
        } catch (Exception $e) {
            error_log('Secure upload naming failed: ' . $e->getMessage());
            return $returnErrors ? ['error' => 'Unable to generate a secure file name.'] : null;
        }

        $targetPath = rtrim($destinationDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $uniqueName;

        if ($processImage && in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $processedPath = processUploadedImage($tmpName, $targetPath, $detectedMime);
            if ($processedPath === null) {
                return null;
            }
            $targetPath = $processedPath;
        } else {
            if ($bypassUploadedCheck) {
                if (!@copy($tmpName, $targetPath)) {
                    return $returnErrors ? ['error' => 'Failed to store the uploaded file.'] : null;
                }
            } elseif (!is_uploaded_file($tmpName)) {
                return $returnErrors ? ['error' => 'The uploaded temp file is invalid.'] : null;
            } elseif (!move_uploaded_file($tmpName, $targetPath)) {
                return $returnErrors ? ['error' => 'Failed to move the uploaded file into place.'] : null;
            }
        }

        @chmod($targetPath, 0644);

        $relativePath = $targetPath;
        if ($projectRoot !== '') {
            $normalizedTargetPath = str_replace('\\', '/', $targetPath);
            $normalizedProjectRoot = str_replace('\\', '/', $projectRoot);
            if (str_starts_with($normalizedTargetPath, $normalizedProjectRoot . '/')) {
                $relativePath = ltrim(substr($normalizedTargetPath, strlen($normalizedProjectRoot) + 1), '/');
            }
        }

        return [
            'absolute_path' => $targetPath,
            'stored_path' => str_replace('\\', '/', $relativePath),
            'mime' => $detectedMime,
            'extension' => $extension,
        ];
    }
}
