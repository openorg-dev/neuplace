<x-mail::message>
# Gmail Synchronization Issue ⚠️

Hi {{ $user->name }},

We ran into an unexpected problem while synchronizing your newsletters from Gmail on **{{ config('app.name') }}**.

<x-mail::panel>
**What happened:**  
@if($errorMessage)
{{ $errorMessage }}
@else
Your initial Gmail newsletter extraction timed out or encountered an API communication error.
@endif
</x-mail::panel>

Don't worry — your previously indexed updates and settings are safe. You can restart or reconnect your Gmail account with a single click.

<x-mail::button :url="url('/google/connect')">
Retry Gmail Connection
</x-mail::button>

If this problem continues, please reply directly to this email and our team will investigate.

Thanks,<br>
The {{ config('app.name') }} Team
</x-mail::message>
