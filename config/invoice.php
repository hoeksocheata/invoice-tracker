<?php

return [
    'company_name'    => env('INVOICE_COMPANY_NAME', 'Your Company'),
    'company_address' => env('INVOICE_COMPANY_ADDRESS', 'Phnom Penh, Cambodia'),
    'vat_rate'        => (float) env('INVOICE_VAT_RATE', 0.10),
    // 1 USD = ? KHR (set 0 to hide Riel amounts)
    'khr_rate'        => (float) env('INVOICE_KHR_RATE', 4100),

    // ---- Monthly tax filing (header of the Excel report) ----
    'tax' => [
        'company_km'  => env('TAX_COMPANY_KM', 'ឈ្មោះក្រុមហ៊ុន'),
        'company_en'  => env('TAX_COMPANY_EN', 'Your Company Co., Ltd.'),
        'address_km'  => env('TAX_ADDRESS_KM', 'អាសយដ្ឋានក្រុមហ៊ុន ភ្នំពេញ'),
        'address_en'  => env('TAX_ADDRESS_EN', 'Company address, Phnom Penh, Cambodia'),
        'tin'         => env('TAX_TIN', 'K000-000000000'),
        'activity_km' => env('TAX_ACTIVITY_KM', 'សកម្មភាពអាជីវកម្ម'),
        'activity_en' => env('TAX_ACTIVITY_EN', 'Business activity'),

        // default exchange rates when a new month is opened (the previous month's rates are used first)
        'default_rate'         => (float) env('TAX_DEFAULT_RATE', 4055),
        'default_payroll_rate' => (float) env('TAX_DEFAULT_PAYROLL_RATE', 4053),

        // NSSF-style deduction used in TOS (KHR per employee, converted to USD)
        'salary_deduction_khr' => (float) env('TAX_SALARY_DEDUCTION_KHR', 24000),
        'dependant_allowance'  => (float) env('TAX_DEPENDANT_ALLOWANCE', 150000),

        // WHT base: "excl_vat" (purchase value before VAT) or "total" (amount paid)
        'wht_base' => env('TAX_WHT_BASE', 'excl_vat'),
    ],
];
