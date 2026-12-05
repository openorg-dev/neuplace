<div x-show="$store.unreadCounts.getCount({{ $source->id }}) > 0" 
     class="unread-count flex items-center justify-center w-5 h-5 bg-blue-500 rounded-full text-xs text-white">
  <span x-text="$store.unreadCounts.getCount({{ $source->id }})"></span>
</div>