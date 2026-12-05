<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CoreAccountsSeeder::class);
        // Intentionally synthetic records. No real client, price, or accounting data.
        $customer = DB::table('customers')->insertGetId(['name'=>'Demo Industrial Customer','code'=>'DEMO-01','created_at'=>now(),'updated_at'=>now()]);
        $site = DB::table('sites')->insertGetId(['customer_id'=>$customer,'name'=>'Muscat Service Yard','location'=>'Muscat, Oman','created_at'=>now(),'updated_at'=>now()]);
        $project = DB::table('projects')->insertGetId(['customer_id'=>$customer,'site_id'=>$site,'name'=>'Hydraulic Fleet Service','reference'=>'PRJ-DEMO-001','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        $machine1 = DB::table('machines')->insertGetId(['customer_id'=>$customer,'site_id'=>$site,'asset_tag'=>'EX-101','make_model'=>'Demo Excavator','serial_number'=>'DEMO-EX-101','created_at'=>now(),'updated_at'=>now()]);
        $machine2 = DB::table('machines')->insertGetId(['customer_id'=>$customer,'site_id'=>$site,'asset_tag'=>'LD-204','make_model'=>'Demo Wheel Loader','serial_number'=>'DEMO-LD-204','created_at'=>now(),'updated_at'=>now()]);
        DB::table('machine_project')->insert([['machine_id'=>$machine1,'project_id'=>$project],['machine_id'=>$machine2,'project_id'=>$project]]);
        $hose1 = DB::table('hoses')->insertGetId(['machine_id'=>$machine1,'assembly_tag'=>'HA-0001','specification'=>'DN19 hydraulic hose · 2-wire · 1.5 m','installed_on'=>'2026-11-17','status'=>'in_service','created_at'=>now(),'updated_at'=>now()]);
        DB::table('hoses')->insert(['machine_id'=>$machine2,'assembly_tag'=>'HA-0002','specification'=>'DN12 hydraulic hose · 4-wire · 2 m','installed_on'=>'2026-11-28','status'=>'in_service','created_at'=>now(),'updated_at'=>now()]);
        $job = DB::table('repair_jobs')->insertGetId(['project_id'=>$project,'machine_id'=>$machine1,'hose_id'=>$hose1,'reference'=>'R-DEMO-001','description'=>'Replace worn boom line assembly and pressure test.','status'=>'quoted','created_at'=>now(),'updated_at'=>now()]);
        DB::table('quotations')->insert(['repair_job_id'=>$job,'reference'=>'Q-DEMO-001','amount_omr'=>'125.000','vat_omr'=>'0.000','status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        DB::table('service_events')->insert(['machine_id'=>$machine1,'hose_id'=>$hose1,'event_type'=>'installation','notes'=>'Demo assembly installed and pressure tested.','occurred_on'=>'2026-11-17','created_at'=>now(),'updated_at'=>now()]);
        DB::table('inventory_items')->insert([
            ['sku'=>'HS-DN19','name'=>'DN19 hydraulic hose (metre)','unit'=>'m','quantity'=>'32.000','unit_cost_omr'=>'4.750','created_at'=>now(),'updated_at'=>now()],
            ['sku'=>'FT-19-90','name'=>'DN19 90° fitting','unit'=>'ea','quantity'=>'14.000','unit_cost_omr'=>'2.250','created_at'=>now(),'updated_at'=>now()],
        ]);
        $entry = DB::table('journal_entries')->insertGetId(['entry_date'=>'2026-12-01','reference'=>'JE-DEMO-001','memo'=>'Illustrative inventory purchase','created_at'=>now(),'updated_at'=>now()]);
        DB::table('journal_lines')->insert([
            ['journal_entry_id'=>$entry,'account_code'=>'1300','account_name'=>'Inventory','debit_omr'=>'50.000','credit_omr'=>'0.000'],
            ['journal_entry_id'=>$entry,'account_code'=>'2100','account_name'=>'Accounts payable','debit_omr'=>'0.000','credit_omr'=>'50.000'],
        ]);

        // Production credentials must be set privately in the Plesk .env before seeding.
        if (($email = env('DEMO_ADMIN_EMAIL')) && ($password = env('DEMO_ADMIN_PASSWORD'))) User::create(['name'=>'Galaxy Staff','email'=>$email,'password'=>$password,'role'=>'admin']);
        if (($email = env('DEMO_CUSTOMER_EMAIL')) && ($password = env('DEMO_CUSTOMER_PASSWORD'))) User::create(['name'=>'Demo Customer','email'=>$email,'password'=>$password,'role'=>'customer','customer_id'=>$customer]);
    }
}
