<?php

declare(strict_types=1);

namespace PyEmbroidery;

/**
 * Port of pyembroidery/EmbFunctions.py.
 *
 * Thread-change commands pack additional data into the upper bytes:
 * 0bnnnnnnnnttttttttcccccccc  (n = needle, t = thread, c = command)
 * A stored value of 0 in a field means "unknown" (decoded as null).
 */
final class EmbFunctions
{
    public static function encodeThreadChange(int $command, ?int $thread = null, ?int $needle = null, ?int $order = null): int
    {
        $threadByte = $thread === null ? 0 : (($thread & 0xFF) + 1);
        $needleByte = $needle === null ? 0 : (($needle & 0xFF) + 1);
        $orderByte = $order === null ? 0 : (($order & 0xFF) + 1);
        $command &= EmbConstant::COMMAND_MASK;
        return $command | ($orderByte << 24) | ($needleByte << 16) | ($threadByte << 8);
    }

    /**
     * @return array{0:int, 1:?int, 2:?int, 3:?int} [command, thread, needle, order]
     */
    public static function decodeEmbroideryCommand(int $command): array
    {
        $flag = $command & EmbConstant::COMMAND_MASK;

        $thread = ($command & EmbConstant::THREAD_MASK) >> 8;
        $thread -= 1;
        if ($thread === -1) {
            $thread = null;
        }

        $needle = ($command & EmbConstant::NEEDLE_MASK) >> 16;
        $needle -= 1;
        if ($needle === -1) {
            $needle = null;
        }

        $order = ($command & EmbConstant::ORDER_MASK) >> 24;
        $order -= 1;
        if ($order === -1) {
            $order = null;
        }

        return [$flag, $thread, $needle, $order];
    }

    /** @return array<string, int> */
    public static function getCommandDictionary(): array
    {
        return [
            "NO_COMMAND" => EmbConstant::NO_COMMAND,
            "STITCH" => EmbConstant::STITCH,
            "JUMP" => EmbConstant::JUMP,
            "TRIM" => EmbConstant::TRIM,
            "STOP" => EmbConstant::STOP,
            "END" => EmbConstant::END,
            "SLOW" => EmbConstant::SLOW,
            "FAST" => EmbConstant::FAST,
            "COLOR_CHANGE" => EmbConstant::COLOR_CHANGE,
            "NEEDLE_SET" => EmbConstant::NEEDLE_SET,
            "SET_CHANGE_SEQUENCE" => EmbConstant::SET_CHANGE_SEQUENCE,
            "SEQUIN_MODE" => EmbConstant::SEQUIN_MODE,
            "SEQUIN_EJECT" => EmbConstant::SEQUIN_EJECT,
            "SEW_TO" => EmbConstant::SEW_TO,
            "NEEDLE_AT" => EmbConstant::NEEDLE_AT,
            "STITCH_BREAK" => EmbConstant::STITCH_BREAK,
            "SEQUENCE_BREAK" => EmbConstant::SEQUENCE_BREAK,
            "COLOR_BREAK" => EmbConstant::COLOR_BREAK,
            "TIE_ON" => EmbConstant::TIE_ON,
            "TIE_OFF" => EmbConstant::TIE_OFF,
            "FRAME_EJECT" => EmbConstant::FRAME_EJECT,
            "MATRIX_TRANSLATE" => EmbConstant::MATRIX_TRANSLATE,
            "MATRIX_SCALE" => EmbConstant::MATRIX_SCALE,
            "MATRIX_ROTATE" => EmbConstant::MATRIX_ROTATE,
            "MATRIX_SCALE_ORIGIN" => EmbConstant::MATRIX_SCALE_ORIGIN,
            "MATRIX_ROTATE_ORIGIN" => EmbConstant::MATRIX_ROTATE_ORIGIN,
            "MATRIX_RESET" => EmbConstant::MATRIX_RESET,
            "CONTINGENCY_TIE_ON_THREE_SMALL" => EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL,
            "CONTINGENCY_TIE_OFF_THREE_SMALL" => EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL,
            "CONTINGENCY_TIE_ON_NONE" => EmbConstant::CONTINGENCY_TIE_ON_NONE,
            "CONTINGENCY_TIE_OFF_NONE" => EmbConstant::CONTINGENCY_TIE_OFF_NONE,
            "OPTION_MAX_STITCH_LENGTH" => EmbConstant::OPTION_MAX_STITCH_LENGTH,
            "OPTION_MAX_JUMP_LENGTH" => EmbConstant::OPTION_MAX_JUMP_LENGTH,
            "OPTION_IMPLICIT_TRIM" => EmbConstant::OPTION_IMPLICIT_TRIM,
            "OPTION_EXPLICIT_TRIM" => EmbConstant::OPTION_EXPLICIT_TRIM,
            "CONTINGENCY_LONG_STITCH_NONE" => EmbConstant::CONTINGENCY_LONG_STITCH_NONE,
            "CONTINGENCY_LONG_STITCH_JUMP_NEEDLE" => EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE,
            "CONTINGENCY_LONG_STITCH_SEW_TO" => EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO,
        ];
    }

