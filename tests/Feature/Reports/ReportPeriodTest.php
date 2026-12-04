<?php

use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/*
 * ReportPeriod (L17B, plan D26 decision 4): the one place that turns the Period select and the custom dates into days, SQL
 * bounds, a message and a print label. Its SQL is proved through the reports themselves (each report's period tests); here
 * the decisions: the days of each preset, the messages, the label and what the tabs keep.
 */

/** The period of a request with this query string, on this "today" (the request's CurrentStock day in the reports). */
function periodFor(array $query, string $today = '2026-06-15'): ReportPeriod
{
    app()->instance('request', Request::create('/reports', 'GET', $query));

    return ReportPeriod::fromRequest(CarbonImmutable::parse($today, 'Africa/Kampala'));
}

/** [first day, last day] as 'Y-m-d' (null for no bound). */
function periodDays(ReportPeriod $period): array
{
    return [$period->firstDay()?->toDateString(), $period->lastDay()?->toDateString()];
}

test('each preset is a window of Kampala days; only Today has an end, as the module pages\' presets', function (string $preset, array $days, string $label) {
    $period = periodFor(['period' => $preset]);

    expect(periodDays($period))->toBe($days)
        ->and($period->isValid())->toBeTrue()
        ->and($period->label())->toBe($label);
})->with([
    'today' => ['today', ['2026-06-15', '2026-06-15'], 'Today'],
    'last 7 days (today and the 6 before)' => ['last7', ['2026-06-09', null], 'Last 7 Days'],
    'last 30 days (today and the 29 before)' => ['last30', ['2026-05-17', null], 'Last 30 Days'],
    'this month' => ['month', ['2026-06-01', null], 'This Month'],
]);

test('the days come from the "today" handed in, never from the clock', function () {
    // The clock says 16 June; the request's CurrentStock day is the 15th (a report built across midnight).
    $this->travelTo(Carbon::parse('2026-06-16 00:00:05'));

    expect(periodDays(periodFor(['period' => 'today'], '2026-06-15')))->toBe(['2026-06-15', '2026-06-15'])
        ->and(periodDays(periodFor(['period' => 'month'], '2026-07-01')))->toBe(['2026-07-01', null]);
});

test('no period, an unknown preset or a preset sent as an array is Last 30 Days', function (array $query) {
    $period = periodFor($query);

    expect($period->preset)->toBe('last30')
        ->and(periodDays($period))->toBe(['2026-05-17', null])
        ->and($period->query())->toBe([]);
})->with([
    'nothing' => [[]],
    'unknown' => [['period' => 'last90']],
    'array' => [['period' => ['today']]],
    'old Sales History value' => [['period' => '30']],
]);

test('a custom range may have both dates, one or none', function (array $query, array $days, string $label) {
    $period = periodFor(['period' => 'custom', ...$query]);

    expect(periodDays($period))->toBe($days)
        ->and($period->isValid())->toBeTrue()
        ->and($period->label())->toBe($label);
})->with([
    'both' => [['from' => '2026-05-01', 'to' => '2026-05-31'], ['2026-05-01', '2026-05-31'], '01 May 2026 – 31 May 2026'],
    'the same day' => [['from' => '2026-06-15', 'to' => '2026-06-15'], ['2026-06-15', '2026-06-15'], '15 Jun 2026 – 15 Jun 2026'],
    'start only' => [['from' => '2026-05-01'], ['2026-05-01', null], 'From 01 May 2026'],
    'end only' => [['to' => '2026-05-31'], [null, '2026-05-31'], 'Up to 31 May 2026'],
    'none: every record' => [[], [null, null], 'All dates'],
    'the earliest day' => [['from' => '2000-01-01'], ['2000-01-01', null], 'From 01 Jan 2000'],
]);

test('a date that is not a real date is no filter, as on the module pages', function () {
    $period = periodFor(['period' => 'custom', 'from' => '2026-02-30', 'to' => 'abc']);

    expect(periodDays($period))->toBe([null, null])->and($period->isValid())->toBeTrue()->and($period->label())->toBe('All dates');
});

