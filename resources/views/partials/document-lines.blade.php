<div class="table-wrap"><table><thead><tr><th>Description</th><th>Stock item (optional)</th><th>Quantity</th><th>Unit {{ $priceLabel }} (OMR)</th></tr></thead><tbody>
@for($i = 0; $i < 4; $i++)<tr>
    <td><input name="lines[{{ $i }}][description]" value="{{ old("lines.$i.description") }}" placeholder="{{ $priceLabel === 'price' ? 'Service or product' : 'Part or expense' }}" aria-label="Line {{ $i + 1 }} description"></td>
    <td><select name="lines[{{ $i }}][inventory_item_id]" aria-label="Line {{ $i + 1 }} stock item"><option value="">No stock movement</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected((string) old("lines.$i.inventory_item_id") === (string) $item->id)>{{ $item->sku }} · {{ $item->name }}</option>@endforeach</select></td>
    <td><input name="lines[{{ $i }}][quantity]" inputmode="decimal" value="{{ old("lines.$i.quantity") }}" placeholder="1.000" aria-label="Line {{ $i + 1 }} quantity"></td>
    <td><input name="lines[{{ $i }}][unit_price]" inputmode="decimal" value="{{ old("lines.$i.unit_price") }}" placeholder="0.000" aria-label="Line {{ $i + 1 }} unit {{ $priceLabel }}"></td>
</tr>@endfor
</tbody></table></div><p class="help">Fill one or more rows. Selecting a stock item records a {{ $priceLabel === 'price' ? 'stock issue' : 'stock receipt' }} automatically.</p>
