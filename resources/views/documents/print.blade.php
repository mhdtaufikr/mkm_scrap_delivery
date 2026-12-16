<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $document->number }} - {{ ['smb'=>'SMB','delivery'=>'Surat Jalan','release'=>'Surat Pengeluaran Barang'][$template] }}</title>@vite(['resources/css/app.css','resources/js/app.js'])
@if($template === 'release')<style>@page { size: A4 portrait; margin: 10mm; }</style>@endif
@include('pwa.head')
</head><body class="document-print-page">
<div class="no-print mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 p-3"><a href="{{ route('documents.show',$document) }}" class="btn btn-secondary">Kembali ke dokumen</a><div class="flex flex-wrap gap-2">@foreach(['smb'=>'SMB','delivery'=>'Surat Jalan','release'=>'Surat Pengeluaran Barang'] as $key=>$label)<a class="btn btn-secondary" href="{{ route('documents.print',[$document,'template'=>$key]) }}" @if($template === $key) aria-current="page" @endif>{{ $label }}</a>@endforeach<button type="button" class="btn" data-print>Cetak / Simpan PDF</button></div></div>
<p class="no-print mx-auto max-w-5xl px-3 pb-3 text-xs text-muted">{{ $document->status === 'COMPLETED' ? 'Dokumen selesai. Nama dan waktu persetujuan berasal dari catatan proses dokumen.' : 'Pratinjau dokumen. Proses pengeluaran barang belum selesai.' }} Kolom tanda tangan disediakan untuk pihak yang terkait.</p>
@if($template === 'release' && $document->disposalRequest())
<div class="disposal-letter-preview">@include('documents.disposal-letter', ['editable'=>false])</div>
@else
<div class="paper-preview-scroll"><main class="paper-sheet paper-print-sheet {{ $template === 'release' ? 'paper-letter' : '' }} {{ count($document->items ?? []) > 10 ? 'paper-density-high' : '' }}">
@php
$details = $document->form_details ?? [];
$disposalRequest = $document->disposalRequest();
$items = $document->materialItems() ?: [['name'=>$document->goods_description,'quantity'=>'','unit'=>'']];
$line = fn($key) => data_get($details,$key) ?: '................................';
$approval = fn($role) => $document->printedApproval($role);
$procApproval = $approval('PROC_DH');
$hraApproval = $approval('HRD');
$releaseEvent = $document->events->where('action', 'release')->last();
$person = fn($event) => $event?->actual_actor_name ?: $event?->security_officer_name ?: $event?->user?->name;
$date = fn($value, $fallback) => \Illuminate\Support\Carbon::parse($value ?: $fallback)->translatedFormat('d M Y');
$letterCity = data_get($details, 'letter_city') ?: (str_contains($document->number, '/JKT/') ? 'Jakarta' : $document->destination);
$recipientHr = data_get($details, 'recipient_hr') ?: $person($hraApproval) ?: 'HR & GA Safety';
$recipientPpc = data_get($details, 'recipient_ppc') ?: $document->ppcCompleter?->name ?: $document->creator?->name ?: 'PPC';
$salesReference = data_get($details, 'sales_reference') ?: $document->workflow_reference ?: $document->number;
$salesReferenceDate = $date(data_get($details, 'sales_reference_date'), $document->document_date);
$originDepartment = data_get($details, 'origin_department') ?: data_get($details, 'department') ?: $document->creator?->department ?: $document->creator?->section ?: 'PPC';
$disposalDate = $date(data_get($details, 'disposal_date'), $document->document_date);
$saleDate = $date(data_get($details, 'sale_date'), $document->departure_at ?: $document->document_date);
$saleTime = data_get($details, 'sale_time') ?: $document->departure_at?->format('H:i') ?: $releaseEvent?->created_at?->format('H:i') ?: '-';
$buyerContact = data_get($details, 'buyer_contact') ?: $document->driver_name ?: $document->company;
$saleLocation = data_get($details, 'location') ?: $document->destination;
$displayTime = $document->departure_at?->format('H:i') ?: $releaseEvent?->created_at?->format('H:i');
$printStatus = match($document->status) {
    'DRAFT', 'MATERIAL_DRAFT' => 'Draf',
    'PPC_COMPLETION' => 'Menunggu kelengkapan PPC',
    'DRIVER_HANDOVER' => 'Menunggu pemeriksaan Security',
    'SECURITY' => 'Menunggu pemeriksaan Security',
    'COMPLETED' => 'Selesai',
    default => 'Dalam proses persetujuan',
};
@endphp
@if($document->status !== 'COMPLETED')<div class="paper-draft-mark">DRAF - BELUM SAH UNTUK PENGELUARAN BARANG</div>@endif
<div class="paper-brand"><img src="{{ asset('assets/img/mms.png') }}" alt="MKM"><div><strong>PT MITSUBISHI KRAMA YUDHA MOTORS AND MANUFACTURING</strong>@if($template !== 'release')<h1>{{ $template === 'smb' ? 'SURAT MUAT BARANG' : 'SURAT JALAN NON PRODUKSI' }}</h1>@endif</div></div>
@if($template === 'release')
<div class="paper-letter-meta"><span>{{ $letterCity }}, {{ $document->document_date->translatedFormat('d M Y') }}</span><span>NO: {{ data_get($details,'letter_number') ?: $document->number }}</span></div>
<p>Kepada Yth.,</p><table class="paper-recipient"><tr><td>1.</td><td>HR &amp; GA Safety Section Dept.</td><td>u.p.: {{ $recipientHr }}</td></tr><tr><td>2.</td><td>PPC Dept.</td><td>u.p.: {{ $recipientPpc }}</td></tr></table>
<p>Dengan hormat,</p><h1 class="paper-letter-subject">Perihal : &nbsp; Pengeluaran Barang</h1>
<p class="paper-letter-reference">{{ $disposalRequest ? 'Sesuai dengan permohonan penjualan No. PR:' : 'Sesuai dengan permohonan penjualan no:' }} <strong>{{ $salesReference }}</strong>@unless($disposalRequest)<br>Tertanggal: {{ $salesReferenceDate }} &nbsp;&nbsp; dari {{ $originDepartment }} Dept.@endunless</p>
<p>Maka dengan ini kami beritahukan rencana penjualan yang akan kami laksanakan sebagai berikut:</p>
<table class="paper-letter-details"><tr><td>Nama Barang</td><td>:</td><td>@if($disposalRequest)<div class="whitespace-pre-line">{{ $disposalRequest['goods_name'] }}</div>@else @foreach($items as $item)<div>{{ $loop->iteration }}. {{ $item['name'] }} @if($item['quantity'] ?? null): {{ $item['quantity'] }} {{ $item['unit'] ?? '' }}@endif</div>@endforeach @endif</td></tr>
@foreach(($disposalRequest ? ['Tanggal Penghancuran'=>!empty($disposalRequest['destruction_date']) ? $date($disposalRequest['destruction_date'], null) : '—', 'Waktu'=>$disposalRequest['time'], 'Pembeli'=>$disposalRequest['buyer'], 'Tempat'=>$disposalRequest['place']] : ['Tanggal Penghancuran'=>$disposalDate, 'Tanggal Penjualan'=>$saleDate, 'Waktu'=>$saleTime.' WIB', 'Pembeli'=>$document->company, 'Tempat'=>$saleLocation]) as $label=>$value)<tr><td>{{ $label }}</td><td>:</td><td>{{ $value }}</td></tr>@endforeach</table>
@include('documents.weight-summary')
<p>Mohon bantuan didalam pelaksanaan.</p><p>Terima kasih.</p>
<div class="paper-letter-sign"><p>Procurement Dept.</p>@php($event=$procApproval)<div class="paper-approval-name">@include('documents.approval-mark', ['event'=>$event])</div><p>Dept. Head / Delegate In Charge</p></div>
<div class="paper-letter-copy">1 &nbsp; {{ $document->company }} &nbsp;&nbsp;&nbsp;&nbsp; U.P.: {{ $buyerContact }}</div>
@else
@if($disposalRequest)<div class="mb-2 text-xs font-bold">No. PR: {{ $disposalRequest['pr_number'] }}</div>@endif
@if($template === 'delivery')<div class="paper-revision"><span>No. Dokumen: LD-GA-0020</span><span>Tgl. Efektif: 01 April 2019</span><span>Rev: 0</span></div>@endif
<div class="paper-heading-fields">
@foreach(($template === 'smb' ? ['NAMA PENGEMUDI/KENDARAAN'=>$document->driver_name,'PERUSAHAAN'=>$document->company,'KENDARAAN'=>$document->vehicle,'TUJUAN'=>$document->destination,'NO. POL'=>$document->plate_number,'TANGGAL'=>$document->document_date->format('d-m-Y'),'JAM'=>$displayTime,'NO. SMB'=>$document->number] : ['NO. SURAT JALAN'=>$document->number,'TANGGAL'=>$document->document_date->format('d-m-Y'),'PERUSAHAAN / DEPT.'=>$document->company.' / '.$originDepartment,'JAM'=>$displayTime,'TUJUAN'=>$document->destination,'KENDARAAN'=>$document->vehicle,'PEMBAWA'=>$document->driver_name,'NO. POL'=>$document->plate_number]) as $label=>$value)
<div><strong>{{ $label }}</strong><span>: {{ $value ?: '........................' }}</span></div>
@endforeach</div>
@include('documents.weight-summary')
<p class="paper-goods-caption">{{ $template === 'smb' ? 'BARANG YANG DIMUAT ADALAH:' : 'UNTUK MEMBAWA BARANG BERUPA:' }}</p>
<table class="paper-table paper-goods"><thead><tr><th style="width:5%">NO</th><th style="width:13%">KODE</th><th>NAMA BARANG</th><th style="width:12%">JUMLAH</th><th style="width:9%">PALLET</th><th style="width:9%">TIANG</th><th style="width:18%">CATATAN</th></tr></thead><tbody>
@for($i=0;$i<max($template === 'smb' ? 10 : 8,count($items));$i++)
@php($item = $items[$i] ?? [])
<tr><td>{{ isset($items[$i]) ? $i+1 : '' }}</td><td>{{ $item['code'] ?? '' }}</td><td>{{ $item['name'] ?? '' }}</td><td>{{ $item['quantity'] ?? '' }} {{ $item['unit'] ?? '' }}</td><td>{{ $item['pallet'] ?? '' }}</td><td>{{ $item['posts'] ?? '' }}</td><td>{{ $item['remarks'] ?? '' }}</td></tr>
@endfor</tbody></table>
<div class="paper-document-footer">@if($template === 'smb')<div class="paper-smb-bottom"><div class="paper-signature"><strong>DIPERIKSA OLEH</strong>@php($event=$approval('SECURITY'))<div class="paper-approval-name">@include('documents.approval-mark', ['event'=>$event, 'stacked'=>true])</div></div><div class="paper-signature"><strong>PENERIMA &amp; PEMBAWA BARANG</strong><div class="paper-driver-signature"><div class="paper-approval-name">@include('documents.approval-mark', ['event'=>$releaseEvent, 'showName'=>false, 'stacked'=>true])</div><span>{{ $document->driver_name }}</span></div></div><div class="paper-smb-notes"><p>DEPT/SHOP: {{ $originDepartment }}</p><p>NAMA DRIVER: {{ $document->driver_name ?: data_get($details,'loader_name') ?: '-' }}</p><p>ASLI DIBAWA KE KANTOR UNTUK MENDAPAT SURAT JALAN</p><p>LAMPIRAN: {{ data_get($details,'attachments') === 'attached' ? 'ADA' : 'TIDAK ADA' }}</p></div></div>
@else
<table class="paper-table paper-signatures"><thead><tr><th>KEPALA DEPT. /<br>PENERIMA DELEGASI</th><th>KEPALA HR &amp; ADM /<br>PENERIMA DELEGASI</th><th>PEMBAWA<br>BARANG</th><th>PENERIMA<br>BARANG</th><th>SECURITY<br>PT MKM</th></tr></thead><tbody><tr>@foreach(['PROC_DH','HRD','carrier','recipient','SECURITY'] as $role)<td>@php($event=in_array($role, ['carrier','recipient'], true) ? $releaseEvent : $approval($role))<div class="paper-approval-name">@include('documents.approval-mark', ['event'=>$event, 'showName'=>false])</div><div class="paper-sign-line">( {{ $role === 'carrier' ? $document->driver_name : ($role === 'recipient' ? $document->receiver_name : ($event?->actual_actor_name ?: $event?->security_officer_name ?: $event?->user?->name)) }} )</div></td>@endforeach</tr></tbody></table>
<div class="paper-copy-colors"><span>Lembar: Asli/Putih - Dept. Pemilik Barang</span><span>Merah - Pengemudi / Vendor</span><span>Kuning - Security</span></div>
@endif
@endif
@if($document->disposalNote())<div class="disposal-note-print">NOTE: {{ $document->disposalNote() }}</div>@endif
<div class="paper-audit-foot">{{ $document->number }} | Status: {{ $printStatus }} | Dicetak {{ now()->translatedFormat('d M Y H:i') }} WIB</div></div>
</main></div>
@endif
</body></html>
