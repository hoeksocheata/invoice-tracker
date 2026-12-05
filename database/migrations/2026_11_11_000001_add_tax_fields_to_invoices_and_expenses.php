<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // taxable | consumer | nontaxable | accrual | export | accrued_income
            $table->string('sale_type')->default('taxable')->after('status');
            $table->string('remark')->nullable()->after('sale_type');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('supplier')->nullable()->after('title');
            $table->string('supplier_tin')->nullable()->after('supplier');
            $table->string('invoice_no')->nullable()->after('supplier_tin');
            // local | ecommerce | import | noncreditable | nontaxable
            $table->string('purchase_type')->default('nontaxable')->after('category');
            $table->decimal('vat_amount', 10, 2)->default(0)->after('amount');
            // null | WHT 10% | WHT 15% | WHT 14%
            $table->string('wht_tag')->nullable()->after('purchase_type');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['sale_type', 'remark']));
        Schema::table('expenses', fn (Blueprint $t) => $t->dropColumn(['supplier', 'supplier_tin', 'invoice_no', 'purchase_type', 'vat_amount', 'wht_tag']));
    }
};
