@extends('layouts.app')
@section('title', 'Pilih pengajuan Disposal')
@section('content')
<div class="page-heading"><div><h1>Pilih pengajuan Disposal</h1><p class="help">Disposal wajib diajukan Fisty/Procurement terlebih dahulu. Pilih satu dokumen untuk melengkapi SMB.</p></div><a href="{{ route('documents.index') }}" class="btn btn-secondary">Kembali</a></div>
<form method="GET" action="{{ route('documents.create') }}" class="card mb-3 grid gap-3 p-3 sm:grid-cols-[200px_minmax(0,1fr)_auto]">
<div><label for="type">Jenis dokumen</label><select id="type" name="type" data-document-type-route="{{ route('documents.create') }}"><option value="SCRAP">Scrap</option><option value="DISPOSAL" selected>Disposal</option></select></div>
<div><label for="q">Cari pengajuan</label><input id="q" name="q" value="{{ request('q') }}" maxlength="100" placeholder="Nomor dokumen, No. PR, atau nama barang"></div><button class="btn self-end" type="submit">Cari</button>
</form>
<section class="card"><div class="overflow-x-auto"><table class="w-full text-xs"><thead><tr><th>Dokumen / No. PR</th><th>Nama barang</th><th>Pembeli</th><th>Diajukan oleh</th><th>Aksi</th></tr></thead><tbody>
@forelse($documents as $document)
<tr><td><strong>{{ $document->number }}</strong><div>{{ $document->workflow_reference }}</div></td><td class="whitespace-pre-line">{{ $document->disposalRequest()['goods_name'] }}</td><td>{{ $document->company }}</td><td>{{ $document->creator->name }}</td><td><a class="btn whitespace-nowrap" href="{{ route('documents.edit', $document) }}">Lanjutkan SMB</a></td></tr>
@empty
<tr><td colspan="5" class="p-6 text-center">Belum ada pengajuan Disposal{{ request('q') ? ' yang sesuai pencarian' : ' yang menunggu kelengkapan PPC' }}. Fisty/Procurement harus mengirim pengajuan terlebih dahulu.</td></tr>
@endforelse
</tbody></table></div><div class="p-3">{{ $documents->links() }}</div></section>
@endsection
