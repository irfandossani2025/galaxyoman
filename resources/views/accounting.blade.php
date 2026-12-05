@extends('layout')
@section('title', 'Accounting · Galaxy ERP')
@section('content')
<div class="eyebrow">Finance · OMR</div><h1>Accounting</h1>
<p class="muted">Chart of accounts, balanced journal posting and trial balances. Tax invoicing is disabled until VAT registration is confirmed.</p>
<div class="grid">
    <section class="card"><h2>Add account</h2><form method="post" action="/accounting/accounts">@csrf
        <div class="form-grid"><div><label for="code">Code</label><input id="code" name="code" value="{{ old('code') }}" required placeholder="6100"></div>
        <div><label for="account-name">Name</label><input id="account-name" name="name" value="{{ old('name') }}" required></div>
        <div><label for="type">Type</label><select id="type" name="type">@foreach(['asset','liability','equity','income','expense'] as $type)<option value="{{ $type }}">{{ ucfirst($type) }}</option>@endforeach</select></div></div>
        <button class="action">Add account</button></form></section>
    <section class="card"><h2>Posting controls</h2><p>Journal entries are posted only when total debits equal total credits. Posted entries cannot be edited from the application.</p><p class="help">Amounts use three decimal places in Omani rials. Corrections require a new reversing entry.</p></section>
</div>
<section class="section"><h2>Post a journal entry</h2><div class="card"><form method="post" action="/accounting/journals">@csrf
    <div class="form-grid"><div><label for="entry-date">Date</label><input id="entry-date" name="entry_date" type="date" value="{{ old('entry_date', now()->toDateString()) }}" required></div>
    <div><label for="reference">Unique reference</label><input id="reference" name="reference" value="{{ old('reference') }}" required placeholder="JE-2026-001"></div>
    <div><label for="memo">Description</label><input id="memo" name="memo" value="{{ old('memo') }}" required></div></div>
    <div class="table-wrap"><table><thead><tr><th>Account</th><th>Debit OMR</th><th>Credit OMR</th></tr></thead><tbody>
        @for($i = 0; $i < 4; $i++)<tr><td><select name="lines[{{ $i }}][account_code]"><option value="">Select account</option>@foreach($accounts->where('active', true) as $account)<option value="{{ $account->code }}" @selected(old("lines.$i.account_code") === $account->code)>{{ $account->code }} · {{ $account->name }}</option>@endforeach</select></td><td><input name="lines[{{ $i }}][debit]" inputmode="decimal" value="{{ old("lines.$i.debit") }}" placeholder="0.000"></td><td><input name="lines[{{ $i }}][credit]" inputmode="decimal" value="{{ old("lines.$i.credit") }}" placeholder="0.000"></td></tr>@endfor
    </tbody></table></div><p class="help">Use two or more lines. Leave unused rows empty.</p><button>Post balanced entry</button>
</form></div></section>
<section class="section"><h2>Trial balance</h2><div class="card table-wrap"><table><thead><tr><th>Account</th><th>Type</th><th>Debit total</th><th>Credit total</th><th>Balance</th></tr></thead><tbody>
@foreach($accounts as $account)@php($balance = $balances->get($account->code))<tr><td>{{ $account->code }} · {{ $account->name }}</td><td>{{ ucfirst($account->type) }}</td><td>{{ number_format($balance->debits ?? 0, 3) }}</td><td>{{ number_format($balance->credits ?? 0, 3) }}</td><td>{{ number_format(($balance->debits ?? 0) - ($balance->credits ?? 0), 3) }}</td></tr>@endforeach
</tbody></table></div></section>
<section class="section"><h2>Recent journal entries</h2><div class="grid">@forelse($entries as $entry)<div class="card"><div class="row"><strong>{{ $entry->reference }}</strong><span class="tag">Posted</span></div><p>{{ $entry->entry_date }} · {{ $entry->memo }}</p>@foreach($lines->get($entry->id, collect()) as $line)<div class="row"><small>{{ $line->account_code }} · {{ $line->account_name }}</small><small>Dr {{ number_format($line->debit_omr, 3) }} / Cr {{ number_format($line->credit_omr, 3) }}</small></div>@endforeach</div>@empty<div class="card">No journal entries yet.</div>@endforelse</div></section>
@endsection
