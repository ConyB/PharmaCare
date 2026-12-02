<?php

use App\Models\Branch;
use App\Models\Sale;
use App\Policies\SalePolicy;

test('every role may use the Point of Sale and Sales History; only the Administrator and the Pharmacist see others\' sales', function (string $role, bool $others) {
    [$user] = signedInAs($role);

    expect($user->can('create', Sale::class))->toBeTrue()
        ->and($user->can('viewAny', Sale::class))->toBeTrue()
        ->and($user->can('viewOthersSales', Sale::class))->toBe($others);
})->with([
    'admin' => ['admin', true],
    'pharmacist' => ['pharmacist', true],
    'cashier' => ['cashier', false],
]);

test('view() and limitToVisible() agree for every role, sale owner, branch and organization', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $colleague = userWithRole('cashier', $organization, $branch);
    $sales = [
        'own, this branch' => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $user->id]),
        'colleague, this branch' => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $colleague->id]),
        'colleague, other branch' => Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $other->id]),
        'other organization' => Sale::factory()->create(),
    ];

    $listed = SalePolicy::limitToVisible(Sale::query(), $user, $branch)->pluck('id')->all();

    foreach ($sales as $case => $sale) {
        // The list is the active branch only; view() leaves the branch to SaleBranchGuard.
        $expected = $user->can('view', $sale) && $sale->branch_id === $branch->id;
        expect(in_array($sale->id, $listed, true))->toBe($expected, $case);
    }
    expect($user->can('view', $sales['own, this branch']))->toBeTrue()
        ->and($user->can('view', $sales['colleague, this branch']))->toBe($role !== 'cashier')
        ->and($user->can('view', $sales['other organization']))->toBeFalse();
})->with(['admin', 'pharmacist', 'cashier']);

test('only the Administrator\'s customer view looks across the organization\'s branches', function (string $role, int $expected) {
    [$user, $organization, $branch] = signedInAs($role);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $user->id]);
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id]);
    Sale::factory()->create();

    expect(SalePolicy::limitToVisible(Sale::query(), $user, $branch, organizationWide: true)->count())->toBe($expected);
})->with([
    'admin: both branches' => ['admin', 2],
    'pharmacist: the active branch' => ['pharmacist', 1],
    'cashier: own sales of the active branch' => ['cashier', 1],
]);

test('only the Administrator may cancel, and only a sale of their own organization (L12B)', function (string $role, bool $allowed) {
    [$user, $organization, $branch] = signedInAs($role);
    $own = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $user->id]);
    $foreign = Sale::factory()->create();

    expect($user->can('cancel', $own))->toBe($allowed)
        ->and($user->can('cancel', $foreign))->toBeFalse();
})->with([
    'admin' => ['admin', true],
    'pharmacist' => ['pharmacist', false],
    'cashier' => ['cashier', false],
]);
