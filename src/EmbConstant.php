<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Command constants, ported 1:1 from pyembroidery/EmbConstant.py.
 *
 * Commands below 0xFF denote proper commands. The upper bytes supply
 * additional information (thread / needle / order) for thread-change
 * commands; see EmbFunctions::encodeThreadChange().
 *
 * These are plain int constants rather than a backed enum because the
 * encoding is bitwise: writers mask with COMMAND_MASK and compare
 * against raw packed values.
 */
final class EmbConstant
{
    public const int COMMAND_MASK = 0x000000FF;
    public const int THREAD_MASK = 0x0000FF00;
    public const int NEEDLE_MASK = 0x00FF0000;
    public const int ORDER_MASK = 0xFF000000;

    public const int FLAGS_MASK = 0x0000FF00;

    public const int NO_COMMAND = -1;
    public const int STITCH = 0;
    public const int JUMP = 1;
    public const int TRIM = 2;
    public const int STOP = 3;
    public const int END = 4;
    public const int COLOR_CHANGE = 5;
    public const int NEEDLE_SET = 9;
    public const int SEQUIN_MODE = 6;
    public const int SEQUIN_EJECT = 7;
    public const int SLOW = 0xB; // 11
    public const int FAST = 0xC; // 12

    // Assigns the change sequences, allowing the color change commands to trigger any event.
    // These can be processed with needle, thread, order values to preset or postset the
    // underlying change sequence.
    public const int SET_CHANGE_SEQUENCE = 0x10; // 16

    // Stitch with implied contingency.
    public const int SEW_TO = 0xB0; // 176
    public const int NEEDLE_AT = 0xB1; // 177

    public const int STITCH_BREAK = 0xE0; // 224

    public const int SEQUENCE_BREAK = 0xE1; // 225
    public const int COLOR_BREAK = 0xE2; // 226

    // Middle level commands.
    public const int TIE_ON = 0xE4; // 228
    public const int TIE_OFF = 0xE5; // 229
    public const int FRAME_EJECT = 0xE9; // 233

    // Matrix commands.
    public const int MATRIX_TRANSLATE = 0xC0; // 192
    public const int MATRIX_SCALE_ORIGIN = 0xC1; // 193
    public const int MATRIX_ROTATE_ORIGIN = 0xC2; // 194
    public const int MATRIX_SCALE = 0xC4; // 196
    public const int MATRIX_ROTATE = 0xC5; // 197
    public const int MATRIX_RESET = 0xC3; // 195

    public const int OPTION_MAX_STITCH_LENGTH = 0xD5;
    public const int OPTION_MAX_JUMP_LENGTH = 0xD6;
    public const int OPTION_EXPLICIT_TRIM = 0xD7;
    public const int OPTION_IMPLICIT_TRIM = 0xD8;

    public const int CONTINGENCY_TIE_ON_NONE = 0xD3;
    public const int CONTINGENCY_TIE_ON_THREE_SMALL = 0xD1;

    public const int CONTINGENCY_TIE_OFF_NONE = 0xD4;
    public const int CONTINGENCY_TIE_OFF_THREE_SMALL = 0xD2;

    public const int CONTINGENCY_LONG_STITCH_NONE = 0xF0;
    public const int CONTINGENCY_LONG_STITCH_JUMP_NEEDLE = 0xF1;
    public const int CONTINGENCY_LONG_STITCH_SEW_TO = 0xF2;

    public const int CONTINGENCY_SEQUIN_UTILIZE = 0xF5;
    public const int CONTINGENCY_SEQUIN_JUMP = 0xF6;
    public const int CONTINGENCY_SEQUIN_STITCH = 0xF7;
    public const int CONTINGENCY_SEQUIN_REMOVE = 0xF8;

    public const int ALTERNATIVE = 0x100; // Generic flag for an alternative form.
}
