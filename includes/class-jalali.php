<?php
/**
 * Pure-PHP Gregorian to Jalali (Solar Hijri) date converter.
 * Zero external dependencies.
 *
 * @package PostVault
 */

namespace PostVault;

defined('ABSPATH') || exit;

final class Jalali
{
    /**
     * Persian month names (1-indexed).
     *
     * @var string[]
     */
    private const MONTHS = [
        1  => 'فروردین',
        2  => 'اردیبهشت',
        3  => 'خرداد',
        4  => 'تیر',
        5  => 'مرداد',
        6  => 'شهریور',
        7  => 'مهر',
        8  => 'آبان',
        9  => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    ];

    /**
     * Convert a Gregorian date to Jalali [year, month, day].
     *
     * @return int[]
     */
    public static function gregorian_to_jalali(int $g_y, int $g_m, int $g_d): array
    {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($g_m > 2) ? ($g_y + 1) : $g_y;
        $days = 355666 + (365 * $g_y) + (int) (($gy2 + 3) / 4) - (int) (($gy2 + 99) / 100) + (int) (($gy2 + 399) / 400) + $g_d + $g_d_m[$g_m - 1];
        $jy = -1595 + (33 * (int) ($days / 12053));
        $days %= 12053;
        $jy += 4 * (int) ($days / 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + (int) ($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int) (($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    /**
     * Format a Unix timestamp or MySQL datetime string as Jalali date/time.
     */
    public static function format($datetime, bool $with_time = true, bool $persian_digits = true, bool $month_name = false): string
    {
        if ($datetime === null || $datetime === '' || $datetime === '0000-00-00 00:00:00') {
            return '-';
        }

        $timestamp = is_numeric($datetime) ? (int) $datetime : strtotime((string) $datetime);
        if (!$timestamp) {
            return (string) $datetime;
        }

        $g_y = (int) gmdate('Y', $timestamp);
        $g_m = (int) gmdate('n', $timestamp);
        $g_d = (int) gmdate('j', $timestamp);
        $time = gmdate('H:i', $timestamp);

        if (function_exists('wp_date')) {
            $g_y = (int) wp_date('Y', $timestamp);
            $g_m = (int) wp_date('n', $timestamp);
            $g_d = (int) wp_date('j', $timestamp);
            $time = wp_date('H:i', $timestamp);
        }

        [$jy, $jm, $jd] = self::gregorian_to_jalali($g_y, $g_m, $g_d);

        if ($month_name) {
            $date_part = sprintf('%02d %s %04d', $jd, self::MONTHS[$jm] ?? '', $jy);
        } else {
            $date_part = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
        }

        $output = $with_time ? $date_part . ' - ' . $time : $date_part;

        return $persian_digits ? self::to_persian_digits($output) : $output;
    }

    /**
     * Convert Latin digits to Persian digits.
     */
    public static function to_persian_digits(string $str): string
    {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'],
            $str
        );
    }

    /**
     * Format bytes into a human-readable size string.
     */
    public static function format_bytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);
        $val = $bytes / (1024 ** $power);
        return number_format($val, $power === 0 ? 0 : 2) . ' ' . $units[$power];
    }
}
