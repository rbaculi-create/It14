@extends('layouts.master')

@section('title', 'Loan Requests & Balances')

@section('content')
<div style="max-width:1200px;margin:0 auto;">
    <h2>Loan Requests & Balances</h2>
    <p>Finance approves the requested amount and repayment term after HR review, then records disbursement. All loans are interest-free.</p>
    @if(session('success'))
        <div role="status" style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;margin:16px 0;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" style="padding:12px;background:#fee2e2;color:#991b1b;border-radius:8px;margin:16px 0;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <section>
        <h3>Requests awaiting Finance</h3>
        @forelse($pendingLoans as $loan)
            <article style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;margin:16px 0;">
                <h4>{{ $loan->employee->name }} — {{ $loan->loan_type === 'cash_advance' ? 'Cash advance' : 'Loan' }}</h4>
                <p>Requested amount: ₱{{ number_format((float) $loan->requested_amount, 2) }} · Requested installments: {{ $loan->requested_installments }} · HR reviewer: {{ $loan->hrReviewer->name ?? '—' }}</p>
                <form method="POST" action="{{ route('finance_admin.loans.review', $loan) }}" onsubmit="return confirm('Are you sure to proceed?')">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="decision" value="approve">
                    <label>Approved semi-monthly installments
                        <input type="number" name="approved_installments" min="1" step="1" value="{{ $loan->requested_installments }}" required>
                    </label>
                    <button type="submit">Approve loan</button>
                </form>
                <form method="POST" action="{{ route('finance_admin.loans.review', $loan) }}" style="margin-top:12px;" onsubmit="return confirm('Are you sure to proceed?')">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="decision" value="reject">
                    <label>Reason for rejection
                        <textarea name="rejection_reason" maxlength="2000" required></textarea>
                    </label>
                    <button type="submit">Reject request</button>
                </form>
            </article>
        @empty
            <p>No requests are awaiting Finance review.</p>
        @endforelse
        {{ $pendingLoans->links() }}
    </section>

    <section style="margin-top:32px;">
        <h3>Approved — awaiting disbursement</h3>
        @forelse($approvedLoans as $loan)
            <article style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;margin:16px 0;">
                <h4>{{ $loan->employee->name }} — {{ $loan->loan_type === 'cash_advance' ? 'Cash advance' : 'Loan' }}</h4>
                <p>Principal: ₱{{ number_format((float) $loan->requested_amount, 2) }} · Approved installments: {{ $loan->approved_installments }} semi-monthly · Interest-free</p>
                <form method="POST" action="{{ route('finance_admin.loans.disburse', $loan) }}" onsubmit="return confirm('Are you sure to proceed?')">
                    @csrf
                    @method('PATCH')
                    <button type="submit">Mark as disbursed</button>
                </form>
            </article>
        @empty
            <p>No approved loans are awaiting disbursement.</p>
        @endforelse
        {{ $approvedLoans->links() }}
    </section>

    <section style="margin-top:32px;">
        <h3>Active loan balances</h3>
        @if($activeLoans->isEmpty())
            <p>No active loan balances.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr><th>Employee</th><th>Type</th><th>Principal</th><th>Term</th><th>Paid</th><th>Pending payroll</th><th>Balance</th></tr>
                    </thead>
                    <tbody>
                        @foreach($activeLoans as $loan)
                            <tr>
                                <td>{{ $loan->employee->name }}</td>
                                <td>{{ $loan->loan_type === 'cash_advance' ? 'Cash advance' : 'Loan' }}</td>
                                <td>₱{{ number_format((float) $loan->requested_amount, 2) }}</td>
                                <td>{{ $loan->approved_installments }} semi-monthly</td>
                                <td>₱{{ number_format($loan->paidAmount(), 2) }}</td>
                                <td>₱{{ number_format($loan->pendingDeductionAmount(), 2) }}</td>
                                <td>₱{{ number_format($loan->remainingBalance(), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $activeLoans->links() }}
        @endif
    </section>
</div>
@endsection
