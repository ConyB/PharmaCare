<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ComponentPreviewController;
use App\Http\Controllers\CsvImportController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PrescriptionController;
use App\Http\Controllers\PrescriptionDispensingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseReceivingController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleCancellationController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Guests go to the sign-in page, signed-in users to their dashboard.
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:forgot-password')
        ->name('password.email');
});

// The pharmacy logo (L19, plan D28): outside the auth group because the sign-in page shows it, and outside no-store so a
// browser may keep it (its address changes whenever the logo is replaced). The controller decides whose logo and serves
// only the current file name. It does not clash with the framework's own /storage/{path} route of the `local` disk.
Route::get('/branding/logo/{file}', BrandingLogoController::class)->name('branding.logo');

Route::middleware(['auth', 'active', 'no-store'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');

    Route::post('/branch-context', [BranchSwitchController::class, 'update'])
        ->middleware('role:ADMIN')
        ->name('branch-context.update');

    // Branch management. Administrator only (middleware here, policy in the controller). There is no delete
    // and no details page: Details is a modal filled from the list, and status has its own two actions.
    Route::middleware('role:ADMIN')->controller(BranchController::class)->group(function () {
        Route::get('/branches', 'index')->name('branches.index');
        Route::post('/branches', 'store')->name('branches.store');
        Route::put('/branches/{branch}', 'update')->whereNumber('branch')->name('branches.update');
        Route::patch('/branches/{branch}/activate', 'activate')->whereNumber('branch')->name('branches.activate');
        Route::patch('/branches/{branch}/deactivate', 'deactivate')->whereNumber('branch')->name('branches.deactivate');
    });

    // Medicine categories. The Pharmacist may look (index only); everything that writes is Administrator only.
    // There is no delete and no details or edit page: Details, Add and Edit are modals on the list.
    // The Cashier has no Categories page (ROLE_PERMISSION_MATRIX.md section 8).
    Route::get('/categories', [CategoryController::class, 'index'])->middleware('role:ADMIN,PHARMACIST')->name('categories.index');
    Route::middleware('role:ADMIN')->controller(CategoryController::class)->group(function () {
        Route::post('/categories', 'store')->name('categories.store');
        Route::put('/categories/{category}', 'update')->whereNumber('category')->name('categories.update');
        Route::patch('/categories/{category}/activate', 'activate')->whereNumber('category')->name('categories.activate');
        Route::patch('/categories/{category}/deactivate', 'deactivate')->whereNumber('category')->name('categories.deactivate');
    });

    // Medicines: full pages. Everyone may look; the Administrator and the Pharmacist add and edit; only the Administrator
    // activates and deactivates. The role middleware answers 403 before the {medicine} lookup (bootstrap/app.php), the
    // policy checks again. There is no delete route.
    Route::controller(MedicineController::class)->group(function () {
        Route::get('/medicines', 'index')->name('medicines.index');

        Route::middleware('role:ADMIN,PHARMACIST')->group(function () {
            Route::get('/medicines/create', 'create')->name('medicines.create');
            Route::post('/medicines', 'store')->name('medicines.store');
            Route::get('/medicines/{medicine}/edit', 'edit')->whereNumber('medicine')->name('medicines.edit');
            Route::put('/medicines/{medicine}', 'update')->whereNumber('medicine')->name('medicines.update');
        });

        Route::get('/medicines/{medicine}', 'show')->whereNumber('medicine')->name('medicines.show');

        Route::middleware('role:ADMIN')->group(function () {
            Route::patch('/medicines/{medicine}/activate', 'activate')->whereNumber('medicine')->name('medicines.activate');
            Route::patch('/medicines/{medicine}/deactivate', 'deactivate')->whereNumber('medicine')->name('medicines.deactivate');
        });
    });

    // Current Stock and Stock Details (L11A): read-only, every role, the ACTIVE branch only (the policy in the controller;
    // every query is scoped to the active branch by App\Support\CurrentStock). {medicine} is the organization-scoped
    // binding (another organization's medicine is a 404). Nothing here writes stock.
    Route::controller(StockController::class)->group(function () {
        Route::get('/stock', 'index')->name('stock.index');
        Route::get('/stock/{medicine}', 'show')->whereNumber('medicine')->name('stock.show');
    });

    // Adjust / Write Off and Record Opening Stock from Stock Details (L11B, plans D18 and D19): the Administrator only. The role middleware answers
    // 403 before the {medicine} lookup; the policy checks again. The branch is always the ACTIVE branch, the batch is
    // checked by StockAdjustmentService on its locked row. There is no edit, reversal or delete of a movement.
    Route::middleware('role:ADMIN')->controller(StockAdjustmentController::class)->group(function () {
        Route::post('/stock/{medicine}/adjustments', 'store')->whereNumber('medicine')->name('stock.adjustments.store');
        Route::post('/stock/{medicine}/opening-stock', 'storeOpeningStock')->whereNumber('medicine')->name('stock.opening-stock.store');
    });

    // Stock Movements (L11A): the read-only ledger of the ACTIVE branch for the Administrator and the Pharmacist. The
    // Cashier gets 403 from the role middleware before anything is read. There is no movement route at all: the detail
    // modals are rendered on the page, and nothing edits or deletes a movement.
    Route::get('/stock-movements', [StockMovementController::class, 'index'])->middleware('role:ADMIN,PHARMACIST')->name('stock-movements.index');

    // Alerts (L15): read-only, every role (no role middleware, as /stock), the ACTIVE branch only (App\Support\CurrentStock).
    // Nothing is looked up by id and nothing is written: there are no alert records.
    Route::controller(AlertController::class)->prefix('alerts')->name('alerts.')->group(function () {
        Route::get('/low-stock', 'lowStock')->name('low-stock');
        Route::get('/expiry', 'expiry')->name('expiry');
    });

    // Reports (L17A and L17B, plan D26): read-only GET pages for the Administrator and the Pharmacist. The Cashier has no
    // Reports page at all: the role middleware answers 403 before anything is read. One route per tab, the filters, the
    // report scope and the period in the query string; nothing is looked up by id and nothing is written.
    // L17C: one CSV export per report tab (not the Overview), reading the same query string as its page; streamed, never
    // stored.
    Route::middleware('role:ADMIN,PHARMACIST')->controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/sales', 'sales')->name('sales');
        Route::get('/sales/export', 'salesExport')->name('sales.export');
        Route::get('/inventory', 'inventory')->name('inventory');
        Route::get('/inventory/export', 'inventoryExport')->name('inventory.export');
        Route::get('/purchases', 'purchases')->name('purchases');
        Route::get('/purchases/export', 'purchasesExport')->name('purchases.export');
        Route::get('/low-stock', 'lowStock')->name('low-stock');
        Route::get('/low-stock/export', 'lowStockExport')->name('low-stock.export');
        Route::get('/expiry', 'expiry')->name('expiry');
        Route::get('/expiry/export', 'expiryExport')->name('expiry.export');
        Route::get('/movements', 'movements')->name('movements');
        Route::get('/movements/export', 'movementsExport')->name('movements.export');
    });

    // Suppliers. The Pharmacist may look (index only); everything that writes is Administrator only. There is no delete
    // and no details, create or edit page: Details, Add and Edit are modals on the list. The Cashier has no Suppliers
    // page (ROLE_PERMISSION_MATRIX.md section 13). The role middleware answers before the {supplier} lookup.
    Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('role:ADMIN,PHARMACIST')->name('suppliers.index');
    Route::middleware('role:ADMIN')->controller(SupplierController::class)->group(function () {
        Route::post('/suppliers', 'store')->name('suppliers.store');
        Route::put('/suppliers/{supplier}', 'update')->whereNumber('supplier')->name('suppliers.update');
        Route::patch('/suppliers/{supplier}/activate', 'activate')->whereNumber('supplier')->name('suppliers.activate');
        Route::patch('/suppliers/{supplier}/deactivate', 'deactivate')->whereNumber('supplier')->name('suppliers.deactivate');
    });

    // Purchases: full pages in the ACTIVE branch. The Administrator and the Pharmacist list and open them; only the
    // Administrator creates, edits and cancels a Draft. The Cashier has no Purchases page. The role middleware answers
    // 403 before the {purchase} lookup (bootstrap/app.php). /purchases/create is declared after /purchases/{purchase}; it still works because {purchase} has whereNumber, so "create" never matches it. There is no delete,
    // no CSV import and no print view.
    Route::controller(PurchaseController::class)->group(function () {
        Route::middleware('role:ADMIN,PHARMACIST')->group(function () {
            Route::get('/purchases', 'index')->name('purchases.index');
            Route::get('/purchases/{purchase}', 'show')->whereNumber('purchase')->name('purchases.show');
        });

        Route::middleware('role:ADMIN')->group(function () {
            Route::get('/purchases/create', 'create')->name('purchases.create');
            Route::post('/purchases', 'store')->name('purchases.store');
            Route::get('/purchases/{purchase}/edit', 'edit')->whereNumber('purchase')->name('purchases.edit');
            Route::put('/purchases/{purchase}', 'update')->whereNumber('purchase')->name('purchases.update');
            Route::patch('/purchases/{purchase}/cancel', 'cancel')->whereNumber('purchase')->name('purchases.cancel');
        });
    });

    // Receive Stock (L10): a full page. The Administrator and the Pharmacist receive a Draft of the active branch; the
    // Cashier gets 403 before the {purchase} lookup. The branch and the Draft state are checked by the controller and
    // again by PurchaseService on locked rows. There is no edit or delete of a batch or a movement.
    Route::middleware('role:ADMIN,PHARMACIST')->controller(PurchaseReceivingController::class)->group(function () {
        Route::get('/purchases/{purchase}/receive', 'create')->whereNumber('purchase')->name('purchases.receive');
        Route::post('/purchases/{purchase}/receive', 'store')->whereNumber('purchase')->name('purchases.receive.store');
    });

    // Point of Sale (L12, plan D20): a full page in the ACTIVE branch for all three roles (the policy decides; there is no
    // role middleware, as for /stock). Complete Sale posts one normal form to the same URL and is answered with a
    // redirect. Every rule is checked again by SaleCheckoutService on locked rows. There is no JSON endpoint.
    Route::controller(PosController::class)->group(function () {
        Route::get('/pos', 'index')->name('pos.index');
        Route::post('/pos', 'checkout')->name('pos.checkout');
    });

    // Sales History and Sale Details (L12, plan D20): read-only, in the ACTIVE branch, for all three roles; the Cashier
    // sees only their own sales (SalePolicy). {sale} is the organization-scoped binding (another organization's sale is a
    // 404); another branch's sale is a 404 too (SaleBranchGuard). There is no edit or delete route.
    Route::controller(SaleController::class)->group(function () {
        Route::get('/sales', 'index')->name('sales.index');
        Route::get('/sales/{sale}', 'show')->whereNumber('sale')->name('sales.show');
    });

    // Cancel Sale (L12B, plan D21): the Administrator only. The role middleware answers 403 before the {sale} lookup; the
    // Form Request checks SalePolicy::cancel and the branch (SaleBranchGuard); SaleCancellationService checks the status,
    // the same Kampala day and the batches on locked rows. A cancellation is never an edit or a delete.
    Route::patch('/sales/{sale}/cancel', [SaleCancellationController::class, 'store'])
        ->middleware('role:ADMIN')->whereNumber('sale')->name('sales.cancel');

    // Receipts (L13, plan D22): read-only GET pages in the ACTIVE branch for all three roles (no role middleware, as for
    // /sales). A receipt is visible exactly when its sale is (ReceiptPolicy asks SalePolicy: the Cashier's own sales only).
    // {receipt} is the organization-scoped binding; another branch's receipt is a 404 (SaleBranchGuard). Nothing here
    // writes: there is no POST, PUT, PATCH or DELETE route for a receipt.
    Route::controller(ReceiptController::class)->group(function () {
        Route::get('/receipts', 'index')->name('receipts.index');
        Route::get('/receipts/{receipt}', 'show')->whereNumber('receipt')->name('receipts.show');
        Route::get('/receipts/{receipt}/print', 'print')->whereNumber('receipt')->name('receipts.print');
    });

    // Prescriptions (L14, plan D23): full pages in the ACTIVE branch for the Administrator and the Pharmacist. The Cashier
    // has no prescription access at all: the role middleware answers 403 before the {prescription} lookup
    // (bootstrap/app.php). Another branch's prescription is a 404 (PrescriptionBranchGuard). There is no delete route:
    // a prescription is cancelled, never deleted. Recording, editing, processing and cancelling never touch stock.
    Route::middleware('role:ADMIN,PHARMACIST')->controller(PrescriptionController::class)->group(function () {
        Route::get('/prescriptions', 'index')->name('prescriptions.index');
        Route::get('/prescriptions/create', 'create')->name('prescriptions.create');
        Route::post('/prescriptions', 'store')->name('prescriptions.store');
        Route::get('/prescriptions/{prescription}', 'show')->whereNumber('prescription')->name('prescriptions.show');
        Route::get('/prescriptions/{prescription}/edit', 'edit')->whereNumber('prescription')->name('prescriptions.edit');
        Route::put('/prescriptions/{prescription}', 'update')->whereNumber('prescription')->name('prescriptions.update');
        Route::patch('/prescriptions/{prescription}/process', 'process')->whereNumber('prescription')->name('prescriptions.process');
        Route::patch('/prescriptions/{prescription}/cancel', 'cancel')->whereNumber('prescription')->name('prescriptions.cancel');
    });

    // Dispensing is a sale: Complete Sale goes through SaleCheckoutService (the Point of Sale's checkout) and ends on the
    // receipt. Same middleware as the routes above.
    Route::middleware('role:ADMIN,PHARMACIST')->controller(PrescriptionDispensingController::class)->group(function () {
        Route::get('/prescriptions/{prescription}/dispense', 'create')->whereNumber('prescription')->name('prescriptions.dispense');
        Route::post('/prescriptions/{prescription}/dispense', 'store')->whereNumber('prescription')->name('prescriptions.dispense.store');
    });

    // Customers: full pages. All three roles may look, add and edit (the Cashier too); only the Administrator activates
    // and deactivates. The role middleware answers 403 before the {customer} lookup (bootstrap/app.php), the policy
    // checks again. /customers/create comes before {customer}. There is no delete route.
    Route::controller(CustomerController::class)->group(function () {
        Route::get('/customers', 'index')->name('customers.index');
        Route::get('/customers/create', 'create')->name('customers.create');
        Route::post('/customers', 'store')->name('customers.store');
        Route::get('/customers/{customer}/edit', 'edit')->whereNumber('customer')->name('customers.edit');
        Route::put('/customers/{customer}', 'update')->whereNumber('customer')->name('customers.update');
        Route::get('/customers/{customer}', 'show')->whereNumber('customer')->name('customers.show');

        Route::middleware('role:ADMIN')->group(function () {
            Route::patch('/customers/{customer}/activate', 'activate')->whereNumber('customer')->name('customers.activate');
            Route::patch('/customers/{customer}/deactivate', 'deactivate')->whereNumber('customer')->name('customers.deactivate');
        });
    });

    // Users & Staff. Administrator only (middleware here, policy in the controller). There is no delete, no create or
    // details page and no CSV import: Details, Add and Edit are modals on the list, and status has its own two actions.
    // The role middleware answers 403 before the {user} lookup (bootstrap/app.php).
    Route::middleware('role:ADMIN')->controller(UserController::class)->group(function () {
        Route::get('/users', 'index')->name('users.index');
        Route::post('/users', 'store')->name('users.store');
        Route::put('/users/{user}', 'update')->whereNumber('user')->name('users.update');
        Route::patch('/users/{user}/activate', 'activate')->whereNumber('user')->name('users.activate');
        Route::patch('/users/{user}/deactivate', 'deactivate')->whereNumber('user')->name('users.deactivate');
    });

    // My Profile (L18, plan D27): all three roles, no role middleware. There is no {user} in any address on purpose: the
    // page always means the signed-in user, so no one can reach another user's profile by changing a number.
    Route::controller(ProfileController::class)->group(function () {
        Route::get('/profile', 'edit')->name('profile.edit');
        Route::put('/profile', 'update')->name('profile.update');
        Route::put('/profile/password', 'updatePassword')->name('profile.password.update');
    });

    // System Settings (L19, plan D28): the Administrator only. role:ADMIN runs before anything is read, so the Pharmacist
    // and the Cashier get 403 on every route. No id in any address: the settings are always the signed-in
    // Administrator's organization's. Four frozen forms, each with its own route; every save redirects to /settings.
    Route::middleware('role:ADMIN')->controller(SystemSettingController::class)->prefix('settings')->name('settings.')->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/profile', 'updateProfile')->name('profile.update');
        Route::put('/receipt', 'updateReceipt')->name('receipt.update');
        Route::put('/inventory', 'updateInventory')->name('inventory.update');
        // A real POST, not a spoofed PUT: when an upload is larger than post_max_size PHP drops the whole body, _method
        // included, and bootstrap/app.php recognises the request by exactly this method and path.
        Route::post('/logo', 'updateLogo')->name('logo.update');
        Route::delete('/logo', 'destroyLogo')->name('logo.destroy');
    });

    // The shared CSV import for the modules listed in config/csv_import.php (never batches, stock, purchases,
    // sales, prescriptions, users or branches). The module's own Add permission is checked in the controller.
    Route::controller(CsvImportController::class)->prefix('imports/{module}')->name('imports.')->group(function () {
        Route::get('/template', 'template')->name('template');
        Route::middleware('throttle:csv-import')->group(function () {
            Route::post('/', 'upload')->name('upload');
            Route::post('/confirm', 'confirm')->name('confirm');
        });
    });
});

// Developer-only component preview and its demo forms (local and testing). They validate and
// flash a toast but never write a record. The middleware also answers 404 anywhere else.
if (app()->environment(['local', 'testing'])) {
    Route::middleware(['preview-env', 'auth', 'active', 'no-store', 'role:ADMIN'])
        ->prefix('_preview')
        ->name('preview.')
        ->group(function () {
            Route::get('/components', [ComponentPreviewController::class, 'show'])->name('components');
            Route::post('/components', [ComponentPreviewController::class, 'store'])->name('store');
            Route::put('/components/{item}', [ComponentPreviewController::class, 'update'])->whereNumber('item')->name('update');
            Route::patch('/components/{item}/status', [ComponentPreviewController::class, 'toggle'])->whereNumber('item')->name('toggle');
        });
}
