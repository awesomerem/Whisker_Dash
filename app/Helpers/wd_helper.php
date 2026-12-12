<?php

use App\Libraries\Clock;
use Config\Plans;

if (! function_exists('wd_now')) {
    /** Current server time (unix seconds, UTC). */
    function wd_now(): int
    {
        return Clock::now();
    }
}

if (! function_exists('wd_dt')) {
    /** Unix timestamp -> 'Y-m-d H:i:s' in UTC (storage format). */
    function wd_dt(?int $ts = null): string
    {
        return gmdate('Y-m-d H:i:s', $ts ?? Clock::now());
    }
}

if (! function_exists('wd_ts')) {
    /** Stored UTC datetime string -> unix timestamp. */
    function wd_ts(?string $dt): ?int
    {
        if ($dt === null || $dt === '') {
            return null;
        }

        return (new DateTimeImmutable($dt, new DateTimeZone('UTC')))->getTimestamp();
    }
}

if (! function_exists('wd_local')) {
    /** Format a stored UTC datetime (or timestamp) in the display timezone (Philippine time). */
    function wd_local(string|int|null $value, string $format = 'M j, Y g:i A'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $ts = is_int($value) ? $value : wd_ts($value);

        return (new DateTimeImmutable('@' . $ts))
            ->setTimezone(new DateTimeZone(config(Plans::class)->timezone))
            ->format($format);
    }
}

if (! function_exists('wd_today')) {
    /** Calendar day in Philippine time, used for the "runs per day" counter. */
    function wd_today(?int $ts = null): string
    {
        return (new DateTimeImmutable('@' . ($ts ?? Clock::now())))
            ->setTimezone(new DateTimeZone(config(Plans::class)->timezone))
            ->format('Y-m-d');
    }
}

if (! function_exists('wd_money')) {
    function wd_money(float|int|string $amount): string
    {
        return config(Plans::class)->currency . number_format((float) $amount, 2);
    }
}

if (! function_exists('wd_duration')) {
    /** Milliseconds -> m:ss.t */
    function wd_duration(int $ms): string
    {
        $s = intdiv($ms, 1000);

        return sprintf('%d:%02d.%d', intdiv($s, 60), $s % 60, intdiv($ms % 1000, 100));
    }
}

if (! function_exists('wd_left')) {
    /** Seconds -> "12d 4h 30m" */
    function wd_left(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $d       = intdiv($seconds, 86400);
        $h       = intdiv($seconds % 86400, 3600);
        $m       = intdiv($seconds % 3600, 60);

        return ($d ? "{$d}d " : '') . "{$h}h {$m}m";
    }
}

if (! function_exists('wd_plan')) {
    /** @return array<string,mixed> */
    function wd_plan(string $key): array
    {
        $plans = config(Plans::class)->plans;

        return $plans[$key] ?? $plans['free'];
    }
}

if (! function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('wd_color')) {
    /** Deterministic chat-name colour from a display name. */
    function wd_color(string $name): string
    {
        $palette = ['#ff8a5c', '#ffd166', '#06d6a0', '#4cc9f0', '#b794f6', '#ff6fb5', '#9be564', '#f4a261'];

        return $palette[crc32(strtolower($name)) % count($palette)];
    }
}

if (! function_exists('wd_skin')) {
    /** The few skin fields the browser needs to draw the cat. */
    function wd_skin(array $s): array
    {
        return [
            'body' => $s['body'], 'dark' => $s['dark'], 'cream' => $s['cream'], 'accessory' => $s['accessory'] ?? 'none',
            'bulky' => (int) ($s['bulky'] ?? 0), 'patch' => $s['patch'] ?? null,
        ];
    }
}
