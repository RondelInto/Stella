<?php

namespace App\Http\Controllers;

use App\Models\AnalysisRun;
use App\Models\ImportedPosSale;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Location;
use App\Models\ProductionRecord;
use App\Models\Role;
use App\Models\SalesImportBatch;
use App\Models\SopRecord;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\View\View;

/**
 * "Problems & Solutions" (decision OQ7): each problem in Chapter 1 (Statement of the Problem)
 * with the System Objective that answers it and the features that address it.
 * Problem titles and objectives are quoted from the team's Chapter 1-3 paper; the numbers are
 * live counts from the database, so the page shows the features are actually in use.
 */
class SystemOverviewController extends Controller
{
    public function __invoke(): View
    {
        $problems = [
            [
                'title' => 'Difficulty in Tracing Inventory Movements and Stock Discrepancies',
                'summary' => 'When recorded quantities do not match the physical stock, finding where the difference started means checking records from several locations, across about 1,000 to 1,200 items.',
                'objective' => 'To provide centralized inventory monitoring and transaction tracking features that improve inventory traceability across all branches and the central commissary.',
                'features' => [
                    ['route' => 'stock-levels.index', 'icon' => 'bar-chart-steps', 'name' => 'Stock Levels per Location',
                        'does' => 'Shows stock on hand at the commissary and every branch, with low-stock warnings using each location\'s own reorder level.',
                        'evidence' => number_format(InventoryItem::active()->count()).' active items · '.Location::active()->count().' locations'],
                    ['route' => 'inventory-transactions.index', 'icon' => 'clock-history', 'name' => 'Stock Movements (audit trail)',
                        'does' => 'Every receipt, issue, transfer, production use, damage and count adjustment is recorded with who, when and where. Stock updates automatically, can never go below zero, and records cannot be edited or deleted.',
                        'evidence' => number_format(InventoryTransaction::count()).' movements recorded'],
                    ['route' => 'stock-transfers.index', 'icon' => 'truck', 'name' => 'Stock Transfers',
                        'does' => 'Commissary to branch: prepared, released and received in the system. Differences between sent and received quantities need a reason.',
                        'evidence' => number_format(StockTransfer::count()).' transfers'],
                    ['route' => 'stock-counts.index', 'icon' => 'clipboard-check', 'name' => 'Stock Counts',
                        'does' => 'Closing counts are entered without seeing the system quantity (blind count). The system calculates the difference and corrects the stock, keeping the difference on record.',
                        'evidence' => number_format(StockCount::where('status', StockCount::STATUS_COMPLETED)->count()).' completed counts'],
                    ['route' => 'reports.discrepancies', 'icon' => 'exclamation-triangle', 'name' => 'Stock Discrepancy Report',
                        'does' => 'Lists every count and transfer difference by location, so management sees where and when stock went missing.',
                        'evidence' => null],
                ],
            ],
            [
                'title' => 'Challenges in Estimating Food Production Quantities',
                'summary' => 'The commissary uses the previous day\'s unsold products as a reference. Producing too much leaves excess products; producing too little causes shortages.',
                'objective' => 'To provide food production planning and sales analysis features that support production quantity estimation and product performance evaluation.',
                'features' => [
                    ['route' => 'production.planning', 'icon' => 'clipboard-data', 'name' => 'Production Planning',
                        'does' => 'Shows the remaining stock of each finished product from previous operations, beside the forecast, before the commissary decides how much to prepare.',
                        'evidence' => null],
                    ['route' => 'production.index', 'icon' => 'fire', 'name' => 'Production Records',
                        'does' => 'The commissary records each batch produced. Ingredients used are deducted and the finished products are added to stock automatically.',
                        'evidence' => number_format(ProductionRecord::where('status', ProductionRecord::STATUS_COMPLETED)->count()).' batches recorded'],
                    ['route' => 'sales-imports.index', 'icon' => 'file-earmark-arrow-up', 'name' => 'POS Sales Import',
                        'does' => 'Historical sales exported from each location\'s existing POS are imported (the POS itself is never changed). The original rows are kept unchanged.',
                        'evidence' => number_format(ImportedPosSale::count()).' sale lines in '.SalesImportBatch::where('status', 'completed')->count().' imports'],
                    ['route' => 'analysis.index', 'icon' => 'graph-up-arrow', 'name' => 'Sales Analysis and Forecasting',
                        'does' => 'K-means clustering groups products into high, medium and low performers; linear regression forecasts daily demand per product and branch.',
                        'evidence' => number_format(AnalysisRun::count()).' analysis runs'],
                    ['route' => 'reports.sales-frequency', 'icon' => 'graph-up', 'name' => 'Profitability and Sales Frequency Reports',
                        'does' => 'Which products sell most often and which earn the most, for production and menu decisions.',
                        'evidence' => null],
                ],
            ],
            [
                'title' => 'Inconsistency in Work Procedures During Staff Transitions',
                'summary' => 'When responsibilities move to an employee who was not properly trained, recording errors can happen and tasks are not done the same way.',
                'objective' => 'To provide digital standard operating procedures and employee role management features that promote consistency in daily business operations.',
                'features' => [
                    ['route' => 'sops.index', 'icon' => 'journal-text', 'name' => 'Standard Operating Procedures',
                        'does' => 'Management writes procedures and assigns them to roles. Each employee sees only the procedures for their role; every change keeps the earlier version.',
                        'evidence' => number_format(SopRecord::count()).' procedures'],
                    ['route' => 'users.index', 'icon' => 'people', 'name' => 'Employee and Role Management',
                        'does' => 'Each account has a role and a location. Moving a task to another person is a role change, and the new person immediately sees that role\'s procedures and screens.',
                        'evidence' => number_format(User::where('account_status', 'active')->count()).' active accounts · '.Role::count().' roles'],
                    ['route' => 'dashboard', 'icon' => 'shield-lock', 'name' => 'Role-Based Access',
                        'does' => 'Every action is checked on the server against the user\'s role and location, so staff can only do the tasks assigned to them.',
                        'evidence' => null],
                ],
            ],
        ];

        $reporting = [
            'objective' => 'To provide centralized reporting features that help management monitor and evaluate branch and commissary operations.',
            'features' => [
                ['route' => 'reports.index', 'icon' => 'file-earmark-bar-graph', 'name' => 'Reports',
                    'does' => 'Inventory movement, stock discrepancies, production, transfers, profitability and sales frequency, printable and downloadable as CSV.'],
                ['route' => 'dashboard', 'icon' => 'speedometer2', 'name' => 'Dashboard KPIs and Charts',
                    'does' => 'Count accuracy, stock losses, transfer shortages, delivery time, low stock, production output and sales, per location and period.'],
            ],
        ];

        return view('system-overview', compact('problems', 'reporting'));
    }
}
