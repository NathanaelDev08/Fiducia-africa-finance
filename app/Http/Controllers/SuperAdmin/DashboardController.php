<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyUsageService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(CompanyUsageService $usage)
    {
        $stats = array_merge($usage->overview(), [
            'users_total' => User::count(),
            'employees_total' => DB::table('employees')->count(),
            'payslips_total' => DB::table('payslips')->count(),
            'invoices_total' => DB::table('sales_invoices')->count(),
        ]);

        $recentCompanies = $usage->companies()
            ->latest('companies.created_at')
            ->take(5)
            ->get();

        return Inertia::render('SuperAdmin/Dashboard', [
            'stats' => $stats,
            'recentCompanies' => $recentCompanies,
        ]);
    }
}
