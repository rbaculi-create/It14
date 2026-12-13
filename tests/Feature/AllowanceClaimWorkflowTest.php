<?php

use App\Models\AllowanceClaim;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function allowanceEmployee(): array
{
    $user = User::create([
        'name' => 'Jamie Employee',
        'email' => 'employee@example.test',
        'password' => 'password',
        'role' => 'employee',
    ]);

    $employee = Employee::create([
        'user_id' => $user->id,
        'first_name' => 'Jamie',
        'last_name' => 'Employee',
    ]);

    $user->forceFill(['employee_id' => $employee->employee_id])->save();

    return [$user, $employee];
}

function allowanceReviewer(string $role, string $email): User
{
    return User::create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $email,
        'password' => 'password',
        'role' => $role,
    ]);
}

test('employee claim requires a receipt and passes through HR then finance approval', function () {
    Storage::fake('local');
    [$employeeUser, $employee] = allowanceEmployee();

    $response = $this->actingAs($employeeUser)->post(route('user.allowance_claims.store'), [
        'category' => 'Transportation',
        'claim_date' => now()->subDay()->toDateString(),
        'amount' => '125.50',
        'description' => 'Taxi fare for a client visit',
        'receipt' => UploadedFile::fake()->create('taxi.pdf', 20, 'application/pdf'),
    ]);

    $response->assertRedirect(route('user.allowance_claims.index'));
    $this->assertDatabaseHas('allowance_claims', [
        'employee_id' => $employee->employee_id,
        'category' => 'Transportation',
        'amount' => '125.50',
        'status' => 'pending_hr',
    ]);

    $claim = AllowanceClaim::firstOrFail();
    Storage::disk('local')->assertExists($claim->receipt_path);

    $hrUser = allowanceReviewer('hr_admin', 'hr@example.test');
    $this->actingAs($hrUser)
        ->get(route('allowance_claims.hr.index'))
        ->assertOk()
        ->assertSee('Jamie Employee');

    $this->actingAs($hrUser)
        ->patch(route('allowance_claims.hr.review', $claim), ['decision' => 'approve'])
        ->assertRedirect();

    $this->assertDatabaseHas('allowance_claims', [
        'id' => $claim->id,
        'status' => 'pending_finance',
    ]);

    $financeUser = allowanceReviewer('finance_admin', 'finance@example.test');
    $this->actingAs($financeUser)
        ->get(route('finance_admin.allowances.pending'))
        ->assertOk()
        ->assertSee('Jamie Employee');

    $this->actingAs($financeUser)
        ->patch(route('finance_admin.allowances.review', $claim), ['decision' => 'approve'])
        ->assertRedirect();

    $this->assertDatabaseHas('allowance_claims', [
        'id' => $claim->id,
        'status' => 'approved',
    ]);

    $this->actingAs($financeUser)
        ->get(route('finance_admin.allowances.approved'))
        ->assertOk()
        ->assertSee('Jamie Employee');
});

test('claim receipt is not publicly accessible and rejection requires a reason', function () {
    Storage::fake('local');
    [$employeeUser, $employee] = allowanceEmployee();
    $claim = AllowanceClaim::create([
        'employee_id' => $employee->employee_id,
        'category' => 'Meals',
        'claim_date' => now()->subDay()->toDateString(),
        'amount' => 80,
        'description' => 'Meal during offsite work',
        'receipt_path' => UploadedFile::fake()->create('meal.pdf', 10, 'application/pdf')->store('allowance-receipts', 'local'),
        'status' => 'pending_hr',
    ]);

    $this->get(route('allowance_claims.receipt', $claim))->assertRedirect(route('login'));

    $this->actingAs(allowanceReviewer('hr_admin', 'hr@example.test'))
        ->patch(route('allowance_claims.hr.review', $claim), [
            'decision' => 'reject',
            'rejection_reason' => '',
        ])
        ->assertSessionHasErrors('rejection_reason');

    $this->assertDatabaseHas('allowance_claims', [
        'id' => $claim->id,
        'status' => 'pending_hr',
    ]);

    $this->actingAs($employeeUser)
        ->get(route('allowance_claims.receipt', $claim))
        ->assertOk();
});

test('employee cannot submit an allowance claim without a receipt', function () {
    [$employeeUser] = allowanceEmployee();

    $this->actingAs($employeeUser)
        ->from(route('user.allowance_claims.index'))
        ->post(route('user.allowance_claims.store'), [
            'category' => 'Meals',
            'claim_date' => now()->subDay()->toDateString(),
            'amount' => '80.00',
            'description' => 'Meal during offsite work',
        ])
        ->assertRedirect(route('user.allowance_claims.index'))
        ->assertSessionHasErrors('receipt');

    $this->assertDatabaseCount('allowance_claims', 0);
});
