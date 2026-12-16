<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Quotation {{ $quotation->quotation_number }}</title>
    @include('pdf.partials.document-styles')
</head>
<body>
    {{-- Fixed blocks must come first so that they repeat on every page. --}}
    <div class="page-foot">
        @include('pdf.partials.signatures', ['preparedBy' => $quotation->user?->name, 'lastCaption' => 'Accepted by'])
        <table class="foot-note">
            <tr>
                <td>POWERED BY: DE CREATIONS® | decreations.lk | 0703004483</td>
                <td class="r">Generated: {{ \Carbon\Carbon::now()->format('d M Y') }}</td>
            </tr>
        </table>
    </div>

    @include('pdf.partials.document-header', ['title' => 'Quotation'])

    @php
        $customer  = $quotation->customer;
        $vatDetail = $customer?->vatDetail;

        $vatAmount = round(($quotation->grand_total ?? 0) - ($quotation->sub_total ?? 0) + ($quotation->discount ?? 0), 2);
        $vatRate   = (float) ($quotation->vat_percentage ?? 0);
    @endphp

    <table class="parties">
        <tr>
            <td style="width: 32%;">
                <span class="party-label">Bill to</span><br>
                {{ $vatDetail?->company_name ?: ($customer?->name ?? '—') }}
                @if($vatDetail?->company_address ?: $customer?->address)<br>{{ $vatDetail?->company_address ?: $customer?->address }}@endif
                @if($vatDetail?->vat_number)<br>VAT No. {{ $vatDetail->vat_number }}@endif
            </td>
            <td style="width: 30%;">
                <span class="party-label">Ship to</span><br>
                {{ $customer?->name ?? '—' }}
                @if($customer?->address)<br>{{ $customer->address }}@endif
                @if($customer?->contact_no)<br>{{ $customer->contact_no }}@endif
            </td>
            <td style="width: 38%; padding-right: 0;">
                <table class="doc-meta">
                    <tr><td class="k">Quotation No.</td><td>{{ $quotation->quotation_number }}</td></tr>
                    <tr><td class="k">Date</td><td>{{ $quotation->quotation_date ? \Carbon\Carbon::parse($quotation->quotation_date)->format('d/m/Y') : '—' }}</td></tr>
                    @if($quotation->po_number)
                        <tr><td class="k">PO No.</td><td>{{ $quotation->po_number }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 40%;">Product</th>
                <th style="width: 23%;">SKU</th>
                <th class="r" style="width: 9%;">Qty</th>
                <th class="r" style="width: 13%;">Rate</th>
                <th class="r" style="width: 15%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($quotation->items as $item)
                <tr>
                    <td class="b">{{ $item->product?->generic_name ?? '—' }}</td>
                    <td>{{ $item->product?->sku ?? '—' }}</td>
                    <td class="r">{{ $item->quantity }}</td>
                    <td class="r">{{ number_format($item->unit_price, 2) }}</td>
                    <td class="r">{{ number_format($item->unit_price * $item->quantity, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="separator"></div>

    <div class="totals-wrap">
        <table>
            <tr>
                <td style="width: 46%; padding-right: 20px;">
                    @if($quotation->notes)
                        <span class="party-label">Notes</span><br>
                        {{ $quotation->notes }}
                    @endif
                </td>
                <td style="width: 54%;">
                    <table class="totals">
                        <tr><td class="lbl">Subtotal</td><td class="amt">{{ number_format($quotation->sub_total ?? 0, 2) }}</td></tr>
                        @if(($quotation->discount ?? 0) > 0)
                            <tr><td class="lbl">Discount</td><td class="amt">-{{ number_format($quotation->discount, 2) }}</td></tr>
                        @endif
                        <tr><td class="lbl">Tax</td><td class="amt">{{ number_format(max(0, $vatAmount), 2) }}</td></tr>
                        <tr class="balance"><td class="lbl">Total</td><td class="amt">Rs.{{ number_format($quotation->grand_total ?? 0, 2) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    @if($vatAmount > 0)
        <div class="section" style="page-break-inside: avoid;">
            <p class="section-title">Tax summary</p>
            <table class="items">
                <thead>
                    <tr>
                        <th class="r" style="width: 34%;">Rate</th>
                        <th class="r" style="width: 33%;">Tax</th>
                        <th class="r" style="width: 33%;">Net</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="r">VAT @ {{ rtrim(rtrim(number_format($vatRate, 2), '0'), '.') }}%</td>
                        <td class="r">{{ number_format($vatAmount, 2) }}</td>
                        <td class="r">{{ number_format(($quotation->sub_total ?? 0) - ($quotation->discount ?? 0), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
