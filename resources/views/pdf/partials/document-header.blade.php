{{-- Company block, logo and title. Expects $company, $title and optionally $logoPath. --}}
@php
    $logoFile = (!empty($logoPath) && is_file($logoPath)) ? $logoPath : resource_path('assets/logo.png');
    // PDF image support needs GD; print without a logo rather than fail.
    $logoSrc = (extension_loaded('gd') && is_file($logoFile))
        ? 'data:' . mime_content_type($logoFile) . ';base64,' . base64_encode(file_get_contents($logoFile))
        : null;
@endphp
<table>
    <tr>
        <td class="company" style="width: 65%;">
            <span class="company-name">{{ $company->company_name ?: 'COMPANY NAME' }}</span><br>
            @if($company->company_address){{ $company->company_address }}<br>@endif
            +94 71 42 37 505, +94 11 291 60 11, FAX: +94 11 291 60 11<br>
            info@kuruppusafety.com<br>
            www.kuruppusafety.com
            @if($company->company_vat_no)<br>Govt. UID VAT Reg No: {{ $company->company_vat_no }}@endif
        </td>
        <td class="r" style="width: 35%;">
            @if($logoSrc)<img class="logo" src="{{ $logoSrc }}" alt="">@endif
        </td>
    </tr>
</table>

<h1 class="doc-title">{{ $title }}</h1>
