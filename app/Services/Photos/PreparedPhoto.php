<?php

namespace App\Services\Photos;

/**
 * Accepts the full-size photo and thumbnail that the admin page already resized in the browser, for hosts
 * without GD. Nothing is decoded: the files are checked to be JPEGs of the expected size, and every metadata
 * segment (EXIF with GPS, XMP, comments) is cut out of the byte stream before storage.
 */
final class PreparedPhoto
{
    // Rounding in the browser can make the thumbnail's aspect ratio differ slightly from the full photo's.
    private const RATIO_TOLERANCE = 0.03;

    private const MIN_FULL_SIDE = 150;

    /**
     * @return array{full: string, thumb: string}
     */
    public function accept(string $fullPath, string $thumbPath): array
    {
        [$fullWidth, $fullHeight] = $this->jpegSize($fullPath);
        [$thumbWidth, $thumbHeight] = $this->jpegSize($thumbPath);

        if (max($fullWidth, $fullHeight) > PhotoProcessor::FULL_SIZE || $thumbWidth > PhotoProcessor::THUMB_SIZE) {
            throw new InvalidPhoto(__('Foto belum diperkecil di browser. Muat ulang halaman admin lalu coba lagi.'));
        }

        if (min($fullWidth, $fullHeight) < self::MIN_FULL_SIDE) {
            throw new InvalidPhoto(__('Foto terlalu kecil.'));
        }

        if (abs($fullWidth / $fullHeight - $thumbWidth / $thumbHeight) > self::RATIO_TOLERANCE * ($fullWidth / $fullHeight)) {
            throw new InvalidPhoto(__('Thumbnail tidak cocok dengan fotonya. Muat ulang halaman admin lalu coba lagi.'));
        }

        return [
            'full' => $this->stripMetadata((string) file_get_contents($fullPath)),
            'thumb' => $this->stripMetadata((string) file_get_contents($thumbPath)),
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function jpegSize(string $path): array
    {
        $info = @getimagesize($path);

        if ($info === false || $info[2] !== IMAGETYPE_JPEG || $info[0] < 1 || $info[1] < 1) {
            throw new InvalidPhoto(__('Foto harus berupa JPG yang sudah diproses halaman admin.'));
        }

        return [$info[0], $info[1]];
    }

    /**
     * Copies the JPEG segment by segment, dropping APP1–APP15 and COM; APP0 (JFIF) and the image data stay.
     */
    private function stripMetadata(string $jpeg): string
    {
        $length = strlen($jpeg);
        $out = "\xFF\xD8";
        $offset = 2;

        while ($offset + 4 <= $length && $jpeg[$offset] === "\xFF") {
            $marker = ord($jpeg[$offset + 1]);

            // Start of scan: everything after it is compressed image data up to the end marker.
            if ($marker === 0xDA) {
                return $out.substr($jpeg, $offset);
            }

            $segmentLength = unpack('n', substr($jpeg, $offset + 2, 2))[1];

            if ($segmentLength < 2 || $offset + 2 + $segmentLength > $length) {
                break;
            }

            $isMetadata = ($marker >= 0xE1 && $marker <= 0xEF) || $marker === 0xFE;

            if (! $isMetadata) {
                $out .= substr($jpeg, $offset, 2 + $segmentLength);
            }

            $offset += 2 + $segmentLength;
        }

        throw new InvalidPhoto(__('Foto rusak atau tidak bisa dibaca.'));
    }
}
