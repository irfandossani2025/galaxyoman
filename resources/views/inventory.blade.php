@extends('layout')
@section('title', 'Inventory · Galaxy ERP')
@section('content')
<div class="eyebrow">Warehouse · Parts & trading stock</div><h1>Inventory control</h1>
<p class="muted">Each receipt or issue leaves a stock movement record. Quantities use three decimal places.</p>
<section class="section"><div class="card"><h2>New item</h2><form method="post" action="/inventory/items">@csrf<div class="form-grid">
    <div><label for="sku">SKU</label><input id="sku" name="sku" value="{{ old('sku') }}" required></div>
    <div><label for="item-name">Name</label><input id="item-name" name="name" value="{{ old('name') }}" required></div>
    <div><label for="unit">Unit</label><input id="unit" name="unit" value="{{ old('unit') }}" placeholder="m / ea" required></div>
    <div><label for="unit-cost">Unit cost (OMR)</label><input id="unit-cost" name="unit_cost_omr" inputmode="decimal" value="{{ old('unit_cost_omr', '0.000') }}" required></div>
    </div><button class="action">Create item</button></form></div></section>
<section class="section"><h2>Stock on hand</h2><div class="grid">@forelse($items as $item)<div class="card"><div class="eyebrow">{{ $item->sku }}</div><h2>{{ $item->name }}</h2><div class="stat">{{ number_format($item->quantity, 3) }} <small>{{ $item->unit }}</small></div><p class="help">Unit cost: OMR {{ number_format($item->unit_cost_omr, 3) }}</p>
    <form method="post" action="/inventory/items/{{ $item->id }}/movements">@csrf<div class="form-grid">
        <div><label for="kind-{{ $item->id }}">Movement</label><select id="kind-{{ $item->id }}" name="kind"><option value="receipt">Receive stock</option><option value="issue">Issue stock</option></select></div>
        <div><label for="qty-{{ $item->id }}">Quantity</label><input id="qty-{{ $item->id }}" name="quantity" inputmode="decimal" required placeholder="1.000"></div>
        <div><label for="ref-{{ $item->id }}">Document / job reference</label><input id="ref-{{ $item->id }}" name="reference" required></div>
        <div><label for="note-{{ $item->id }}">Note</label><input id="note-{{ $item->id }}" name="notes"></div>
    </div><button class="action small">Record movement</button></form></div>@empty<div class="card">Add an item to start tracking stock.</div>@endforelse</div></section>
<section class="section"><h2>Recent stock movements</h2><div class="card table-wrap"><table><thead><tr><th>Date</th><th>SKU</th><th>Movement</th><th>Quantity</th><th>Balance after</th><th>Reference</th></tr></thead><tbody>@foreach($movements as $movement)<tr><td>{{ $movement->created_at }}</td><td>{{ $movement->sku }}</td><td>{{ ucfirst($movement->kind) }}</td><td>{{ number_format($movement->quantity,3) }}</td><td>{{ number_format($movement->balance_after,3) }}</td><td>{{ $movement->reference }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
