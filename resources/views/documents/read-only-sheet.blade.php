<section class="paper-sheet">
    <div class="paper-brand"><img src="{{ asset('assets/img/mms.png') }}" alt="MKM"><div><strong>PT MITSUBISHI KRAMA YUDHA MOTORS AND MANUFACTURING</strong><h2>SURAT MUAT BARANG</h2><p>Surat Muat Barang (SMB)</p></div><span class="paper-state">{{ $document->statusLabel() }}</span></div>
    <div class="paper-form-heading"><span>No. {{ $document->number }}</span><span>{{ $document->document_date->format('d/m/Y') }}</span></div>
    <div class="grid gap-x-4 gap-y-2 py-3 sm:grid-cols-2">
        @foreach([
            'Perusahaan / pembeli' => $document->company,
            'Tujuan' => $document->destination,
            'Jenis kendaraan' => $document->vehicle,
            'Nomor polisi' => $document->plate_number,
            'Departemen / shop' => data_get($document->form_details, 'department'),
            'Tanggal / jam keberangkatan' => $document->departure_at?->format('d/m/Y H:i').' WIB',
            'Nama driver' => $document->driver_name ?: data_get($document->form_details, 'loader_name'),
            'Nama penerima' => $document->receiver_name,
            'Dibuat oleh' => $document->creator?->name,
        ] as $label => $value)
        <div class="paper-input-line"><label>{{ $label }}</label><span class="min-h-7 flex-1 border-b border-slate-400 px-2 py-1 text-xs font-semibold">{{ trim($value ?? '') && trim($value ?? '') !== 'WIB' ? $value : '—' }}</span></div>
        @endforeach
    </div>
    @if($document->disposalRequest()) @include('documents.disposal-request') @endif
    @if($document->type === 'DISPOSAL')
    @php($netWeight = data_get($document->form_details, 'net_weight'))
    @php($grossWeight = data_get($document->form_details, 'gross_weight'))
    <div class="mb-3 grid grid-cols-3 overflow-hidden rounded-md border border-primary-border bg-primary-soft text-center">
        <div class="border-r border-primary-border p-2"><span class="block text-[9px] font-bold uppercase text-primary">Timbang 1</span><strong class="mt-1 block text-xs">{{ $netWeight !== null ? number_format((float) $netWeight, 2, ',', '.') . ' kg' : 'Belum diisi' }}</strong><small class="text-[8px] text-muted">Truck kosong</small></div>
        <div class="border-r border-primary-border p-2"><span class="block text-[9px] font-bold uppercase text-primary">Timbang 2</span><strong class="mt-1 block text-xs">{{ $grossWeight !== null ? number_format((float) $grossWeight, 2, ',', '.') . ' kg' : 'Belum diisi PPC' }}</strong><small class="text-[8px] text-muted">Truck isi</small></div>
        <div class="p-2"><span class="block text-[9px] font-bold uppercase text-primary">Selisih</span><strong class="mt-1 block text-xs">{{ $netWeight !== null && $grossWeight !== null ? number_format((float) $grossWeight - (float) $netWeight, 2, ',', '.') . ' kg' : 'Belum tersedia' }}</strong><small class="text-[8px] text-muted">Berat muatan</small></div>
    </div>
    @endif
    <div class="mb-2 flex items-center justify-between"><h3 class="text-xs font-bold uppercase">Barang yang dimuat</h3><span class="text-[10px] text-muted">{{ count($document->materialItems() ?: []) }} baris</span></div>
    @if($document->materialItems())
    <div class="hidden sm:block"><table class="paper-table w-full table-fixed text-[9px]"><colgroup><col class="w-[4%]"><col class="w-[12%]"><col class="w-[25%]"><col class="w-[10%]"><col class="w-[9%]"><col class="w-[10%]"><col class="w-[10%]"><col class="w-[20%]"></colgroup><thead><tr><th class="!p-1">No.</th><th class="!p-1">Kode</th><th class="!p-1">Nama barang</th><th class="!p-1">Jumlah</th><th class="!p-1">Satuan</th><th class="!p-1">Palet</th><th class="!p-1">Pos</th><th class="!p-1">Keterangan</th></tr></thead><tbody>@foreach($document->materialItems() as $item)<tr><td class="!p-1 text-center">{{ $loop->iteration }}</td><td class="!p-1 break-words">{{ $item['code'] ?? '-' }}</td><td class="!p-1 break-words">{{ $item['name'] }}</td><td class="!p-1 break-words text-right">{{ $item['quantity'] ?? 'Belum diisi PPC' }}</td><td class="!p-1 break-words">{{ $item['unit'] ?? '' }}</td><td class="!p-1 break-words">{{ $item['pallet'] ?? '-' }}</td><td class="!p-1 break-words">{{ $item['posts'] ?? '-' }}</td><td class="!p-1 break-words">{{ $item['remarks'] ?? '-' }}</td></tr>@endforeach</tbody></table></div>
    <div class="grid gap-2 sm:hidden">@foreach($document->materialItems() as $item)<article class="rounded-md border border-border p-2 text-[10px]"><div class="flex items-start justify-between gap-2"><strong class="break-words text-xs">{{ $loop->iteration }}. {{ $item['name'] }}</strong><span class="shrink-0 rounded bg-primary-soft px-2 py-1 font-bold text-primary">{{ $item['quantity'] ?? 'Belum diisi PPC' }} {{ $item['unit'] ?? '' }}</span></div><dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1"><div><dt class="text-muted">Kode</dt><dd class="break-words font-semibold">{{ $item['code'] ?? '-' }}</dd></div><div><dt class="text-muted">Palet / Pos</dt><dd class="break-words font-semibold">{{ $item['pallet'] ?? '-' }} / {{ $item['posts'] ?? '-' }}</dd></div>@if(!empty($item['remarks']))<div class="col-span-2"><dt class="text-muted">Keterangan</dt><dd class="break-words">{{ $item['remarks'] }}</dd></div>@endif</dl></article>@endforeach</div>
    @else<p class="whitespace-pre-line border border-border p-3 text-xs">{{ $document->goods_description }}</p>@endif
    @if($document->notes && !$document->disposalRequest())<div class="mt-3 border-t border-border pt-2"><strong class="text-[10px] uppercase">Catatan</strong><p class="mt-1 whitespace-pre-line text-xs">{{ $document->notes }}</p></div>@endif
</section>
