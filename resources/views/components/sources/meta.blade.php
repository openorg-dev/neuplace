@props([
  'name' => null,
  'domain' => null,
  'id' => null,
  'slug' => null,
  'editable' => false,
  'noAvatar' => false,
  'size' => 'md',
  'showDomain' => false,
  'toggleViewer' => false,
  'source' => null,
  'showName' => true,
  'showAvatar' => true,
  'nameExpr' => null,
  'domainExpr' => null,
  'avatarUrlExpr' => null,
  'maxLength' => 20,
  'disableCut' => false,
  'hideNameOnMobile' => false,
  'inlineAvatar' => false,
  'avatarSize' => null,
  'responsive' => true,
  'variant' => 'default',
  'origin' => null,
  'typeIcon' => false,
  'sourceType' => null,
  'originExpr' => null,
  'sourceTypeExpr' => null,
  'idExpr' => null,
  'isPreview' => false,
  'collapseNameWithSidebar' => false,
])

@php
  $unreadCount = 0;
  $totalCount = 0;
  if ($source) {
    $name = $name ?? ($source['name'] ?? ($source['source_name'] ?? ($source['setting']['custom_name'] ?? 'Unknown')));
    $domain = $domain ?? ($source['domain'] ?? ($source['primary_domain'] ?? ($source['setting']['custom_domain'] ?? '')));
    $id = $id ?? ($source['id'] ?? null);
    $slug = $slug ?? ($source['slug'] ?? null);
    $unreadCount = $source['unread_count'] ?? ($source['metrics']['unread_count'] ?? 0);
    $totalCount = $source['total_count'] ?? ($source['metrics']['total_count'] ?? 0);
    $statusMeta = data_get($source, 'status_meta') ?? null;
    $origin = $origin ?? data_get($source, 'origin');
    $sourceType = $sourceType ?? data_get($source, 'source_type');
  }
  
  if ($noAvatar) {
      $showAvatar = false;
  }
  
  $isFavorite = (data_get($source, 'is_favorite') ?? false) || (data_get($source, 'setting.is_favorite') ?? false);
  $isDisabled = (data_get($source, 'is_disabled') ?? false) || (data_get($source, 'status') === 'disabled');
  $isWatched = (data_get($source, 'is_watched') ?? false) || (data_get($source, 'watchlist_type') !== null) || (data_get($source, 'setting.watchlist_type') !== null);
  $sourceIcon = data_get($source, 'source_icon') ?? null;

  // yt3.ggpht.com URLs are blocked by browser ORB (Opaque Response Blocking). Never emit them in HTML:
  //   • With ID -> /source-icons/{id}.jpg (falls back to initials via x-on:error if missing)
  //   • Without ID -> Avatar fallback (initials)
  if ($sourceIcon && str_contains($sourceIcon, 'yt3.ggpht.com')) {
      $avatarUrl = ($id && file_exists(public_path("source-icons/{$id}.jpg")))
          ? "/source-icons/{$id}.jpg"
          : null;
  } else {
      $avatarUrl = $sourceIcon ?: (new \App\View\Components\Avatar($name, $domain))->imgUrl;
  }


  // Reactivity Helpers
  $responsiveBool = filter_var($responsive, FILTER_VALIDATE_BOOLEAN);
  $disableCutBool = filter_var($disableCut, FILTER_VALIDATE_BOOLEAN) || $maxLength === null || $maxLength === false || $maxLength === 0;

  if ($disableCutBool) {
      $nameBinding = "name";
      $mobileNameBinding = "name";
  } else {
      $mobileMaxLength = $responsiveBool ? (int)round($maxLength * 0.6) : $maxLength;
      $nameBinding = "name && name.length > {$maxLength} ? name.substring(0, {$maxLength}) + '...' : name";
      $mobileNameBinding = "name && name.length > {$mobileMaxLength} ? name.substring(0, {$mobileMaxLength}) + '...' : name";
  }
  $domainBinding = "domain";

  $avatarSizeKey = $avatarSize ?? $size;
  $computedAvatarClass = $responsiveBool 
      ? match ($avatarSizeKey) {
          'xl' => 'size-14 md:size-20',
          'lg' => 'size-12 md:size-16',
          'md' => 'size-10 md:size-12',
          'sm' => 'size-8 md:size-8',
          // aside: larger touch target on mobile Browse layer, smaller in desktop aside.
          'aside' => 'size-9 lg:size-8',
          'xs' => 'size-5 md:size-5',
          default => 'size-10 md:size-10',
      }
      : match ($avatarSizeKey) {
          'xl' => 'size-20',
          'lg' => 'size-16',
          'md' => 'size-12',
          'sm' => 'size-6',
          'xs' => 'size-5',
          default => 'size-10',
      };

  $computedTextClass = $responsiveBool
      ? match ($size) {
          'lg' => '!text-lg md:!text-2xl',
          'md' => '!text-base md:!text-lg',
          'sm' => '!text-[13px] md:!text-[13px]',
          'xs' => '!text-[13px] md:!text-[13px]',
          default => '',
      }
      : match ($size) {
          'lg' => '!text-2xl',
          'md' => '!text-lg',
          'sm' => '!text-[13px]',
          'xs' => '!text-[13px]',
          default => '',
      };

  if ($variant === 'heading') {
      $computedTextClass = match ($size) {
          'xl' => '!text-[2rem] lg:!text-4xl',
          'lg' => '!text-xl md:!text-2xl',
          default => '!text-xl md:!text-2xl',
      };
  }
  
  $hasDomain = filter_var($showDomain, FILTER_VALIDATE_BOOLEAN);
  $hasMeta = isset($meta) && (is_string($meta) ? trim($meta) !== '' : !$meta->isEmpty());
