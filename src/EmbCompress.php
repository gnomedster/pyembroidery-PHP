<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EmbCompress.py - the obscure HUS compression
 * (Huffman + back-references), written from the ground up in pure
 * Python upstream. No compiled element required.
 *
 * PHP deviation: decompress() returns a byte string instead of
 * Python's list of ints; expand() likewise.
 */
final class EmbCompress
{
    /** @return list<int> */
    public static function expand(string $data, ?int $uncompressedSize = null): string
    {
        $compressor = new self();
        return $compressor->decompress($data, $uncompressedSize);
    }

    public static function compress(string $data): string
    {
        $size = strlen($data);
        $header = self::bytearray([( $size & 0xFF), (($size >> 8) & 0xFF), 0x02, 0xA0, 0x01, 0xFE]);
        return $header . $data;
    }

    private static function bytearray(array $ints): string
    {
        $s = '';
        foreach ($ints as $i) {
            $s .= chr($i & 0xFF);
        }
        return $s;
    }

    private int $bitPosition = 0;
    private string $inputData = '';
    private int $blockElements = 0;

    private ?Huffman $characterHuffman = null;
    private ?Huffman $distanceHuffman = null;

    public function getBits(int $startPosInBits, int $length): int
    {
        $endPosInBits = $startPosInBits + $length - 1;
        $startPosInBytes = intdiv($startPosInBits, 8);
        $endPosInBytes = intdiv($endPosInBits, 8);
        $value = 0;
        $dataLen = strlen($this->inputData);
        for ($i = $startPosInBytes; $i <= $endPosInBytes; $i++) {
            $value <<= 8;
            if ($i < $dataLen) {
                $value |= ord($this->inputData[$i]) & 0xFF;
            }
        }
        $unusedBitsRightOfSample = (8 - (($endPosInBits + 1) % 8)) % 8;
        $maskSampleBits = (1 << $length) - 1;
        return ($value >> $unusedBitsRightOfSample) & $maskSampleBits;
    }

    public function pop(int $bitCount): int
    {
        $value = $this->peek($bitCount);
        $this->slide($bitCount);
        return $value;
    }

    public function peek(int $bitCount): int
    {
        return $this->getBits($this->bitPosition, $bitCount);
    }

    public function slide(int $bitCount): void
    {
        $this->bitPosition += $bitCount;
    }

    public function readVariableLength(): int
    {
        $m = $this->pop(3);
        if ($m !== 7) {
            return $m;
        }
        for ($q = 0; $q < 13; $q++) { // max read is 16 bit, 3 bits already used. It can't exceed 16-3
            $s = $this->pop(1);
            if ($s === 1) {
                $m += 1;
            } else {
                break;
            }
        }
        return $m;
    }

