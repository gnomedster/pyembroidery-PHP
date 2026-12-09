<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Minimal read-only MS-CFB (Compound File Binary / OLE2) reader.
 *
 * Supports version 3 (512-byte sectors) and version 4 (4096-byte
 * sectors), regular FAT chains, the miniFAT/mini-stream for streams
 * below the 4096-byte cutoff, and FAT/DIFAT sector chains. Directory
 * entries are scanned linearly (the red-black tree is ignored), which
 * is sufficient for extraction.
 */
final class CompoundFileReader
{
    private const int END_OF_CHAIN = 0xFFFFFFFE;
    private const int FREE_SECTOR = 0xFFFFFFFF;
    private const int FAT_SECTOR_MARK = 0xFFFFFFFD;
    private const int MINI_END_OF_CHAIN = 0xFFFE;
    private const int MINI_FREE = 0xFFFF;
    private const int NO_STREAM = 0xFFFFFFFF;

    /** @var list<array{name:string, type:int, start:int, size:int}> */
    private array $entries = [];

    /** @var array<string, string> lower-case name => bytes */
    private array $streams = [];

    public function __construct(string $data)
    {
        $this->parse($data);
    }

    /**
     * Reads a CFB document from a stream (rewinds when seekable).
     *
     * @param resource $f
     */
    public static function fromStream($f): self
    {
        @rewind($f);
        $data = stream_get_contents($f);
        if ($data === false) {
            throw new \RuntimeException("Could not read compound file stream");
        }
        return new self($data);
    }

    /** @return list<string> stream names in directory order */
    public function streamNames(): array
    {
        $names = [];
        foreach ($this->entries as $entry) {
            if ($entry['type'] === 2) {
                $names[] = $entry['name'];
            }
        }
        return $names;
    }

    public function hasStream(string $name): bool
    {
        return array_key_exists(strtolower($name), $this->streams);
    }

    public function readStream(string $name): ?string
    {
        return $this->streams[strtolower($name)] ?? null;
    }

    /** @return list<array{name:string, type:int, size:int}> */
    public function entries(): array
    {
        return array_map(
            fn($e) => ['name' => $e['name'], 'type' => $e['type'], 'size' => $e['size']],
            $this->entries
        );
    }

    private static function u16(string $data, int $off): int
    {
        return unpack('v', substr($data, $off, 2))[1];
    }

    private static function u32(string $data, int $off): int
    {
        return unpack('V', substr($data, $off, 4))[1];
    }

    private static function u64(string $data, int $off): int
    {
        $v = unpack('P', substr($data, $off, 8))[1];
        return (int) $v;
    }

