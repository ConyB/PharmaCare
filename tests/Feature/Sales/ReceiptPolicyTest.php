<?php

use App\Models\Branch;
use App\Models\Receipt;
use App\Models\Sale;
use App\Policies\ReceiptPolicy;

test('every role may open the Receipts list', function (string $role) {
    [$user] = signedInAs($role);

    expect($user->can('viewAny', Receipt::class))->toBeTrue();
})->with(['admin', 'pharmacist', 'cashier']);

test('a receipt is visible exactly when its sale is: view() and limitToVisible() agree with SalePolicy', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $colleague = userWithRole('cashier', $organization, $branch);
    $receipts = [
        'own, this branch' => saleWithReceipt($user),
        'colleague, this branch' => saleWithReceipt($user, by: $colleague),
        'own, other branch' => saleWithReceipt($user, ['branch_id' => $other->id]),
        'colleague, other branch' => saleWithReceipt($user, ['branch_id' => $other->id], userWithRole('cashier', $organization, $other)),
        'other organization' => Receipt::factory()->create(),
    ];

    $listed = ReceiptPolicy::limitToVisible(Receipt::query(), $user, $branch)->pluck('id')->all();

    foreach ($receipts as $case => $receipt) {
        // view() follows the sale; the list is the active branch only (view() leaves the branch to SaleBranchGuard).
        expect($user->can('view', $receipt))->toBe($user->can('view', $receipt->sale), $case)
            ->and(in_array($receipt->id, $listed, true))->toBe($user->can('view', $receipt) && $receipt->branch_id === $branch->id, $case);
    }
    expect($user->can('view', $receipts['own, this branch']))->toBeTrue()
        ->and($user->can('view', $receipts['colleague, this branch']))->toBe($role !== 'cashier')
        ->and($user->can('view', $receipts['other organization']))->toBeFalse();
})->with(['admin', 'pharmacist', 'cashier']);

test('the list never shows a receipt whose sale is in another branch, even if the receipt row says this branch', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    // Broken data on purpose: the checkout always copies the sale's branch to its receipt.
    $mismatched = saleWithReceipt($admin, ['branch_id' => $other->id], receiptAttributes: ['branch_id' => $branch->id]);

    expect(ReceiptPolicy::limitToVisible(Receipt::query(), $admin, $branch)->pluck('id')->all())->not->toContain($mismatched->id);
});

test('every role that may see a valid receipt may print it; nobody prints a voided one', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);

    $valid = saleWithReceipt($user);
    $voided = saleWithReceipt($user, ['status' => 'Cancelled']);
    $someoneElses = saleWithReceipt($user, by: userWithRole('cashier', $organization, $branch));

    expect($voided->isVoided())->toBeTrue()
        ->and($user->can('print', $valid))->toBeTrue()
        ->and($user->can('print', $voided))->toBeFalse()
        ->and($user->can('print', $someoneElses))->toBe($role !== 'cashier')
        ->and($user->can('print', Receipt::factory()->create()))->toBeFalse();
})->with(['admin', 'pharmacist', 'cashier']);

test('a receipt whose sale is Cancelled is never printed, even if the receipt was not voided (broken data)', function () {
    [$admin] = signedInAs('admin');
    $receipt = saleWithReceipt($admin, ['status' => 'Cancelled'], receiptAttributes: ['voided_at' => null]);

    expect($receipt->isVoided())->toBeFalse()
        ->and($receipt->sale->status->value)->toBe('Cancelled')
        ->and($admin->can('view', $receipt))->toBeTrue()
        ->and($admin->can('print', $receipt))->toBeFalse();
});

test('a receipt whose sale belongs to another organization is never visible', function () {
    [$admin] = signedInAs('admin');
    $foreignSale = Sale::factory()->create();
    // Broken data on purpose: the receipt row claims the admin's organization.
    $receipt = Receipt::factory()->create(['sale_id' => $foreignSale->id, 'organization_id' => $admin->organization_id]);

    expect($admin->can('view', $receipt))->toBeFalse()->and($admin->can('print', $receipt))->toBeFalse();
});
