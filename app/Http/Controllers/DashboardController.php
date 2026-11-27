<?php

namespace App\Http\Controllers;

use App\Enums\RoleCode;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * One route, one view per role. The figures arrive with their modules; until
     * then every value is empty.
     */
    public function show(Request $request): View
    {
        $view = match ($request->user()->roleCode()) {
            RoleCode::Admin => 'dashboard.admin',
            RoleCode::Pharmacist => 'dashboard.pharmacist',
            RoleCode::Cashier => 'dashboard.cashier',
        };

        return view($view);
    }
}
