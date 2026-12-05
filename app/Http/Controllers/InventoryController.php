<?php

namespace App\Http\Controllers;

use App\Support\Decimal;
use App\Support\Ledger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function index()
    {
        $items = DB::table('inventory_items')->orderBy('sku')->get();
        $movements = DB::table('inventory_movements')->join('inventory_items', 'inventory_items.id', '=', 'inventory_movements.inventory_item_id')
            ->select('inventory_movements.*', 'inventory_items.sku')->orderByDesc('inventory_movements.id')->limit(40)->get();
        return view('inventory', compact('items', 'movements'));
    }

    public function storeItem(Request $request)
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:60', 'unique:inventory_items,sku'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:20'],
            'unit_cost_omr' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
        ]);
        DB::table('inventory_items')->insert([...$data, 'quantity' => '0.000', 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Inventory item created. Record a receipt to add stock.');
    }

    public function storeMovement(Request $request, int $item)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:receipt,issue'],
            'quantity' => ['required', 'regex:/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/'],
            'reference' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $delta = Decimal::milli($data['quantity']);
        if ($delta === 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be greater than zero.']);
        }
        DB::transaction(function () use ($item, $data, $delta, $request) {
            $record = DB::table('inventory_items')->where('id', $item)->lockForUpdate()->first();
            abort_unless($record, 404);
            $balance = Decimal::milli($record->quantity) + ($data['kind'] === 'receipt' ? $delta : -$delta);
            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient stock for this issue.']);
            }
            DB::table('inventory_items')->where('id', $item)->update(['quantity' => Decimal::format($balance), 'updated_at' => now()]);
            $movementId = DB::table('inventory_movements')->insertGetId([
                'inventory_item_id' => $item, 'kind' => $data['kind'], 'quantity' => Decimal::format($delta),
                'balance_after' => Decimal::format($balance), 'unit_cost_omr' => $record->unit_cost_omr,
                'reference' => $data['reference'], 'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $value = Decimal::multiply($delta, Decimal::milli($record->unit_cost_omr));
            if ($value > 0) {
                Ledger::post(now()->toDateString(), 'STK-'.$movementId,
                    'Manual stock '.$data['kind'].' '.$data['reference'], $request->user()->id,
                    $data['kind'] === 'receipt'
                        ? ['1300' => [$value, 0], '5400' => [0, $value]]
                        : ['5400' => [$value, 0], '1300' => [0, $value]]);
            }
        });
        return back()->with('message', 'Stock movement recorded.');
    }
}
