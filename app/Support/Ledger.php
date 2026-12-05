<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Ledger
{
    /** Called inside the same transaction as the source document. */
    public static function post(string $date, string $reference, string $memo, int $userId, array $amounts): void
    {
        $totalDebits = $totalCredits = 0;
        $lines = [];
        $accounts = DB::table('chart_accounts')->whereIn('code', array_keys($amounts))->where('active', true)->get()->keyBy('code');
        foreach ($amounts as $code => [$debit, $credit]) {
            if (! $accounts->has($code)) {
                throw ValidationException::withMessages(['accounting' => "Active account {$code} is required before posting."]);
            }
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw ValidationException::withMessages(['accounting' => 'Invalid journal line.']);
            }
            $totalDebits += $debit;
            $totalCredits += $credit;
            if ($debit || $credit) $lines[] = [
                'account_code' => $code, 'account_name' => $accounts[$code]->name,
                'debit_omr' => Decimal::format($debit), 'credit_omr' => Decimal::format($credit),
            ];
        }
        if ($totalDebits === 0 || $totalDebits !== $totalCredits) {
            throw ValidationException::withMessages(['accounting' => 'The journal does not balance.']);
        }
        $id = DB::table('journal_entries')->insertGetId([
            'entry_date' => $date, 'reference' => $reference, 'memo' => $memo,
            'posted_at' => now(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert(array_map(fn ($line) => ['journal_entry_id' => $id, ...$line], $lines));
    }
}
