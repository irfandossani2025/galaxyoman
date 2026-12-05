<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PilotController extends Controller
{
    public function login() { return view('login'); }

    public function authenticate(Request $request)
    {
        $credentials = $request->validate(['email' => ['required','email'], 'password' => ['required','string']]);
        if (! Auth::attempt($credentials)) return back()->withErrors(['email' => 'The credentials do not match.'])->onlyInput('email');
        $request->session()->regenerate();
        return redirect()->intended('/dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/login');
    }

    private function customerScope($query, Request $request, string $column = 'customer_id')
    {
        return $request->user()->role === 'admin' ? $query : $query->where($column, $request->user()->customer_id ?? -1);
    }

    public function dashboard(Request $request)
    {
        $projects = $this->customerScope(DB::table('projects')->join('customers', 'customers.id', '=', 'projects.customer_id')
            ->select('projects.*', 'customers.name as customer_name'), $request, 'projects.customer_id')->orderBy('projects.id')->get();
        $machineCount = $this->customerScope(DB::table('machines'), $request)->count();
        $jobCount = DB::table('repair_jobs')->join('projects', 'projects.id', '=', 'repair_jobs.project_id');
        $jobCount = $this->customerScope($jobCount, $request, 'projects.customer_id')->count();
        $inventory = $request->user()->role === 'admin' ? DB::table('inventory_items')->orderBy('sku')->get() : collect();
        $journals = $request->user()->role === 'admin' ? DB::table('journal_entries')->join('journal_lines', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->select('journal_entries.*','journal_lines.account_code','journal_lines.account_name','journal_lines.debit_omr','journal_lines.credit_omr')->orderBy('journal_entries.id')->get() : collect();
        return view('dashboard', compact('projects','machineCount','jobCount','inventory','journals'));
    }

    public function project(Request $request, int $project)
    {
        $project = $this->customerScope(DB::table('projects'), $request)->where('id', $project)->first();
        abort_unless($project, 404);
        $site = DB::table('sites')->where('id', $project->site_id)->first();
        $machines = DB::table('machines')->join('machine_project','machine_project.machine_id','=','machines.id')
            ->where('machine_project.project_id',$project->id)->where('machines.customer_id',$project->customer_id)
            ->select('machines.*')->orderBy('machines.asset_tag')->get();
        $jobs = DB::table('repair_jobs')->where('project_id', $project->id)->orderByDesc('id')->get();
        $hoses = DB::table('hoses')->whereIn('machine_id', $machines->pluck('id'))->get()->groupBy('machine_id');
        $events = DB::table('service_events')->whereIn('machine_id', $machines->pluck('id'))->orderByDesc('occurred_on')->get()->groupBy('machine_id');
        $quotes = DB::table('quotations')->whereIn('repair_job_id', $jobs->pluck('id'))->get()->keyBy('repair_job_id');
        return view('project', compact('project','site','machines','jobs','hoses','events','quotes'));
    }

    public function requestRepair(Request $request, int $machine)
    {
        $machine = $this->customerScope(DB::table('machines'), $request)->where('id', $machine)->first();
        abort_unless($machine, 404);
        $data = $request->validate(['project_id' => ['required','integer'], 'description' => ['required','string','min:10','max:2000']]);
        $project = $this->customerScope(DB::table('projects'), $request)->where('id', $data['project_id'])->where('site_id', $machine->site_id)->first();
        abort_unless($project && $project->customer_id === $machine->customer_id && DB::table('machine_project')->where('machine_id',$machine->id)->where('project_id',$project->id)->exists(), 404);
        DB::table('repair_jobs')->insert(['project_id' => $project->id, 'machine_id' => $machine->id, 'reference' => 'R-'.Str::upper(Str::random(10)), 'description' => $data['description'], 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Repair request received.');
    }

    public function approveQuotation(Request $request, int $quotation)
    {
        $quote = DB::table('quotations')->join('repair_jobs','repair_jobs.id','=','quotations.repair_job_id')->join('projects','projects.id','=','repair_jobs.project_id')
            ->where('quotations.id', $quotation)->select('quotations.*','projects.customer_id','projects.id as project_id')->first();
        abort_unless($quote && ($request->user()->role === 'admin' || $quote->customer_id === $request->user()->customer_id), 404);
        DB::transaction(function () use ($quote) {
            $changed = DB::table('quotations')->where('id',$quote->id)->where('status','pending')->update(['status'=>'approved','approved_at'=>now(),'updated_at'=>now()]);
            if ($changed) DB::table('repair_jobs')->where('id',$quote->repair_job_id)->where('status','quoted')->update(['status'=>'approved','updated_at'=>now()]);
        });
        return redirect('/projects/'.$quote->project_id)->with('message', 'Quotation approved.');
    }

    public function complete(Request $request, int $job)
    {
        abort_unless($request->user()->role === 'admin', 403);
        $item = DB::table('repair_jobs')->where('id',$job)->first();
        abort_unless($item, 404);
        DB::table('repair_jobs')->where('id',$job)->where('status','approved')->update(['status'=>'completed','completed_at'=>now(),'updated_at'=>now()]);
        return redirect('/projects/'.$item->project_id)->with('message', 'Work marked complete.');
    }

    public function signOff(Request $request, int $job)
    {
        $item = DB::table('repair_jobs')->join('projects','projects.id','=','repair_jobs.project_id')->where('repair_jobs.id',$job)
            ->select('repair_jobs.*','projects.customer_id')->first();
        abort_unless($item && ($request->user()->role === 'admin' || $item->customer_id === $request->user()->customer_id), 404);
        DB::table('repair_jobs')->where('id',$job)->where('status','completed')->update(['status'=>'signed_off','signed_off_at'=>now(),'updated_at'=>now()]);
        return redirect('/projects/'.$item->project_id)->with('message', 'Work signed off.');
    }
}
