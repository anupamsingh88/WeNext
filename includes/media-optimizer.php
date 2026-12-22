<?php
/**
 * Production media optimization & compression helpers.
 */

if (!function_exists('optimizeAndSaveImageUpload')) {
    /**
     * Validate, resize, and compress an uploaded image into WebP (with safe fallback).
     * Returns relative path on success, or null on failure (appending to $errors).
     */
    function optimizeAndSaveImageUpload(
        string $tmpName,
        string $origName,
        string $destDirAbs,
        string $destRelPrefix,
        string $baseFilename,
        array &$errors,
        int $maxDim = 1600,
        int $quality = 82
    ): ?string {
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            $name = $baseFilename . '.svg';
            if (!move_uploaded_file($tmpName, $destDirAbs . '/' . $name)) {
                $errors[] = 'Could not save uploaded SVG file.';
                return null;
            }
            return rtrim($destRelPrefix, '/') . '/' . $name;
        }

        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($tmpName) === false) {
            $errors[] = 'Only valid JPG, PNG, or WEBP images are allowed.';
            return null;
        }

        // If GD + WebP are available, resize & convert to compressed WebP
        if (function_exists('imagewebp') && function_exists('imagecreatetruecolor')) {
            $src = null;
            if ($ext === 'jpg' || $ext === 'jpeg') {
                $src = @imagecreatefromjpeg($tmpName);
                if ($src && function_exists('exif_read_data')) {
                    $exif = @exif_read_data($tmpName);
                    $orientation = (int) ($exif['Orientation'] ?? 1);
                    if ($orientation === 3) {
                        $src = imagerotate($src, 180, 0);
                    } elseif ($orientation === 6) {
                        $src = imagerotate($src, -90, 0);
                    } elseif ($orientation === 8) {
                        $src = imagerotate($src, 90, 0);
                    }
                }
            } elseif ($ext === 'png' && function_exists('imagecreatefrompng')) {
                $src = @imagecreatefrompng($tmpName);
            } elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
                $src = @imagecreatefromwebp($tmpName);
            }

            if ($src) {
                $w = imagesx($src);
                $h = imagesy($src);
                $target = $src;

                if ($w > $maxDim || $h > $maxDim) {
                    $scale = min($maxDim / max(1, $w), $maxDim / max(1, $h));
                    $nw = max(1, (int) round($w * $scale));
                    $nh = max(1, (int) round($h * $scale));
                    $dst = imagecreatetruecolor($nw, $nh);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                    imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    imagedestroy($src);
                    $target = $dst;
                } else {
                    imagepalettetotruecolor($target);
                    imagealphablending($target, true);
                    imagesavealpha($target, true);
                }

                $name = $baseFilename . '.webp';
                $destAbs = $destDirAbs . '/' . $name;
                $saved = @imagewebp($target, $destAbs, $quality);
                imagedestroy($target);

                if ($saved && is_file($destAbs)) {
                    return rtrim($destRelPrefix, '/') . '/' . $name;
                }
            }
        }

        // Fallback: save original file if GD is unavailable
        $name = $baseFilename . '.' . $ext;
        if (!move_uploaded_file($tmpName, $destDirAbs . '/' . $name)) {
            $errors[] = 'Could not save uploaded image.';
            return null;
        }
        return rtrim($destRelPrefix, '/') . '/' . $name;
    }
}

if (!function_exists('saveCompressedCandidateFile')) {
    /**
     * Save a candidate file (PDF/DOC/DOCX) using transparent gzip compression when it reduces size.
     */
    function saveCompressedCandidateFile(string $tmpName, string $destAbs): bool
    {
        if (function_exists('gzencode') && is_readable($tmpName)) {
            $raw = @file_get_contents($tmpName);
            if ($raw !== false) {
                $gz = @gzencode($raw, 6);
                if ($gz !== false && strlen($gz) < strlen($raw)) {
                    return @file_put_contents($destAbs, $gz, LOCK_EX) !== false;
                }
            }
        }
        return move_uploaded_file($tmpName, $destAbs);
    }
}

if (!function_exists('readPossiblyCompressedFile')) {
    /**
     * Read a file saved by saveCompressedCandidateFile(), transparently decoding gzip if compressed.
     */
    function readPossiblyCompressedFile(string $path): ?string
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        if (strlen($raw) >= 2 && $raw[0] === "\x1f" && $raw[1] === "\x8b" && function_exists('gzdecode')) {
            $decoded = @gzdecode($raw);
            if ($decoded !== false) {
                return $decoded;
            }
        }
        return $raw;
    }
}
