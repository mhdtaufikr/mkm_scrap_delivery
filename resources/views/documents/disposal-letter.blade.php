@php
    $editable = $editable ?? false;
    $source = $document->disposalRequest() ?? [];
    $value = fn ($key) => $editable ? old($key, $source[$key] ?? '') : ($source[$key] ?? '');
    $selectedNote = $value('note');
    $noteText = \App\Models\DeliveryDocument::DISPOSAL_NOTES[$selectedNote] ?? 'Pilih note pada dropdown di atas.';
    $procurementApproval = $document->exists ? $document->printedApproval('PROC_DH') : null;
@endphp
<section class="disposal-letter {{ $editable ? 'disposal-letter-editor' : 'disposal-letter-print' }}">
    <header class="disposal-letter-brand"><img src="{{ asset('assets/img/mms.png') }}" alt="MKM"><strong>PT MITSUBISHI KRAMA YUDHA<br>MOTORS AND MANUFACTURING</strong></header>
    <div class="disposal-letter-body">
        @if(!$editable && $document->status !== 'COMPLETED')<div class="paper-draft-mark">DRAF - BELUM SAH UNTUK PENGELUARAN BARANG</div>@endif
        <div class="disposal-letter-meta"><span>Jakarta, {{ ($document->document_date ?? today())->format('d-M-Y') }}</span><strong>NO: {{ $document->number ?: 'Otomatis setelah disimpan' }}</strong></div>
        <p>Kepada Yth.,</p>
        <table class="disposal-letter-recipients"><tbody>
            <tr><td>1</td><td>HR &amp; GA Safety Section Dept.</td><td>u.p.:</td><td>Bpk.</td><td>{{ data_get($document->form_details, 'recipient_hr') ?: 'Tony Setiawan / Rahmat Wibowo / Agus Fitriyono' }}</td></tr>
            <tr><td>2</td><td>ME Dept.</td><td>u.p.:</td><td>Bpk.</td><td>Agus U / Rito L / Bayu K / Sukendro / Felan</td></tr>
            <tr><td>3</td><td>PPC Dept.</td><td>u.p.:</td><td>Bpk.</td><td>{{ data_get($document->form_details, 'recipient_ppc') ?: 'Faqih / Aji Bayu / Marwih / Sahab' }}</td></tr>
        </tbody></table>
        <p>Dengan hormat,</p>
        <h2>Perihal : &nbsp; Pengeluaran Barang</h2>
        <div class="disposal-letter-reference"><label for="pr_number">Sesuai dengan permohonan penjualan No. PR{{ $editable ? ' *' : '' }}:</label>
            @if($editable)<input id="pr_number" name="pr_number" maxlength="100" value="{{ $value('pr_number') }}" required>@else<strong>{{ $value('pr_number') }}</strong>@endif
        </div>
        <p class="disposal-letter-intro">Maka dengan ini kami beritahukan rencana penjualan yang akan kami laksanakan sebagai berikut:</p>
        <div class="disposal-letter-fields">
            <div class="disposal-letter-row"><span>Nama Barang{{ $editable ? ' *' : '' }}</span><span>:</span><div>
                @if($editable)
                    <table class="w-full" aria-label="Barang pengajuan Disposal"><tbody data-goods-rows>
                    @foreach(old('items', $document->exists ? $document->materialItems() : [['name'=>'']]) as $index => $item)
                        @include('documents.disposal-item-row', ['index'=>$index, 'item'=>$item])
                    @endforeach
                    </tbody></table>
                    <template data-goods-template>@include('documents.disposal-item-row', ['index'=>'__INDEX__', 'item'=>[]])</template>
                    <button type="button" class="btn btn-secondary mt-1" data-add-goods>Tambah barang</button>
                    <p class="help">Satu barang per baris, maksimal 50 barang. Jumlah dan satuan dilengkapi PPC.</p>
                @else<div class="disposal-letter-value disposal-letter-goods">{{ $value('goods_name') }}</div>@endif
            </div></div>
            <div class="disposal-letter-row"><label for="destruction_date">Tanggal Penghancuran</label><span>:</span><div>
                @if($editable)<input type="date" id="destruction_date" name="destruction_date" value="{{ $value('destruction_date') }}">@else<div class="disposal-letter-value">{{ $value('destruction_date') ? \Illuminate\Support\Carbon::parse($value('destruction_date'))->format('d M Y') : '—' }}</div>@endif
            </div></div>
            @foreach(['time'=>['Waktu',100], 'buyer'=>['Pembeli',200], 'place'=>['Tempat',200]] as $key=>[$label,$max])
            <div class="disposal-letter-row"><label for="{{ $key }}">{{ $label }}{{ $editable ? ' *' : '' }}</label><span>:</span><div>
                @if($editable)<input id="{{ $key }}" name="{{ $key }}" maxlength="{{ $max }}" value="{{ $value($key) }}" @if($key === 'time') placeholder="11.00 WIB - selesai" @endif required>@else<div class="disposal-letter-value">{{ $value($key) }}</div>@endif
            </div></div>
            @endforeach
        </div>
        <p>Mohon bantuan didalam pelaksanaan.</p><p>Terima kasih.</p>
        <div class="disposal-letter-sign"><p>Procurement Dept.</p><div class="disposal-letter-signature">@if($procurementApproval?->user?->name === 'Masrukhan')@include('documents.approval-mark', ['event'=>$procurementApproval])@endif</div><span>Masrukhan - Dept. Head</span></div>
        <div class="disposal-letter-copy">1 &nbsp; {{ $value('buyer') ?: 'Pembeli' }}@if(data_get($document->form_details, 'buyer_contact'))<span>U.P.: {{ data_get($document->form_details, 'buyer_contact') }}</span>@endif</div>
    </div>
    <footer class="disposal-letter-footer">
        @if($editable)
        <label for="note">Pilih footer note *</label>
        <select id="note" name="note" required data-disposal-note-select>
            <option value="">Pilih note</option>
            @foreach(\App\Models\DeliveryDocument::DISPOSAL_NOTES as $key=>$text)<option value="{{ $key }}" data-note="{{ $text }}" @selected($selectedNote === $key)>{{ ['weigh'=>'1. Timbang terlebih dahulu di MKM-1', 'destroy_weigh'=>'2. Rusak secara fungsional dan timbang di MKM-1', 'count'=>'3. Hitung quantity barang'][$key] }}</option>@endforeach
        </select>
        @endif
        <p>NOTE: <span @if($editable) data-disposal-note-preview @endif>{{ $noteText }}</span></p>
    </footer>
</section>
