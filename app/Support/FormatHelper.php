<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class FormatHelper
{
    public static function timezone(): string
    {
        return (string) config('polls.timezone', 'Asia/Novosibirsk');
    }

    public static function formatDateTime(?CarbonInterface $dt, string $format = 'd.m.Y H:i'): string
    {
        if ($dt === null) {
            return '—';
        }

        return $dt->copy()->timezone(self::timezone())->format($format);
    }

    public static function formatForInput(?CarbonInterface $dt): string
    {
        if ($dt === null) {
            return '';
        }

        return $dt->copy()->timezone(self::timezone())->format('Y-m-d\TH:i');
    }

    public static function parseLocalToUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::timezone())->utc();
    }

    public static function parseDateBoundaryStartUtc(?string $date): ?Carbon
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', trim($date), self::timezone())
            ->startOfDay()
            ->utc();
    }

    public static function parseDateBoundaryEndUtc(?string $date): ?Carbon
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', trim($date), self::timezone())
            ->endOfDay()
            ->utc();
    }

    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public static function pluralizeAnswers(int $count): string
    {
        $abs = abs($count);
        $mod100 = $abs % 100;
        $mod10 = $abs % 10;

        if ($mod100 >= 11 && $mod100 <= 19) {
            $word = 'ответов';
        } elseif ($mod10 === 1) {
            $word = 'ответ';
        } elseif ($mod10 >= 2 && $mod10 <= 4) {
            $word = 'ответа';
        } else {
            $word = 'ответов';
        }

        return $count . ' ' . $word;
    }
}
