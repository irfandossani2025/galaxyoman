<?php

namespace App\Http\Controllers;

use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrController extends Controller
{
    public function index()
    {
        $employees = DB::table('employees')->orderBy('employee_number')->get();
        $attendance = DB::table('attendance_records')->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
            ->select('attendance_records.*', 'employees.employee_number', 'employees.name')->orderByDesc('work_date')->limit(30)->get();
        $leave = DB::table('leave_requests')->join('employees', 'employees.id', '=', 'leave_requests.employee_id')
            ->select('leave_requests.*', 'employees.employee_number', 'employees.name')->orderByDesc('leave_requests.id')->limit(30)->get();
        $runs = DB::table('payroll_runs')->orderByDesc('period')->get();
        return view('hr', compact('employees', 'attendance', 'leave', 'runs'));
    }

    public function storeEmployee(Request $request)
    {
        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:40', 'unique:employees,employee_number'],
            'name' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:100'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'hire_date' => ['required', 'date'],
            'basic_salary_omr' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
            'allowances_omr' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
        ]);
        DB::table('employees')->insert([...$data, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Employee created.');
    }

    public function attendance(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,leave,rest_day'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        DB::table('attendance_records')->upsert(
            [[...$data, 'notes' => $data['notes'] ?? null, 'recorded_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now()]],
            ['employee_id', 'work_date'], ['status', 'notes', 'recorded_by', 'updated_at'],
        );
        return back()->with('message', 'Attendance saved.');
    }

    public function storeLeave(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'type' => ['required', 'in:annual,sick,unpaid,other'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $overlap = DB::table('leave_requests')->where('employee_id', $data['employee_id'])
            ->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'An active leave request already covers these dates.']);
        }
        DB::table('leave_requests')->insert([...$data, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Leave request recorded.');
    }

    public function decideLeave(Request $request, int $leave)
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);
        $changed = DB::table('leave_requests')->where('id', $leave)->where('status', 'pending')->update([
            'status' => $data['decision'], 'decided_by' => $request->user()->id,
            'decided_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($changed, 404);
        return back()->with('message', 'Leave decision saved.');
    }

    public function createPayroll(Request $request)
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m', 'unique:payroll_runs,period']]);
        $periodEnd = CarbonImmutable::createFromFormat('!Y-m-d', $data['period'].'-01')->endOfMonth()->toDateString();
        $employees = DB::table('employees')->where('status', 'active')->where('hire_date', '<=', $periodEnd)->get();
        if ($employees->isEmpty()) {
            throw ValidationException::withMessages(['period' => 'Add an active employee before creating payroll.']);
        }
        DB::transaction(function () use ($data, $employees, $request) {
            $run = DB::table('payroll_runs')->insertGetId([
                'period' => $data['period'], 'status' => 'draft', 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($employees as $employee) {
                $net = Decimal::milli($employee->basic_salary_omr) + Decimal::milli($employee->allowances_omr);
                DB::table('payroll_lines')->insert([
                    'payroll_run_id' => $run, 'employee_id' => $employee->id,
                    'basic_omr' => $employee->basic_salary_omr, 'allowances_omr' => $employee->allowances_omr,
                    'deductions_omr' => '0.000', 'net_omr' => Decimal::format($net),
                ]);
            }
        });
        return redirect('/hr/payroll/'.$data['period'])->with('message', 'Draft payroll created. Review each line before posting.');
    }

    public function payroll(string $period)
    {
        $run = DB::table('payroll_runs')->where('period', $period)->first();
        abort_unless($run, 404);
        $lines = DB::table('payroll_lines')->join('employees', 'employees.id', '=', 'payroll_lines.employee_id')
            ->where('payroll_run_id', $run->id)->select('payroll_lines.*', 'employees.employee_number', 'employees.name')
            ->orderBy('employees.employee_number')->get();
        return view('payroll', compact('run', 'lines'));
    }

    public function updatePayrollLine(Request $request, int $line)
    {
        $data = $request->validate(['deductions_omr' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/']]);
        $period = DB::transaction(function () use ($line, $data) {
            $row = DB::table('payroll_lines')->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
                ->where('payroll_lines.id', $line)->select('payroll_lines.*', 'payroll_runs.period', 'payroll_runs.status')
                ->lockForUpdate()->first();
            abort_unless($row && $row->status === 'draft', 404);
            $gross = Decimal::milli($row->basic_omr) + Decimal::milli($row->allowances_omr);
            $deductions = Decimal::milli($data['deductions_omr']);
            if ($deductions > $gross) {
                throw ValidationException::withMessages(['deductions_omr' => 'Deductions cannot exceed gross pay.']);
            }
            DB::table('payroll_lines')->where('id', $line)->update([
                'deductions_omr' => Decimal::format($deductions), 'net_omr' => Decimal::format($gross - $deductions),
            ]);
            return $row->period;
        });
        return redirect('/hr/payroll/'.$period)->with('message', 'Payroll line updated.');
    }

    public function postPayroll(Request $request, string $period)
    {
        DB::transaction(function () use ($period, $request) {
            $run = DB::table('payroll_runs')->where('period', $period)->lockForUpdate()->first();
            abort_unless($run && $run->status === 'draft', 404);
            $lines = DB::table('payroll_lines')->where('payroll_run_id', $run->id)->get();
            $gross = $deductions = $net = 0;
            foreach ($lines as $line) {
                $gross += Decimal::milli($line->basic_omr) + Decimal::milli($line->allowances_omr);
                $deductions += Decimal::milli($line->deductions_omr);
                $net += Decimal::milli($line->net_omr);
            }
            if ($gross <= 0 || $gross !== $deductions + $net) {
                throw ValidationException::withMessages(['payroll' => 'Payroll totals do not balance.']);
            }
            $accounts = DB::table('chart_accounts')->whereIn('code', ['5100', '2200', '2300'])
                ->where('active', true)->get()->keyBy('code');
            if ($accounts->count() !== 3) {
                throw ValidationException::withMessages(['payroll' => 'Set up payroll expense and payable accounts first.']);
            }
            $entry = DB::table('journal_entries')->insertGetId([
                'entry_date' => $period.'-01', 'reference' => 'PAY-'.$period, 'memo' => 'Monthly payroll accrual '.$period,
                'posted_at' => now(), 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ([['5100', $gross, 0], ['2200', 0, $net], ['2300', 0, $deductions]] as [$code, $debit, $credit]) {
                if ($debit === 0 && $credit === 0) continue;
                DB::table('journal_lines')->insert([
                    'journal_entry_id' => $entry, 'account_code' => $code, 'account_name' => $accounts[$code]->name,
                    'debit_omr' => Decimal::format($debit), 'credit_omr' => Decimal::format($credit),
                ]);
            }
            DB::table('payroll_runs')->where('id', $run->id)->update(['status' => 'posted', 'posted_at' => now(), 'updated_at' => now()]);
        });
        return redirect('/hr/payroll/'.$period)->with('message', 'Payroll posted to the general ledger. Bank payment remains to be recorded.');
    }
}
