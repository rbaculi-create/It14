<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:50'],
            'last_name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'bio' => ['nullable', 'string', 'max:2000'],
        ]);

        $name = trim($validated['first_name'].' '.$validated['last_name']);

        DB::transaction(function () use ($user, $validated, $name) {
            $user->fill([
                'name' => $name,
                'email' => $validated['email'],
                'bio' => $validated['bio'] ?? null,
            ])->save();

            $user->employee?->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
            ]);
        });

        return redirect()->route('profile.settings')->with('success', 'Profile settings updated.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:16',
                'confirmed',
                'different:current_password',
                'regex:/[a-z]/',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'regex:/[^A-Za-z0-9]/',
            ],
        ], [
            'password.regex' => 'The new password must include uppercase and lowercase letters, a number, and a special character.',
            'password.min' => 'The new password must be between 8 and 16 characters long.',
            'password.max' => 'The new password must be between 8 and 16 characters long.',
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        return redirect()->route('profile.settings')->with('success', 'Password updated successfully.');
    }

    public function updatePhoto(Request $request)
    {
        $request->validate([
            'profile_photo' => ['required', 'image', 'max:2048'], // 2MB Max
        ]);

        $user = auth()->user();

        // Delete old photo if it exists
        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        // Store new photo
        $path = $request->file('profile_photo')->store('profile-photos', 'public');

        // Update user record
        $user->update([
            'profile_photo_path' => $path,
        ]);

        return back()->with('success', 'Profile photo updated successfully!');
    }
}
