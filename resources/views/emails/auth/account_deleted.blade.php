<x-mail::message>
# Account Successfully Deleted 👋

Hi {{ $userName }},

This is confirmation that your **{{ config('app.name') }}** account (`{{ $userEmail }}`) and its associated synchronized data, sources, and settings have been permanently deleted from our servers as requested.

<x-mail::panel>
**What was deleted:**
- Account profile and authentication credentials
- Google OAuth tokens and synchronization configurations
- Extracted newsletters, reading states, favorites, and reminders
- Active subscription links
</x-mail::panel>

We're sorry to see you go. If you ever change your mind, you are always welcome to create a new account.

If you did **not** request this deletion or believe this happened in error, please contact our support team immediately.

Thanks,<br>
The {{ config('app.name') }} Team
</x-mail::message>
