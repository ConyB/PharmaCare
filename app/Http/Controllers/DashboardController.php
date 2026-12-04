<?php

namespace App\Http\Controllers;

use App\Enums\RoleCode;
use App\Support\DashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One route, one view per role (L16, plan D25). The controller only picks the role's view and hands it the values that
 * view shows; every figure and table comes from App\Support\DashboardData, which is read-only. Each role runs only the
 * queries of its own dashboard.
 */
class DashboardController extends Controller
{
    public function show(Request $request): View
    {
        $data = DashboardData::forRequest($request);

        return match ($request->user()->roleCode()) {
            RoleCode::Admin => view('dashboard.admin', [
                'today' => $data->stock->today,
                'warningDays' => $data->stock->warningDays,
                'summary' => $data->stockSummary(),
                'activeMedicines' => $data->activeMedicines(),
                'todaysSales' => $data->todaysSales(),
                'recentSales' => $data->recentSales(),
                'recentPurchases' => $data->recentReceivedPurchases(),
                'topSelling' => $data->topSellingMedicines(),
            ]),
            RoleCode::Pharmacist => view('dashboard.pharmacist', [
                'today' => $data->stock->today,
                'warningDays' => $data->stock->warningDays,
                'stock' => $data->stock,
                'summary' => $data->stockSummary(),
                'activeMedicines' => $data->activeMedicines(),
                'openPrescriptionCount' => $data->openPrescriptionCount(),
                'todaysSales' => $data->todaysSales(),
                'expiryAlerts' => $data->expiryAlertRows(),
                'openPrescriptions' => $data->openPrescriptions(),
                'lowStock' => $data->lowStockRows(),
                'recentReceiving' => $data->recentReceivedPurchases(),
            ]),
            // The Cashier never sees purchase, supplier, cost or prescription data: none of those queries run here.
            RoleCode::Cashier => view('dashboard.cashier', [
                'today' => $data->stock->today,
                'summary' => $data->stockSummary(),
                'todaysSales' => $data->todaysSales(),
                'receiptsToday' => $data->receiptsIssuedToday(),
                'recentSales' => $data->recentSales(),
                'recentReceipts' => $data->recentReceipts(),
            ]),
        };
    }
}
