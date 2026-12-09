<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Reader for Bernina ART files.
 *
 * ART is an OLE2/CFB container (streams such as [5]SummaryInformation,
 * [5]WilcomDesignInformationDDD, AUX_INFO, Contents, DESIGN_ICON).
 * The Contents stream holds: a 4-byte little-endian uncompressed size,
 * then a zlib stream, with every byte transformed by
 * `rol1(byte XOR 0xD2)` (the inverse of upstream's commented-out
 * swizzle, which only dumped the inflated bytes).
 *
 * The inflated Wilcom/Bernina design payload is preserved losslessly
 * as base64 in extras['art_contents'] (see getContentsBytes()). Its
 * internal stitch section uses the DST triplet code; we extract the
 * longest END-terminated triplet run when one is present. Note the
 * full ART object model is undocumented and versioned (Grades A-D,
 * extensions .art/.art42...art90) - object outlines are not decoded.
 */
final class ArtReader
{
    /**
     * @param resource $f
     * @param array<string, mixed>|null $settings
     */
    public static function read($f, EmbPattern $out, ?array $settings = null): void
    {
        $cfb = CompoundFileReader::fromStream($f);
        $out->metadata("art_streams", $cfb->streamNames());

        $contents = $cfb->readStream("Contents");
        if ($contents === null) {
            throw new \RuntimeException("ART file has no 'Contents' stream");
        }

        $inflated = self::decodeContents($contents, $declaredSize);
        $out->metadata("art_contents", base64_encode($inflated));
        $out->metadata("art_contents_size", $declaredSize ?? strlen($inflated));

        $run = self::findTripletRun($inflated);
        if ($run !== null) {
            [$offset] = $run;
            $out->metadata("art_stitch_offset", $offset);
            self::readTripletRun($inflated, $offset, $out);
        } else {
            $out->end();
        }
    }

    /**
     * Unswizzles and inflates a Contents stream payload.
     * $declaredSize (out) receives the 4-byte size prefix when present.
     */
    public static function decodeContents(string $contents, ?int &$declaredSize = null): string
    {
        $declaredSize = null;
        $unswizzled = self::unswizzle($contents);
        if (strlen($unswizzled) >= 4) {
            $declaredSize = unpack('V', substr($unswizzled, 0, 4))[1];
        }
        $payload = self::inflateZlib(substr($unswizzled, 4));
        if ($payload !== null) {
            return $payload;
        }
        // Fallbacks: unswizzled whole stream, then raw (EMB-style) stream.
        $payload = self::inflateZlib($unswizzled);
        if ($payload !== null) {
            return $payload;
        }
        $payload = self::inflateZlib(substr($contents, 4));
        if ($payload !== null) {
            return $payload;
        }
        throw new \RuntimeException("ART Contents stream is not zlib data (after unswizzling)");
    }

    /**
     * Returns the inflated Contents payload stored by read(), if any.
     */
    public static function getContentsBytes(EmbPattern $pattern): ?string
    {
        $encoded = $pattern->getMetadata("art_contents");
        if (!is_string($encoded)) {
            return null;
        }
        $decoded = base64_decode($encoded, true);
        return $decoded === false ? null : $decoded;
    }

    private static function unswizzle(string $data): string
    {
        $out = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $b = (ord($data[$i]) ^ 0xD2) & 0xFF;
            $out .= chr((($b << 1) & 0xFF) | ($b >> 7));
        }
        return $out;
    }

    private static function inflateZlib(string $data): ?string
    {
        if ($data === '') {
            return null;
        }
        $result = @gzuncompress($data);
        if ($result !== false) {
            return $result;
        }
        // Streaming inflate tolerates trailing bytes after the zlib end.
        $inflate = @inflate_init(ZLIB_ENCODING_DEFLATE);
        if ($inflate === false) {
            return null;
        }
        $out = '';
        $len = strlen($data);
        $chunkSize = 8192;
        for ($off = 0; $off < $len; $off += $chunkSize) {
            $chunk = @inflate_add($inflate, substr($data, $off, $chunkSize));
            if ($chunk === false) {
                // If we already produced output and the stream ended
                // cleanly mid-chunk, inflate_add can still fail on the
                // trailing garbage; accept what we have.
                return $out !== '' ? $out : null;
            }
            $out .= $chunk;
        }
        return $out !== '' ? $out : null;
    }

    /**
     * Finds the longest END-terminated run of DST-triplet records
     * (3-byte records whose third byte has both low bits set) in the
     * inflated payload, scanning all three alignment residues.
     *
     * @return array{0:int,1:int}|null [offset, recordCount incl. END]
     */
    private static function findTripletRun(string $data): ?array
    {
        $len = strlen($data);
        $bestOffset = null;
        $bestCount = 0;
        for ($residue = 0; $residue < 3; $residue++) {
            $runStart = $residue;
            $runCount = 0;
            for ($i = $residue; $i + 2 < $len; $i += 3) {
                $b2 = ord($data[$i + 2]);
                if (($b2 & 0b11) !== 0b11) {
                    $runStart = $i + 3;
                    $runCount = 0;
                    continue;
                }
                $runCount++;
                if (($b2 & 0b11110011) === 0b11110011) { // END record
                    // Require at least one real stitch-ish record before END.
                    if ($runCount >= 2 && $runCount > $bestCount) {
                        $bestCount = $runCount;
                        $bestOffset = $runStart;
                    }
                    $runStart = $i + 3;
                    $runCount = 0;
                }
            }
        }
        if ($bestOffset === null) {
            return null;
        }
        return [$bestOffset, $bestCount];
    }

    /**
     * Decodes a DST-triplet run (same classification as DstReader)
     * into relative stitches on the pattern.
     */
    private static function readTripletRun(string $data, int $offset, EmbPattern $out): void
    {
        $len = strlen($data);
        $sequinMode = false;
        for ($i = $offset; $i + 2 < $len; $i += 3) {
            $b0 = ord($data[$i]);
            $b1 = ord($data[$i + 1]);
            $b2 = ord($data[$i + 2]);
            if (($b2 & 0b11) !== 0b11) {
                break;
            }
            $dx = DstReader::decodeDx($b0, $b1, $b2);
            $dy = DstReader::decodeDy($b0, $b1, $b2);
            if (($b2 & 0b11110011) === 0b11110011) {
                break;
            } elseif (($b2 & 0b11000011) === 0b11000011) {
                $out->colorChange($dx, $dy);
            } elseif (($b2 & 0b01000011) === 0b01000011) {
                $out->sequinMode($dx, $dy);
                $sequinMode = !$sequinMode;
            } elseif (($b2 & 0b10000011) === 0b10000011) {
                if ($sequinMode) {
                    $out->sequinEject($dx, $dy);
                } else {
                    $out->move($dx, $dy);
                }
            } else {
                $out->stitch($dx, $dy);
            }
        }
        $out->end();
    }
}
