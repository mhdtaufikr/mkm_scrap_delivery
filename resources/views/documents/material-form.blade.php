@extends('layouts.app')
@section('title', 'Pengajuan Disposal')
@section('content')
@php($source = $document->disposalRequest() ?? [])
<div class="page-heading"><div><h1>{{ $document->exists ? 'Pengajuan Disposal - '.$document->number : 'Pengajuan Disposal' }}</h1><p class="help">PPC akan melengkapi SMB berdasarkan nama barang pada pengajuan ini.</p></div><a href="{{ route('documents.index') }}" class="btn btn-secondary">Kembali</a></div>
<form action="{{ $document->exists ? route('documents.update', $document) : route('documents.store') }}" method="POST" data-submit-once data-goods-form data-material-form>@csrf @if($document->exists) @method('PUT') @endif
<input type="hidden" name="type" value="DISPOSAL">
@include('documents.disposal-letter', ['editable'=>true])
<div class="mt-3 flex flex-wrap justify-end gap-2"><button class="btn btn-secondary" type="submit" name="submission_intent" value="draft">Simpan draf</button><button class="btn" type="submit" name="submission_intent" value="submit">Kirim ke PPC</button></div>
</form>
@endsection
