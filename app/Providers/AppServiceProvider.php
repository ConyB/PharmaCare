<?php

namespace App\Providers;

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CsvImport\CsvImportModule;
use App\View\Composers\ShellComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One gate per role, for views and policies. The role always comes from the database.
        Gate::define('is-admin', fn (User $user): bool => $user->hasRole(RoleCode::Admin));
        Gate::define('is-pharmacist', fn (User $user): bool => $user->hasRole(RoleCode::Pharmacist));
        Gate::define('is-cashier', fn (User $user): bool => $user->hasRole(RoleCode::Cashier));

        // {branch} in a URL only finds a branch of the signed-in Administrator's own organization:
        // another organization's branch is a 404, never a record the policy has to catch. Branches are
        // Administrator-only, so anyone else is refused here before the lookup tells them anything.
        Route::bind('branch', function (string $value): Branch {
            $user = request()->user();
            abort_unless($user instanceof User && $user->isAdministrator(), 403);

            return Branch::forOrganization($user->organization_id)->findOrFail($value);
        });

        // {category} is bound the same way: only the Administrator writes categories, so anyone else gets 403
        // whether or not the record exists, and another organization's category is a 404.
        Route::bind('category', function (string $value): MedicineCategory {
            $user = request()->user();
            abort_unless($user instanceof User && $user->isAdministrator(), 403);

            return MedicineCategory::forOrganization($user->organization_id)->findOrFail($value);
        });

        // {medicine} only finds a medicine of the signed-in user's own organization (another organization's is a 404).
        // Who may use a route is decided before this runs, by the role middleware (see bootstrap/app.php), so a role
        // without permission gets 403 whether or not the medicine exists.
        Route::bind('medicine', fn (string $value): Medicine => Medicine::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {supplier} only finds a supplier of the signed-in user's own organization (another organization's is a 404).
        // Who may use a route is decided before this runs, by the role middleware (see bootstrap/app.php), so a role
        // without permission gets 403 whether or not the supplier exists.
        Route::bind('supplier', fn (string $value): Supplier => Supplier::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {purchase} only finds a purchase of the signed-in user's own organization (another organization's is a 404).
        // The role middleware runs first (see bootstrap/app.php). The BRANCH is checked by PurchaseController, because an
        // Administrator is told when a purchase belongs to another branch, and everyone else gets a plain 404.
        Route::bind('purchase', fn (string $value): Purchase => Purchase::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {sale} only finds a sale of the signed-in user's own organization (another organization's is a 404). The BRANCH is
        // checked by SaleBranchGuard (another branch's sale is a 404 too) and whose sale it is by SalePolicy::view().
        Route::bind('sale', fn (string $value): Sale => Sale::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {receipt} only finds a receipt of the signed-in user's own organization (another organization's is a 404). Like
        // {sale}: the BRANCH is checked by SaleBranchGuard and the rest by ReceiptPolicy, which asks SalePolicy (L13).
        Route::bind('receipt', fn (string $value): Receipt => Receipt::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {prescription} only finds a prescription of the signed-in user's own organization (another organization's is a
        // 404). The role middleware runs first (the Cashier gets 403 whether or not it exists); the BRANCH is checked by
        // PrescriptionBranchGuard (L14).
        Route::bind('prescription', fn (string $value): Prescription => Prescription::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {customer} only finds a customer of the signed-in user's own organization (another organization's is a 404).
        // Who may use a route is decided before this runs, by the role middleware (see bootstrap/app.php).
        Route::bind('customer', fn (string $value): Customer => Customer::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {user} only finds a user of the signed-in Administrator's own organization (another organization's is a 404).
        // The role middleware runs before this (see bootstrap/app.php), so anyone else gets 403 whether or not the user exists.
        Route::bind('user', fn (string $value): User => User::forOrganization(request()->user()->organization_id)->findOrFail($value));

        // {module} in /imports/{module} is one of the modules registered in config/csv_import.php; anything else is a 404.
        Route::bind('module', function (string $slug): CsvImportModule {
            $class = (config('csv_import.modules') ?? [])[$slug] ?? null;
            abort_unless(is_string($class), 404);

            return app($class);
        });

        View::composer('layouts.app', ShellComposer::class);

        // Every upload checks up to 1,000 rows and every confirm writes them, so both are limited per user.
        RateLimiter::for('csv-import', fn (Request $request): Limit => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('forgot-password', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
    }
}
