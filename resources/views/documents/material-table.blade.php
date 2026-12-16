<div class="my-3 rounded-lg border border-primary-border bg-primary-soft p-3 text-xs text-primary">Material dari {{ $document->creator?->name }}. Seluruh material tetap dalam satu dokumen dan tidak dapat diubah oleh PPC.</div>
<div class="overflow-x-auto"><table class="paper-table"><thead><tr><th>No.</th><th>Kode</th><th>Nama barang</th><th>Jumlah</th><th>Satuan</th><th>Palet</th><th>Pos</th><th>Keterangan</th></tr></thead><tbody>
@foreach($document->materialItems() ?? [] as $item)<tr><td>{{ $loop->iteration }}</td>@foreach(['code','name','quantity','unit','pallet','posts','remarks'] as $key)<td>{{ $item[$key] ?? '' }}</td>@endforeach</tr>@endforeach
</tbody></table></div>
