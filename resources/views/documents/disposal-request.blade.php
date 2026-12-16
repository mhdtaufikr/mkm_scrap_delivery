@php($source = $document->disposalRequest())
@if($source)
<section class="my-3 rounded border border-primary-border bg-primary-soft p-3 text-xs">
<h3 class="mb-2 font-bold text-primary">Pengajuan Disposal · {{ $document->number }}</h3>
<dl class="grid gap-x-4 gap-y-2 sm:grid-cols-2">
@foreach(['pr_number'=>'No. PR', 'destruction_date'=>'Tanggal penghancuran', 'time'=>'Waktu', 'buyer'=>'Pembeli', 'place'=>'Tempat'] as $key=>$label)
<div @class(['sm:col-span-2' => $key === 'goods_name'])><dt class="font-semibold">{{ $label }}</dt><dd class="whitespace-pre-line break-words">{{ $key === 'destruction_date' && !empty($source[$key]) ? \Illuminate\Support\Carbon::parse($source[$key])->format('d/m/Y') : ($source[$key] ?? '—') }}</dd></div>
@endforeach
</dl>
<details class="mt-2 border-t border-primary-border pt-2">
    <summary class="font-semibold text-primary">Lihat teks pengajuan asli · {{ count($document->materialItems()) }} item</summary>
    <div class="mt-2 max-h-48 overflow-y-auto whitespace-pre-line break-words">{{ $source['goods_name'] }}</div>
</details>
<p class="mt-3 border-t border-primary-border pt-2 font-bold">NOTE: {{ $document->disposalNote() }}</p>
<a class="mt-2 inline-block font-semibold text-primary underline" href="{{ route('documents.print', [$document, 'template'=>'release']) }}">Lihat surat pengeluaran barang</a>
</section>
@endif
