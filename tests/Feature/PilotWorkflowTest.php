<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PilotWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_cannot_access_another_customers_project_or_machine(): void
    {
        $owner = DB::table('customers')->insertGetId(['name'=>'Owner','code'=>'OWN']);
        $other = DB::table('customers')->insertGetId(['name'=>'Other','code'=>'OTH']);
        $site = DB::table('sites')->insertGetId(['customer_id'=>$owner,'name'=>'Site']);
        $project = DB::table('projects')->insertGetId(['customer_id'=>$owner,'site_id'=>$site,'name'=>'Project','reference'=>'P1']);
        $machine = DB::table('machines')->insertGetId(['customer_id'=>$owner,'site_id'=>$site,'asset_tag'=>'M1']);
        $user = User::create(['name'=>'Other customer','email'=>'other@example.test','password'=>'secret','role'=>'customer','customer_id'=>$other]);

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertDontSee('P1');
        $this->actingAs($user)->get('/projects/'.$project)->assertNotFound();
        $this->actingAs($user)->post('/machines/'.$machine.'/requests', ['project_id'=>$project,'description'=>'A leaking hose needs repair'])->assertNotFound();
        $this->assertDatabaseCount('repair_jobs', 0);
    }

    public function test_quotation_approval_and_sign_off_follow_job_state(): void
    {
        $customer = DB::table('customers')->insertGetId(['name'=>'Customer','code'=>'CUS']);
        $site = DB::table('sites')->insertGetId(['customer_id'=>$customer,'name'=>'Site']);
        $project = DB::table('projects')->insertGetId(['customer_id'=>$customer,'site_id'=>$site,'name'=>'Project','reference'=>'P1']);
        $machine = DB::table('machines')->insertGetId(['customer_id'=>$customer,'site_id'=>$site,'asset_tag'=>'M1']);
        $job = DB::table('repair_jobs')->insertGetId(['project_id'=>$project,'machine_id'=>$machine,'reference'=>'R1','description'=>'Repair','status'=>'quoted']);
        $quote = DB::table('quotations')->insertGetId(['repair_job_id'=>$job,'reference'=>'Q1','amount_omr'=>100,'status'=>'pending']);
        $user = User::create(['name'=>'Customer','email'=>'customer@example.test','password'=>'secret','role'=>'customer','customer_id'=>$customer]);
        $admin = User::create(['name'=>'Admin','email'=>'admin@example.test','password'=>'secret','role'=>'admin']);
        DB::table('machine_project')->insert(['machine_id'=>$machine,'project_id'=>$project]);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/projects/'.$project)->assertOk()->assertSee('M1');
        $this->actingAs($user)->post('/jobs/'.$job.'/sign-off')->assertRedirect();
        $this->assertDatabaseHas('repair_jobs', ['id'=>$job,'status'=>'quoted']);
        $this->actingAs($user)->post('/quotations/'.$quote.'/approve')->assertRedirect();
        $this->assertDatabaseHas('repair_jobs', ['id'=>$job,'status'=>'approved']);
        $this->actingAs($user)->post('/jobs/'.$job.'/complete')->assertForbidden();
        $this->actingAs($admin)->post('/jobs/'.$job.'/complete')->assertRedirect();
        $this->actingAs($user)->post('/jobs/'.$job.'/sign-off')->assertRedirect();
        $this->assertDatabaseHas('repair_jobs', ['id'=>$job,'status'=>'signed_off']);
    }
}
