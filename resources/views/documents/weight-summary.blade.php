@if($document->type === 'DISPOSAL')
@php($printNetWeight = data_get($details, 'net_weight'))
@php($printGrossWeight = data_get($details, 'gross_weight'))
<div class="paper-heading-fields">
    <div><strong>TIMBANG 1 (TRUCK KOSONG)</strong><span>: {{ $printNetWeight !== null ? number_format((float) $printNetWeight, 2, ',', '.') . ' KG' : '........................' }}</span></div>
    <div><strong>TIMBANG 2 (TRUCK ISI)</strong><span>: {{ $printGrossWeight !== null ? number_format((float) $printGrossWeight, 2, ',', '.') . ' KG' : 'BELUM DIISI PPC' }}</span></div>
    <div><strong>SELISIH / BERAT MUATAN</strong><span>: {{ $printNetWeight !== null && $printGrossWeight !== null ? number_format((float) $printGrossWeight - (float) $printNetWeight, 2, ',', '.') . ' KG' : 'BELUM TERSEDIA' }}</span></div>
</div>
@endif
