@extends('layouts.app')
@section('title', 'Input material SMB')
@section('content')
<div class="page-heading"><div><h1>{{ $document->exists ? 'Draf material - '.$document->number : 'Input material SMB' }}</h1><p class="help">Isi material dalam satu dokumen. PPC akan melengkapi informasi driver, penerima, dan perjalanan.</p></div><a href="{{ route('documents.index') }}" class="btn btn-secondary">Kembali</a></div>
<form action="{{ $document->exists ? route('documents.update', $document) : route('documents.store') }}" method="POST" data-submit-once data-goods-form data-material-form>@csrf @if($document->exists) @method('PUT') @endif
<section class="paper-sheet paper-editor">
<div class="paper-brand"><img src="{{ asset('assets/img/mms.png') }}" alt="MKM"><div><strong>PT MITSUBISHI KRAMA YUDHA MOTORS AND MANUFACTURING</strong><h2>SURAT MUAT BARANG</h2><p>Draf material</p></div></div>
<div class="grid gap-3 py-3 sm:grid-cols-2"><div><label for="type">Jenis dokumen *</label>@if($document->exists)<input id="type" type="hidden" name="type" value="{{ $document->type }}"><p>{{ $document->type === 'DISPOSAL' ? 'Disposal' : 'Scrap' }}</p>@else<select id="type" name="type"><option value="SCRAP" @selected(old('type', $document->type) === 'SCRAP')>Scrap</option><option value="DISPOSAL" @selected(old('type', $document->type) === 'DISPOSAL')>Disposal</option></select>@endif</div><div><label for="document_date">Tanggal dokumen *</label><input type="date" id="document_date" name="document_date" value="{{ old('document_date', $document->document_date?->format('Y-m-d')) }}" required></div></div>
<div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h3 class="text-xs font-bold">Material yang akan dikeluarkan</h3><button type="button" class="btn btn-secondary" data-add-goods>Tambah barang</button></div>
<div class="overflow-x-auto"><table class="paper-table paper-items-editor"><thead><tr><th>No.</th><th>Kode</th><th>Nama barang *</th><th>Jumlah *</th><th>Satuan *</th><th>Palet</th><th>Pos</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody data-goods-rows>
@foreach(old('items', $document->items ?: [['name'=>'','quantity'=>'','unit'=>'']]) as $index => $item)
@include('documents.item-row', ['index'=>$index, 'item'=>$item])
@endforeach
</tbody></table></div>
<template data-goods-template>@include('documents.item-row', ['index'=>'__INDEX__', 'item'=>[]])</template>
<div class="mt-3"><label for="notes">Catatan material</label><textarea id="notes" name="notes" maxlength="3000" rows="2">{{ old('notes', $document->notes) }}</textarea></div>
</section>
<p class="my-3 text-xs text-muted">Setelah dikirim, material dikunci dan dokumen yang sama dilanjutkan oleh PPC.</p>
<div class="flex flex-wrap justify-end gap-2"><button class="btn btn-secondary" type="submit" name="submission_intent" value="draft">Simpan draf material</button><button class="btn" type="submit" name="submission_intent" value="submit">Kirim ke PPC</button></div>
</form>
@endsection
