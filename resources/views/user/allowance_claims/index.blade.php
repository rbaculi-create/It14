@extends('layouts.master')

@section('title', 'Allowance Claims')

@section('content')
<div style="max-width:1100px;margin:0 auto;">
    <h2>Allowance Reimbursement Claims</h2>
    <p>Submit a claim with a receipt for HR and Finance review.</p>

    @if(session('success'))
        <div role="status" style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;margin:16px 0;">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div role="alert" style="padding:12px;background:#fee2e2;color:#991b1b;border-radius:8px;margin:16px 0;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <section style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;margin:20px 0;">
        <h3>New claim</h3>
        <form method="POST" action="{{ route('user.allowance_claims.store') }}" enctype="multipart/form-data" onsubmit="return confirm('Are you sure to proceed?')">
            @csrf
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;">
                <label>Category
                    <select name="category" required>
                        <option value="">Select category</option>
                        @foreach($categories as $category)
                            <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Expense date
                    <input type="date" name="claim_date" max="{{ now()->toDateString() }}" value="{{ old('claim_date') }}" required>
                </label>
                <label>Amount (PHP)
                    <input type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount') }}" required>
                </label>
                <label>Receipt (JPG, PNG, or PDF; max 5 MB)
                    <input type="file" name="receipt" accept=".jpg,.jpeg,.png,.pdf" required>
                </label>
            </div>
            <label style="display:block;margin-top:16px;">Description
                <textarea name="description" rows="3" maxlength="2000" required>{{ old('description') }}</textarea>
            </label>
            <button type="submit" style="margin-top:16px;">Submit claim</button>
        </form>
    </section>

    <section style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;">
        <h3>My claims</h3>
        @if($claims->isEmpty())
            <p>No allowance claims yet.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr><th>Expense date</th><th>Category</th><th>Amount</th><th>Status</th><th>Receipt</th><th>Decision note</th></tr>
                    </thead>
                    <tbody>
                        @foreach($claims as $claim)
                            <tr>
                                <td>{{ $claim->claim_date->format('M d, Y') }}</td>
                                <td>{{ $claim->category }}</td>
                                <td>₱{{ number_format((float) $claim->amount, 2) }}</td>
                                <td>{{ str_replace('_', ' ', ucfirst($claim->status)) }}</td>
                                <td><a href="{{ route('allowance_claims.receipt', $claim) }}">Download</a></td>
                                <td>{{ $claim->rejection_reason ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $claims->links() }}
        @endif
    </section>
</div>
@endsection
