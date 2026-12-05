<?php

namespace App\Http\Controllers;

use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingController extends Controller
{
    public function index()
    {
        $accounts = DB::table('chart_accounts')->orderBy('code')->get();
        $entries = DB::table('journal_entries')->orderByDesc('entry_date')->orderByDesc('id')->limit(30)->get();
        $balances = DB::table('journal_lines')->select('account_code')
            ->selectRaw('SUM(debit_omr) AS debits, SUM(credit_omr) AS credits')
            ->groupBy('account_code')->get()->keyBy('account_code');
        $lines = DB::table('journal_lines')->whereIn('journal_entry_id', $entries->pluck('id'))->orderBy('id')->get()->groupBy('journal_entry_id');
        return view('accounting', compact('accounts', 'entries', 'balances', 'lines'));
    }

    public function storeAccount(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z0-9-]{2,20}$/', 'unique:chart_accounts,code'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:asset,liability,equity,income,expense'],
        ]);
        DB::table('chart_accounts')->insert([...$data, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Account created.');
    }

    public function storeJournal(Request $request)
    {
        $request->merge(['lines' => collect($request->input('lines', []))
            ->filter(fn ($line) => filled($line['account_code'] ?? null) || filled($line['debit'] ?? null) || filled($line['credit'] ?? null))
            ->values()->all()]);
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:80', 'unique:journal_entries,reference'],
            'memo' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:20'],
            'lines.*.account_code' => ['required', 'string', 'exists:chart_accounts,code'],
            'lines.*.debit' => ['nullable', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
        ]);

        $accounts = DB::table('chart_accounts')->whereIn('code', collect($data['lines'])->pluck('account_code'))
            ->where('active', true)->get()->keyBy('code');
        $debits = $credits = 0;
        $lines = [];
        foreach ($data['lines'] as $row) {
            $account = $accounts->get($row['account_code']);
            $debit = Decimal::milli($row['debit'] ?? '0');
            $credit = Decimal::milli($row['credit'] ?? '0');
            if (! $account || ($debit > 0) === ($credit > 0)) {
                throw ValidationException::withMessages(['lines' => 'Each line needs an active account and either a debit or a credit.']);
            }
            $debits += $debit;
            $credits += $credit;
            $lines[] = ['account_code' => $account->code, 'account_name' => $account->name,
                'debit_omr' => Decimal::format($debit), 'credit_omr' => Decimal::format($credit)];
        }
        if ($debits !== $credits || $debits === 0) {
            throw ValidationException::withMessages(['lines' => 'Debits and credits must balance in OMR to three decimal places.']);
        }
        DB::transaction(function () use ($data, $lines, $request) {
            $entry = DB::table('journal_entries')->insertGetId([
                'entry_date' => $data['entry_date'], 'reference' => $data['reference'], 'memo' => $data['memo'],
                'posted_at' => now(), 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('journal_lines')->insert(array_map(fn ($line) => ['journal_entry_id' => $entry, ...$line], $lines));
        });
        return back()->with('message', 'Balanced journal posted.');
    }
}
