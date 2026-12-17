<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Sss;
use App\Models\Philhealth;
use App\Models\Pagibig;
use App\Models\Tax;

class PayrollService
{
    public function compute(Employee $employee, $monthlySalary, ?float $taxableMonthlySalary = null)
    {
        // 1. SSS Calculation
        $sssRecord = Sss::where('sss_range_from', '<=', $monthlySalary)
            ->where('sss_range_to', '>=', $monthlySalary)
            ->first();

        $sssRecord ??= Sss::where('sss_range_from', '<=', $monthlySalary)
            ->orderBy('sss_range_from', 'desc')
            ->first();

        $sssEmployeeShare = $sssRecord ? (float)$sssRecord->employee_share : 0.0;
        $sssEmployerShare = $sssRecord ? (float)$sssRecord->employer_share : 0.0;

        // 2. PhilHealth Calculation
        $philhealthRecord = Philhealth::where('salary_from', '<=', $monthlySalary)
            ->where('salary_to', '>=', $monthlySalary)
            ->first();

        if (!$philhealthRecord) {
            $philhealthRecord = Philhealth::orderBy('salary_from', 'desc')->first();
        }

        $philhealthRate = $philhealthRecord ? (float) $philhealthRecord->contribution_rate : 0.0;
        $philhealthFloor = $philhealthRecord ? (float) $philhealthRecord->salary_from : 0.0;
        $philhealthCeiling = $philhealthRecord ? (float) $philhealthRecord->salary_to : (float) $monthlySalary;
        $philhealthSalary = min(max((float) $monthlySalary, $philhealthFloor), $philhealthCeiling);
        $totalPhilhealth = round($philhealthSalary * ($philhealthRate / 100), 2);
        $philhealthEmployeeShare = round($totalPhilhealth / 2, 2);
        $philhealthEmployerShare = $totalPhilhealth - $philhealthEmployeeShare;

        // 3. Pag-IBIG (HDMF) Calculation
        $pagibigRecord = Pagibig::where('salary_from', '<=', $monthlySalary)
            ->where('salary_to', '>=', $monthlySalary)
            ->first();

        if (!$pagibigRecord) {
            $pagibigRecord = Pagibig::orderBy('salary_from', 'desc')->first();
        }

        $pagibigEmpRate = $pagibigRecord ? (float)$pagibigRecord->employee_rate : 0.0;
        $pagibigEmployerRate = $pagibigRecord ? (float)$pagibigRecord->employer_rate : 0.0;
        $maxContribution = $pagibigRecord ? (float)$pagibigRecord->maximum_contribution : 100.0;

        $pagibigEmployeeShare = round(min($monthlySalary * ($pagibigEmpRate / 100), $maxContribution), 2);
        $pagibigEmployerShare = round(min($monthlySalary * ($pagibigEmployerRate / 100), $maxContribution), 2);

        // 4. Tax Calculation (Withholding Tax)
        $taxableMonthlySalary ??= (float) $monthlySalary;
        $taxRecord = Tax::where('salary_from', '<=', $taxableMonthlySalary)
            ->where('salary_to', '>=', $taxableMonthlySalary)
            ->first();

        if (!$taxRecord) {
            $taxRecord = Tax::orderBy('salary_from', 'desc')->first();
        }

        $baseTax = $taxRecord ? (float)$taxRecord->base_tax : 0.0;
        $taxRate = $taxRecord ? (float)$taxRecord->tax_rate : 0.0;
        $excessOf = $taxRecord ? (float)$taxRecord->salary_from : 0.0;

        $withholdingTax = round($baseTax + (($taxableMonthlySalary - $excessOf) * ($taxRate / 100)), 2);
        if ($withholdingTax < 0) {
            $withholdingTax = 0.0;
        }

        return [
            'sss' => [
                'employee_share' => $sssEmployeeShare,
                'employer_share' => $sssEmployerShare,
                'total' => $sssEmployeeShare + $sssEmployerShare,
            ],
            'philhealth' => [
                'employee_share' => $philhealthEmployeeShare,
                'employer_share' => $philhealthEmployerShare,
                'total' => $philhealthEmployeeShare + $philhealthEmployerShare,
            ],
            'pagibig' => [
                'employee_share' => $pagibigEmployeeShare,
                'employer_share' => $pagibigEmployerShare,
                'total' => $pagibigEmployeeShare + $pagibigEmployerShare,
            ],
            'tax' => [
                'employee_share' => $withholdingTax,
                'employer_share' => 0.0,
                'total' => $withholdingTax,
            ]
        ];
    }
}
