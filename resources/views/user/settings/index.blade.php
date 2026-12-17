@extends('layouts.master')

@section('title', 'User Account Settings - VIA Architects Associates')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/profile/style.css') }}">
@endsection

@section('content')
<div class="profile-settings-container">
    <!-- Header Section -->
    <div class="content-header" style="margin-bottom: 2rem;">
        <div>
            <h2 class="header-title">User Account Settings</h2>
            <p class="header-subtitle">
                <span class="subtitle-dot"></span>
                Manage your personal information and security.
            </p>
        </div>
    </div>

    <!-- Professional Profile Banner -->
    <div class="settings-banner-card">
        <div class="banner-content">
            <div class="banner-avatar-section">
                <div class="profile-avatar-container">
                    <div class="profile-avatar-circle">
                        <img src="{{ Auth::user()->profile_photo_url }}" alt="User" class="profile-avatar-img">
                    </div>
                    <button type="button"
                            onclick="document.getElementById('profile_photo_input').click()"
                            class="profile-camera-btn">
                        <i data-lucide="camera" class="profile-camera-icon"></i>
                    </button>
                    <form id="photo-upload-form" action="{{ route('profile.photo.update') }}" method="POST" enctype="multipart/form-data" style="display: none;" onsubmit="return confirm('Are you sure to proceed?')">
                        @csrf
                        <input type="file" name="profile_photo" id="profile_photo_input" onchange="document.getElementById('photo-upload-form').submit()">
                    </form>
                </div>
                <div class="banner-text">
                    <div class="flex-items-center gap-2">
                        <h3 class="user-name-title">{{ Auth::user()->name }}</h3>
                        <span class="badge-teal verified-badge">Verified Employee</span>
                    </div>
                    <p class="text-slate-400 text-sm mt-1">Employee since {{ Auth::user()->created_at->format('F Y') }}</p>
                </div>
            </div>
        </div>

        <!-- Settings Navigation Tabs -->
        <div class="settings-tabs">
            <button class="tab-btn active" onclick="switchTab('general')">
                <i data-lucide="user" class="h-4 w-4"></i>
                General Info
            </button>
            <button class="tab-btn" onclick="switchTab('security')">
                <i data-lucide="shield-check" class="h-4 w-4"></i>
                Security
            </button>
        </div>
    </div>

    <div class="settings-content">
        @if (session('success'))
            <div class="form-card" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="form-card" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- General Tab Content -->
        <div id="general-tab" class="tab-pane active">
            <div class="form-grid-settings">
                <div class="form-card">
                    <div class="form-section-header">
                        <h3>Personal Details</h3>
                    </div>
                    <form action="{{ route('profile.update') }}" method="POST" id="profile-update-form" class="form-group-stack" onsubmit="return confirm('Are you sure to proceed?')">
                        @csrf
                        @method('PUT')
                        <div class="form-row-2">
                            <div class="form-group">
                                <label class="form-label">First Name</label>
                                <input type="text" name="first_name" class="form-input" value="{{ old('first_name', Auth::user()->employee?->first_name ?? Auth::user()->profile_first_name) }}" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="last_name" class="form-input" value="{{ old('last_name', Auth::user()->employee?->last_name ?? Auth::user()->profile_last_name) }}" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-input" value="{{ old('email', Auth::user()->email) }}" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Employee ID</label>
                            <input type="text" class="form-input" value="VIA-EMP-{{ str_pad(Auth::user()->id, 3, '0', STR_PAD_LEFT) }}" disabled>
                        </div>
                        <div class="form-actions-inline">
                            <button type="submit" class="btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>

                <div class="form-card">
                    <div class="form-section-header">
                        <h3>About Me</h3>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Biography</label>
                        <textarea name="bio" form="profile-update-form" class="form-textarea" maxlength="2000" placeholder="Write a short bio...">{{ old('bio', Auth::user()->bio) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Security Tab Content -->
        <div id="security-tab" class="tab-pane">
            <div class="max-w-2xl">
                <div class="form-card">
                    <div class="form-section-header">
                        <h3>Update Password</h3>
                    </div>
                    <form action="{{ route('profile.password.update') }}" method="POST" class="form-group-stack" onsubmit="return confirm('Are you sure to proceed?')">
                        @csrf
                        @method('PUT')
                        <div class="form-group">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" autocomplete="current-password" class="form-input" placeholder="••••••••" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">New Password</label>
                            <input type="password" name="password" autocomplete="new-password" class="form-input" placeholder="8-16 characters, upper/lowercase, number and symbol" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="password_confirmation" autocomplete="new-password" class="form-input" placeholder="••••••••" required>
                        </div>
                        <div class="form-actions-inline">
                            <button type="submit" class="btn-primary">Reset Password</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function switchTab(tabId) {
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.tab-pane').forEach(pane => pane.classList.remove('active'));
        event.currentTarget.classList.add('active');
        document.getElementById(tabId + '-tab').classList.add('active');
    }
</script>
@endsection
