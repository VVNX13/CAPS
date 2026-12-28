<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Single source of truth for active cafe table numbers.
 *
 * Managed by Admin on /qr-center and stored as JSON in `settings.cafe_tables`,
 * then automatically shared with the customer checkout dropdown, QR scan
 * prefill, and server-side checkout validation.
 */
class TableRegistry
{
    public const SETTING_KEY = 'cafe_tables';

    /** @var list<string> */
    public const DEFAULT_TABLES = ['1', '2', '3', '4', '5', '6'];

    public const MAX_TABLES = 50;

    /**
     * Normalize a raw table label to uppercase alphanumeric/dash/space (max 10 chars).
     */
    public static function normalize(?string $raw): string
    {
        $clean = strtoupper(trim((string) $raw));
        $clean = preg_replace('/[^A-Z0-9\- ]+/', '', $clean) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';

        return trim(substr($clean, 0, 10));
    }

    /**
     * Return all configured active table codes, falling back to Meja 1–6.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $raw = Setting::get(self::SETTING_KEY);

        if ($raw === null || trim($raw) === '') {
            return self::DEFAULT_TABLES;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return self::DEFAULT_TABLES;
        }

        $clean = self::sanitizeList($decoded);

        return $clean !== [] ? $clean : self::DEFAULT_TABLES;
    }

    /**
     * Persist a new canonical list of cafe table codes.
     *
     * @param  array<int, mixed>  $tables
     * @return list<string>
     */
    public static function save(array $tables): array
    {
        $clean = self::sanitizeList($tables);

        if ($clean === []) {
            $clean = self::DEFAULT_TABLES;
        }

        Setting::put(self::SETTING_KEY, json_encode($clean, JSON_UNESCAPED_UNICODE));

        return $clean;
    }

    public static function isValid(?string $raw): bool
    {
        $normalized = self::normalize($raw);

        return $normalized !== '' && in_array($normalized, self::all(), true);
    }

    /**
     * @param  array<int, mixed>  $tables
     * @return list<string>
     */
    private static function sanitizeList(array $tables): array
    {
        $result = [];

        foreach ($tables as $entry) {
            if (! is_scalar($entry)) {
                continue;
            }

            $code = self::normalize((string) $entry);
            if ($code !== '' && ! in_array($code, $result, true)) {
                $result[] = $code;
            }

            if (count($result) >= self::MAX_TABLES) {
                break;
            }
        }

        return $result;
    }
}
