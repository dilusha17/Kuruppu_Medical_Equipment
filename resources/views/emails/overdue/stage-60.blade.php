@extends('emails.overdue.layout')

@section('accent', '#d98300')

@section('intro')
    <p style="margin:0;"><strong>Second reminder.</strong> The following {{ count($lines) === 1 ? 'invoice has' : 'invoices have' }} remained unpaid for more than 60 days.</p>
@endsection

@section('closing')
    <p style="margin:0;">Please settle the outstanding amount within 7 days, or contact us to agree a payment date. If you have already paid, please reply with the payment details.</p>
@endsection
