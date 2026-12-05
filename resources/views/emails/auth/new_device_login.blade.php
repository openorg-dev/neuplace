<x-mail::message>
# Security Alert: New Login Detected 🛡️

Hi {{ $user->name }},

We noticed a new sign-in to your **{{ config('app.name') }}** account from a device or IP address we haven't seen before.

<x-mail::panel>
**Session Details:**
@if($ipAddress)
- **IP Address:** `{{ $ipAddress }}`
@endif
@if($userAgent)
- **Device / Browser:** {{ $userAgent }}
@endif
- **Date & Time:** {{ $loginTime }}
</x-mail::panel>

**Was this you?**  
If you recently signed in from this device or location, you can safely ignore this email.

**Didn't sign in?**  
If you do not recognize this activity, please review your Google account security settings and revoke any unrecognized sessions.

Thanks,<br>
The {{ config('app.name') }} Security Team
</x-mail::message>
