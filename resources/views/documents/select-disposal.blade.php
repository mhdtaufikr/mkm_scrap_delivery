@extends('layouts.app')
@section('title', 'Pilih pengajuan Disposal')
@section('content')
<div class="page-heading"><div><h1 class="font-semibold">Pilih pengajuan Disposal</h1><p class="help">Pilih pengajuan Fisty/Procurement untuk melengkapi SMB.</p></div><a href="{{ route('documents.index') }}" class="btn btn-secondary">Kembali</a></div>
<form method="GET" action="{{ route('documents.create') }}" class="card mb-3 grid items-end gap-3 p-3 sm:grid-cols-[160px_minmax(0,1fr)_auto]" role="search" aria-label="Cari pengajuan Disposal">
<div><label for="type">Jenis dokumen</label><select id="type" name="type" data-document-type-route="{{ route('documents.create') }}"><option value="SCRAP">Scrap</option><option value="DISPOSAL" selected>Disposal</option></select></div>
<div class="min-w-0"><label for="q">Cari pengajuan</label><input type="search" id="q" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Nomor dokumen, No. PR, atau nama barang"></div>
<div class="flex items-center gap-2">
    <button class="btn flex-1 sm:flex-none" type="submit">Cari</button>
    @if(request('q'))
        <a href="{{ route('documents.create', ['type' => 'DISPOSAL']) }}" class="btn btn-secondary">Reset</a>
    @endif
</div>
</form>
<section class="card overflow-hidden" aria-labelledby="disposal-list-heading">
<div class="card-header">
    <h2 id="disposal-list-heading" class="text-xs font-semibold">Pengajuan menunggu kelengkapan SMB</h2>
    <span class="text-[11px] text-muted">{{ $documents->total() }} pengajuan{{ request('q') ? ' ditemukan' : '' }}</span>
</div>
<div class="table-wrap" role="region" aria-label="Daftar pengajuan Disposal" tabindex="0">
<table class="data-table min-w-[900px] table-fixed">
<thead><tr>
    <th scope="col" class="w-[23%]">Dokumen / No. PR</th>
    <th scope="col" class="w-[27%]">Nama barang</th>
    <th scope="col" class="w-[21%]">Pembeli</th>
    <th scope="col" class="w-[14%]">Diajukan oleh</th>
    <th scope="col" class="w-[15%] !text-right">Aksi</th>
</tr></thead><tbody>
@forelse($documents as $document)
<tr>
    <td class="break-words"><strong class="font-semibold text-primary">{{ $document->number }}</strong><div class="mt-0.5 text-[11px] text-muted">{{ $document->workflow_reference }}</div></td>
    <td class="whitespace-pre-line break-words">{{ $document->disposalRequest()['goods_name'] }}</td>
    <td class="break-words">{{ $document->company }}</td>
    <td class="break-words">{{ $document->creator->name }}</td>
    <td class="text-right"><a class="btn whitespace-nowrap" href="{{ route('documents.edit', $document) }}" aria-label="Lanjutkan SMB {{ $document->number }}">Lanjutkan SMB</a></td>
</tr>
@empty
<tr><td colspan="5" class="!px-4 !py-8 text-center">
    <p class="font-semibold">Belum ada pengajuan Disposal{{ request('q') ? ' yang sesuai pencarian' : ' yang menunggu kelengkapan PPC' }}.</p>
    <p class="help">{{ request('q') ? 'Coba kata kunci lain atau reset pencarian.' : 'Pengajuan akan tampil setelah dikirim oleh Fisty/Procurement.' }}</p>
</td></tr>
@endforelse
</tbody></table></div>
@if($documents->hasPages())
    <div class="border-t border-border p-3">{{ $documents->links() }}</div>
@endif
</section>
@endsection
