{{-- Plain-text version for email programs that do not show HTML. --}}
{!! $stage === 90 ? "*** RED NOTICE: payment more than 90 days overdue ***\n" : ($stage === 60 ? "Second reminder\n" : "Payment reminder\n") !!}
Dear {!! $name !!},

The following invoices are unpaid:

@foreach($lines as $line)
{!! $line['number'] !!}  {{ $line['date']->format('d/m/Y') }}  ({{ $line['days'] }} days)  balance Rs. {{ number_format($line['balance'], 2) }}
@endforeach

Total due: Rs. {{ number_format($totalDue, 2) }}

Please arrange payment. If you have already paid, reply with the payment details.
Cheques should be in favor of {!! $entity?->name !!}, crossed and A/C payee only.

Accounts Department
{!! $entity?->name !!}
{!! $entity?->phone !!}
