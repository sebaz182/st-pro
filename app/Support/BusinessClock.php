<?php

namespace App\Support;

use App\Models\BusinessProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Business "today" in the business time zone. Data is stored in UTC; every
 * day-based rule (agenda, due dates, day filters) goes through this class.
 * Respects Carbon::setTestNow().
 */
final class BusinessClock
{
    public static function timezone(): string
    {
        return BusinessProfile::current()->timezone ?: BusinessProfile::DEFAULT_TIMEZONE;
    }

    /**
     * Time zone for scheduled commands. The schedule is also built where the
     * database may not exist yet (first install, `schedule:list`), so any
     * failure falls back to the default.
     */
    public static function scheduleTimezone(): string
    {
        try {
            return self::timezone();
        } catch (\Throwable) {
            return BusinessProfile::DEFAULT_TIMEZONE;
        }
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    /**
     * Start of the current day in the business time zone.
     */
    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    /**
     * Start and end of a local day expressed in UTC, to filter timestamp columns.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayBoundsUtc(CarbonInterface|string $date): array
    {
        $day = $date instanceof CarbonInterface
            ? CarbonImmutable::parse($date->format('Y-m-d'), self::timezone())
            : CarbonImmutable::parse($date, self::timezone());

        return [
            $day->startOfDay()->utc(),
            $day->endOfDay()->utc(),
        ];
    }

    /**
     * Local date (Y-m-d) and time (HH:mm) of the business as a UTC instant.
     */
    public static function localToUtc(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, self::timezone())->utc();
    }

    /**
     * Half-open UTC range [start of the first day, start of the day after the last one)
     * of local days: no millisecond is lost at 23:59:59.999 and midnight is never repeated.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function rangeUtc(CarbonInterface|string $fromDate, CarbonInterface|string $toDate): array
    {
        return [
            self::localDay($fromDate)->utc(),
            self::localDay($toDate)->addDay()->utc(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayRangeUtc(CarbonInterface|string $date): array
    {
        return self::rangeUtc($date, $date);
    }

    /**
     * Monday of the local week of the date (always Monday, whatever the locale).
     */
    public static function weekStart(CarbonInterface|string $date): CarbonImmutable
    {
        return self::localDay($date)->startOfWeek(CarbonInterface::MONDAY);
    }

    /**
     * Month grid of whole weeks: Monday of the week of day 1 to Sunday of the week of the last day.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable}
     */
    public static function monthGrid(CarbonInterface|string $date): array
    {
        $day = self::localDay($date);

        return [
            'from' => $day->startOfMonth()->startOfWeek(CarbonInterface::MONDAY),
            'to' => $day->endOfMonth()->startOfDay()->startOfWeek(CarbonInterface::MONDAY)->addDays(6),
        ];
    }

    /**
     * Local date (Y-m-d) of a UTC instant.
     */
    public static function localDateOf(CarbonInterface $utc): string
    {
        return CarbonImmutable::instance($utc)->setTimezone(self::timezone())->format('Y-m-d');
    }

    /**
     * Start of the local day of a Y-m-d string or of a date already in local terms.
     */
    public static function localDay(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $date instanceof CarbonInterface ? $date->format('Y-m-d') : $date,
            self::timezone(),
        )->startOfDay();
    }

    public static function toLocal(?CarbonInterface $utc): ?CarbonImmutable
    {
        return $utc === null ? null : CarbonImmutable::instance($utc)->setTimezone(self::timezone());
    }
}
