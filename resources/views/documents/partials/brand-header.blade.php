@php
    $contacts = array_filter([
        $company->phone ? 'Tél. : ' . $company->phone : null,
        $company->email,
    ]);
    $identifiers = array_filter([
        $company->rccm ? 'RCCM : ' . $company->rccm : null,
        $company->ncc ? 'NCC : ' . $company->ncc : null,
        $company->tax_id ? 'N° fiscal : ' . $company->tax_id : null,
        $company->social_id ? 'CNPS : ' . $company->social_id : null,
    ]);
    $companyDetails = array_filter([
        $company->address,
        $contacts ? implode(' · ', $contacts) : null,
        $identifiers ? implode(' · ', $identifiers) : null,
    ]);
@endphp
<table class="pdf-brand-header">
    <tr>
        <td class="pdf-brand-logo-cell">
            @if ($brandLogo)
                <img class="pdf-brand-logo" src="{{ $brandLogo }}" alt="Logo {{ $company->name }}">
            @else
                <div class="pdf-brand-monogram">{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</div>
            @endif
        </td>
        <td class="pdf-brand-company">
            <div class="pdf-brand-company-name">{{ mb_strtoupper($company->name) }}</div>
            <div class="pdf-brand-company-details">
                @foreach ($companyDetails as $detail)
                    {{ $detail }}@if (! $loop->last)<br>@endif
                @endforeach
            </div>
        </td>
        <td class="pdf-brand-document">
            <div class="pdf-brand-document-title">{{ $documentTitle }}</div>
            @if (! empty($documentSubtitle))
                <div class="pdf-brand-document-subtitle">{{ $documentSubtitle }}</div>
            @endif
            @foreach ($documentMeta ?? [] as $meta)
                @if (! empty($meta['badge']))
                    <div><span class="pdf-brand-pill">{{ $meta['value'] }}</span></div>
                @else
                    <div class="pdf-brand-meta">
                        @if (! empty($meta['label']))<strong>{{ $meta['label'] }} :</strong> @endif{{ $meta['value'] }}
                    </div>
                @endif
            @endforeach
        </td>
    </tr>
</table>
