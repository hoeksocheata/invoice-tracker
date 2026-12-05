<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PayrollEntry;
use App\Models\TaxPeriod;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Fake data for screenshots and demos. Every name, tax number and amount below is invented.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * It refuses to run on a database that already has invoices (so it cannot mix with real data)
 * unless DEMO_FORCE=1 is set. Use a separate database file for demos (see README).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Invoice::exists() && ! env('DEMO_FORCE')) {
            $this->command?->error('This database already has invoices. Use a separate demo database (see README) or set DEMO_FORCE=1.');

            return;
        }

        User::updateOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Demo User', 'password' => env('DEMO_PASSWORD', 'demo-password')]
        );

        $clients = [];
        foreach ([
            ['Sunrise Trading Co., Ltd.', 'K001-000000011', 'Phnom Penh'],
            ['Angkor Logistics Co., Ltd.', 'K001-000000022', 'Phnom Penh'],
            ['Mekong Coffee Co., Ltd.', 'K002-000000033', 'Siem Reap'],
            ['Lotus Clinic Co., Ltd.', 'K003-000000044', 'Phnom Penh'],
            ['Pacific Partners Ltd.', 'K001-000000055', 'Sihanoukville'],
        ] as [$name, $tin, $city]) {
            $clients[$name] = Client::firstOrCreate(['name' => $name], [
                'vat_tin' => $tin, 'address' => $city . ', Cambodia', 'email' => 'accounts@example.com',
            ]);
        }

        // three months: two months ago, last month, this month
        foreach ([2, 1, 0] as $back) {
            $m = now()->startOfMonth()->subMonths($back);
            $ym = $m->format('Y-m');
            $tag = $m->format('Ym');
            $d = fn (int $day) => $m->copy()->day(min($day, 28))->toDateString();

            TaxPeriod::updateOrCreate(['month' => $ym], [
                'exchange_rate' => 4055, 'payroll_rate' => 4053, 'input_credit_prev' => 0, 'rates_confirmed' => true,
            ]);

            // ---- sales
            $sales = [
                ['Sunrise Trading Co., Ltd.', 1200, 'taxable', 'Monthly tax consulting', null],
                ['Angkor Logistics Co., Ltd.', 600, 'taxable', 'Bookkeeping service', null],
                ['Mekong Coffee Co., Ltd.', 300, 'taxable', 'Payroll service', null],
                ['Lotus Clinic Co., Ltd.', 450, 'taxable', 'Tax filing support', null],
            ];
            if ($back === 1) {
                $sales[] = ['Pacific Partners Ltd.', 800, 'export', 'Advisory service (export)', null];
            }
            if ($back === 0) {
                $sales[] = ['Sunrise Trading Co., Ltd.', 350, 'accrual', 'Accrued service for month end', 'Accrual'];
            }

            foreach ($sales as $i => [$client, $amount, $type, $desc, $remark]) {
                $vat = $type === 'taxable' ? round($amount * 0.10, 2) : 0;
                $paid = ! ($back === 1 && $i === 3) && ! ($back === 0 && $i >= 2); // a few unpaid ones
                $inv = Invoice::create([
                    'invoice_number' => sprintf('DEMO-%s-%03d', $tag, $i + 1),
                    'client_id' => $clients[$client]->id,
                    'issue_date' => $d(1 + $i * 3), 'due_date' => $d(15 + $i * 2),
                    'subtotal' => $amount, 'vat_amount' => $vat, 'total_amount' => $amount + $vat,
                    'status' => $paid ? 'Paid' : 'Unpaid', 'paid_at' => $paid ? $d(20) : null,
                    'sale_type' => $type, 'remark' => $remark,
                ]);
                $inv->items()->create(['description' => $desc, 'quantity' => 1, 'unit_price' => $amount, 'total' => $amount]);
            }

            // ---- purchases / expenses
            $expenses = [
                ['Office rent', 'Mr. Landlord', null, 'R-' . $tag, 'Rent', 'nontaxable', 500, 'WHT 10%'],
                ['Internet service', 'Telecom Internet Co.', 'L001-000000101', 'INT-' . $tag, 'Utilities', 'local', 55, null],
                ['Electricity', 'City Power Authority', 'K009-000000202', 'EL-' . $tag, 'Utilities', 'noncreditable', 120, null],
                ['Cleaning service', 'Clean Home', null, 'CL-' . $tag, 'Others', 'nontaxable', 30, null],
                ['Cloud hosting', 'Cloud Hosting Inc.', null, 'CH-' . $tag, 'Others', 'ecommerce', 12.50, null],
                ['Printer toner', 'Office Supply Co., Ltd.', 'K001-000000303', 'OS-' . $tag, 'Others', 'local', 66, null],
                ['Social security contribution', 'Social Security Fund', 'K009-000000404', 'SS-' . $tag, 'Tax', 'noncreditable', 70, null],
                ['Legal advice', 'Law Office Co., Ltd.', 'K001-000000505', 'LW-' . $tag, 'Others', 'local', 330, 'WHT 15%'],
            ];
            foreach ($expenses as $i => [$title, $supplier, $tin, $no, $cat, $type, $amount, $wht]) {
                Expense::create([
                    'title' => $title, 'supplier' => $supplier, 'supplier_tin' => $tin, 'invoice_no' => $no,
                    'category' => $cat, 'purchase_type' => $type, 'wht_tag' => $wht, 'amount' => $amount,
                    'vat_amount' => Expense::computeVat($type, (float) $amount), 'expense_date' => $d(2 + $i * 3),
                ]);
            }

            // ---- payroll (the latest two months)
            if ($back <= 1) {
                foreach ([
                    ['EMP-001', 'Employee A', 'Consulting Supervisor', 900, null, 0, 0, $back === 0 ? 60 : 0, $back === 0 ? 'Phone allowance' : null],
                    ['EMP-002', 'Employee B', 'Admin Staff', 400, null, 1, 1, 0, null],
                    ['EMP-003', 'Employee C', 'Senior Consultant', 450, null, 0, 0, 0, null],
                    ['EMP-004', 'Employee D', 'Junior Consultant (Part Time)', 50, 2, 0, 0, 0, null],
                ] as [$code, $name, $pos, $salary, $ded, $spouse, $kids, $fringe, $fringeDesc]) {
                    PayrollEntry::create([
                        'month' => $ym, 'code' => $code, 'name' => $name, 'nationality' => 'Khmer', 'position' => $pos,
                        'basic_salary' => $salary, 'deduction' => $ded, 'spouse' => $spouse, 'children' => $kids,
                        'fringe_usd' => $fringe, 'fringe_desc' => $fringeDesc,
                    ]);
                }
            }
        }

        $this->command?->info('Demo data created. Login: demo@example.com / ' . env('DEMO_PASSWORD', 'demo-password'));
    }
}
