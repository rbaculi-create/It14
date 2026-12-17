<?php

use App\Models\Employee;
use App\Models\Pagibig;
use App\Models\Philhealth;
use App\Models\Sss;
use App\Models\Tax;
use App\Services\PayrollService;
use Database\Seeders\GovernmentContributionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('government contribution seeder replaces obsolete brackets and computes current amounts', function () {
    Sss::create([
        'sss_range_from' => 0,
        'sss_range_to' => 9999999.99,
        'monthly_salary_credit' => 30000,
        'employee_share' => 1350,
        'employer_share' => 2850,
    ]);
    Philhealth::create([
        'salary_from' => 0,
        'salary_to' => 9999999.99,
        'contribution_rate' => 5,
    ]);
    Pagibig::create([
        'salary_from' => 0,
        'salary_to' => 9999999.99,
        'employee_rate' => 2,
        'employer_rate' => 2,
        'maximum_contribution' => 100,
    ]);
    Tax::create([
        'salary_from' => 0,
        'salary_to' => 9999999.99,
        'base_tax' => 0,
        'tax_rate' => 0,
    ]);

    $seeder = new GovernmentContributionSeeder();
    $seeder->run();
    $seeder->run();

    expect(Sss::count())->toBe(61)
        ->and(Philhealth::count())->toBe(1)
        ->and(Pagibig::count())->toBe(2)
        ->and(Tax::count())->toBe(6);

    $service = new PayrollService();
    $employee = new Employee();

    $atMinimumSalary = $service->compute($employee, 3000);
    expect($atMinimumSalary['sss']['employee_share'])->toBe(250.0)
        ->and($atMinimumSalary['philhealth']['employee_share'])->toBe(250.0)
        ->and($atMinimumSalary['pagibig']['employee_share'])->toBe(60.0);

    $atMiddleSalary = $service->compute($employee, 15000);
    expect($atMiddleSalary['sss']['employee_share'])->toBe(750.0)
        ->and($atMiddleSalary['sss']['employer_share'])->toBe(1530.0)
        ->and($atMiddleSalary['philhealth']['employee_share'])->toBe(375.0)
        ->and($atMiddleSalary['pagibig']['employee_share'])->toBe(200.0)
        ->and($atMiddleSalary['pagibig']['employer_share'])->toBe(200.0);

    $atTaxBracket = $service->compute($employee, 50000);
    expect($atTaxBracket['tax']['employee_share'])->toBe(5208.33);

    $abovePhilhealthCeiling = $service->compute($employee, 150000);
    expect($abovePhilhealthCeiling['sss']['employee_share'])->toBe(1750.0)
        ->and($abovePhilhealthCeiling['philhealth']['employee_share'])->toBe(2500.0)
        ->and($abovePhilhealthCeiling['pagibig']['employee_share'])->toBe(200.0);
});