@endphp
    
<div x-cloak x-data="sourceMeta(
    {{ $nameExpr ?? Js::from($name ?? '') }},
    {{ $domainExpr ?? Js::from($domain ?? '') }},
    {{ $idExpr ?? Js::from($id) }},
    {{-- Use filter_var instead of (bool): Blade passes "false" as a non-empty string, which casts to true. --}}
    @js(filter_var($editable, FILTER_VALIDATE_BOOLEAN)),
    @js($slug),
    @js(filter_var($toggleViewer, FILTER_VALIDATE_BOOLEAN)),
    @js((bool)$isFavorite),
    @js((bool)$isDisabled),
    @js((bool)$isWatched),
    @js((int)$unreadCount),
    {{ $avatarUrlExpr ?? Js::from($avatarUrl ?? '') }},
    @js($disableCutBool ? null : (int)$maxLength),
    @js((int)$totalCount),
    @js((bool)$isPreview)
  )" 
  x-init="
    {{ $nameExpr ? "\$watch(".Js::from((string) $nameExpr).", val => _dynamicName = val);" : "" }}
    {{ $domainExpr ? "\$watch(".Js::from((string) $domainExpr).", val => _dynamicDomain = val);" : "" }}
    {{ $avatarUrlExpr ? "\$watch(".Js::from((string) $avatarUrlExpr).", val => initialAvatarUrl = val);" : "" }}
    {{ $idExpr ? "\$watch(".Js::from((string) $idExpr).", val => id = val);" : "" }}
  "
  class="flex items-center w-full min-w-0 gap-2 group/source-meta" :class="!{{ $showName ? 'true' : 'false' }} ? 'gap-0' : ''">

    <!-- Avatar -->
    @if ($showAvatar && ($variant !== 'inline' || $typeIcon || $inlineAvatar))
      <div data-source-avatar class="flex items-center gap-3 shrink-0" x-bind:class="{{ $toggleViewer ? 'true' : 'false' }} ? 'cursor-pointer' : ''"
        {!! $toggleViewer ? 'x-on:click.stop="openViewer()"' : '' !!}>
        <div class="relative transition-all rounded-full" x-bind:class="{{ $toggleViewer ? 'true' : 'false' }} ? 'group-hover/source-meta:shadow-[0_0_15px_rgba(59,130,246,0.6)]' : ''">
          @if($variant === 'inline' && !$inlineAvatar)
            @if($typeIcon)
            <x-sources.type-icon
                :originExpr="$originExpr"
                :sourceTypeExpr="$sourceTypeExpr"
                :origin="$origin"
                :sourceType="$sourceType"
                marginClass="mr-2"
                linkExpr="domain"
                :link="$domain"
            />
            @endif
          @else
            @if($avatarUrlExpr)
              {{-- Dynamic (Alpine reactive) avatar — URL comes from an Alpine expression --}}
              <div x-data="{ imgFailed: false }"
                   class="rounded-full overflow-hidden border border-white/10 shrink-0 shadow-lg bg-zinc-800 {{ $computedAvatarClass }}">
                  <img :src="{{ $avatarUrlExpr }}" loading="eager" class="size-full object-cover"
                       x-show="{{ $avatarUrlExpr }} && (typeof imgFailed !== 'undefined' ? !imgFailed : true)"
                       x-on:error="if (typeof imgFailed !== 'undefined') imgFailed = true" />
                  <div x-show="!{{ $avatarUrlExpr }} || (typeof imgFailed !== 'undefined' && imgFailed)"
                       class="size-full flex items-center justify-center bg-zinc-700 text-white font-bold uppercase"
                       :style="{ fontSize: '{{ $size }}' === 'lg' ? '1.5rem' : ('{{ $size }}' === 'xs' || '{{ $size }}' === 'sm' ? '0.75rem' : '1rem') }">
                      <span x-text="String(name || '').substring(0, 1)"></span>
                  </div>
              </div>
            @else
              {{-- Static avatar — URL resolved server-side, error handling via Alpine --}}
              <div x-data="{ imgFailed: false }"
                   class="rounded-full overflow-hidden border border-white/10 shrink-0 shadow-lg bg-zinc-800 {{ $computedAvatarClass }}">
                @if($avatarUrl)
                  <img x-bind:src="resolvedAvatarUrl" loading="eager" class="size-full object-cover"
                       x-show="typeof imgFailed !== 'undefined' ? !imgFailed : true"
                       x-on:error="if (typeof imgFailed !== 'undefined') imgFailed = true" />
                @endif
                <div x-show="{{ $avatarUrl ? '(typeof imgFailed !== \'undefined\' && imgFailed)' : 'true' }}"
                     class="size-full flex items-center justify-center bg-zinc-700 text-white font-bold uppercase"
                     style="font-size: {{ $size === 'lg' ? '1.5rem' : (in_array($size, ['xs', 'sm']) ? '0.75rem' : '1rem') }};">
                  {{ Str::upper(mb_substr($name ?? '?', 0, 1)) }}
                </div>
              </div>
            @endif
          @endif
          {{ $avatarBadge ?? '' }}
        </div>
      </div>
    @endif

    @if ($showName)
      <div class="flex items-center gap-3 flex-1 w-full min-w-0 {{ $collapseNameWithSidebar ? 'sidebar-text-transition' : '' }} {{ filter_var($hideNameOnMobile, FILTER_VALIDATE_BOOLEAN) ? 'max-md:hidden' : '' }}" 
        x-bind:class="{{ $toggleViewer ? 'true' : 'false' }} ? 'cursor-pointer' : ''" 
        {!! $toggleViewer ? 'x-on:click.stop="openViewer()"' : '' !!}>
        <div class="flex flex-col flex-1 w-full min-w-0">
          <!-- NAME -->
          <div class="flex items-center gap-2 w-full min-w-0">
            <!-- Desktop/Tablet Version -->
            <flux:heading size="{{ $size }}" x-text="{{ $nameBinding }}"
              class="{{ $responsiveBool ? 'hidden md:block' : '' }} whitespace-nowrap truncate transition-colors !mb-0 !mt-0 !leading-tight  {{ $computedTextClass }}"
              x-bind:class="{{ $toggleViewer ? 'true' : 'false' }} ? 'group-hover/source-meta:text-blue-400' : ''">
            </flux:heading>
            
            <!-- Mobile Version -->
            @if($responsiveBool)
            <flux:heading size="{{ $size }}" x-text="{{ $mobileNameBinding }}"
              class="md:hidden block whitespace-nowrap truncate transition-colors !mb-0 !mt-0 !leading-tight  {{ $computedTextClass }}"
              x-bind:class="{{ $toggleViewer ? 'true' : 'false' }} ? 'group-hover/source-meta:text-blue-400' : ''">
            </flux:heading>
            @endif

         
            {{ $suffix ?? '' }}

            @if(($statusMeta ?? null) === 'pending')                              
              <flux:badge size="sm" class="flex items-center gap-1">
                <x-phosphor-info-fill class="size-4 text-zinc-400" alt="sadasd" />
                <span>Fetching details</span>                  
              </flux:badge>             
            @endif

            @if (config('sources.edit_enabled'))
            <template x-if="editable">
              <div class="flex items-center justify-center">
                <flux:button size="xs" variant="ghost" icon="pencil" class="opacity-0 group-hover/source-meta:opacity-100 focus:opacity-100 transition-opacity" @click.stop="
                  $store.stackViewer.openEditSource(id);
                " />
              </div>
            </template>
            @endif
          </div>

          @if ($hasDomain || $hasMeta)
          <div class="flex items-center gap-2 mt-0.5 min-w-0">
            @if ($hasDomain)
              <flux:text variant="subtle" x-text="{{ $domainBinding }}" class="md:block text-xs truncate"></flux:text>
            @endif
            
            {{ $meta ?? '' }}
          </div>
          @endif
        </div>
      </div>
    @endif
  
    @if (($variant ?? null) === 'inline')
      {{ $slot ?? '' }}
    @endif
</div>