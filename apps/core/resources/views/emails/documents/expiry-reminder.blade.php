Candidate document expiry reminder for {{ $tenantName }}

The following candidate document(s) are expired or approaching expiration:

@foreach ($items as $item)
- {{ $item['candidate_name'] }} ({{ $item['candidate_code'] }}) | {{ $item['document_type'] }} | Expires: {{ $item['expires_at'] }} ({{ $item['days_remaining'] < 0 ? abs($item['days_remaining']).' day(s) overdue' : ($item['days_remaining'] === 0 ? 'expires today' : $item['days_remaining'].' day(s) remaining') }})
@endforeach

Please sign in to your agency workspace to review and renew these documents.
For privacy protection, document numbers are never included in reminder emails.
