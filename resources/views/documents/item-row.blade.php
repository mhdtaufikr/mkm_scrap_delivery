<tr data-goods-row><td data-row-number>{{ is_numeric($index) ? $index + 1 : '' }}</td>
@foreach(['code'=>['text',60], 'name'=>['text',!empty($lockName) ? 5000 : 255], 'quantity'=>['number',null], 'unit'=>['text',30], 'pallet'=>['text',60], 'posts'=>['text',60], 'remarks'=>['text',255]] as $field=>[$inputType,$max])
<td>
@if(!empty($lockName) && $field === 'name')
    <input type="hidden" name="items[{{ $index }}][name]" value="{{ $item['name'] ?? '' }}">
    <div class="whitespace-pre-line break-words px-1 py-1 text-left leading-4">{{ $item['name'] ?? '' }}</div>
@else
    <input type="{{ $inputType }}" name="items[{{ $index }}][{{ $field }}]" value="{{ $item[$field] ?? '' }}" aria-label="{{ ['code' => 'Kode', 'name' => 'Nama barang', 'quantity' => 'Jumlah', 'unit' => 'Satuan', 'pallet' => 'Palet', 'posts' => 'Pos', 'remarks' => 'Keterangan'][$field] }} barang {{ is_numeric($index) ? $index + 1 : '' }}" @required(in_array($field,['name','quantity','unit'])) @if($max) maxlength="{{ $max }}" @endif @if($inputType === 'number') min="{{ $field === 'quantity' ? '0.000001' : '0' }}" step="{{ $field === 'quantity' ? 'any' : '1' }}" @endif>
@endif
</td>
@endforeach
@if(empty($lockName))<td><button type="button" data-remove-goods class="px-2 py-2 text-red-700" aria-label="Hapus barang">&times;</button></td>@endif</tr>
