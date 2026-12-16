<tr data-goods-row>
    <td class="w-8 px-1 py-1 text-center" data-row-number>{{ is_numeric($index) ? $index + 1 : '' }}</td>
    <td class="py-1"><input type="text" name="items[{{ $index }}][name]" value="{{ $item['name'] ?? '' }}" maxlength="5000" required aria-label="Nama barang {{ is_numeric($index) ? $index + 1 : '' }}"></td>
    <td class="w-8 text-center"><button type="button" data-remove-goods class="px-2 py-2 text-red-700" aria-label="Hapus barang">&times;</button></td>
</tr>
