# Invoice & Monthly Tax Tracker

A Laravel web app that helps a small firm in Cambodia keep invoices and expenses, and **prepare the monthly tax filing** (VAT, prepayment of profit tax, salary tax, withholding tax) from the same data.

> Khmer description: [README.km.md](README.km.md)

## Why I built it

At my work, the monthly tax records are typed into an Excel workbook by hand. It is slow, and it is easy to make mistakes (for example a wrong year in a date). This app reads that workbook, checks it, calculates the taxes, and exports a new Excel report.

## Features

- **Invoices** – several items per invoice, 10% VAT, USD and Riel (KHR) amounts, paid / unpaid / overdue status, edit, print or save as PDF
- **Expenses** – supplier, tax number (TIN), purchase type, withholding-tax tag
- **Dashboard** – totals, income vs. expense chart for the last 6 months, expenses by category, search and filters, dark mode
- **Monthly tax page** – VAT return boxes, 1% prepayment of profit tax, salary tax (TOS), fringe-benefit tax, withholding tax, and a payment summary
- **Excel import** – upload the monthly workbook, see a preview, fix dates and types, then confirm. Importing the same file twice does not create duplicates
- **Excel export** – one workbook with 7 sheets (Sale, Purchase, WHT, Fringe Benefit, TOS, VAT, Summary). Totals are live Excel formulas, so they can still be edited
- **Checks before filing** – exchange rate not confirmed, missing tax numbers, dates outside the month, clients billed last month but not this month
- **Login / logout** with a limit on login attempts

## Screenshots

| Login | Dashboard |
|---|---|
| ![Login](screenshots/Login.png) | ![Dashboard](screenshots/dashboard.png) |

| Clients | Invoices |
|---|---|
| ![Clients](screenshots/client.png) | ![Invoices](screenshots/invoice.png) |

| Expenses | Import preview |
|---|---|
| ![Expenses](screenshots/expense.png) | ![Import](screenshots/import.png) |

| Monthly tax | Tax view 1 |
|---|---|
| ![Tax](screenshots/tax.png) | ![Tax 1](screenshots/tax-1.png) |

| Tax view 2 | Tax view 3 |
|---|---|
| ![Tax 2](screenshots/tax-2.png) | ![Tax 3](screenshots/tax-3.png) |

(Screenshots use fake data. See "Demo mode" below.)

## Tech stack

PHP 8.2+, Laravel 12, SQLite or MySQL, Bootstrap 5, Chart.js, [PhpSpreadsheet](https://phpspreadsheet.readthedocs.io/)

## Getting started

Requirements: PHP 8.2+ with the `gd`, `zip`, `mbstring` and `sqlite3` (or `pdo_mysql`) extensions, and Composer.

```bash
git clone https://github.com/hoeksocheata/invoice-tracker.git
cd invoice-tracker
composer install
cp .env.example .env          # on Windows: copy .env.example .env
php artisan key:generate
# set ADMIN_EMAIL and ADMIN_PASSWORD in .env
php artisan migrate
php artisan db:seed           # creates the login account
php artisan serve
```

Open http://127.0.0.1:8000 and log in. If `ADMIN_PASSWORD` is empty, `db:seed` prints a random password once.

Company name, tax number, address and exchange-rate defaults are read from `.env` (`TAX_*`, `INVOICE_*`). See `.env.example`.

## Demo mode (fake data, for screenshots)

This uses a **separate database file**, so it never touches your real data. In PowerShell:

```powershell
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = "$PWD\database\demo.sqlite"
$env:INVOICE_COMPANY_NAME = "Demo Company"
New-Item database\demo.sqlite -ItemType File -Force
php artisan migrate --force
php artisan db:seed --class=DemoSeeder
php artisan serve
```

Log in with `demo@example.com` / `demo-password`. The variables only last for that PowerShell window. Everything in the demo data (names, tax numbers, amounts) is invented.

## Notes and limits

- I tested the tax calculation against **one real monthly filing**, and the totals matched the original workbook. Other months and special cases may behave differently, so always check the numbers before you file.
- There is **one login account and no roles**, and no audit log. Use HTTPS and a strong password if you put it on the internet.
- This is a personal project, not tax advice.

## Tests

```bash
php artisan test
```
