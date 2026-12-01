<?php

use App\Models\Branch;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

test('lockAllOf locks and returns only the organizations own branches, in id order', function () {
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'code' => 'AAA']);
    Branch::factory()->create();

    $branches = Branch::lockAllOf($organization);

    expect($branches->pluck('id')->all())->toBe([$main->id, $second->id])
        ->and(Branch::lockAllOf($organization->id)->count())->toBe(2);
});

test('the lock statement is forced through the organization and code index, so every transaction locks in the same order', function () {
    $organization = Organization::factory()->create();
    Branch::factory()->count(3)->create(['organization_id' => $organization->id]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    Branch::lockAllOf($organization);
    $query = DB::getQueryLog()[0];
    DB::disableQueryLog();

    expect($query['query'])->toContain('force index (branches_organization_id_code_unique)')->toEndWith('for update');

    // The plan the server really uses: that index, never a scan of the primary key (which locks other organizations' rows too).
    $plan = DB::selectOne('explain '.$query['query'], $query['bindings']);

    expect($plan->key)->toBe('branches_organization_id_code_unique');
});
