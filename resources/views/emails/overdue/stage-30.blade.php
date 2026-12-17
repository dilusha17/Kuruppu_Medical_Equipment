@extends('emails.overdue.layout')

@section('accent', '#2aa883')

@section('intro')
    <p style="margin:0;">This is a friendly reminder that the following {{ count($lines) === 1 ? 'invoice is' : 'invoices are' }} now due for payment.</p>
@endsection

@section('closing')
    <p style="margin:0;">We would be grateful if you could arrange payment at your earliest convenience. If you have already paid, please reply with the payment details so that we can update our records.</p>
@endsection
