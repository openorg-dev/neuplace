<x-layouts.app :title="$title ?? 'Changelog'" :subtitle="'Deployed on ' . \Carbon\Carbon::parse($release['date'])->format('F jS, Y')" :icon="$icon ?? 'megaphone-fill'">



  <div class="max-w-4xl py-6">
    {!! $html !!}
  </div>

</x-layouts.app>