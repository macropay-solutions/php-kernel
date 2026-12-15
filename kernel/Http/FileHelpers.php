<?php

namespace MacropaySolutions\Kernel\Http;

use MacropaySolutions\Kernel\Support\Str;

trait FileHelpers
{
    /**
     * Real encoders write a few dozen segments before the frame header
     */
    public const MAX_JPEG_SEGMENTS = 2000;

    /**
     * Frame header markers (SOF0-SOF15 without DHT, JPG and DAC): they hold the dimensions
     */
    private const JPEG_FRAME_MARKERS = [
        0xC0, 0xC1, 0xC2, 0xC3, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCD, 0xCE, 0xCF,
    ];

    private const JP2_SIGNATURE = "\x00\x00\x00\x0CjP  \r\n\x87\n";

    /**
     * The cache copy of the file's hash name.
     *
     * @var string
     */
    protected $hashName = null;

    /**
     * Get the fully qualified path to the file.
     *
     * @return string
     */
    public function path()
    {
        return $this->getRealPath();
    }

    /**
     * Get the file's extension.
     *
     * @return string
     */
    public function extension()
    {
        return $this->guessExtension();
    }

    /**
     * Get a filename for the file.
     *
     * @param string|null $path
     * @return string
     */
    public function hashName($path = null)
    {
        if ($path) {
            $path = rtrim($path, '/') . '/';
        }

        $hash = $this->hashName ?: $this->hashName = Str::random(40);

        if ($extension = $this->guessExtension()) {
            $extension = '.' . $extension;
        }

        return $path . $hash . $extension;
    }

    /**
     * Get the dimensions of the image (if applicable).
     *
     * @return array|null
     */
    public function dimensions()
    {
        return static::imageDimensions((string)$this->getRealPath());
    }

    /**
     * getimagesize() walks the segments of a JPEG one by one until it finds the frame header: a crafted JPEG
     * made of millions of empty segments keeps a worker busy for seconds (about 5 s for 48 MB), a real one is
     * read in under 1 ms
     */
    public static function imageDimensions(string $path): array|false
    {
        // getimagesize() throws a ValueError for an empty path or a NUL byte, @ does not hide it
        if (
            '' === $path
            || \str_contains($path, "\0")
            || !static::hasFewJpegSegments($path)
            || !static::hasFewImageBoxes($path)
        ) {
            return false;
        }

        return @\getimagesize($path);
    }

    /**
     * Walks the JPEG segments with fseek() over their bodies. Only a frame header within the limit lets the JPEG
     * through: getimagesize() also skips bytes this walk does not (extraneous bytes, any number of fill bytes),
     * so every other way out rejects it. Files that do not start like a JPEG are left to getimagesize()
     */
    public static function hasFewJpegSegments(string $path, int $limit = self::MAX_JPEG_SEGMENTS): bool
    {
        if ('' === $path || \str_contains($path, "\0")) {
            return false;
        }

        $handle = @\fopen($path, 'rb');

        if (false === $handle) {
            return true;
        }

        try {
            if ("\xFF\xD8" !== \fread($handle, 2)) {
                return true;
            }

            for ($segments = 0; $segments <= $limit; $segments++) {
                $code = static::readJpegMarker($handle);

                if (\in_array($code, self::JPEG_FRAME_MARKERS, true)) {
                    return true;
                }

                // a segment without a length (TEM, RST, SOI, EOI), the scan or no marker at all: no frame header here
                if (
                    null === $code
                    || $segments === $limit
                    || 0x01 >= $code
                    || (0xD0 <= $code && 0xDA >= $code)
                ) {
                    return false;
                }

                $length = \fread($handle, 2);

                if (2 !== \strlen((string)$length)) {
                    return false;
                }

                $size = \unpack('n', $length)[1];

                if (2 > $size || 0 !== \fseek($handle, $size - 2, \SEEK_CUR)) {
                    return false;
                }
            }

            return false;
        } finally {
            \fclose($handle);
        }
    }

    /**
     * getimagesize() also walks the boxes of a JPEG 2000 (JP2) and the chunks of an IFF until the one with the
     * dimensions, 8 bytes each: same cost as the crafted JPEG. Only that box within the limit lets the file
     * through, getimagesize() finds no dimensions on any other way out. Other files are left to getimagesize()
     */
    public static function hasFewImageBoxes(string $path, int $limit = self::MAX_JPEG_SEGMENTS): bool
    {
        if ('' === $path || \str_contains($path, "\0")) {
            return false;
        }

        $handle = @\fopen($path, 'rb');

        if (false === $handle) {
            return true;
        }

        try {
            $head = (string)\fread($handle, 12);
            $isJp2 = self::JP2_SIGNATURE === $head;

            if (!$isJp2 && ('FORM' !== \substr($head, 0, 4) || !\in_array(\substr($head, 8), ['ILBM', 'PBM '], true))) {
                return true;
            }

            for ($boxes = 0; $boxes < $limit; $boxes++) {
                $box = (string)\fread($handle, 8);

                if (8 !== \strlen($box)) {
                    return false;
                }

                // JP2: size then type, IFF: type then size
                ['size' => $size, 'type' => $type] = \unpack($isJp2 ? 'Nsize/a4type' : 'a4type/Nsize', $box);

                if (($isJp2 ? 'jp2c' : 'BMHD') === $type) {
                    return true;
                }

                // a negative size (also as unpack() returns it on 32-bit), a JP2 box running to the end of file,
                // with a 64-bit length (1) or too short to hold its own header; an odd IFF size is padded by 1 and
                // 0x7FFFFFFF + 1 is a float on 32-bit
                if (($isJp2 ? 8 : 0) > $size || ($isJp2 ? 0x7FFFFFFF : 0x7FFFFFFE) < $size) {
                    return false;
                }

                if (0 !== \fseek($handle, $isJp2 ? $size - 8 : $size + ($size & 1), \SEEK_CUR)) {
                    return false;
                }
            }

            return false;
        } finally {
            \fclose($handle);
        }
    }

    /**
     * The marker code after 0xFF and up to 25 fill bytes (real encoders write none or a few), null otherwise
     *
     * @param resource $handle
     */
    protected static function readJpegMarker($handle): ?int
    {
        if ("\xFF" !== \fread($handle, 1)) {
            return null;
        }

        for ($fill = 0; $fill <= 25; $fill++) {
            $byte = \fread($handle, 1);

            if (1 !== \strlen((string)$byte)) {
                return null;
            }

            if ("\xFF" !== $byte) {
                return \ord($byte);
            }
        }

        return null;
    }
}