test('the custom dates are ignored with a preset', function () {
    $period = periodFor(['period' => 'today', 'from' => '2026-01-01', 'to' => '2026-01-31']);

    expect(periodDays($period))->toBe(['2026-06-15', '2026-06-15'])
        ->and($period->from)->toBeNull()
        ->and($period->query())->toBe(['period' => 'today']);
});

test('an impossible custom range gives its message, checked in the decided order', function (array $query, string $message) {
    $period = periodFor(['period' => 'custom', ...$query]);

    expect($period->isValid())->toBeFalse()->and($period->error)->toBe($message);
})->with([
    'start after end (frozen)' => [['from' => '2026-06-10', 'to' => '2026-06-01'], 'Start date cannot be after end date.'],
    'end after today' => [['to' => '2026-06-16'], 'Dates cannot be after today.'],
    'start after today' => [['from' => '2026-06-16'], 'Dates cannot be after today.'],
    'before 2000' => [['from' => '1999-12-31'], 'Dates cannot be before 1 Jan 2000.'],
    // The order (D26): after today, then before 2000, then start after end.
    'after today wins over start after end' => [['from' => '2026-07-01', 'to' => '2026-06-01'], 'Dates cannot be after today.'],
    'after today wins over before 2000' => [['from' => '1999-01-01', 'to' => '2026-07-01'], 'Dates cannot be after today.'],
    'before 2000 wins over start after end' => [['from' => '2001-01-01', 'to' => '1999-01-01'], 'Dates cannot be before 1 Jan 2000.'],
]);

test('the tabs keep only what differs from the default', function (array $query, array $kept) {
    expect(periodFor($query)->query())->toBe($kept);
})->with([
    'default' => [['period' => 'last30'], []],
    'a preset' => [['period' => 'month'], ['period' => 'month']],
    'custom with dates' => [['period' => 'custom', 'from' => '2026-05-01', 'to' => '2026-05-31'], ['period' => 'custom', 'from' => '2026-05-01', 'to' => '2026-05-31']],
    'custom with one date' => [['period' => 'custom', 'to' => '2026-05-31'], ['period' => 'custom', 'to' => '2026-05-31']],
    'custom with an invalid range: kept, so the message stays on the next tab' => [['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01'], ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01']],
]);

test('a stock tab ignores the period but keeps it on its tabs and in its toolbar; Reset drops it', function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
    signedInAs('admin');
    $query = ['scope' => 'all', 'period' => 'custom', 'from' => '2026-05-01', 'to' => '2026-05-31'];

    $html = $this->get(route('reports.low-stock', [...$query, 'search' => 'abc']))->assertOk()->getContent();

    expect($html)->toContain('href="'.e(route('reports.inventory', $query)).'"')
        ->toContain('href="'.e(route('reports.expiry', $query)).'"')
        ->toContain('<input type="hidden" name="period" value="custom">')
        ->toContain('<input type="hidden" name="from" value="2026-05-01">')
        ->toContain('<input type="hidden" name="to" value="2026-05-31">')
        // Still "As of today": no Period select and no period in the print header.
        ->toContain('<label class="form-label">Report Date</label><input class="form-control" value="As of today" disabled>')
        ->not->toContain('id="reportPeriod"')
        ->toContain('<span><strong>As of:</strong> 15 Jun 2026</span>')
        ->not->toContain('<strong>Period:</strong>')
        ->toContain('<a class="btn btn-outline-primary" href="'.route('reports.low-stock').'"><i data-lucide="rotate-ccw"');

    // The default period adds nothing: a plain report keeps its plain links and no hidden input.
    expect($this->get(route('reports.low-stock'))->getContent())->toContain('href="'.route('reports.expiry').'"')->not->toContain('type="hidden" name="period"');
});

test('an invalid period on a stock tab changes nothing there', function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);

    $plain = tableRows($this->get(route('reports.inventory'))->getContent());
    $html = $this->get(route('reports.inventory', ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01']))->assertOk()->getContent();

    expect(tableRows($html))->toBe($plain)->not->toBe([])
        ->and($html)->not->toContain('report-validation');
});
