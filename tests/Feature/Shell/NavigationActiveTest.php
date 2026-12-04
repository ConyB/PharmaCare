<?php

use App\Http\Controllers\DashboardController;
use App\Support\Navigation;
use Illuminate\Support\Facades\Route;

// Test-only routes stand in for a module that does not exist yet.

function sidebarItemFor(string $route): string
{
    return view('partials.sidebar-item', ['item' => ['route' => $route, 'id' => 'categories', 'label' => 'Categories', 'icon' => 'tags']])->render();
}

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::get('/_test/categories', fn () => sidebarItemFor('categories.index'))->name('categories.index');
        Route::get('/_test/categories/{id}', fn () => sidebarItemFor('categories.index'))->name('categories.show');
        Route::get('/_test/stock', fn () => sidebarItemFor('categories.index'))->name('stock.index');
        Route::get('/_test/dashboard/nested', fn () => app(DashboardController::class)->show(request()))
            ->middleware(['auth', 'active'])->name('dashboard.nested');
    });
    Route::getRoutes()->refreshNameLookups();
});

test('a module item is active on its own page and on its nested pages', function () {
    $this->get('/_test/categories')->assertSee('nav-link-item active', false)->assertSee('aria-current="page"', false);
    $this->get('/_test/categories/5')->assertSee('nav-link-item active', false);
});

test('a module item is not active on another module', function () {
    $this->get('/_test/stock')
        ->assertSee('nav-link-item', false)
        ->assertDontSee('nav-link-item active', false);
});

test('the dashboard stays active on a nested dashboard route inside the real sidebar', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $html = $this->actingAs(userWithRole('admin', $organization, $branch))->get('/_test/dashboard/nested')->assertOk()->getContent();

    expect($html)->toContain('class="nav-link-item active"');
});

test('the Users item is active on the users page', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('admin', $organization, $branch))->get(route('users.index'));

    expect(Navigation::isActive('users.index'))->toBeTrue()
        ->and(Navigation::isActive('branches.index'))->toBeFalse();
});

test('active matching uses the module prefix of the route name', function () {
    $this->get('/_test/categories/5');

    expect(Navigation::isActive('categories.index'))->toBeTrue()
        ->and(Navigation::isActive('stock.index'))->toBeFalse();
});

test('only an index route widens to its module; sibling pages are not highlighted together', function () {
    // A module that does not exist (widgets), so these test routes never shadow a real route name (reports.sales is real
    // since L17B).
    Route::middleware('web')->group(function () {
        Route::get('/_test/widgets/sales', fn () => 'sales')->name('widgets.sales');
        Route::get('/_test/widgets/stock', fn () => 'stock')->name('widgets.stock');
        Route::get('/_test/branches/{id}/x', fn () => 'x')->name('branches.edit');
        Route::get('/_test/branches', fn () => 'i')->name('branches.index');
    });
    Route::getRoutes()->refreshNameLookups();

    $this->get('/_test/widgets/stock');
    expect(Navigation::isActive('widgets.sales'))->toBeFalse()
        ->and(Navigation::isActive('widgets.stock'))->toBeTrue();

    $this->get('/_test/branches/3/x');
    expect(Navigation::isActive('branches.index'))->toBeTrue();
});
