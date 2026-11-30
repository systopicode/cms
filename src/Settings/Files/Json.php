<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

/**
 * JSON the way a person reads it in a diff: two spaces, and every object or
 * list that fits on one line (100 columns with its indent) stays there —
 * one option per line, one short field per line.
 *
 * Deterministic: the same value always gives the same text, so a file that
 * did not change in content does not change on disk.
 */
final class Json
{
    private const WIDTH = 100;
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public static function encode(mixed $value, int $indent = 0): string
    {
        if (!is_array($value)) {
            return json_encode($value, self::FLAGS);
        }
        if ($value === []) {
            return '[]';
        }
        $inline = self::inline($value);
        if ($indent + strlen($inline) <= self::WIDTH) {
            return $inline;
        }
        $pad = str_repeat(' ', $indent + 2);
        $end = str_repeat(' ', $indent);
        $lines = [];
        $list = array_is_list($value);
        foreach ($value as $key => $item) {
            $prefix = $list ? '' : json_encode((string) $key, self::FLAGS) . ': ';
            $lines[] = $pad . $prefix . self::encode($item, $indent + 2);
        }
        return ($list ? '[' : '{') . "\n" . implode(",\n", $lines) . "\n" . $end . ($list ? ']' : '}');
    }

    /** One line: `{ "a": 1, "b": [1, 2] }`. */
    private static function inline(mixed $value): string
    {
        if (!is_array($value)) {
            return json_encode($value, self::FLAGS);
        }
        if ($value === []) {
            return '[]';
        }
        if (array_is_list($value)) {
            return '[' . implode(', ', array_map(self::inline(...), $value)) . ']';
        }
        $parts = [];
        foreach ($value as $key => $item) {
            $parts[] = json_encode((string) $key, self::FLAGS) . ': ' . self::inline($item);
        }
        return '{ ' . implode(', ', $parts) . ' }';
    }
}
