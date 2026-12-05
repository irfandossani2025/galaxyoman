# Galaxy ERP pilot

A demonstration for Galaxy National, Oman. The sample records are synthetic. This is an evolving ERP foundation, **not a production accounting or payroll system**.

## Included

- Staff and customer logins with customer-scoped projects, machines, hoses, repair jobs and service history.
- Customer repair requests, quotation approvals, and completed-work sign-off.
- Staff inventory and sample double-entry journal preview.
- Chart of accounts, balanced journal posting and a trial balance.
- Customer invoices and receipts, supplier bills and payments, stock receipts and issues, and cost of goods sold postings.
- Employee register, attendance, leave decisions and draft monthly payroll with ledger accrual.
- Responsive screens for mobile, desktop and large displays.

## Plesk setup

1. Set document root to `public` within the deployed repository, point the domain to PHP 8.4 and run Composer Update then Install in Plesk.
2. Create a PostgreSQL database in Plesk. Set `.env` from `.env.example` in the domain File Manager. Generate a unique `APP_KEY` with Laravel Toolkit; use unique strong demo passwords and private email addresses in `.env`.
3. Run `php artisan migrate --force` and `php artisan db:seed --force` using Laravel Toolkit. Seed the sample business data only once. If the demo passwords were set after that first seed, run `php artisan db:seed --class=DemoAccountsSeeder --force` to create the accounts without duplicating the sample records. On an existing pilot upgraded from the first deployment, run `php artisan migrate --force` and `php artisan db:seed --class=CoreAccountsSeeder --force`. Never commit `.env`.
4. Use sample accounts from `.env` to demonstrate. Do not import real customer or financial data on this obsolete database server.

The installed PostgreSQL 10.23 server is out of support. Before a real launch, move to supported hosting, test migrations and backups, and complete legal invoice requirements, VAT registration/configuration, statutory payroll and wage protection rules, bank reconciliation, audit trail, access roles, stock valuation, document attachments, and operational approvals. The current invoice workflow produces internal records without VAT and must not be used as a legal tax invoice. Payroll does not pay employees or automatically calculate statutory deductions.
