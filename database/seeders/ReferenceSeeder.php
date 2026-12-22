<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\JobFunction;
use App\Models\JobOpening;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ReferenceSeeder extends Seeder
{
    /** Function slug => [label, terms found in CVs]. Admin can edit these in Settings. */
    public const FUNCTIONS = [
        'accounts' => ['Accounts', ['accounts', 'accounting', 'accountant', 'accounts officer', 'bookkeeping', 'bookkeeper', 'accounts payable', 'accounts receivable', 'ledger', 'bank reconciliation', 'invoicing', 'QuickBooks', 'Xero', 'Tally']],
        'finance' => ['Finance', ['finance', 'finance manager', 'financial analyst', 'financial reporting', 'budgeting', 'treasury', 'audit', 'auditor']],
        'hr' => ['HR', ['hr', 'human resources', 'human resource', 'HR officer', 'HR executive', 'payroll', 'attendance', 'onboarding', 'employee relations']],
        'recruitment' => ['Recruitment', ['recruitment', 'recruiter', 'recruiting', 'talent acquisition', 'hiring', 'sourcing', 'screening']],
        'purchasing' => ['Purchasing', ['purchasing', 'procurement', 'purchase officer', 'purchase manager', 'buyer', 'vendor management', 'supplier management', 'purchase order', 'purchase orders', 'quotations', 'sourcing of materials']],
        'inventory' => ['Inventory', ['inventory', 'stock control', 'storekeeper', 'store keeper', 'warehouse', 'stock management']],
        'admin' => ['Admin', ['administration', 'administrator', 'admin officer', 'admin assistant', 'admin manager', 'office manager', 'office management', 'office administration']],
        'sales' => ['Sales', ['sales', 'business development', 'account manager', 'telesales', 'lead generation']],
        'marketing' => ['Marketing', ['marketing', 'digital marketing', 'social media marketing', 'social media manager', 'SEO', 'brand manager', 'campaign management']],
        'content_writing' => ['Content writing', ['content writing', 'content writer', 'copywriter', 'copywriting', 'blog writing', 'article writing', 'proofreading', 'content editor']],
        'it' => ['IT', ['information technology', 'IT support', 'IT officer', 'IT manager', 'software developer', 'software engineer', 'web developer', 'network administrator', 'system administrator']],
        'customer_service' => ['Customer service', ['customer service', 'customer support', 'customer care', 'call centre', 'call center', 'help desk']],
        'operations' => ['Operations', ['operations', 'operations manager', 'operations executive', 'logistics', 'supply chain']],
        'other' => ['Other', []],
    ];

    public function run(): void
    {
        foreach (self::FUNCTIONS as $slug => [$name, $terms]) {
            $function = JobFunction::firstOrCreate(['slug' => $slug], ['name' => $name]);
            if ($function->wasRecentlyCreated) {
                foreach ($terms as $term) {
                    $function->synonyms()->firstOrCreate(['term' => mb_strtolower($term)]);
                }
            }
        }
        foreach (['Accounts Manager', 'Content Writer', 'HR', 'HR & Accounts Manager', 'Recruiter', 'Uncategorised'] as $name) {
            Category::firstOrCreate(['name' => $name], ['slug' => Str::slug(str_replace('&', 'and', $name))]);
        }
        JobOpening::firstOrCreate(['title' => 'General shortlist'], ['requirement_text' => 'People worth keeping in mind for any role.']);
    }
}
