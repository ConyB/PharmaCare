<?php

use App\Models\Branch;

// The frozen profile.js render(): hero, Personal information and Role & access, filled from the signed-in user.

test('the hero shows the initials, the name, the role with the access line and the Active badge', function (string $role, string $line) {
    [$organization, $main] = organizationWithMainBranch('Kampala Road Branch');
    $user = userWithRole($role, $organization, $main, ['name' => 'Sam Okello Tester']);

    $html = $this->actingAs($user)->get(route('profile.edit'))->getContent();

    expect($html)->toContain('<span class="profile-avatar" aria-hidden="true">SO</span>')
        ->toContain('<h2>Sam Okello Tester</h2><p>'.$line.'</p>')
        ->toContain('<span class="badge-status success profile-status">Active</span>');
})->with([
    'admin' => ['admin', 'Administrator <span aria-hidden="true">•</span> Organization-wide access'],
    'pharmacist' => ['pharmacist', 'Pharmacist <span aria-hidden="true">•</span> Kampala Road Branch'],
    'cashier' => ['cashier', 'Cashier <span aria-hidden="true">•</span> Kampala Road Branch'],
]);

function accessFields(string $html): array
{
    preg_match_all('#<div class="profile-readonly-field">.*?<span>(.*?)</span><strong>(.*?)</strong>#', $html, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match): array => [$match[1], $match[2]], $matches);
}

test('Role & access for staff shows the role, the assigned branch and the status, read only', function (string $role, string $roleName) {
    [$organization, $main] = organizationWithMainBranch('Kampala Road Branch');

    $html = $this->actingAs(userWithRole($role, $organization, $main))->get(route('profile.edit'))->getContent();

    expect(accessFields($html))->toBe([['Role', $roleName], ['Assigned Branch', 'Kampala Road Branch'], ['Account Status', 'Active']])
        ->and($html)->toContain('<h2 id="profileAccessTitle">Role &amp; access</h2><p>Managed by your administrator.</p>')
        ->toContain('Role, branch assignment, and account status can only be changed through Users &amp; Staff administration.')
        ->not->toContain('Access Scope')->not->toContain('Current Operational Branch');
})->with([['pharmacist', 'Pharmacist'], ['cashier', 'Cashier']]);

test('Role & access for the Administrator shows Organization-wide and the branch they are working in, after a switch too', function () {
    [$admin, $organization] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Street Branch']);

    expect(accessFields($this->get(route('profile.edit'))->getContent()))
        ->toBe([['Role', 'Administrator'], ['Access Scope', 'Organization-wide'], ['Current Operational Branch', 'Main Branch'], ['Account Status', 'Active']]);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id])->assertRedirect();

    expect(accessFields($this->get(route('profile.edit'))->getContent())[2])->toBe(['Current Operational Branch', 'Second Street Branch']);
});

test('the Personal information form has the frozen fields, labels, limits and help text, filled with the saved values', function () {
    [$organization, $main] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $main, ['name' => 'Ann Cashier', 'email' => 'ann@example.test', 'phone' => '0700 111 222', 'username' => 'ann.c']);

    $html = $this->actingAs($user)->get(route('profile.edit'))->getContent();

    expect($html)->toContain('<h1 id="profileTitle">My Profile</h1>')
        ->toContain('<p>Manage your personal information and account security.</p>')
        ->toContain('<li class="breadcrumb-item active" aria-current="page">My Profile</li>')
        ->toContain('<h2 id="profileInfoTitle">Personal information</h2><p>Keep your contact and sign-in details up to date.</p>')
        ->toContain('<form id="profileInformationForm" method="POST" action="'.route('profile.update').'" novalidate data-once>')
        ->toContain('name="_method" value="PUT"')
        ->toContain('<input type="hidden" name="_page_form" value="profile">')
        ->toMatch('#<label class="form-label" for="profileName">Full name <span class="required-mark">\*</span></label><input class="form-control\s*" id="profileName" name="name"\s+maxlength="150"\s+required\s+value="Ann Cashier" autocomplete="name">#')
        ->toMatch('#<label class="form-label" for="profileEmail">Email <span class="required-mark">\*</span></label><input class="form-control\s*" id="profileEmail" name="email"\s+type="email"\s+maxlength="150"\s+required\s+value="ann@example.test" autocomplete="email">#')
        ->toMatch('#<label class="form-label" for="profilePhone">Phone</label><input class="form-control\s*" id="profilePhone" name="phone"\s+maxlength="30"\s+value="0700 111 222" autocomplete="tel">#')
        ->toMatch('#<label class="form-label" for="profileUsername">Username</label><input class="form-control\s*" id="profileUsername" name="username"\s+maxlength="100"\s+value="ann.c" autocomplete="username"><div class="form-text">Used to sign in when provided.</div>#')
        ->toContain('<i data-lucide="save" aria-hidden="true"></i>Save Changes</button>');
});

test('there is no profile image control (deferred to L19)', function () {
    signedInAs('pharmacist');

    $html = $this->get(route('profile.edit'))->getContent();

    expect($html)->not->toContain('type="file"')->not->toContain('profile_image')->not->toContain('enctype=');
});

test('the page loads its own script and never the frozen mock-data profile.js', function () {
    signedInAs('cashier');

    $html = $this->get(route('profile.edit'))->getContent();

    expect($html)->toContain(asset('assets/js/profile-page.js'))->toContain(asset('assets/css/profile.css'))
        ->not->toContain('assets/js/profile.js');
});

test('every value is escaped', function () {
    [$organization] = organizationWithMainBranch();
    $branch = Branch::factory()->create(['organization_id' => $organization->id, 'name' => "O'Brien <b>Branch</b>"]);
    $user = userWithRole('cashier', $organization, $branch, ['name' => "Pat O'Neil <script>alert('x')</script>"]);

    $html = $this->actingAs($user)->get(route('profile.edit'))->getContent();

    expect($html)->not->toContain("<script>alert('x')</script>")->not->toContain('<b>Branch</b>')
        ->toContain('&lt;script&gt;')->toContain('&lt;b&gt;Branch&lt;/b&gt;');
});
