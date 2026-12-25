<?php

declare(strict_types=1);

namespace Gkonik\RedisExplorer;

use RuntimeException;
use Throwable;

final class ValueDecoder
{
    private const MAX_BYTES = 2097152;

    public function decodeInput($input): array
    {
        if (!is_array($input) || !is_array($input['value'] ?? null) || !is_string($input['format'] ?? null)) {
            throw new \InvalidArgumentException('Invalid value decoding request.');
        }

        $bytes = '';
        foreach ($input['value'] as $byte) {
            if (!is_int($byte) || $byte < 0 || $byte > 255) {
                throw new \InvalidArgumentException('Invalid value bytes.');
            }
            $bytes .= chr($byte);
        }

        return $this->decode($bytes, $input['format']);
    }

    /**
     * @return array{value: string, format: string}
     */
    public function decode(string $bytes, string $format): array
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('Value exceeds the 2 MiB decoding limit.');
        }

        try {
            $decoded = match ($format) {
                'text' => $this->text($bytes),
                'hex' => bin2hex($bytes),
                'json' => $this->json($bytes),
                'binary' => $this->binary($bytes),
                'deflate' => $this->inflate($bytes),
                'deflate-raw' => $this->inflateRaw($bytes),
                'gzip' => $this->gzip($bytes),
                'phpserialize' => $this->phpSerialize($bytes),
                default => throw new RuntimeException('This format is not supported by the PHP decoder.'),
            };
        } catch (Throwable $exception) {
            if ($exception instanceof RuntimeException) {
                throw $exception;
            }
            throw new RuntimeException('The value could not be decoded using this format.', 0, $exception);
        }

        if (strlen($decoded) > self::MAX_BYTES) {
            throw new RuntimeException('Decoded content exceeds the 2 MiB limit.');
        }

        return ['value' => $decoded, 'format' => $format];
    }

    private function text(string $bytes): string
    {
        if (preg_match('//u', $bytes) !== 1) {
            throw new RuntimeException('Value is not valid UTF-8 text.');
        }

        return $bytes;
    }

    private function json(string $bytes): string
    {
        return json_encode(json_decode($bytes, false, 512, JSON_THROW_ON_ERROR), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function binary(string $bytes): string
    {
        $rows = [];
        for ($offset = 0, $length = strlen($bytes); $offset < $length; $offset += 16) {
            $chunk = substr($bytes, $offset, 16);
            $hex = implode(' ', str_split(bin2hex($chunk), 2));
            $ascii = preg_replace('/[^\x20-\x7e]/', '.', $chunk);
            $rows[] = sprintf('%08x  %-47s  %s', $offset, $hex, $ascii);
        }

        return implode("\n", $rows);
    }

    private function inflate(string $bytes): string
    {
        $result = @gzuncompress($bytes, self::MAX_BYTES + 1);
        if (!is_string($result)) {
            throw new RuntimeException('Deflate decoding failed.');
        }

        return $result;
    }

    private function inflateRaw(string $bytes): string
    {
        $result = @gzinflate($bytes, self::MAX_BYTES + 1);
        if (!is_string($result)) {
            throw new RuntimeException('Raw Deflate decoding failed.');
        }

        return $result;
    }

    private function gzip(string $bytes): string
    {
        $result = @gzdecode($bytes, self::MAX_BYTES + 1);
        if (!is_string($result)) {
            throw new RuntimeException('Gzip decoding failed.');
        }

        return $result;
    }

    private function brotli(string $bytes): string
    {
        if (!function_exists('brotli_uncompress')) {
            throw new RuntimeException('Brotli decoding requires the PHP Brotli extension.');
        }

        $result = brotli_uncompress($bytes);
        if (!is_string($result)) {
            throw new RuntimeException('Brotli decoding failed.');
        }

        return $result;
    }

    private function phpSerialize(string $bytes): string
    {
        $candidates = [$bytes];
        foreach (['gzuncompress', 'gzinflate', 'gzdecode'] as $decompressor) {
            $decoded = @$decompressor($bytes, self::MAX_BYTES + 1);
            if (is_string($decoded)) {
                $candidates[] = $decoded;
            }
        }

        foreach ($candidates as $candidate) {
            $value = $this->unserialize($candidate);
            if ($value !== null) {
                return var_export($value, true);
            }
        }

        throw new RuntimeException('Value is not PHP-serialized data or supported compressed PHP-serialized data.');
    }

    private function unserialize(string $bytes)
    {
        if ($bytes === 'N;') {
            return null;
        }

        set_error_handler(static fn (): bool => true);
        try {
            $value = unserialize($bytes, ['allowed_classes' => false, 'max_depth' => 64]);
        } finally {
            restore_error_handler();
        }

        if ($value === false && $bytes !== 'b:0;') {
            return null;
        }

        return $value;
    }
}
