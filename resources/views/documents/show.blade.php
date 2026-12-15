@extends('layouts.app')
@section('title', $document->number)
@section('content')
<div class="page-heading"><div><h1 class="text-xl font-bold">{{ $document->number }}</h1><p class="help">Surat Muat Barang · {{ $document->type === 'SCRAP' ? 'Scrap' : 'Disposal' }}</p></div><div class="no-print flex flex-wrap gap-2"><a href="{{ route('documents.index') }}" class="btn btn-secondary">Kembali</a>@if($document->editableBy(auth()->user()))<a href="{{ route('documents.edit', $document) }}" class="btn">{{ $document->status === 'PPC_COMPLETION' ? 'Lengkapi SMB' : 'Ubah draf' }}</a>@endif
@foreach(['smb'=>'SMB','delivery'=>'Surat Jalan','release'=>'Surat Pengeluaran Barang'] as $key=>$label)<a class="btn btn-secondary" href="{{ route('documents.print',[$document,'template'=>$key]) }}">{{ $label }}</a>@endforeach</div></div>
<div class="mb-3 flex flex-wrap items-center gap-3"><span class="badge {{ $document->status === 'DRAFT' ? 'badge-draft' : ($document->status === 'COMPLETED' ? 'badge-completed' : '') }}">{{ $document->statusLabel() }}</span><span class="text-xs text-muted">Created by {{ $document->creator->name }} · {{ $document->created_at->format('d/m/Y H:i') }} WIB</span></div>
@if($document->approval_snapshot)<p class="mb-3 text-xs text-muted">Workflow: {{ __($document->approval_snapshot['name']) }} · Version {{ $document->approval_snapshot['version'] }}</p>@endif<div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_300px]">
<div class="min-w-0 space-y-3">
@if($document->disposalRequest() && in_array($document->status, ['MATERIAL_DRAFT', 'PPC_COMPLETION']))
<section class="card p-3">@include('documents.disposal-request')</section>
@else
@include('documents.read-only-sheet')
@endif
@php($securityPhotos=$document->securityPhotos())
@if($document->handover_path || $securityPhotos)<section class="card"><div class="card-header"><h2 class="text-sm font-bold">Lampiran dokumen</h2></div><div class="p-3">@if($document->handover_path)<a class="mb-3 inline-block text-sm font-semibold text-primary underline" href="{{ route('documents.evidence', $document) }}">Bukti serah terima</a>@endif @if($securityPhotos)<div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach($securityPhotos as $index=>$path)<a href="{{ route('documents.security-photo', [$document, 'photo'=>$index]) }}" target="_blank" class="overflow-hidden rounded-md border border-border"><img src="{{ route('documents.security-photo', [$document, 'photo'=>$index]) }}" alt="Foto pemeriksaan Security {{ $index + 1 }}" class="h-28 w-full object-cover"><span class="block p-2 text-center text-[10px] font-bold">Foto Security {{ $index + 1 }}</span></a>@endforeach</div>@endif</div></section>@endif
@if($document->type === 'DISPOSAL' && $document->status === 'DRAFT' && $document->ppc_code_hash)<section class="card border-primary"><div class="card-header"><h2 class="text-sm font-bold">Unique Number PPC Gate</h2><span class="badge">Menunggu Timbang 2</span></div><div class="p-4 text-center"><p class="select-all font-mono text-2xl font-bold tracking-widest text-primary">{{ $document->ppcCode() }}</p><p class="mt-2 text-xs text-muted">PPC dapat input melalui menu <strong>Input Timbang 2</strong> setelah login, atau gunakan unique number ini di PPC Gate. Approval Procurement belum dimulai.</p></div></section>@endif
@if($document->gateCodeHash() && $document->status !== 'DRAFT')<section class="card border-primary"><div class="card-header"><h2 class="text-sm font-bold">Unique Number Dokumen</h2><span class="badge {{ $document->security_code_used_at ? 'badge-completed' : '' }}">{{ $document->security_code_used_at ? 'Sudah digunakan' : 'Aktif' }}</span></div><div class="p-4 text-center"><p class="select-all font-mono text-2xl font-bold tracking-widest text-primary">{{ $document->gateCode() }}</p><p class="mt-2 text-xs text-muted">Kode ini sama sejak PPC Gate sampai pemeriksaan Security selesai.</p></div></section>@endif
@include('documents.approval-route')
<section class="card"><div class="card-header"><h2 class="text-sm font-bold">Riwayat aktivitas</h2><span class="text-xs text-muted">WIB</span></div><ol class="divide-y divide-slate-100">
@foreach($document->events as $event)
<li class="flex gap-3 p-3"><span class="mt-1 size-2 shrink-0 rounded-full bg-primary"></span><div class="min-w-0 flex-1"><div class="flex flex-wrap justify-between gap-2"><p class="text-xs font-semibold">{{ __($event->action_label ?? ['created' => 'Document created', 'updated' => 'Draft updated', 'submit' => 'Submitted by PPC', 'next' => 'Next approval: Procurement DH', 'delegate' => 'Delegated approval by Procurement Staff', 'approve' => 'Approved', 'return' => 'Returned to PPC', 'handover' => 'Handover evidence recorded', 'release' => 'Goods release approved by Security'][$event->action] ?? $event->action) }}</p><time class="text-[10px] text-muted">{{ $event->created_at->format('d/m/Y H:i') }}</time></div><p class="mt-1 text-[11px] text-muted">{{ $event->actual_actor_name ?: $event->user->name }} · {{ \App\Models\User::ROLES[$event->actor_role] ?? $event->actor_role }} → {{ __($event->status_label ?? $document->labelFor($event->to_status)) }}</p>@if($event->security_device_name)<p class="mt-1 text-[11px] text-muted">Channel: {{ $event->security_device_name }} | Officer: {{ $event->security_officer_name }}</p>@endif @if($event->evidence_path)<a href="{{ route('documents.event-evidence', [$document, $event->id]) }}" class="mt-2 inline-block text-xs text-primary underline">Handover evidence for this step</a>@endif @if($event->notes)<p class="mt-2 whitespace-pre-line break-words text-xs leading-5">{{ $event->notes }}</p>@endif</div></li>
@endforeach
</ol></section></div>
<section class="card no-print"><div class="card-header"><h2 class="text-sm font-bold">Actions</h2></div><div class="p-3">
@if(in_array($document->status, ['MATERIAL_DRAFT', 'PPC_COMPLETION']))
<div class="rounded-lg bg-sky-50 p-3 text-xs leading-5 text-sky-900">{{ $document->status === 'MATERIAL_DRAFT' ? 'Draf material belum dikirim ke PPC.' : 'Menunggu PPC melengkapi SMB sesuai nama barang pada pengajuan Disposal.' }}</div>
@elseif($document->type === 'DISPOSAL' && $document->status === 'DRAFT')
<div class="rounded-lg bg-sky-50 p-3 text-xs leading-5 text-sky-900"><strong>Menunggu Timbang 2 oleh PPC.</strong><p class="mt-1">Approval belum dapat dimulai. PPC dapat memasukkan Timbang 2 (Truck Isi) lewat menu <strong>Input Timbang 2</strong> setelah login, atau melalui PPC Gate dengan unique number dokumen.</p></div>
@elseif($document->actionableBy(auth()->user()))
<form action="{{ route('documents.transition', $document) }}" method="POST" enctype="multipart/form-data" class="space-y-3" data-submit-once>@csrf
<p class="text-xs leading-5 text-muted">This action is recorded as <strong class="text-text">{{ auth()->user()->name }}</strong> ({{ auth()->user()->roleLabel() }}).</p>
@if(isset($document->actions()['delegate']))<p class="rounded-lg bg-primary-soft p-3 text-xs leading-5 text-primary">Delegation follows the workflow version used at submission. A reason is required and the configured recipients are notified.</p>@endif
@if($document->requiresHandover())
<div><label for="receiver_name">Recipient name *</label><input id="receiver_name" name="receiver_name" value="{{ old('receiver_name') }}" maxlength="150"></div>
<div><label for="evidence">Signed carrier and recipient evidence *</label><input id="evidence" name="evidence" type="file" accept="application/pdf,image/png,image/jpeg"><p class="help">PDF, JPG, or PNG, up to 5 MB. Upload evidence signed by both parties. PPC records evidence and does not sign on their behalf.</p></div>
@endif
@if($document->status === 'WAREHOUSE_PICKUP')
<div><label for="actual_actor_name">Actual pickup PIC name *</label><input id="actual_actor_name" name="actual_actor_name" value="{{ old('actual_actor_name') }}" required minlength="3" maxlength="150" placeholder="Security / warehouse team member on duty"><p class="help">Use the real person handling the pickup; the shared notification account is not recorded as the physical PIC.</p></div>
@endif
@if($document->status === 'DRIVER_HANDOVER')
<div><label for="driver_name">Driver name *</label><input id="driver_name" name="driver_name" value="{{ old('driver_name', $document->driver_name) }}" required minlength="3" maxlength="150" placeholder="Recorded by Security"></div>
<div><label for="actual_actor_name">Actual MKM verification PIC name *</label><input id="actual_actor_name" name="actual_actor_name" value="{{ old('actual_actor_name') }}" required minlength="3" maxlength="150" placeholder="Officer applying the MKM stamp"><p class="help">This is separate from the pickup PIC because the people may differ.</p></div>
@endif
<div><label for="action_notes">Notes / reason</label><textarea name="notes" id="action_notes" rows="2" maxlength="3000">{{ old('notes') }}</textarea><p class="help">A reason of at least 10 characters is required for Delegate or Return.</p></div>
<label class="flex items-start gap-2 text-xs font-normal leading-5"><input class="mt-1" name="confirmed" type="checkbox" value="1" required>I have reviewed the document and confirm the selected action.@if($document->requiresHandover()) The evidence includes both carrier and recipient signatures.@endif</label>
<div class="flex flex-wrap gap-2">
@foreach($document->actions() as $action => $label)<button type="submit" name="action" value="{{ $action }}" class="btn w-full {{ $action === 'return' ? 'btn-danger' : ($action === 'delegate' ? 'btn-secondary' : '') }}">{{ $label }}</button>@endforeach</div></form>
@elseif($document->status === 'COMPLETED')<div class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">Completed. Security has approved the goods release.</div>
@else<p class="text-sm leading-5 text-muted">Awaiting <strong class="text-text">{{ $document->statusLabel() }}</strong>. Your role can view this document but has no action at this step.</p>
@endif
</div></section>
</div>
@endsection
