@props(['text'])

@php
  $subject = trim($text ?? '');
@endphp

{{-- <flux:text variant="strong" class="font-semibold">
  {{ $subject !== '' ? $subject : __('(no subject)') }}
</flux:text> --}}


<flux:heading size="lg" class="font-normal">  {{ $subject !== '' ? $subject : __('(no subject)') }}</flux:heading>