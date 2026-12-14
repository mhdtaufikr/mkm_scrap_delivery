@extends('layouts.app')
@section('title', 'Input Timbang 2')
@section('content')
<div class="page-heading"><div><h1>Input Timbang 2</h1><p class="help">Pilih Disposal yang menunggu penimbangan Truck Isi. Setelah disimpan, dokumen otomatis masuk ke Procurement.</p></div><span class="badge">{{ $documents->total() }} menunggu</span></div>
<div class="grid gap-3 lg:grid-cols-2">
@forelse($documents as $document)
    @php($netWeight = data_get($document->form_details, 'net_weight'))
    <section class="card min-w-0 overflow-hidden">
        <div class="card-header"><div class="min-w-0"><a class="break-all text-sm font-bold text-primary hover:underline" href="{{ route('documents.show', $document) }}">{{ $document->number }}</a><p class="mt-1 text-[10px] text-muted">{{ $document->document_date?->format('d/m/Y') }} · Dibuat {{ $document->creator?->name ?? '—' }}</p></div><span class="badge">Menunggu timbang</span></div>
        <div class="grid grid-cols-2 gap-2 p-3 text-xs"><div><span class="block text-[10px] text-muted">Perusahaan / pembeli</span><strong>{{ $document->company ?: '—' }}</strong></div><div><span class="block text-[10px] text-muted">Nomor polisi</span><strong>{{ $document->plate_number ?: '—' }}</strong></div><div class="col-span-2"><span class="block text-[10px] text-muted">Tujuan</span><strong>{{ $document->destination ?: '—' }}</strong></div></div>
        <div class="border-t border-border bg-slate-50 p-3">
            @if(is_numeric($netWeight))
                <div class="mb-3 flex items-center justify-between rounded bg-sky-50 px-3 py-2 text-xs text-sky-900"><span><strong class="block">Timbang 1 · Truck Kosong</strong><span>Periksa dokumen timbang 1 sebelum input.</span></span><strong class="text-base">{{ number_format((float) $netWeight, 2, ',', '.') }} kg</strong></div>
                <form action="{{ route('ppc.weigh-authenticated', $document) }}" method="POST" class="flex flex-wrap items-end gap-2" data-submit-once>
                    @csrf
                    <input type="hidden" name="inspection_version" value="{{ $document->inspectionVersion() }}">
                    <div class="min-w-40 flex-1"><label for="gross_weight_{{ $document->id }}">Timbang 2 · Truck Isi (kg) *</label><input id="gross_weight_{{ $document->id }}" name="gross_weight" type="number" min="{{ $netWeight }}" step="0.01" required inputmode="decimal" value="{{ old('gross_weight') }}" placeholder="Minimal {{ $netWeight }}"></div>
                    <button class="btn min-h-10" type="submit">Simpan &amp; kirim</button>
                </form>
            @else
                <p class="rounded bg-amber-50 p-3 text-xs text-amber-900">Timbang 1 belum tersedia. Periksa data Disposal ini sebelum melanjutkan.</p>
            @endif
        </div>
    </section>
@empty
    <section class="card p-6 text-center lg:col-span-2"><h2 class="text-sm font-bold">Tidak ada Disposal yang menunggu Timbang 2</h2><p class="mt-1 text-xs text-muted">Form Disposal yang sudah dibuat akan muncul di sini.</p><a href="{{ route('documents.create') }}" class="btn mt-3">+ New goods release</a></section>
@endforelse
</div>
@if($documents->hasPages())<div class="mt-3">{{ $documents->links() }}</div>@endif
@endsection
