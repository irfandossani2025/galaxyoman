<?php

namespace App\Http\Controllers;

use App\Support\Decimal;
use App\Support\Ledger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommercialController extends Controller
{
    public function sales(Request $request)
    {
        $customers = DB::table('customers')->orderBy('name')->get();
        $items = DB::table('inventory_items')->orderBy('sku')->get();
        $invoices = DB::table('sales_invoices')->join('customers', 'customers.id', '=', 'sales_invoices.customer_id')
            ->select('sales_invoices.*', 'customers.name as party_name')
            ->when($request->user()->role !== 'admin', fn ($q) => $q->where('sales_invoices.customer_id', $request->user()->customer_id ?? -1))
            ->orderByDesc('sales_invoices.id')->limit(100)->get();
        return view('sales', compact('customers', 'items', 'invoices'));
    }

    public function suppliers()
    {
        $suppliers = DB::table('suppliers')->orderBy('name')->get();
        $items = DB::table('inventory_items')->orderBy('sku')->get();
        $bills = DB::table('suppliers_bills')->join('suppliers', 'suppliers.id', '=', 'suppliers_bills.supplier_id')
            ->select('suppliers_bills.*', 'suppliers.name as party_name')->orderByDesc('suppliers_bills.id')->limit(100)->get();
        return view('purchasing', compact('suppliers', 'items', 'bills'));
    }

    public function storeCustomer(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40', 'unique:customers,code'], 'name' => ['required', 'string', 'max:150']]);
        DB::table('customers')->insert([...$data, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Customer created.');
    }

    public function storeSupplier(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40', 'unique:suppliers,code'], 'name' => ['required', 'string', 'max:150']]);
        DB::table('suppliers')->insert([...$data, 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Supplier created.');
    }

    private function lines(Request $request): array
    {
        $request->merge(['lines' => collect($request->input('lines', []))
            ->filter(fn ($row) => filled($row['description'] ?? null) || filled($row['quantity'] ?? null) || filled($row['unit_price'] ?? null))
            ->values()->all()]);
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.description' => ['required', 'string', 'max:200'],
            'lines.*.inventory_item_id' => ['nullable', 'exists:inventory_items,id'],
            'lines.*.quantity' => ['required', 'regex:/^(0|[1-9][0-9]{0,4})(\.[0-9]{1,3})?$/'],
            'lines.*.unit_price' => ['required', 'regex:/^(0|[1-9][0-9]{0,5})(\.[0-9]{1,3})?$/'],
        ]);
        $lines = [];
        foreach ($data['lines'] as $row) {
            $quantity = Decimal::milli($row['quantity']);
            $price = Decimal::milli($row['unit_price']);
            if ($quantity === 0 || $price === 0) {
                throw ValidationException::withMessages(['lines' => 'Quantity and price must be greater than zero.']);
            }
            $lines[] = [...$row, 'inventory_item_id' => $row['inventory_item_id'] ?? null,
                'quantity_milli' => $quantity, 'price_milli' => $price,
                'amount_milli' => Decimal::multiply($quantity, $price)];
        }
        return $lines;
    }

    public function storeSale(Request $request)
    {
        $header = $request->validate([
            'reference' => ['required', 'string', 'max:80', 'unique:sales_invoices,reference'],
            'customer_id' => ['required', 'exists:customers,id'],
            'invoice_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
        ]);
        $lines = $this->lines($request);
        if (array_sum(array_column($lines, 'amount_milli')) > 999_999_999_999) {
            throw ValidationException::withMessages(['lines' => 'Invoice total exceeds the supported amount.']);
        }
        DB::transaction(function () use ($request, $header, $lines) {
            $total = array_sum(array_column($lines, 'amount_milli'));
            $id = DB::table('sales_invoices')->insertGetId([
                ...$header, 'total_omr' => Decimal::format($total), 'paid_omr' => '0.000',
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $service = $trading = $cost = 0;
            foreach ($lines as $line) {
                $itemId = $line['inventory_item_id'];
                if ($itemId) {
                    $item = DB::table('inventory_items')->where('id', $itemId)->lockForUpdate()->first();
                    $balance = Decimal::milli($item->quantity) - $line['quantity_milli'];
                    if ($balance < 0) throw ValidationException::withMessages(['lines' => 'Insufficient stock for '.$item->sku.'.']);
                    $lineCost = Decimal::multiply($line['quantity_milli'], Decimal::milli($item->unit_cost_omr));
                    $cost += $lineCost;
                    $trading += $line['amount_milli'];
                    DB::table('inventory_items')->where('id', $itemId)->update(['quantity' => Decimal::format($balance), 'updated_at' => now()]);
                    DB::table('inventory_movements')->insert([
                        'inventory_item_id' => $itemId, 'kind' => 'issue', 'quantity' => Decimal::format($line['quantity_milli']),
                        'balance_after' => Decimal::format($balance), 'unit_cost_omr' => $item->unit_cost_omr,
                        'reference' => $header['reference'], 'notes' => 'Sales invoice', 'created_by' => $request->user()->id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else $service += $line['amount_milli'];
                DB::table('sales_invoice_lines')->insert([
                    'sales_invoice_id' => $id, 'inventory_item_id' => $itemId, 'description' => $line['description'],
                    'quantity' => Decimal::format($line['quantity_milli']), 'unit_price_omr' => Decimal::format($line['price_milli']),
                    'amount_omr' => Decimal::format($line['amount_milli']),
                ]);
            }
            Ledger::post($header['invoice_date'], 'SI-'.$id, 'Sales invoice '.$header['reference'], $request->user()->id, [
                '1200' => [$total, 0], '4100' => [0, $service], '4200' => [0, $trading],
                '5300' => [$cost, 0], '1300' => [0, $cost],
            ]);
        });
        return back()->with('message', 'Sales invoice posted. VAT was not charged; confirm tax registration before issuing a legal invoice.');
    }

    public function storeBill(Request $request)
    {
        $header = $request->validate([
            'reference' => ['required', 'string', 'max:80', 'unique:suppliers_bills,reference'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'bill_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
        ]);
        $lines = $this->lines($request);
        if (array_sum(array_column($lines, 'amount_milli')) > 999_999_999_999) {
            throw ValidationException::withMessages(['lines' => 'Bill total exceeds the supported amount.']);
        }
        DB::transaction(function () use ($request, $header, $lines) {
            $total = array_sum(array_column($lines, 'amount_milli'));
            $id = DB::table('suppliers_bills')->insertGetId([
                ...$header, 'total_omr' => Decimal::format($total), 'paid_omr' => '0.000',
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $stock = $expense = 0;
            foreach ($lines as $line) {
                $itemId = $line['inventory_item_id'];
                if ($itemId) {
                    $item = DB::table('inventory_items')->where('id', $itemId)->lockForUpdate()->first();
                    $oldQuantity = Decimal::milli($item->quantity);
                    $newQuantity = $oldQuantity + $line['quantity_milli'];
                    $oldValue = Decimal::multiply($oldQuantity, Decimal::milli($item->unit_cost_omr));
                    $newCost = intdiv(($oldValue + $line['amount_milli']) * 1000 + intdiv($newQuantity, 2), $newQuantity);
                    DB::table('inventory_items')->where('id', $itemId)->update([
                        'quantity' => Decimal::format($newQuantity), 'unit_cost_omr' => Decimal::format($newCost), 'updated_at' => now(),
                    ]);
                    DB::table('inventory_movements')->insert([
                        'inventory_item_id' => $itemId, 'kind' => 'receipt', 'quantity' => Decimal::format($line['quantity_milli']),
                        'balance_after' => Decimal::format($newQuantity), 'unit_cost_omr' => Decimal::format($line['price_milli']),
                        'reference' => $header['reference'], 'notes' => 'Supplier bill', 'created_by' => $request->user()->id,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $stock += $line['amount_milli'];
                } else $expense += $line['amount_milli'];
                DB::table('supplier_bill_lines')->insert([
                    'suppliers_bill_id' => $id, 'inventory_item_id' => $itemId, 'description' => $line['description'],
                    'quantity' => Decimal::format($line['quantity_milli']), 'unit_cost_omr' => Decimal::format($line['price_milli']),
                    'amount_omr' => Decimal::format($line['amount_milli']),
                ]);
            }
            Ledger::post($header['bill_date'], 'PB-'.$id, 'Supplier bill '.$header['reference'], $request->user()->id, [
                '1300' => [$stock, 0], '5200' => [$expense, 0], '2100' => [0, $total],
            ]);
        });
        return back()->with('message', 'Supplier bill and stock receipts posted.');
    }

    public function receivePayment(Request $request, int $invoice)
    {
        $data = $request->validate(['amount' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
            'paid_on' => ['required', 'date'], 'reference' => ['required', 'string', 'max:80', 'unique:invoice_payments,reference']]);
        $this->settle($request, $invoice, $data, false);
        return back()->with('message', 'Customer payment recorded.');
    }

    public function paySupplier(Request $request, int $bill)
    {
        $data = $request->validate(['amount' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
            'paid_on' => ['required', 'date'], 'reference' => ['required', 'string', 'max:80', 'unique:supplier_payments,reference']]);
        $this->settle($request, $bill, $data, true);
        return back()->with('message', 'Supplier payment recorded.');
    }

    private function settle(Request $request, int $id, array $data, bool $supplier): void
    {
        $amount = Decimal::milli($data['amount']);
        if ($amount === 0) throw ValidationException::withMessages(['amount' => 'Payment must be greater than zero.']);
        $table = $supplier ? 'suppliers_bills' : 'sales_invoices';
        $paymentTable = $supplier ? 'supplier_payments' : 'invoice_payments';
        $foreignKey = $supplier ? 'suppliers_bill_id' : 'sales_invoice_id';
        DB::transaction(function () use ($request, $id, $data, $supplier, $amount, $table, $paymentTable, $foreignKey) {
            $document = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($document, 404);
            $paid = Decimal::milli($document->paid_omr) + $amount;
            if ($paid > Decimal::milli($document->total_omr)) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the outstanding balance.']);
            }
            DB::table($table)->where('id', $id)->update(['paid_omr' => Decimal::format($paid), 'updated_at' => now()]);
            $payment = DB::table($paymentTable)->insertGetId([
                $foreignKey => $id, 'paid_on' => $data['paid_on'], 'amount_omr' => Decimal::format($amount),
                'reference' => $data['reference'], 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Ledger::post($data['paid_on'], ($supplier ? 'SP-' : 'RP-').$payment,
                ($supplier ? 'Supplier payment ' : 'Customer receipt ').$data['reference'], $request->user()->id,
                $supplier ? ['2100' => [$amount, 0], '1100' => [0, $amount]] : ['1100' => [$amount, 0], '1200' => [0, $amount]]);
        });
    }
}
