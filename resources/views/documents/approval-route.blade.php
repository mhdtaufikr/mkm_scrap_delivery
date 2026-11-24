@php($approvalRoute = $document->approvalRoute())
@if($approvalRoute)
<section class="card">
    <div class="card-header"><div><h2 class="text-sm font-bold">Approval Route</h2><p class="text-[10px] text-muted">Riwayat, posisi sekarang, dan approval berikutnya</p></div><span class="badge">{{ $document->statusLabel() }}</span></div>
    <div class="divide-y divide-border">
        @foreach($approvalRoute as $step)
        @php($event = $step['event'])
        <div class="grid gap-1 px-3 py-2 sm:grid-cols-[minmax(180px,0.8fr)_minmax(0,1.2fr)] sm:items-center">
            <div class="flex items-center gap-2"><span class="flex size-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold {{ $step['state'] === 'completed' ? 'bg-emerald-100 text-emerald-700' : ($step['state'] === 'current' ? 'bg-amber-100 text-amber-800' : ($step['state'] === 'next' ? 'bg-primary-soft text-primary' : 'bg-slate-100 text-slate-500')) }}">{{ $step['state'] === 'completed' ? '✓' : $loop->iteration }}</span><strong class="text-xs">{{ $step['name'] }}</strong></div>
            <div class="pl-8 text-[11px] sm:pl-0">
                @if($step['state'] === 'completed')
                    <strong class="text-emerald-700">Disetujui oleh {{ $step['actor'] }}</strong><span class="text-muted"> · {{ $event?->created_at?->format('d/m/Y H:i') }} WIB</span>
                @elseif($step['state'] === 'current')
                    <strong class="text-amber-800">Sedang menunggu: {{ implode(', ', $step['assignees']) ?: 'Approver belum ditentukan' }}</strong>
                @elseif($step['state'] === 'next')
                    <strong class="text-primary">Berikutnya: {{ implode(', ', $step['assignees']) ?: 'Approver belum ditentukan' }}</strong>
                @else
                    <span class="text-muted">Setelah tahap sebelumnya · {{ implode(', ', $step['assignees']) }}</span>
                @endif
            </div>
        </div>
        @endforeach
    </div>
</section>
@endif