    /** @return array<int, string> */
    public static function getCommonNameDictionary(): array
    {
        return [
            EmbConstant::NO_COMMAND => "NO_COMMAND",
            EmbConstant::STITCH => "STITCH",
            EmbConstant::JUMP => "JUMP",
            EmbConstant::TRIM => "TRIM",
            EmbConstant::STOP => "STOP",
            EmbConstant::END => "END",
            EmbConstant::SLOW => "SLOW",
            EmbConstant::FAST => "FAST",
            EmbConstant::COLOR_CHANGE => "COLOR_CHANGE",
            EmbConstant::NEEDLE_SET => "NEEDLE_SET",
            EmbConstant::SET_CHANGE_SEQUENCE => "SET_CHANGE_SEQUENCE",
            EmbConstant::SEQUIN_MODE => "SEQUIN_MODE",
            EmbConstant::SEQUIN_EJECT => "SEQUIN_EJECT",
            EmbConstant::SEW_TO => "SEW_TO",
            EmbConstant::NEEDLE_AT => "NEEDLE_AT",
            EmbConstant::STITCH_BREAK => "STITCH_BREAK",
            EmbConstant::SEQUENCE_BREAK => "SEQUENCE_BREAK",
            EmbConstant::COLOR_BREAK => "COLOR_BREAK",
            EmbConstant::TIE_ON => "TIE_ON",
            EmbConstant::TIE_OFF => "TIE_OFF",
            EmbConstant::FRAME_EJECT => "FRAME_EJECT",
            EmbConstant::MATRIX_TRANSLATE => "MATRIX_TRANSLATE",
            EmbConstant::MATRIX_SCALE => "MATRIX_SCALE",
            EmbConstant::MATRIX_ROTATE => "MATRIX_ROTATE",
            EmbConstant::MATRIX_SCALE_ORIGIN => "MATRIX_SCALE_ORIGIN",
            EmbConstant::MATRIX_ROTATE_ORIGIN => "MATRIX_ROTATE_ORIGIN",
            EmbConstant::MATRIX_RESET => "MATRIX_RESET",
            EmbConstant::CONTINGENCY_TIE_ON_THREE_SMALL => "CONTINGENCY_TIE_ON_THREE_SMALL",
            EmbConstant::CONTINGENCY_TIE_OFF_THREE_SMALL => "CONTINGENCY_TIE_OFF_THREE_SMALL",
            EmbConstant::CONTINGENCY_TIE_ON_NONE => "CONTINGENCY_TIE_ON_NONE",
            EmbConstant::CONTINGENCY_TIE_OFF_NONE => "CONTINGENCY_TIE_OFF_NONE",
            EmbConstant::OPTION_MAX_STITCH_LENGTH => "OPTION_MAX_STITCH_LENGTH",
            EmbConstant::OPTION_MAX_JUMP_LENGTH => "OPTION_MAX_JUMP_LENGTH",
            EmbConstant::OPTION_IMPLICIT_TRIM => "OPTION_IMPLICIT_TRIM",
            EmbConstant::OPTION_EXPLICIT_TRIM => "OPTION_EXPLICIT_TRIM",
            EmbConstant::CONTINGENCY_LONG_STITCH_NONE => "CONTINGENCY_LONG_STITCH_NONE",
            EmbConstant::CONTINGENCY_LONG_STITCH_JUMP_NEEDLE => "CONTINGENCY_LONG_STITCH_JUMP_NEEDLE",
            EmbConstant::CONTINGENCY_LONG_STITCH_SEW_TO => "CONTINGENCY_LONG_STITCH_SEW_TO",
        ];
    }
}
