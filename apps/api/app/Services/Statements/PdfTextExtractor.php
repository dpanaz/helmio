<?php

namespace App\Services\Statements;

use RuntimeException;

/**
 * Reads text out of a PDF statement. Compressed text streams are inflated
 * when PHP can do so. Image-only statements return an empty string.
 */
class PdfTextExtractor
{
    public function extract(string $path): string
    {
        $bytes = file_get_contents($path);

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('The PDF could not be read.');
        }

        $text = '';

        if (preg_match_all('/<<(.*?)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $bytes, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $stream = $match[2];
                if (str_contains($match[1], 'FlateDecode')) {
                    $stream = $this->inflate($stream) ?? '';
                }
                $text .= "\n".$this->textOperators($stream);
            }
        }

        if (trim($text) === '') {
            $text = $this->textOperators($bytes);
        }

        return trim($text);
    }

    private function inflate(string $stream): ?string
    {
        foreach ([
            fn (string $value): string|false => gzuncompress($value),
            fn (string $value): string|false => gzinflate($value),
        ] as $decoder) {
            $decoded = @$decoder($stream);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return null;
    }

    private function textOperators(string $content): string
    {
        $lines = [];

        if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)\s*Tj/s', $content, $matches)) {
            foreach ($matches[0] as $operator) {
                $lines[] = $this->unescape($operator);
            }
        }

        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $arrays)) {
            foreach ($arrays[1] as $array) {
                if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/', $array, $parts)) {
                    $lines[] = implode('', array_map($this->unescape(...), $parts[0]));
                }
            }
        }

        return implode("\n", array_filter($lines, fn (string $line): bool => trim($line) !== ''));
    }

    private function unescape(string $literal): string
    {
        if (preg_match('/\((.*)\)/s', $literal, $match) !== 1) {
            return '';
        }

        return stripcslashes($match[1]);
    }
}
