@extends('layouts.master')

@section('title', 'Loans & Cash Advances')

@section('content')
<div style="max-width:1100px;margin:0 auto;">
    <h2>Loans & Cash Advances</h2>
    <p>Request an interest-free loan or cash advance. Approved repayments are deducted from semi-monthly payroll.</p>

    @if(session('success'))
        <div role="status" style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;margin:16px 0;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" style="padding:12px;background:#fee2e2;color:#991b1b;border-radius:8px;margin:16px 0;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <section style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;margin:20px 0;">
        <h3>New request</h3>
        <form method="POST" action="{{ route('user.loans.store') }}" onsubmit="return confirm('Are you sure to proceed?')">
            @csrf
            <label>Request type
                <select name="loan_type" required>
                    <option value="loan" @selected(old('loan_type') === 'loan')>Loan</option>
                    <option value="cash_advance" @selected(old('loan_type') === 'cash_advance')>Cash advance</option>
                </select>
            </label>
            <label>Amount (PHP)
                <input type="number" name="requested_amount" min="0.01" step="0.01" value="{{ old('requested_amount') }}" required>
            </label>
            <label>Requested semi-monthly installments
                <input type="number" name="requested_installments" min="1" step="1" value="{{ old('requested_installments') }}" required>
            </label>
            <p>HR reviews your request first. Finance makes the final decision and may set the approved installment count.</p>
            <button type="submit">Submit request</button>
        </form>
    </section>

    <section style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;">
        <h3>My requests and balances</h3>
        @if($loans->isEmpty())
            <p>No loan requests yet.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr><th>Type</th><th>Requested</th><th>Installments</th><th>Paid</th><th>Remaining</th><th>Status</th><th>Decision note</th></tr>
                    </thead>
                    <tbody>
                        @foreach($loans as $loan)
                            <tr>
                                <td>{{ $loan->loan_type === 'cash_advance' ? 'Cash advance' : 'Loan' }}</td>
                                <td>₱{{ number_format((float) $loan->requested_amount, 2) }}</td>
                                <td>{{ $loan->approved_installments ?? $loan->requested_installments }}</td>
                                <td>₱{{ number_format($loan->paidAmount(), 2) }}</td>
                                <td>
                                    @if(in_array($loan->status, ['active', 'paid'], true))
                                        ₱{{ number_format($loan->remainingBalance(), 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>
                                    @if($loan->status === 'approved')
                                        Approved — awaiting disbursement
                                    @else
                                        {{ str_replace('_', ' ', ucfirst($loan->status)) }}
                                    @endif
                                </td>
                                <td>{{ $loan->rejection_reason ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $loans->links() }}
        @endif
    </section>
</div>
@endsection
