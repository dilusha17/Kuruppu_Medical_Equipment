@extends('emails.overdue.layout')

@section('accent', '#c0151b')

@section('banner')
    <tr>
        <td align="center" style="background:#c0151b; color:#ffffff; padding:16px 20px; font-size:22px; font-weight:bold; letter-spacing:3px;">
            RED NOTICE
            <div style="font-size:12px; font-weight:normal; letter-spacing:0; margin-top:4px;">Payment more than 90 days overdue</div>
        </td>
    </tr>
@endsection

@section('intro')
    <p style="margin:0; color:#c0151b;"><strong>The following {{ count($lines) === 1 ? 'invoice has' : 'invoices have' }} remained unpaid for more than 90 days despite the credit period having long expired.</strong></p>
@endsection

@section('closing')
    <p style="margin:0;"><strong>Immediate payment is required.</strong> Please settle the full amount within 7 days of this notice. Further supply on credit may be suspended until the account is cleared. If you have already paid, please reply with the payment details today.</p>
@endsection
