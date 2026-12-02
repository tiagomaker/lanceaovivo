<?php

namespace App\Feeds\Support;

/** Pulls JSON values out of the JavaScript and script tags that news sites embed in their pages. */
class EmbeddedJson
{
    /**
     * The JSON object or array that starts right after $offset, decoded.
     * Works on JS literals like `plays: Array.from([...])` as long as the value itself is JSON.
     */
    public static function valueAt(string $source, int $offset): mixed
    {
        $length = strlen($source);
        while ($offset < $length && ! in_array($source[$offset], ['{', '['], true)) {
            $offset++;
        }
        if ($offset >= $length) {
            return null;
        }

        $depth = 0;
        $inString = false;
        for ($i = $offset; $i < $length; $i++) {
            $char = $source[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } elseif ($char === '}' || $char === ']') {
                $depth--;
                if ($depth === 0) {
                    return json_decode(substr($source, $offset, $i - $offset + 1), true);
                }
            }
        }

        return null;
    }

    /** The value of `key:` inside a JS object literal that starts at $marker, e.g. `window.trv2 = {`. */
    public static function property(string $source, string $marker, string $key): mixed
    {
        $start = strpos($source, $marker);
        if ($start === false) {
            return null;
        }

        if (! preg_match('/[\s,{]'.preg_quote($key, '/').'\s*:\s*(?:Array\.from\()?/', $source, $m, PREG_OFFSET_CAPTURE, $start)) {
            return null;
        }

        return self::valueAt($source, $m[0][1] + strlen($m[0][0]));
    }

    /** The decoded contents of `<script id="...">{json}</script>`. */
    public static function scriptById(string $html, string $id): mixed
    {
        if (! preg_match('~<script[^>]*\bid=["\']'.preg_quote($id, '~').'["\'][^>]*>(.*?)</script>~s', $html, $m)) {
            return null;
        }

        return json_decode(trim($m[1]), true);
    }
}
