<?php

namespace MacropaySolutions\Kernel\Tests\Http;

use MacropaySolutions\Kernel\Http\UploadedFile;
use MacropaySolutions\Kernel\Translation\ArrayLoader;
use MacropaySolutions\Kernel\Translation\Translator;
use MacropaySolutions\Kernel\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * getimagesize() walks a crafted JPEG made of empty segments for seconds: more than MAX_JPEG_SEGMENTS segments
 * before the frame header are rejected without calling it. A file failing mimes, mimetypes or extensions is not
 * validated further.
 */
class ImageDimensionsTest extends TestCase
{
    /**
     * Frame header of a 4000x3000 baseline JPEG
     */
    private const SOF0 = "\xFF\xC0\x00\x11\x08\x0B\xB8\x0F\xA0\x03\x01\x22\x00\x02\x11\x01\x03\x11\x01";

    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            @\unlink($path);
        }

        parent::tearDown();
    }

    public function testTooManySegmentsBeforeTheFrameHeaderAreRejectedQuickly(): void
    {
        // 500 000 empty APP1 segments and no frame header: getimagesize() takes hundreds of ms on it
        $path = $this->file("\xFF\xD8" . \str_repeat("\xFF\xE1\x00\x02", 500000) . "\xFF\xD9");

        $this->assertFalse(UploadedFile::hasFewJpegSegments($path));
        $this->assertFalse(UploadedFile::imageDimensions($path));
    }

    public function testBytesTheWalkDoesNotSkipRejectTheJpeg(): void
    {
        $segments = \str_repeat("\xFF\xE1\x00\x02", UploadedFile::MAX_JPEG_SEGMENTS + 1) . self::SOF0;
        $payloads = [
            // getimagesize() skips extraneous bytes between segments
            'extraneous byte' => "\xFF\xD8\xFF\xE1\x00\x02\x00" . $segments,
            // and any number of fill bytes
            'fill bytes' => "\xFF\xD8" . \str_repeat("\xFF", 28) . "\xE1\x00\x02" . $segments,
            // a marker without a length (RST0) before the frame header
            'standalone marker' => "\xFF\xD8\xFF\xD0" . $segments,
        ];

        foreach ($payloads as $name => $payload) {
            $path = $this->file($payload);

            $this->assertFalse(UploadedFile::hasFewJpegSegments($path), $name);
            $this->assertFalse(UploadedFile::imageDimensions($path), $name);
        }
    }

    public function testAJpegWithoutAFrameHeaderIsRejected(): void
    {
        $this->assertFalse(UploadedFile::imageDimensions($this->file("\xFF\xD8\xFF\xE1\x00\x02\xFF\xD9")));
    }

    public function testAnEmptyPathIsRejectedWithoutAValueError(): void
    {
        $this->assertFalse(UploadedFile::imageDimensions(''));
        $this->assertFalse(UploadedFile::imageDimensions("photo\0.jpg"));
        $this->assertFalse(UploadedFile::hasFewJpegSegments(''));
    }

    public function testTheLimitIsMaxJpegSegments(): void
    {
        $segments = static fn(int $count): string => "\xFF\xD8" . \str_repeat("\xFF\xE1\x00\x02", $count) . self::SOF0;

        $dimensions = UploadedFile::imageDimensions($this->file($segments(UploadedFile::MAX_JPEG_SEGMENTS)));

        $this->assertSame([4000, 3000], \array_slice($dimensions, 0, 2));
        $this->assertFalse(UploadedFile::imageDimensions($this->file($segments(UploadedFile::MAX_JPEG_SEGMENTS + 1))));
    }

    public function testARegularJpegKeepsItsDimensions(): void
    {
        // APP0, a comment, fill bytes before the frame header, then the scan
        $path = $this->file(
            "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
            . "\xFF\xFE\x00\x07hello" . "\xFF\xFF\xFF" . \substr(self::SOF0, 1)
            . "\xFF\xDA\x00\x0C\x03\x01\x00\x02\x11\x03\x11\x00\x3F\x00" . \str_repeat("\x12", 1000) . "\xFF\xD9"
        );

        $this->assertSame([4000, 3000], \array_slice(UploadedFile::imageDimensions($path), 0, 2));
    }

    public function testAJpegFromARealEncoderKeepsItsDimensions(): void
    {
        if (!\function_exists('imagejpeg')) {
            $this->markTestSkipped('The gd extension is needed to encode a JPEG.');
        }

        $image = \imagecreatetruecolor(640, 480);
        $path = $this->file('');
        \imagejpeg($image, $path, 90);

        $this->assertSame([640, 480], \array_slice(UploadedFile::imageDimensions($path), 0, 2));
    }

    public function testOtherFormatsAreLeftToGetImageSize(): void
    {
        $path = $this->file(\base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));

        $this->assertSame([1, 1], \array_slice(UploadedFile::imageDimensions($path), 0, 2));
        $this->assertTrue(UploadedFile::hasFewJpegSegments($path));
        $this->assertTrue(UploadedFile::hasFewImageBoxes($path));
    }

    public function testTooManyJp2BoxesAreRejected(): void
    {
        $signature = "\x00\x00\x00\x0CjP  \r\n\x87\n";
        // 3000x2000 codestream: SOC, SIZ with 3 components
        $codestream = "\x00\x00\x00\x3Bjp2c\xFF\x4F\xFF\x51\x00\x2F\x00\x00\x00\x00\x0B\xB8\x00\x00\x07\xD0"
            . \str_repeat("\x00", 24) . "\x00\x03\x07\x01\x01\x07\x01\x01\x07\x01\x01";
        $empty = "\x00\x00\x00\x08free";

        $path = $this->file($signature . \str_repeat($empty, UploadedFile::MAX_JPEG_SEGMENTS - 1) . $codestream);
        $this->assertTrue(UploadedFile::hasFewImageBoxes($path));
        $this->assertSame([3000, 2000], \array_slice(UploadedFile::imageDimensions($path), 0, 2));

        $path = $this->file($signature . \str_repeat($empty, UploadedFile::MAX_JPEG_SEGMENTS) . $codestream);
        $this->assertFalse(UploadedFile::hasFewImageBoxes($path));
        $this->assertFalse(UploadedFile::imageDimensions($path));

        // to the end of file, 64-bit length, shorter than its own header: seeking would go backwards for the last two
        foreach (["\x00\x00\x00\x00", "\x00\x00\x00\x01", "\x00\x00\x00\x04"] as $size) {
            $path = $this->file($signature . $size . 'free' . \str_repeat("\x00", 8) . $codestream);
            $this->assertFalse(UploadedFile::hasFewImageBoxes($path), \bin2hex($size));
            $this->assertFalse(@\getimagesize($path), \bin2hex($size));
        }
    }

    public function testTooManyIffChunksAreRejected(): void
    {
        // 320x200, 8 bit planes
        $bitmapHeader = "BMHD\x00\x00\x00\x14\x01\x40\x00\xC8\x00\x00\x00\x00\x08" . \str_repeat("\x00", 11);
        $empty = "ANNO\x00\x00\x00\x00";

        $path = $this->file("FORM\x7F\xFF\xFF\xFFILBM" . \str_repeat($empty, UploadedFile::MAX_JPEG_SEGMENTS - 1)
            . $bitmapHeader);
        $this->assertTrue(UploadedFile::hasFewImageBoxes($path));
        $this->assertSame([320, 200], \array_slice(UploadedFile::imageDimensions($path), 0, 2));

        $path = $this->file("FORM\x7F\xFF\xFF\xFFILBM" . \str_repeat($empty, UploadedFile::MAX_JPEG_SEGMENTS)
            . $bitmapHeader);
        $this->assertFalse(UploadedFile::hasFewImageBoxes($path));
        $this->assertFalse(UploadedFile::imageDimensions($path));

        // the largest odd size would be padded past the 32-bit int range
        $path = $this->file("FORM\x7F\xFF\xFF\xFFILBMANNO\x7F\xFF\xFF\xFF" . $bitmapHeader);
        $this->assertFalse(UploadedFile::hasFewImageBoxes($path));
    }

    public function testTheDimensionsRuleRejectsTheCraftedJpeg(): void
    {
        $path = $this->file(
            "\xFF\xD8" . \str_repeat("\xFF\xE1\x00\x02", UploadedFile::MAX_JPEG_SEGMENTS + 1) . self::SOF0
        );
        $file = new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);

        $this->assertFalse(UploadedFile::imageDimensions($path));
        $this->assertFalse($this->validator(['photo' => $file], ['photo' => 'dimensions:min_width=1'])->passes());
    }

    public function testValidationStopsAfterAFailedFileType(): void
    {
        $file = new UploadedFile($this->file('plain text'), 'notes.txt', 'text/plain', null, true);

        foreach (['mimes:png', 'mimetypes:image/png', 'extensions:png'] as $rule) {
            $validator = $this->validator(['photo' => $file], ['photo' => $rule . '|dimensions:min_width=1']);

            $this->assertFalse($validator->passes(), $rule);
            $this->assertSame([\ucfirst(\strtok($rule, ':'))], \array_keys($validator->failed()['photo']), $rule);
        }
    }

    private function file(string $contents): string
    {
        $path = \tempnam(\sys_get_temp_dir(), 'img');
        \file_put_contents($path, $contents);
        $this->paths[] = $path;

        return $path;
    }

    private function validator(array $data, array $rules): Validator
    {
        return new Validator(new Translator(new ArrayLoader(), 'en'), $data, $rules);
    }
}