    private function parse(string $data): void
    {
        if (strlen($data) < 512 || substr($data, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            throw new \RuntimeException("Not a compound file (bad CFB signature)");
        }
        $major = self::u16($data, 26);
        $sectorShift = self::u16($data, 30);
        $miniSectorShift = self::u16($data, 32);
        $numFatSectors = self::u32($data, 44);
        $firstDirSector = self::u32($data, 48);
        $miniCutoff = self::u32($data, 56);
        $firstMiniFatSector = self::u32($data, 60);
        $numMiniFatSectors = self::u32($data, 64);
        $firstDifatSector = self::u32($data, 68);
        $numDifatSectors = self::u32($data, 72);

        $sectorSize = 1 << $sectorShift;
        $miniSectorSize = 1 << $miniSectorShift;
        if ($sectorSize < 512 || $sectorSize > 4096 || $miniSectorSize <= 0) {
            throw new \RuntimeException("Invalid CFB sector size");
        }

        $sectorAt = function (int $sid) use ($data, $sectorSize): string {
            $off = ($sid + 1) * $sectorSize;
            if ($off < 0 || $off >= strlen($data)) {
                throw new \RuntimeException("CFB sector {$sid} out of range");
            }
            return str_pad(substr($data, $off, $sectorSize), $sectorSize, "\x00");
        };

        // FAT sector list: header DIFAT array followed by DIFAT chain.
        $fatSectorIds = [];
        for ($i = 0; $i < 109; $i++) {
            $sid = self::u32($data, 76 + $i * 4);
            if ($sid !== self::FREE_SECTOR && $sid !== self::END_OF_CHAIN) {
                $fatSectorIds[] = $sid;
            }
        }
        $difatSid = $firstDifatSector;
        $difatGuard = 0;
        while ($difatSid !== self::END_OF_CHAIN && $difatGuard < $numDifatSectors) {
            $sector = $sectorAt($difatSid);
            $perSector = intdiv($sectorSize, 4) - 1;
            for ($i = 0; $i < $perSector; $i++) {
                $sid = self::u32($sector, $i * 4);
                if ($sid !== self::FREE_SECTOR && $sid !== self::END_OF_CHAIN) {
                    $fatSectorIds[] = $sid;
                }
            }
            $difatSid = self::u32($sector, $perSector * 4);
            $difatGuard++;
        }
        if ($numFatSectors > 0) {
            $fatSectorIds = array_slice($fatSectorIds, 0, $numFatSectors);
        }

        /** @var list<int> $fat */
        $fat = [];
        foreach ($fatSectorIds as $fatSid) {
            $sector = $sectorAt($fatSid);
            $count = intdiv($sectorSize, 4);
            $entries = array_values(unpack('V*', substr($sector, 0, $count * 4)));
            $fat = [...$fat, ...$entries];
        }

        $readChain = function (int $startSid) use (&$fat, $sectorAt): string {
            $out = '';
            $sid = $startSid;
            $seen = [];
            while ($sid !== self::END_OF_CHAIN && $sid !== self::FREE_SECTOR) {
                if (isset($seen[$sid])) {
                    throw new \RuntimeException("CFB FAT chain cycle at sector {$sid}");
                }
                $seen[$sid] = true;
                if (!isset($fat[$sid])) {
                    throw new \RuntimeException("CFB sector {$sid} not in FAT");
                }
                $out .= $sectorAt($sid);
                $sid = $fat[$sid];
            }
            return $out;
        };

        // Directory entries.
        $dirBytes = $firstDirSector === self::END_OF_CHAIN ? '' : $readChain($firstDirSector);
        $entries = [];
        $dirLen = strlen($dirBytes);
        for ($off = 0; $off + 128 <= $dirLen; $off += 128) {
            $entry = substr($dirBytes, $off, 128);
            $type = ord($entry[66]);
            if ($type === 0) {
                continue; // unallocated
            }
            $nameLen = self::u16($entry, 64);
            $name = '';
            if ($nameLen >= 2) {
                $nameBytes = substr($entry, 0, $nameLen - 2);
                $converted = @mb_convert_encoding($nameBytes, 'UTF-8', 'UTF-16LE');
                $name = $converted === false ? '' : $converted;
            }
            if ($major >= 4) {
                $start = self::u64($entry, 116);
            } else {
                $start = self::u32($entry, 116);
            }
            $size = self::u64($entry, 120);
            $entries[] = ['name' => $name, 'type' => $type, 'start' => $start, 'size' => $size];
        }
        if (count($entries) === 0) {
            throw new \RuntimeException("CFB file has no directory entries");
        }

        // MiniFAT.
        /** @var list<int> $miniFat */
        $miniFat = [];
        if ($firstMiniFatSector !== self::END_OF_CHAIN && $numMiniFatSectors > 0) {
            $miniFatBytes = '';
            $sid = $firstMiniFatSector;
            $remaining = $numMiniFatSectors;
            $seen = [];
            while ($sid !== self::END_OF_CHAIN && $remaining > 0 && !isset($seen[$sid])) {
                $seen[$sid] = true;
                $miniFatBytes .= $sectorAt($sid);
                $remaining--;
                if (!isset($fat[$sid])) {
                    break;
                }
                $sid = $fat[$sid];
            }
            $count = intdiv(strlen($miniFatBytes), 2);
            if ($count > 0) {
                $miniFat = array_values(unpack('v*', substr($miniFatBytes, 0, $count * 2)));
            }
        }

        // Mini stream container (root entry's regular chain).
        $miniStream = '';
        foreach ($entries as $entry) {
            if ($entry['type'] === 5) {
                if ($entry['size'] > 0) {
                    $miniStream = substr($readChain($entry['start']), 0, $entry['size']);
                }
                break;
            }
        }

        $streams = [];
        foreach ($entries as $entry) {
            if ($entry['type'] !== 2) {
                continue;
            }
            $size = $entry['size'];
            if ($size < $miniCutoff) {
                // Mini stream.
                $bytes = '';
                $sid = $entry['start'];
                $seen = [];
                while ($sid !== self::MINI_END_OF_CHAIN && $sid !== self::MINI_FREE && !isset($seen[$sid])) {
                    $seen[$sid] = true;
                    $off = $sid * $miniSectorSize;
                    if ($off >= strlen($miniStream)) {
                        break;
                    }
                    $bytes .= substr($miniStream, $off, $miniSectorSize);
                    if (!isset($miniFat[$sid])) {
                        break;
                    }
                    $sid = $miniFat[$sid];
                }
                $bytes = substr($bytes, 0, $size);
            } else {
                $bytes = substr($readChain($entry['start']), 0, $size);
            }
            $streams[strtolower($entry['name'])] = $bytes;
        }

        $this->entries = $entries;
        $this->streams = $streams;
    }
}
