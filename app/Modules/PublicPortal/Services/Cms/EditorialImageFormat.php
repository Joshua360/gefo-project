<?php
namespace App\Modules\PublicPortal\Services\Cms;

use DomainException;

final class EditorialImageFormat
{
    public const MAX_UPLOAD = 8388608;
    public const MAX_STORED = 16777216;
    // Limits for the *processed, stored* image. Large camera photos are
    // downscaled to these bounds instead of being rejected by dimension alone.
    public const MAX_DIMENSION = 6000;
    public const MAX_PIXELS = 12000000;
    // Strict source bounds before GD decodes anything. With PHP's 256 MiB
    // memory_limit this keeps common 12-24 MP images reasonably bounded.
    // Browser-side resizing normally keeps uploaded images much smaller.
    public const MAX_SOURCE_DIMENSION = 10000;
    public const MAX_SOURCE_PIXELS = 24000000;
    public const EXTENSIONS = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];

    /** Inspect actual bytes, not the supplied file name or browser MIME. */
    public static function inspect(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_UPLOAD) {
            throw new DomainException('Upload an image no larger than 8 MiB.');
        }
        $info = @getimagesizefromstring($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!$info || !isset(self::EXTENSIONS[$mime]) || ($info['mime'] ?? null) !== $mime) {
            throw new DomainException('Only genuine JPEG, PNG and WebP images are accepted.');
        }
        [$sourceWidth, $sourceHeight] = $info;
        if ($sourceWidth < 1 || $sourceHeight < 1
            || $sourceWidth > self::MAX_SOURCE_DIMENSION || $sourceHeight > self::MAX_SOURCE_DIMENSION
            || $sourceWidth * $sourceHeight > self::MAX_SOURCE_PIXELS) {
            throw new DomainException('Source image exceeds the safe processing limit of 24 megapixels or 10000 pixels on a side. Resize it before uploading.');
        }

        // Preserve aspect ratio and never enlarge a small image. Floor both
        // dimensions so rounding cannot exceed the stored pixel limit.
        $scale = min(1.0, self::MAX_DIMENSION / $sourceWidth, self::MAX_DIMENSION / $sourceHeight,
            sqrt(self::MAX_PIXELS / ($sourceWidth * $sourceHeight)));
        $width = max(1, (int) floor($sourceWidth * $scale));
        $height = max(1, (int) floor($sourceHeight * $scale));

        return [
            'mime'=>$mime, 'width'=>$width, 'height'=>$height,
            'source_width'=>$sourceWidth, 'source_height'=>$sourceHeight,
            'extension'=>self::EXTENSIONS[$mime],
        ];
    }

    /** Passing a MIME checks only that codec. The no-argument check remains compatible with older tests. */
    public static function codecsAvailable(?string $mime = null): bool
    {
        if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
            return false;
        }

        $gd = gd_info();
        $supported = [
            'image/jpeg' => function_exists('imagejpeg') && ($gd['JPEG Support'] ?? false),
            'image/png' => function_exists('imagepng') && ($gd['PNG Support'] ?? false),
            'image/webp' => function_exists('imagewebp') && ($gd['WebP Support'] ?? false),
        ];

        return $mime === null
            ? !in_array(false, $supported, true)
            : ($supported[$mime] ?? false);
    }

    /** Decode and re-encode; store only the resulting raster, not original metadata or trailing bytes. */
    public static function encode(string $bytes, array $info)
    {
        if (!self::codecsAvailable($info['mime'] ?? null)) {
            $type = match ($info['mime'] ?? null) {
                'image/jpeg' => 'JPEG',
                'image/png' => 'PNG',
                'image/webp' => 'WebP',
                default => 'image',
            };
            throw new DomainException('PHP GD '.$type.' processing support is unavailable. Enable the relevant GD codec.');
        }
        // GD may issue a warning on malformed image bodies. Treat decoder failure as invalid input.
        $image = @imagecreatefromstring($bytes);
        if ($image === false) throw new DomainException('The image could not be decoded.');
        $stream = tmpfile();
        if ($stream === false) throw new DomainException('The image could not be processed.');
        try {
            // The source limits and target dimensions were computed before decoding.
            $sourceWidth = $info['source_width'] ?? $info['width'];
            $sourceHeight = $info['source_height'] ?? $info['height'];
            if (imagesx($image) !== $sourceWidth || imagesy($image) !== $sourceHeight) {
                throw new DomainException('Image dimensions are inconsistent.');
            }
            if ($sourceWidth !== $info['width'] || $sourceHeight !== $info['height']) {
                $resized = @imagecreatetruecolor($info['width'], $info['height']);
                if ($resized === false) throw new DomainException('The image could not be resized.');
                try {
                    if ($info['mime'] !== 'image/jpeg') {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                        imagefill($resized, 0, 0, $transparent);
                    }
                    if (!@imagecopyresampled($resized, $image, 0, 0, 0, 0,
                        $info['width'], $info['height'], $sourceWidth, $sourceHeight)) {
                        throw new DomainException('The image could not be resized.');
                    }
                    imagedestroy($image);
                    $image = $resized;
                    $resized = null;
                } finally {
                    if ($resized instanceof \GdImage) imagedestroy($resized);
                }
            }
            if ($info['mime'] !== 'image/jpeg') {
                if (!imageistruecolor($image)) imagepalettetotruecolor($image);
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }
            $ok = match ($info['mime']) {
                'image/jpeg' => @imagejpeg($image, $stream, 88),
                'image/png' => @imagepng($image, $stream, 6),
                'image/webp' => @imagewebp($image, $stream, 88),
                default => false,
            };
            $size = fstat($stream)['size'] ?? 0;
            if (!$ok || $size < 1 || $size > self::MAX_STORED) {
                throw new DomainException('The processed image exceeds 16 MiB or could not be encoded.');
            }
            rewind($stream);
            $header = fread($stream, min(64, $size));
            if ((new \finfo(FILEINFO_MIME_TYPE))->buffer($header) !== $info['mime']) {
                throw new DomainException('The processed image format is invalid.');
            }
            rewind($stream);
            return $stream;
        } catch (\Throwable $error) {
            fclose($stream);
            throw $error;
        } finally {
            imagedestroy($image);
        }
    }
}
