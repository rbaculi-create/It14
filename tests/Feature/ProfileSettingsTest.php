<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('employee profile settings update account details, biography, and linked employee name', function () {
    $user = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old-profile@example.test',
        'role' => 'employee',
    ]);
    $employee = Employee::create([
        'user_id' => $user->id,
        'first_name' => 'Old',
        'last_name' => 'Name',
        'salary_rate' => 15000,
        'sex' => 'Male',
        'employment_status' => 'Regular',
        'marital_status' => 'Single',
    ]);

    $this->actingAs($user)
        ->put(route('profile.update'), [
            'first_name' => 'New',
            'last_name' => 'Employee',
            'email' => 'new-profile@example.test',
            'bio' => 'Payroll team member.',
        ])
        ->assertRedirect(route('profile.settings'))
        ->assertSessionHas('success', 'Profile settings updated.');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'New Employee',
        'email' => 'new-profile@example.test',
        'bio' => 'Payroll team member.',
    ]);
    $this->assertDatabaseHas('employee', [
        'employee_id' => $employee->employee_id,
        'first_name' => 'New',
        'last_name' => 'Employee',
    ]);
});

test('admin profile settings form uses the working profile and password endpoints', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'name' => 'System Admin',
    ]);

    $this->actingAs($admin)
        ->get(route('profile.settings'))
        ->assertOk()
        ->assertSee(route('profile.update'), false)
        ->assertSee(route('profile.password.update'), false)
        ->assertSee('name="bio"', false);
});

test('admin profile form keeps compound first name together after saving', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'name' => 'Rey Jhoniel Baculi',
    ]);

    $this->actingAs($admin)
        ->put(route('profile.update'), [
            'first_name' => 'Rey Jhoniel',
            'last_name' => 'Baculi',
            'email' => $admin->email,
            'bio' => 'Main admin',
        ])
        ->assertRedirect(route('profile.settings'));

    $this->get(route('profile.settings'))
        ->assertOk()
        ->assertSee('value="Rey Jhoniel"', false)
        ->assertSee('value="Baculi"', false);
});

test('profile update rejects an email address used by another account', function () {
    $user = User::factory()->create(['role' => 'employee']);
    $other = User::factory()->create(['email' => 'already-used@example.test']);

    $this->actingAs($user)
        ->from(route('profile.settings'))
        ->put(route('profile.update'), [
            'first_name' => 'Valid',
            'last_name' => 'Name',
            'email' => $other->email,
            'bio' => '',
        ])
        ->assertRedirect(route('profile.settings'))
        ->assertSessionHasErrors('email');

    expect($user->fresh()->email)->not->toBe($other->email);
});

test('password settings require the current password and update the hashed password', function () {
    $user = User::factory()->create([
        'role' => 'employee',
        'password' => Hash::make('OldPassword1!'),
    ]);
    $rememberToken = $user->remember_token;

    $this->actingAs($user)
        ->from(route('profile.settings'))
        ->put(route('profile.password.update'), [
            'current_password' => 'IncorrectPassword1!',
            'password' => 'NewPassword2!',
            'password_confirmation' => 'NewPassword2!',
        ])
        ->assertRedirect(route('profile.settings'))
        ->assertSessionHasErrors('current_password');

    expect(Hash::check('OldPassword1!', $user->fresh()->password))->toBeTrue();

    $this->actingAs($user)
        ->put(route('profile.password.update'), [
            'current_password' => 'OldPassword1!',
            'password' => 'NewPassword2!',
            'password_confirmation' => 'NewPassword2!',
        ])
        ->assertRedirect(route('profile.settings'))
        ->assertSessionHas('success', 'Password updated successfully.');

    $user->refresh();
    expect(Hash::check('NewPassword2!', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe($rememberToken);
});
