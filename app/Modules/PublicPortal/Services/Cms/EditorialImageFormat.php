<?php
namespace App\Modules\PublicPortal\Services\Cms;

use DomainException;

final class EditorialImageFormat
{
    public const MAX_UPLOAD = 8388608;
    public const MAX_STORED = 16777216;
    public const MAX_DIMENSION = 6000;
    public const MAX_PIXELS = 12000000;
    public const EXTENSIONS = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];

    /** Inspect actual bytes, not the supplied file name or browser MIME. */
    public static function inspect(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_UPLOAD) throw new DomainException('Upload an image no larger than 8 MiB.');
        $info = @getimagesizefromstring($bytes);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!$info || !isset(self::EXTENSIONS[$mime]) || ($info['mime'] ?? null) !== $mime) {
            throw new DomainException('Only genuine JPEG, PNG and WebP images are accepted.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION || $width * $height > self::MAX_PIXELS) {
            throw new DomainException('Images must be at most 6000 pixels on each side and 12 megapixels in total.');
        }
        return ['mime'=>$mime,'width'=>$width,'height'=>$height,'extension'=>self::EXTENSIONS[$mime]];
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
            if (imagesx($image) !== $info['width'] || imagesy($image) !== $info['height']) throw new DomainException('Image dimensions are inconsistent.');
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
            if (!$ok || $size < 1 || $size > self::MAX_STORED) throw new DomainException('The processed image exceeds 16 MiB or could not be encoded.');
            rewind($stream);
            $header = fread($stream, min(64, $size));
            if ((new \finfo(FILEINFO_MIME_TYPE))->buffer($header) !== $info['mime']) throw new DomainException('The processed image format is invalid.');
            rewind($stream);
            return $stream;
        } catch (\Throwable $error) {
            fclose($stream);
            throw $error;
        }
    }
}