    public function loadCharacterLengthHuffman(): Huffman
    {
        $count = $this->pop(5);
        if ($count === 0) {
            $v = $this->pop(5);
            return new Huffman(null, $v);
        }
        $huffmanCodeLengths = array_fill(0, $count, 0);
        $index = 0;
        while ($index < $count) {
            if ($index === 3) { // Special index 3, skip up to 3 elements.
                $index += $this->pop(2);
            }
            $huffmanCodeLengths[$index] = $this->readVariableLength();
            $index += 1;
        }
        $huffman = new Huffman($huffmanCodeLengths, 8);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadCharacterHuffman(Huffman $lengthHuffman): Huffman
    {
        $count = $this->pop(9);
        if ($count === 0) {
            $v = $this->pop(9);
            return new Huffman(null, $v);
        }
        $huffmanCodeLengths = array_fill(0, $count, 0);
        $index = 0;
        while ($index < $count) {
            [$c, $len] = $lengthHuffman->lookup($this->peek(16));
            $this->slide($len);
            if ($c === 0) { // C == 0, skip 1.
                $c = 1;
                $index += $c;
            } elseif ($c === 1) { // C == 1, skip 3 + read(4)
                $c = 3 + $this->pop(4);
                $index += $c;
            } elseif ($c === 2) { // C == 2, skip 20 + read(9)
                $c = 20 + $this->pop(9);
                $index += $c;
            } else {
                $c -= 2;
                $huffmanCodeLengths[$index] = $c;
                $index += 1;
            }
        }
        $huffman = new Huffman($huffmanCodeLengths);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadDistanceHuffman(): Huffman
    {
        $count = $this->pop(5);
        if ($count === 0) {
            $v = $this->pop(5);
            return new Huffman(null, $v);
        }
        $index = 0;
        $lengths = array_fill(0, $count, 0);
        for ($i = 0; $i < $count; $i++) {
            $lengths[$index] = $this->readVariableLength();
            $index += 1;
        }
        $huffman = new Huffman($lengths);
        $huffman->buildTable();
        return $huffman;
    }

    public function loadBlock(): void
    {
        $this->blockElements = $this->pop(16);
        $characterLengthHuffman = $this->loadCharacterLengthHuffman();
        $this->characterHuffman = $this->loadCharacterHuffman($characterLengthHuffman);
        $this->distanceHuffman = $this->loadDistanceHuffman();
    }

    public function getToken(): int
    {
        if ($this->blockElements <= 0) {
            $this->loadBlock();
        }
        $this->blockElements -= 1;
        [$value, $len] = $this->characterHuffman->lookup($this->peek(16));
        $this->slide($len);
        return $value;
    }

    public function getPosition(): int
    {
        [$value, $len] = $this->distanceHuffman->lookup($this->peek(16));
        $this->slide($len);
        if ($value === 0) {
            return 0;
        }
        $v = $value - 1;
        $v = (1 << $v) + $this->pop($v);
        return $v;
    }

    public function decompress(string $inputData, ?int $uncompressedSize = null): string
    {
        $this->inputData = $inputData;
        /** @var list<int> $outputData */
        $outputData = [];
        $this->blockElements = -1;
        $bitsTotal = strlen($inputData) * 8;
        while ($bitsTotal > $this->bitPosition && ($uncompressedSize === null || count($outputData) <= $uncompressedSize)) {
            $character = $this->getToken();
            if ($character <= 255) { // literal.
                $outputData[] = $character;
            } elseif ($character === 510) {
                break; // END
            } else {
                $length = $character - 253; // Min length is 3. 256-253=3.
                $back = $this->getPosition() + 1;
                $position = count($outputData) - $back;
                if ($back > $length) {
                    // Entire lookback is already within output data.
                    for ($k = 0; $k < $length; $k++) {
                        $outputData[] = $outputData[$position + $k];
                    }
                } else {
                    // Will read & write the same data at some point.
                    for ($i = $position; $i < $position + $length; $i++) {
                        $outputData[] = $outputData[$i];
                    }
                }
            }
        }
        $bytes = '';
        foreach ($outputData as $b) {
            $bytes .= chr($b & 0xFF);
        }
        return $bytes;
    }
}

/**
 * Huffman table from upstream EmbCompress.Huffman.
 */
final class Huffman
{
    /** @var list<int>|null */
    public ?array $lengths;
    public int $defaultValue;
    /** @var list<int>|null */
    public ?array $table = null;
    public int $tableWidth = 0;

    /**
     * @param list<int>|null $lengths
     */
    public function __construct(?array $lengths = null, int $value = 0)
    {
        $this->defaultValue = $value;
        $this->lengths = $lengths;
    }

    public function buildTable(): void
    {
        /** Build an index huffman table based on the lengths. lowest index value wins in a tie. */
        $this->tableWidth = max($this->lengths);
        $this->table = [];
        $size = 1 << $this->tableWidth;
        for ($bitLength = 1; $bitLength <= $this->tableWidth; $bitLength++) {
            $size = intdiv($size, 2);
            $count = count($this->lengths);
            for ($lenIndex = 0; $lenIndex < $count; $lenIndex++) {
                $length = $this->lengths[$lenIndex];
                if ($length === $bitLength) {
                    for ($k = 0; $k < $size; $k++) {
                        $this->table[] = $lenIndex;
                    }
                }
            }
        }
    }

    /**
     * Lookup into the index, returns [value, length].
     * Must be requested with 2 bytes. @return array{0:int,1:int}
     */
    public function lookup(int $byteLookup): array
    {
        if ($this->table === null) {
            return [$this->defaultValue, 0];
        }
        $v = $this->table[$byteLookup >> (16 - $this->tableWidth)];
        return [$v, $this->lengths[$v]];
    }
}
