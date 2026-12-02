<x-mail::message>
{{ $messageText }}

<x-mail::button :url="$link">
{{ $buttonLabel }}
</x-mail::button>
</x-mail::message>
