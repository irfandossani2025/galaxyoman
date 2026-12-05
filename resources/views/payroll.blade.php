@extends('layout')
@section('title', 'Payroll '.$run->period.' · Galaxy ERP')
@section('content')
<p><a href="/hr">← HRMS</a></p><div class="eyebrow">Monthly payroll · OMR</div><h1>{{ $run->period }} payroll</h1><span class="tag">{{ $run->status }}</span>
<p class="muted">Amounts are a snapshot of salary settings when the draft was created. Confirm deductions and employment details before posting.</p>
<section class="section"><div class="card table-wrap"><table><thead><tr><th>Employee</th><th>Basic</th><th>Allowances</th><th>Deductions</th><th>Net</th></tr></thead><tbody>
@foreach($lines as $line)<tr><td>{{ $line->employee_number }} · {{ $line->name }}</td><td>{{ number_format($line->basic_omr,3) }}</td><td>{{ number_format($line->allowances_omr,3) }}</td><td>@if($run->status === 'draft')<form method="post" action="/hr/payroll/lines/{{ $line->id }}" class="inline-form">@csrf<input name="deductions_omr" inputmode="decimal" value="{{ $line->deductions_omr }}" aria-label="Deductions for {{ $line->name }}" required><button class="small">Save</button></form>@else{{ number_format($line->deductions_omr,3) }}@endif</td><td><strong>{{ number_format($line->net_omr,3) }}</strong></td></tr>@endforeach
</tbody><tfoot><tr><th>Total OMR</th><th>{{ number_format($lines->sum('basic_omr'),3) }}</th><th>{{ number_format($lines->sum('allowances_omr'),3) }}</th><th>{{ number_format($lines->sum('deductions_omr'),3) }}</th><th>{{ number_format($lines->sum('net_omr'),3) }}</th></tr></tfoot></table></div></section>
@if($run->status === 'draft')<section class="section card"><h2>Post payroll accrual</h2><p class="help">Creates an expense debit and payroll payable credits. Review all amounts first. Posting is final; it does not pay employees.</p><form method="post" action="/hr/payroll/{{ $run->period }}/post">@csrf<button>Post to general ledger</button></form></section>@else<p class="notice">Posted {{ $run->posted_at }}. Payment has not been recorded.</p>@endif
@endsection
