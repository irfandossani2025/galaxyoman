<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CoreAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ErpCoreTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'secret', 'role' => 'admin']);
    }

    public function test_customer_cannot_see_finance_stock_or_employee_salary_pages(): void
    {
        $customer = User::create(['name' => 'Client', 'email' => 'client@example.test', 'password' => 'secret', 'role' => 'customer']);
        foreach (['/accounting', '/inventory', '/hr', '/hr/payroll/2026-12'] as $path) {
            $this->actingAs($customer)->get($path)->assertForbidden();
        }
        $this->actingAs($customer)->post('/accounting/accounts', ['code' => '9999', 'name' => 'Private', 'type' => 'asset'])->assertForbidden();
        $this->assertDatabaseCount('chart_accounts', 0);
    }

    public function test_only_balanced_journals_post_and_trial_balance_renders(): void
    {
        $this->seed(CoreAccountsSeeder::class);
        $this->actingAs($this->staff())->get('/accounting')->assertOk()->assertSee('Trial balance');
        $payload = ['entry_date' => '2026-12-06', 'reference' => 'JE-002', 'memo' => 'Bank transfer',
            'lines' => [
                ['account_code' => '1100', 'debit' => '12.345', 'credit' => ''],
                ['account_code' => '3100', 'debit' => '', 'credit' => '12.344'],
            ]];
        $this->post('/accounting/journals', $payload)->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('journal_entries', 0);
        $payload['lines'][1]['credit'] = '12.345';
        $this->post('/accounting/journals', $payload)->assertRedirect();
        $this->assertDatabaseHas('journal_entries', ['reference' => 'JE-002']);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->get('/accounting')->assertOk()->assertSee('12.345');
    }

    public function test_stock_issues_cannot_go_negative_and_have_a_movement_record(): void
    {
        $this->seed(CoreAccountsSeeder::class);
        $staff = $this->staff();
        $item = DB::table('inventory_items')->insertGetId(['sku' => 'H-1', 'name' => 'Hose', 'unit' => 'm', 'quantity' => '0.000', 'unit_cost_omr' => '1.500']);
        $this->actingAs($staff)->get('/inventory')->assertOk();
        $this->post("/inventory/items/$item/movements", ['kind' => 'receipt', 'quantity' => '2.250', 'reference' => 'GRN-1'])->assertRedirect();
        $this->post("/inventory/items/$item/movements", ['kind' => 'issue', 'quantity' => '2.251', 'reference' => 'JOB-1'])->assertSessionHasErrors('quantity');
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->post("/inventory/items/$item/movements", ['kind' => 'issue', 'quantity' => '1.125', 'reference' => 'JOB-1'])->assertRedirect();
        $this->assertDatabaseHas('inventory_items', ['id' => $item, 'quantity' => '1.125']);
        $this->assertDatabaseHas('inventory_movements', ['reference' => 'JOB-1', 'balance_after' => '1.125']);
    }

    public function test_payroll_draft_posts_once_and_keeps_a_balanced_ledger(): void
    {
        $this->seed(CoreAccountsSeeder::class);
        $this->actingAs($this->staff())->post('/hr/employees', [
            'employee_number' => 'E001', 'name' => 'Demo Technician', 'department' => 'Workshop',
            'hire_date' => '2026-01-01', 'basic_salary_omr' => '150.000', 'allowances_omr' => '50.000',
        ])->assertRedirect();
        $this->get('/hr')->assertOk()->assertSee('Demo Technician');
        $this->post('/hr/payroll', ['period' => '2026-02'])->assertRedirect('/hr/payroll/2026-02');
        $line = DB::table('payroll_lines')->value('id');
        $this->post('/hr/payroll/lines/'.$line, ['deductions_omr' => '201.000'])->assertSessionHasErrors('deductions_omr');
        $this->post('/hr/payroll/lines/'.$line, ['deductions_omr' => '10.000'])->assertRedirect();
        $this->post('/hr/payroll/2026-02/post')->assertRedirect();
        $this->post('/hr/payroll/2026-02/post')->assertNotFound();
        $this->assertDatabaseHas('payroll_lines', ['id' => $line, 'net_omr' => '190.000']);
        $this->assertDatabaseHas('journal_entries', ['reference' => 'PAY-2026-02']);
        $this->assertEquals(200, DB::table('journal_lines')->sum('debit_omr'));
        $this->assertEquals(200, DB::table('journal_lines')->sum('credit_omr'));
    }
}
