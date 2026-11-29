<?php

use App\Models\Medicine;

test('guests are sent to the sign-in page on the medicine routes', function () {
    $medicine = Medicine::factory()->create();

    $this->get(route('medicines.index'))->assertRedirect(route('login'));
    $this->get(route('medicines.show', $medicine))->assertRedirect(route('login'));
});

test('every role may open the list and the details', function (string $role) {
    [, $organization] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Visible Medicine']);

    $this->get(route('medicines.index'))->assertOk()->assertSee('Visible Medicine')->assertSee('Medicines | ', false);
    $this->get(route('medicines.show', $medicine))->assertOk()->assertSee('Visible Medicine');
})->with(['admin', 'pharmacist', 'cashier']);

test('another organizations medicine is a 404 for every role, and never shown in the list', function (string $role) {
    signedInAs($role);
    $foreign = Medicine::factory()->create(['name' => 'Foreign Medicine']);

    $this->get(route('medicines.show', $foreign))->assertNotFound();
    $this->get(route('medicines.index'))->assertOk()->assertDontSee('Foreign Medicine');
})->with(['admin', 'pharmacist', 'cashier']);

test('a missing medicine is a 404 and carries the no-store header', function () {
    signedInAs('admin');

    $response = $this->get('/medicines/999999')->assertNotFound();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the sidebar item Medicines is a link for every role', function (string $role) {
    [, $organization] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('medicines.show', $medicine))
        ->assertSee('href="'.route('medicines.index').'"', false)
        ->assertDontSee('data-unavailable="Medicines"', false);
})->with(['admin', 'pharmacist', 'cashier']);
