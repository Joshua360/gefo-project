<?php

namespace Tests\Feature\PublicPortal;

use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use DomainException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CmsHighResolutionMediaUploadTest extends TestCase
{
    #[Test]
    public function a_large_camera_photo_is_resized_and_its_stored_dimensions_are_accurate(): void
    {
        if (!EditorialImageFormat::codecsAvailable('image/jpeg')) {
            $this->markTestSkipped('PHP GD JPEG support is required.');
        }
        // 13.86 MP: previously rejected because it exceeded 12 MP.
        $sourceWidth = 4200;
        $sourceHeight = 3300;
        $image = imagecreatetruecolor($sourceWidth, $sourceHeight);
        imagefilledrectangle($image, 0, 0, $sourceWidth - 1, $sourceHeight - 1,
            imagecolorallocate($image, 35, 111, 64));
        ob_start();
        imagejpeg($image, null, 82);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $this->assertIsString($bytes);

        $info = EditorialImageFormat::inspect($bytes);
        $this->assertSame($sourceWidth, $info['source_width']);
        $this->assertSame($sourceHeight, $info['source_height']);
        $this->assertLessThanOrEqual(EditorialImageFormat::MAX_PIXELS, $info['width'] * $info['height']);
        $this->assertLessThan($sourceWidth, $info['width']);

        $stream = EditorialImageFormat::encode($bytes, $info);
        $stored = stream_get_contents($stream);
        fclose($stream);
        $actual = getimagesizefromstring($stored);
        $this->assertSame($info['width'], $actual[0]);
        $this->assertSame($info['height'], $actual[1]);
        $this->assertSame('image/jpeg', $actual['mime']);
    }

    #[Test]
    public function ordinary_images_are_not_upscaled(): void
    {
        if (!EditorialImageFormat::codecsAvailable('image/png')) {
            $this->markTestSkipped('PHP GD PNG support is required.');
        }
        $source = imagecreatetruecolor(180, 120);
        ob_start(); imagepng($source); $bytes = ob_get_clean(); imagedestroy($source);
        $info = EditorialImageFormat::inspect($bytes);
        $this->assertSame(180, $info['width']);
        $this->assertSame(120, $info['height']);
        $stream = EditorialImageFormat::encode($bytes, $info);
        $actual = getimagesizefromstring(stream_get_contents($stream));
        fclose($stream);
        $this->assertSame([180, 120], [$actual[0], $actual[1]]);
    }

    #[Test]
    public function extremely_large_source_dimensions_are_rejected_before_decode(): void
    {
        if (!EditorialImageFormat::codecsAvailable('image/jpeg')) {
            $this->markTestSkipped('PHP GD JPEG support is required.');
        }
        // The source fits in memory because it is a very thin image, but
        // exceeds the defensive source-dimension cap.
        $image = imagecreatetruecolor(EditorialImageFormat::MAX_SOURCE_DIMENSION + 1, 1);
        ob_start(); imagejpeg($image); $bytes = ob_get_clean(); imagedestroy($image);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('safe processing limit');
        EditorialImageFormat::inspect($bytes);
    }
}
