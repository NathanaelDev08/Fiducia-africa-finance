<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppLauncherController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $apps = [
            [
                'code' => 'dashboard',
                'name' => 'Tableau de bord',
                'description' => 'Vue d’ensemble de votre activité',
                'href' => route('dashboard', ['view' => 'dashboard']),
                'icon' => 'LayoutDashboard',
                'color' => 'blue',
                'category' => 'overview',
            ],
            [
                'code' => 'accounting',
                'name' => 'Comptabilité',
                'description' => 'Écritures, journaux et comptes',
                'href' => route('accounting.index'),
                'icon' => 'Calculator',
                'color' => 'teal',
                'category' => 'finance',
            ],
            [
                'code' => 'hr',
                'name' => 'Ressources humaines',
                'description' => 'Employés, contrats et congés',
                'href' => route('hr.index'),
                'icon' => 'Users',
                'color' => 'violet',
                'category' => 'people',
            ],
            [
                'code' => 'payroll',
                'name' => 'Paie',
                'description' => 'Préparation et suivi des salaires',
                'href' => route('payroll.index'),
                'icon' => 'Wallet',
                'color' => 'rose',
                'category' => 'finance',
            ],
            [
                'code' => 'tax',
                'name' => 'Fiscalité',
                'description' => 'Déclarations et échéances fiscales',
                'href' => route('tax.index'),
                'icon' => 'Landmark',
                'color' => 'amber',
                'category' => 'finance',
            ],
            [
                'code' => 'reports',
                'name' => 'Rapports',
                'description' => 'États et analyses financières',
                'href' => route('reporting.index'),
                'icon' => 'BarChart3',
                'color' => 'indigo',
                'category' => 'finance',
            ],
            [
                'code' => 'purchasing',
                'name' => 'Achats',
                'description' => 'Fournisseurs et commandes',
                'href' => route('purchasing.index'),
                'icon' => 'ShoppingCart',
                'color' => 'orange',
                'category' => 'operations',
            ],
            [
                'code' => 'sales',
                'name' => 'Ventes',
                'description' => 'Clients et facturation',
                'href' => route('sales.index'),
                'icon' => 'ShoppingBag',
                'color' => 'cyan',
                'category' => 'operations',
            ],
            [
                'code' => 'inventory',
                'name' => 'Stock & inventaire',
                'description' => 'Articles et mouvements de stock',
                'href' => route('inventory.index'),
                'icon' => 'Boxes',
                'color' => 'fuchsia',
                'category' => 'operations',
            ],
            [
                'code' => 'assets',
                'name' => 'Immobilisations',
                'description' => 'Biens et amortissements',
                'href' => route('assets.index'),
                'icon' => 'Package',
                'color' => 'purple',
                'category' => 'operations',
            ],
            [
                'code' => 'treasury',
                'name' => 'Trésorerie',
                'description' => 'Banque et rapprochements',
                'href' => route('treasury.index'),
                'icon' => 'Banknote',
                'color' => 'emerald',
                'category' => 'finance',
            ],
            [
                'code' => 'cash',
                'name' => 'Caisse',
                'description' => 'Sessions et mouvements de caisse',
                'href' => route('cash.index'),
                'icon' => 'Banknote',
                'color' => 'orange',
                'category' => 'finance',
            ],
            [
                'code' => 'documents',
                'name' => 'Documents',
                'description' => 'Pièces et documents de gestion',
                'href' => route('documents.index'),
                'icon' => 'FileText',
                'color' => 'sky',
                'category' => 'administration',
            ],
            [
                'code' => 'settings',
                'name' => 'Paramétrage',
                'description' => 'Configuration de votre entreprise',
                'href' => route('settings.index'),
                'icon' => 'Settings',
                'color' => 'slate',
                'category' => 'administration',
            ],
        ];

        $apps = array_values(array_filter(
            $apps,
            fn (array $app): bool => in_array($app['code'], ['dashboard', 'settings'], true)
                || $request->user()->hasModule($app['code'])
        ));

        return Inertia::render('AppLauncher', [
            'company' => app()->bound('current_company') ? app('current_company') : null,
            'apps' => $apps,
        ]);
    }
}
