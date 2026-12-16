<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>GRN {{ $grn->grn_number }}</title>
    @include('pdf.partials.document-styles')
</head>
<body>
    {{-- Fixed blocks must come first so that they repeat on every page. --}}
    <div class="page-foot">
        @include('pdf.partials.signatures')
        <table class="foot-note">
            <tr>
                <td>POWERED BY: DE CREATIONS® | decreations.lk | 0703004483</td>
                <td class="r">Generated: {{ \Carbon\Carbon::now()->format('d M Y') }}</td>
            </tr>
        </table>
    </div>

    @include('pdf.partials.document-header', ['title' => 'Goods Received Note'])

    @php
        $totalPaid = $grn->payables->sum('amount');
        $balance   = round(($grn->total_amount ?? 0) - $totalPaid, 2);
        $vatAmount = ($grn->is_vat ?? false) ? (float) ($grn->vat_amount ?? 0) : 0;
        $vatRate   = (float) ($grn->vat_percentage ?? 0);
    @endphp

    <table class="parties">
        <tr>
            <td style="width: 32%;">
                <span class="party-label">Supplier</span><br>
                {{ $grn->supplier?->name ?? '—' }}
                @if($grn->supplier?->address)<br>{{ $grn->supplier->address }}@endif
                @if($grn->supplier?->contact_no)<br>{{ $grn->supplier->contact_no }}@endif
            </td>
            <td style="width: 30%;">
                <span class="party-label">Received by</span><br>
                {{ $grn->user?->name ?? '—' }}
                @if($grn->depositAccount?->name)
                    <br>Paid from: {{ $grn->depositAccount->name }} ({{ ucfirst($grn->depositAccount->type) }})
                @elseif($grn->paymentMethod?->name)
                    <br>Payment: {{ ucfirst($grn->paymentMethod->name) }}
                @endif
            </td>
            <td style="width: 38%; padding-right: 0;">
                <table class="doc-meta">
                    <tr><td class="k">GRN No.</td><td>{{ $grn->grn_number }}</td></tr>
                    <tr><td class="k">Date</td><td>{{ $grn->received_date ? \Carbon\Carbon::parse($grn->received_date)->format('d/m/Y') : '—' }}</td></tr>
                    @if($grn->supplier_invoice_no)
                        <tr><td class="k">Tax Inv. No.</td><td>{{ $grn->supplier_invoice_no }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 27%;">Product</th>
                <th style="width: 21%;">SKU</th>
                <th style="width: 18%;">Batch</th>
                <th class="r" style="width: 8%;">Qty</th>
                <th class="r" style="width: 11%;">Rate</th>
                <th class="r" style="width: 15%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($grn->items as $item)
                <tr>
                    <td class="b">{{ $item->product?->generic_name ?? '—' }}</td>
                    <td>{{ $item->product?->sku ?? '—' }}</td>
                    <td>{{ $item->batch_number ?? '—' }}</td>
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
                    @if($grn->notes)
                        <span class="party-label">Notes</span><br>
                        {{ $grn->notes }}
                    @endif
                </td>
                <td style="width: 54%;">
                    <table class="totals">
                        <tr><td class="lbl">Subtotal</td><td class="amt">{{ number_format($grn->sub_total ?? 0, 2) }}</td></tr>
                        @if(($grn->discount ?? 0) > 0)
                            <tr><td class="lbl">Discount</td><td class="amt">-{{ number_format($grn->discount, 2) }}</td></tr>
                        @endif
                        <tr><td class="lbl">Tax</td><td class="amt">{{ number_format($vatAmount, 2) }}</td></tr>
                        <tr><td class="lbl">Total</td><td class="amt">{{ number_format($grn->total_amount ?? 0, 2) }}</td></tr>
                        @if($totalPaid > 0)
                            <tr><td class="lbl">Paid</td><td class="amt">{{ number_format($totalPaid, 2) }}</td></tr>
                        @endif
                        @if($balance < 0)
                            <tr><td class="lbl">Change</td><td class="amt">{{ number_format(abs($balance), 2) }}</td></tr>
                        @endif
                        <tr class="balance"><td class="lbl">Balance due</td><td class="amt">Rs.{{ number_format(max(0, $balance), 2) }}</td></tr>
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
                        <td class="r">{{ number_format(($grn->sub_total ?? 0) - ($grn->discount ?? 0), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if($grn->payables->count() > 0)
        <div class="section">
            <p class="section-title">Payment history</p>
            <table class="items">
                <thead>
                    <tr>
                        <th style="width: 6%;">#</th>
                        <th style="width: 22%;">Date</th>
                        <th class="r" style="width: 22%;">Amount</th>
                        <th style="width: 50%; padding-left: 20px;">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($grn->payables as $i => $payment)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ \Carbon\Carbon::parse($payment->dateTime)->format('d/m/Y') }}</td>
                            <td class="r">{{ number_format($payment->amount, 2) }}</td>
                            <td style="padding-left: 20px;">{{ $payment->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
