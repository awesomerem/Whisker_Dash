<?php

namespace App\Libraries;

/**
 * Server clock. All access-time rules read "now" from here so tests can
 * jump forward (e.g. "721 hours later") without touching the real clock.
 */
final class Clock
{
    private static ?int $fixed = null;

    public static function now(): int
    {
        return self::$fixed ?? time();
    }

    public static function freeze(?int $timestamp): void
    {
        self::$fixed = $timestamp;
    }

    public static function advance(int $seconds): void
    {
        self::$fixed = self::now() + $seconds;
    }

    public static function reset(): void
    {
        self::$fixed = null;
    }
}
