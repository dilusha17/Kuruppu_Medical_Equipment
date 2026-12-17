<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $entity?->name }}</title>
</head>
{{-- Styles are inline because email programs ignore most style sheets. --}}
<body style="margin:0; padding:0; background:#f2f2f2; font-family:Arial, Helvetica, sans-serif; color:#1a1a1a; font-size:14px; line-height:1.55;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f2f2;">
    <tr>
        <td align="center" style="padding:20px 10px;">
            <table role="presentation" width="640" cellpadding="0" cellspacing="0" style="width:100%; max-width:640px; background:#ffffff; border-top:6px solid @yield('accent');">
                @yield('banner')
                <tr>
                    <td style="padding:26px 28px;">
                        <div style="font-size:17px; font-weight:bold;">{{ $entity?->name }}</div>
                        <p style="margin:22px 0 14px;">Dear {{ $name }},</p>
                        @yield('intro')

                        <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse; margin:18px 0; font-size:13px;">
                            <tr style="background:#e9e9e9;">
                                <th align="left">Invoice</th>
                                <th align="left">Date</th>
                                <th align="right">Days</th>
                                <th align="right">Total</th>
                                <th align="right">Paid / credited</th>
                                <th align="right">Balance</th>
                            </tr>
                            @foreach($lines as $line)
                                <tr style="border-bottom:1px solid #e0e0e0;">
                                    <td>{{ $line['number'] }}@if($line['tax_number'])<br><span style="color:#777; font-size:11px;">{{ $line['tax_number'] }}</span>@endif</td>
                                    <td>{{ $line['date']->format('d/m/Y') }}</td>
                                    <td align="right">{{ $line['days'] }}</td>
                                    <td align="right">{{ number_format($line['total'], 2) }}</td>
                                    <td align="right">{{ number_format($line['paid'], 2) }}</td>
                                    <td align="right" style="font-weight:bold;">{{ number_format($line['balance'], 2) }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="5" align="right" style="font-weight:bold; padding-top:12px;">Total due</td>
                                <td align="right" style="font-weight:bold; font-size:17px; padding-top:12px; white-space:nowrap;">Rs. {{ number_format($totalDue, 2) }}</td>
                            </tr>
                        </table>

                        @yield('closing')

                        <p style="margin:16px 0;">Cheques should be in favor of <strong>{{ $entity?->name }}</strong>, crossed and A/C payee only.</p>
                        <p style="margin:22px 0 0;">
                            Accounts Department<br>
                            {{ $entity?->name }}<br>
                            @if($entity?->address){{ $entity->address }}<br>@endif
                            @if($entity?->phone){{ $entity->phone }}@endif
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
