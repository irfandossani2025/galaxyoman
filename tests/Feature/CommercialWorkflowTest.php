<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CoreAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommercialWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchasing_receipts_sales_issues_and_settlements_balance_the_ledger(): void
    {
        $this->seed(CoreAccountsSeeder::class);
        $staff = User::create(['name'=>'Staff', 'email'=>'staff@example.test', 'password'=>'secret', 'role'=>'admin']);
        $customer = DB::table('customers')->insertGetId(['name'=>'Buyer', 'code'=>'B1']);
        $supplier = DB::table('suppliers')->insertGetId(['name'=>'Vendor', 'code'=>'V1']);
        $item = DB::table('inventory_items')->insertGetId(['sku'=>'H-1', 'name'=>'Hose', 'unit'=>'m', 'quantity'=>'0.000', 'unit_cost_omr'=>'0.000']);
        $this->actingAs($staff)->get('/sales')->assertOk();
        $this->get('/purchasing')->assertOk();
        $this->post('/purchasing/bills', [
            'reference'=>'V-001', 'supplier_id'=>$supplier, 'bill_date'=>'2026-12-01', 'due_date'=>'2026-12-31',
            'lines'=>[['description'=>'Hose roll', 'inventory_item_id'=>$item, 'quantity'=>'10.000', 'unit_price'=>'2.000']],
        ])->assertRedirect();
        $this->assertDatabaseHas('inventory_items', ['id'=>$item, 'quantity'=>'10.000', 'unit_cost_omr'=>'2.000']);
        $this->post('/sales/invoices', [
            'reference'=>'INV-001', 'customer_id'=>$customer, 'invoice_date'=>'2026-12-02', 'due_date'=>'2026-12-31',
            'lines'=>[
                ['description'=>'Hose', 'inventory_item_id'=>$item, 'quantity'=>'3.000', 'unit_price'=>'5.000'],
                ['description'=>'Installation', 'quantity'=>'1.000', 'unit_price'=>'4.000'],
            ],
        ])->assertRedirect();
        $this->assertDatabaseHas('inventory_items', ['id'=>$item, 'quantity'=>'7.000']);
        $this->assertDatabaseHas('sales_invoices', ['reference'=>'INV-001', 'total_omr'=>'19.000']);
        $invoice = DB::table('sales_invoices')->value('id');
        $bill = DB::table('suppliers_bills')->value('id');
        $this->post('/sales/invoices/'.$invoice.'/payments', ['amount'=>'20.000', 'paid_on'=>'2026-12-03', 'reference'=>'RCPT-BAD'])->assertSessionHasErrors('amount');
        $this->post('/sales/invoices/'.$invoice.'/payments', ['amount'=>'19.000', 'paid_on'=>'2026-12-03', 'reference'=>'RCPT-001'])->assertRedirect();
        $this->post('/purchasing/bills/'.$bill.'/payments', ['amount'=>'20.000', 'paid_on'=>'2026-12-04', 'reference'=>'PAY-001'])->assertRedirect();
        $this->assertDatabaseHas('sales_invoices', ['id'=>$invoice, 'paid_omr'=>'19.000']);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertEquals(84, DB::table('journal_lines')->sum('debit_omr'));
        $this->assertEquals(84, DB::table('journal_lines')->sum('credit_omr'));
    }

    public function test_customer_only_sees_own_invoices_and_cannot_post_documents(): void
    {
        $mine = DB::table('customers')->insertGetId(['name'=>'Mine', 'code'=>'M']);
        $other = DB::table('customers')->insertGetId(['name'=>'Other', 'code'=>'O']);
        DB::table('sales_invoices')->insert([
            'reference'=>'PRIVATE-INVOICE', 'customer_id'=>$other, 'invoice_date'=>'2026-12-01', 'due_date'=>'2026-12-01',
            'total_omr'=>'10.000', 'paid_omr'=>'0.000', 'created_by'=>User::create(['name'=>'Staff','email'=>'staff@example.test','password'=>'secret','role'=>'admin'])->id,
        ]);
        $user = User::create(['name'=>'Client','email'=>'client@example.test','password'=>'secret','role'=>'customer','customer_id'=>$mine]);
        $this->actingAs($user)->get('/sales')->assertOk()->assertDontSee('PRIVATE-INVOICE');
        $this->post('/sales/invoices', [])->assertForbidden();
        $this->get('/purchasing')->assertForbidden();
    }
}
