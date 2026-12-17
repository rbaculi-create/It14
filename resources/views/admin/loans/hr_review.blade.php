@extends('layouts.master')

@section('title', 'HR Loan Review')

@section('content')
<div style="max-width:1200px;margin:0 auto;">
    <h2>Loan Requests — HR Review</h2>
    <p>Approve requests to forward them to Finance, or reject them with a reason.</p>
    @if(session('success'))
        <div role="status" style="padding:12px;background:#dcfce7;color:#166534;border-radius:8px;margin:16px 0;">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" style="padding:12px;background:#fee2e2;color:#991b1b;border-radius:8px;margin:16px 0;">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    @forelse($loans as $loan)
        <article style="background:#fff;padding:20px;border:1px solid #e2e8f0;border-radius:12px;margin:16px 0;">
            <h3>{{ $loan->employee->name }} — {{ $loan->loan_type === 'cash_advance' ? 'Cash advance' : 'Loan' }} — ₱{{ number_format((float) $loan->requested_amount, 2) }}</h3>
            <p>{{ $loan->employee->department->department_name ?? 'No department' }} · Requested {{ $loan->requested_installments }} semi-monthly installments · Interest-free</p>
            <form method="POST" action="{{ route('loans.hr.review', $loan) }}" style="display:inline;" onsubmit="return confirm('Are you sure to proceed?')">
                @csrf
                @method('PATCH')
                <input type="hidden" name="decision" value="approve">
                <button type="submit">Approve and send to Finance</button>
            </form>
            <form method="POST" action="{{ route('loans.hr.review', $loan) }}" style="margin-top:12px;" onsubmit="return confirm('Are you sure to proceed?')">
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
        <p>No loan requests are waiting for HR review.</p>
    @endforelse
    {{ $loans->links() }}
</div>
@endsection
