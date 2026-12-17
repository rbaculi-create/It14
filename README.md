<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## VIA Architects Payroll System

This Laravel application combines the VIA payroll app with the distinct modules from
[`Rannh02/payroll-system`](https://github.com/Rannh02/payroll-system), while retaining the
existing users table and login flow. The merged modules include IT security and user
management, finance payroll approvals and reports, superadmin tools, login/audit logs,
password reset, and PDF payslips.

From the repository root, initialize the application with:

```sh
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Seed accounts are optional. Set both `SUPERADMIN_USERNAME` and `SUPERADMIN_PASSWORD`
in the private `.env` to provision the superadmin. On a production server, seed only
that account with:

```sh
php artisan config:clear
php artisan db:seed --class=SuperadminSeeder --force
php artisan config:cache
```

This command does not create any other role accounts or demo data. Role accounts can
also be provisioned with:

- `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`
- `SEED_HR_EMAIL` and `SEED_HR_PASSWORD`
- `SEED_IT_EMAIL` and `SEED_IT_PASSWORD`
- `SEED_FINANCE_EMAIL` and `SEED_FINANCE_PASSWORD`
- `SEED_EMPLOYEE_EMAIL` and `SEED_EMPLOYEE_PASSWORD`
- `SEED_MANAGER_EMAIL` and `SEED_MANAGER_PASSWORD`

Each optional pair must contain both values and passwords must be at least 8 characters.
Employee and manager accounts also receive linked employee records. Configure their
department and position using the corresponding `SEED_EMPLOYEE_*` or `SEED_MANAGER_*`
variables in `.env`; the defaults use Operations/General Staff and HR/HR Manager.
To provision all configured role accounts on production, first seed the organization
data, contribution references, and configured accounts, run:

```sh
php artisan config:clear
php artisan db:seed --force
php artisan config:cache
```

Only accounts with both email and password configured are created or updated. Leave
the variables for roles you do not need empty. Employee and manager accounts receive
linked employee records; department and position codes can be configured in `.env`.
Use strong, unique values and never commit `.env` or default credentials.

Public self-registration is disabled. User accounts must be created by an authorized
administrator or through the configured seed accounts.

For production, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the deployed
HTTPS URL, and configure the MySQL/MariaDB credentials in `.env`. Configure a real SMTP
provider, queue worker, and cache/session backend instead of using logging, database,
or local development defaults.

Employees can submit allowance reimbursement claims with a required JPG, PNG, or PDF
receipt (up to 5 MB). Claims go to an HR administrator first and then to a finance
administrator for the final decision. Receipts are stored on Laravel's private local
disk and downloaded only by the employee who filed the claim or authorized administrators.
There is no per-claim amount cap configured.

Employee profiles can also store a monthly allowance amount, separate from reimbursement
claims. Its payroll treatment is described below.

Employees can also request interest-free loans or cash advances. HR reviews each request,
then Finance approves the repayment term and separately records when funds are disbursed.
Payroll runs use two attendance-based periods: the 1st–15th and the 16th through month-end.
Monthly SSS, PhilHealth, Pag-IBIG, withholding tax, and loan repayments are deducted only
on the first run of each month. Late and undertime deductions from the 1st–15th are included
in that first run; late and undertime from the 16th through month-end carry into the next
month's first run. Absences reduce attendance-based basic pay and are not deducted separately.
Monthly employee allowances are paid half on each run and included in withholding-tax
calculations, but are excluded from SSS, PhilHealth, and Pag-IBIG contribution bases.
Payroll periods cannot overlap.

Government contribution brackets are maintained by `GovernmentContributionSeeder`.
It replaces the existing SSS, PhilHealth, Pag-IBIG, and withholding-tax bracket rows
with the statutory schedule currently configured in the application. Back up the
production database before running it:

```sh
php artisan db:seed --class=GovernmentContributionSeeder --force
```

This only affects future payroll calculations; deductions saved on existing payroll
records are snapshots and are not recalculated. Verify rates with the relevant agencies
before each production payroll, as statutory schedules can change. The configured
references are the [SSS 2025 contribution table](https://www.sss.gov.ph/wp-content/uploads/2024/12/2025-SSS-Contribution-Table-rev.pdf),
PhilHealth Advisory 2026-0042, Pag-IBIG Circular 460, and the BIR monthly withholding
tax table effective January 1, 2023.

Loan repayments start after disbursement, are scheduled once per monthly first-pay run,
and count as paid only when Finance approves payroll. Multiple active loans are allowed,
and another loan repayment cannot be generated while a prior repayment is awaiting payroll
approval.

## Biometric attendance and appeals

HR can import biometric attendance exports from the Attendance page as CSV or Excel
`.xlsx` files. Use the downloadable template with one row per employee per day and the
columns `employee_number`, `date`, `time_in`, and `time_out`. Dates use `YYYY-MM-DD`;
times use `HH:MM` or `HH:MM:SS`. Blank punch times are allowed. Imports are limited to
5,000 rows and 10 MB. Existing employee/date records are updated unless they have an
appeal, in which case the import is rejected to preserve the review.

For weekends, put `DAYOFF` in both punch columns to record a `Day Off` status; these rows
do not count as present or absent. On weekdays, rows with both punches blank are recorded
as `Absent`, while a row with one punch remains `Present` and may be appealed for correction.

Employees can view imported attendance and submit an appeal for a discrepancy. HR reviews
the appeal, records a response, and may approve corrected punch times; approved corrections
update the attendance record and its payroll metrics. Late, undertime, and overtime metrics
use the application's existing 08:00 clock-in and 16:00 clock-out targets. Employee-side
manual clock-in and clock-out are disabled.

Managers can view attendance only for employees assigned to them. They may submit an appeal
for an assigned employee after confirming the employee asked them to file it. The system
records the submitting manager and when that confirmation was made; HR reviews the appeal.

Excel `.xlsx` support requires PHP's `zip` and `gd` extensions to be enabled in the
runtime used by both Artisan and the web server.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
