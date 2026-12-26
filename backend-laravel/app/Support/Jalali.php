<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Solar Hijri dates for messages, without needing the intl extension on the server. */
class Jalali
{
    public static function format(CarbonImmutable $date): string
    {
        [$year, $month, $day] = [$date->year, $date->month, $date->day];
        $before = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $leapYear = $month > 2 ? $year + 1 : $year;
        $days = 355666 + 365 * $year + intdiv($leapYear + 3, 4) - intdiv($leapYear + 99, 100)
            + intdiv($leapYear + 399, 400) + $day + $before[$month - 1];

        $jalaliYear = -1595 + 33 * intdiv($days, 12053);
        $days %= 12053;
        $jalaliYear += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jalaliYear += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        [$jalaliMonth, $jalaliDay] = $days < 186
            ? [1 + intdiv($days, 31), 1 + $days % 31]
            : [7 + intdiv($days - 186, 30), 1 + ($days - 186) % 30];

        return sprintf('%04d/%02d/%02d', $jalaliYear, $jalaliMonth, $jalaliDay);
    }
}
