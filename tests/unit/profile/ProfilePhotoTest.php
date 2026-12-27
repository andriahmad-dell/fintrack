<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Profile;

use FinTrack\Domain\Profile\ProfilePhoto;
use FinTrack\Domain\Profile\ProfileImageValidator;
use FinTrack\Domain\Profile\ProfilePhotoStorage;
use FinTrack\Domain\Profile\ProfileService;
use FinTrack\Domain\Profile\ProfileValidationException;
use FinTrack\Persistence\ProfileRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProfilePhotoTest extends TestCase
{
    public function testSupportedPhotoMetadataAcceptsTheFiveMebibyteBoundary(): void
    {
        foreach (['image/jpeg', 'image/png', 'image/webp'] as $mime) {
            $photo = new ProfilePhoto('1', '42', str_repeat('a', 64), $mime, 5242880, str_repeat('b', 64), 'active');
            self::assertSame($mime, $photo->mimeType);
        }
    }

    public function testUnsupportedAndOversizedPhotoMetadataIsRejected(): void
    {
        foreach ([['image/gif', 100], ['image/png', 5242881], ['image/jpeg', 0]] as [$mime, $size]) {
            try {
                new ProfilePhoto('1', '42', str_repeat('a', 64), $mime, $size, str_repeat('b', 64), 'active');
                self::fail('Invalid profile photo metadata was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('The profile photo metadata is invalid.', $exception->getMessage());
            }
        }
    }

    public function testValidSyntheticPhotosAreDecodedAndReencoded(): void
    {
        $validator = new ProfileImageValidator();
        foreach (['image/jpeg', 'image/png', 'image/webp'] as $mime) {
            $result = $validator->validate($this->image($mime));
            self::assertSame($mime, $result['mime_type']);
            self::assertSame($mime, getimagesizefromstring($result['bytes'])['mime']);
        }
    }

    public function testLargeImageUsesAvailableProcessingCapacityRatherThanFixedPixelLimit(): void
    {
        $previousLimit = ini_get('memory_limit');
        self::assertNotFalse(ini_set('memory_limit', '512M'));
        try {
            $image = imagecreatetruecolor(4001, 4000);
            ob_start();
            try {
                imagepng($image);
                $bytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
                imagedestroy($image);
            }
            self::assertLessThan(5242880, strlen($bytes));
            self::assertSame('image/png', (new ProfileImageValidator())->validate($bytes)['mime_type']);
            self::assertNotFalse(ini_set('memory_limit', '128M'));
            try {
                (new ProfileImageValidator())->validate($bytes);
                self::fail('The image exceeded the available processing capacity.');
            } catch (ProfileValidationException $exception) {
                self::assertSame('photo', $exception->field);
                self::assertStringContainsString('processing capacity', $exception->getMessage());
            }
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }
    }

    public function testExpandedJpegIsRecompressedWithinStorageLimit(): void
    {
        $image = imagecreatetruecolor(2600, 2600);
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(7));
        for ($y = 0; $y < 2600; ++$y) {
            for ($x = 0; $x < 2600; ++$x) {
                imagesetpixel($image, $x, $y, $random->getInt(0, 0xffffff));
            }
        }
        ob_start();
        try {
            imagejpeg($image, null, 50);
            $input = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        $image = imagecreatefromstring($input);
        ob_start();
        try {
            imagejpeg($image, null, 90);
            $expanded = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        self::assertLessThanOrEqual(5242880, strlen($input));
        self::assertGreaterThan(5242880, strlen($expanded));
        unset($expanded);
        $result = (new ProfileImageValidator())->validate($input);
        self::assertLessThanOrEqual(5242880, strlen($result['bytes']));
        self::assertSame([2600, 2600], array_slice(getimagesizefromstring($result['bytes']), 0, 2));
    }

    public function testMalformedOversizedAndExecutableMetadataAreRejected(): void
    {
        $png = $this->image('image/png');
        $metadata = "comment\0<?php echo 1; ?>";
        $chunk = pack('N', strlen($metadata)) . 'tEXt' . $metadata . hash('crc32b', 'tEXt' . $metadata, true);
        $unsafe = substr($png, 0, -12) . $chunk . substr($png, -12);
        foreach (['not an image', $png . 'extra', substr($png, 0, -3), $unsafe, str_repeat('x', 5242881)] as $bytes) {
            try {
                (new ProfileImageValidator())->validate($bytes);
                self::fail('Unsafe image content was accepted.');
            } catch (ProfileValidationException $exception) {
                self::assertSame('photo', $exception->field);
            }
        }
    }

    public function testCompressedPngMetadataIsCheckedAndStripped(): void
    {
        $png = $this->image('image/png');
        foreach ([
            ['zTXt', "note\0\0" . gzcompress('ordinary text')],
            ['iTXt', "note\0\1\0en\0title\0" . gzcompress('ordinary text')],
            ['iCCP', "profile\0\0" . gzcompress('ordinary profile')],
        ] as [$type, $metadata]) {
            $chunk = pack('N', strlen($metadata)) . $type . $metadata . hash('crc32b', $type . $metadata, true);
            $result = (new ProfileImageValidator())->validate(substr($png, 0, -12) . $chunk . substr($png, -12));
            self::assertStringNotContainsString('ordinary', $result['bytes']);
        }
        $metadata = "note\0\0" . gzcompress('<?php echo 1; ?>');
        $chunk = pack('N', strlen($metadata)) . 'zTXt' . $metadata . hash('crc32b', 'zTXt' . $metadata, true);
        $this->expectException(ProfileValidationException::class);
        (new ProfileImageValidator())->validate(substr($png, 0, -12) . $chunk . substr($png, -12));
    }

    public function testImageAtExactUploadLimitIsAccepted(): void
    {
        $png = $this->image('image/png');
        $metadata = "note\0" . str_repeat('a', 5242880 - strlen($png) - 17);
        $chunk = pack('N', strlen($metadata)) . 'tEXt' . $metadata . hash('crc32b', 'tEXt' . $metadata, true);
        $atLimit = substr($png, 0, -12) . $chunk . substr($png, -12);
        self::assertSame(5242880, strlen($atLimit));
        self::assertSame('image/png', (new ProfileImageValidator())->validate($atLimit)['mime_type']);
    }

    public function testDatabaseFailureCleansNewFileAndDoesNotReplaceOldPhoto(): void
    {
        $key = str_repeat('c', 64);
        $repository = $this->createMock(ProfileRepository::class);
        $repository->method('replacePhoto')->willThrowException(new \RuntimeException('Synthetic failure.'));
        $storage = $this->createMock(ProfilePhotoStorage::class);
        $storage->method('store')->willReturn($key);
        $storage->expects(self::once())->method('delete')->with($key)->willReturn(true);
        $this->expectException(\RuntimeException::class);
        (new ProfileService($repository, new ProfileImageValidator(), $storage))->replace('42', $this->image('image/png'));
    }

    public function testRejectedReplacementNeverTouchesExistingPhoto(): void
    {
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::never())->method('replacePhoto');
        $storage = $this->createMock(ProfilePhotoStorage::class);
        $storage->expects(self::never())->method('store');
        $this->expectException(ProfileValidationException::class);
        (new ProfileService($repository, new ProfileImageValidator(), $storage))->replace('42', 'invalid');
    }

    public function testRemovalReturnsCleanupFailureForExplicitReporting(): void
    {
        $key = str_repeat('a', 64);
        $repository = $this->createMock(ProfileRepository::class);
        $repository->expects(self::once())->method('removePhoto')->with('42')->willReturn($key);
        $storage = $this->createMock(ProfilePhotoStorage::class);
        $storage->expects(self::once())->method('delete')->with($key)->willReturn(false);
        self::assertFalse((new ProfileService($repository, new ProfileImageValidator(), $storage))->remove('42'));
    }

    private function image(string $mime): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        try {
            match ($mime) {
                'image/jpeg' => imagejpeg($image),
                'image/png' => imagepng($image),
                'image/webp' => imagewebp($image),
            };
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
    }
}
