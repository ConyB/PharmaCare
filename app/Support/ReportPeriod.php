<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The period of a report (L17B, plan D26 decision 4), decided in ONE place: the preset or custom dates read from the
 * query string, the validation message, the first and last day, the SQL bounds, the print label and the query values that
 * keep the period on the tabs.
 *
 * Every day is counted from the request's ONE "today" (CurrentStock's, Africa/Kampala), never from the clock, so a report
 * built across midnight never mixes two days, and every branch of an All Branches report uses the same window. The bounds
 * are bound as values, never CURDATE().
 */
class ReportPeriod
{
    /** The frozen Period options (reports.js filterMarkup()), value => label. */
    public const PRESETS = [
        'today' => 'Today',
        'last7' => 'Last 7 Days',
        'last30' => 'Last 30 Days',
        'month' => 'This Month',
        'custom' => 'Custom Range',
    ];

    /** The frozen default (reports.js `filters.period`). */
    public const DEFAULT = 'last30';

    /** The earliest date a custom range may name (the date fields' `min`). */
    public const EARLIEST = '2000-01-01';

    private function __construct(
        public readonly CarbonImmutable $today,
        public readonly string $preset,
        public readonly ?string $from,
        public readonly ?string $to,
        public readonly ?string $error,
    ) {}

    /**
     * The period of this request. $today is the request's one "today" ($scope->stock->today). An unknown preset is the
     * default, and a date that is not a real calendar date is no filter, as on the module pages (ListFilter::date()).
     */
    public static function fromRequest(CarbonImmutable $today): self
    {
        $preset = array_key_exists(ListFilter::text('period'), self::PRESETS) ? ListFilter::text('period') : self::DEFAULT;
        // The dates belong to Custom Range only; with a preset they are ignored (the frozen select cleared them).
        $from = $preset === 'custom' ? ListFilter::date('from') : null;
        $to = $preset === 'custom' ? ListFilter::date('to') : null;

        return new self($today, $preset, $from, $to, self::errorFor($today->toDateString(), $from, $to));
    }

    /**
     * The validation message of a custom range, or null. Checked in this order (D26): a date after today, a date before
     * 2000, then the frozen start-after-end. 'Y-m-d' strings compare correctly as text.
     */
    private static function errorFor(string $today, ?string $from, ?string $to): ?string
    {
        $dates = array_filter([$from, $to]);

        return match (true) {
            collect($dates)->contains(fn (string $date): bool => $date > $today) => 'Dates cannot be after today.',
            collect($dates)->contains(fn (string $date): bool => $date < self::EARLIEST) => 'Dates cannot be before 1 Jan 2000.',
            $from !== null && $to !== null && $from > $to => 'Start date cannot be after end date.',
            default => null,
        };
    }

    public function isValid(): bool
    {
        return $this->error === null;
    }

    public function isCustom(): bool
    {
        return $this->preset === 'custom';
    }

    /** The first day of the period (inclusive), or null for no start. */
    public function firstDay(): ?CarbonImmutable
    {
        return match ($this->preset) {
            'today' => $this->today,
            'last7' => $this->today->subDays(6),
            'last30' => $this->today->subDays(29),
            'month' => $this->today->startOfMonth(),
            default => $this->from === null ? null : $this->day($this->from),
        };
    }

    /**
     * The last day of the period (inclusive), or null for no end.
     *
     * Only Today and a custom End Date have an end (D26): Last 7 Days, Last 30 Days and This Month have a start and no end,
     * exactly as Sales History's and Stock Movements' presets, so a report and its module page run the same SQL for the
     * same window. No workflow writes a date after today: sale_date and occurred_at are the time of the save, and
     * purchase_date is validated not after today. So "no end" and "up to today" give the same rows.
     */
    public function lastDay(): ?CarbonImmutable
    {
        return match ($this->preset) {
            'today' => $this->today,
            'custom' => $this->to === null ? null : $this->day($this->to),
            default => null,
        };
    }

    /**
     * Keeps a DATETIME / TIMESTAMP column (sale_date, occurred_at) within the period. An invalid range matches nothing, so
     * the report shows no rows and zero cards (as the frozen error did) with the same queries.
     *
     * The end is the NEXT day at 00:00, exclusive, as Sales History and Stock Movements bind it: "<= 23:59:59" would miss a
     * time with fractions of a second in the last second of the day.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function limitTimestamps(Builder $query, string $column): Builder
    {
        if (! $this->isValid()) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->when($this->firstDay(), fn (Builder $within, CarbonImmutable $day) => $within->where($column, '>=', $day->format('Y-m-d H:i:s')))
            ->when($this->lastDay(), fn (Builder $within, CarbonImmutable $day) => $within->where($column, '<', $day->addDay()->format('Y-m-d H:i:s')));
    }

    /**
     * Keeps a DATE column (purchase_date) within the period: dates compared with dates, both ends inclusive, as the
     * Purchases list's From / To compare them. An invalid range matches nothing.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function limitDates(Builder $query, string $column): Builder
    {
        if (! $this->isValid()) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->when($this->firstDay(), fn (Builder $within, CarbonImmutable $day) => $within->where($column, '>=', $day->toDateString()))
            ->when($this->lastDay(), fn (Builder $within, CarbonImmutable $day) => $within->where($column, '<=', $day->toDateString()));
    }

    /**
     * The print header's Period (deliberate difference, D26: the frozen screen printed "Custom Range" unless both dates
     * were set).
     */
    public function label(): string
    {
        if (! $this->isCustom()) {
            return self::PRESETS[$this->preset];
        }

        $format = fn (string $date): string => $this->day($date)->format('d M Y');

        return match (true) {
            $this->from !== null && $this->to !== null => $format($this->from).' – '.$format($this->to),
            $this->from !== null => 'From '.$format($this->from),
            $this->to !== null => 'Up to '.$format($this->to),
            default => 'All dates',
        };
    }

    /**
     * The period in an export's file name (L17C): lower case, hyphens only ("last-7-days", "2026-11-01-to-2026-11-30",
     * "from-2026-11-01", "up-to-2026-11-30", "all-dates"). An invalid period never gets here: it has no rows, so the export
     * sends no file.
     */
    public function slug(): string
    {
        if (! $this->isCustom()) {
            return str_replace(' ', '-', strtolower(self::PRESETS[$this->preset]));
        }

        return match (true) {
            $this->from !== null && $this->to !== null => $this->from.'-to-'.$this->to,
            $this->from !== null => 'from-'.$this->from,
            $this->to !== null => 'up-to-'.$this->to,
            default => 'all-dates',
        };
    }

    /**
     * The query values that keep the period on the tabs, the Overview links and the stock tabs' toolbar. The default
     * period adds nothing (like ReportScope::query()), so a plain report keeps its plain address.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        if ($this->preset === self::DEFAULT) {
            return [];
        }

        return array_filter(['period' => $this->preset, 'from' => $this->from, 'to' => $this->to], fn (?string $value): bool => $value !== null);
    }

    /** A 'Y-m-d' date as a day in today's time zone, at 00:00 (today is already at 00:00). */
    private function day(string $date): CarbonImmutable
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return $this->today->setDate($year, $month, $day);
    }
}
