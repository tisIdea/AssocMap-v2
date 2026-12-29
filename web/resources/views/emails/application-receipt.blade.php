<x-mail::message>
{{ $messageText }}

Association: {{ $receipt['association'] }}

Tracking Number: <span style="overflow-wrap:anywhere;word-break:break-all">{{ $receipt['number'] }}</span>

@if ($receipt['submitted'])
Status: Submitted

Date Submitted: {{ $receipt['submitted'] }}
@endif

Please check your application status regularly for verification updates, required corrections, upcoming meetings and membership approval.

<x-mail::button :url="$link">
{{ $buttonLabel }}
</x-mail::button>
Keep your tracking number private. You will need it to check your application status and activate your Association Account.

This is an automated message from AssocMap.
</x-mail::message>
