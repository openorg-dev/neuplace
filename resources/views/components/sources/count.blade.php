@props([
    'sourceId' => null,
    'sourceIdExpr' => null,
    'variant' => 'badge',  // 'badge' | 'status' | 'text'
    'size' => 'sm',
])

@php
  $idBinding = $sourceIdExpr ?? Js::from($sourceId);
@endphp

<div x-data="{ 
    get countObj() { return $store.sourceState.get({{ $idBinding }}) },
    displayCount: 0,
    oldValText: 0,
    newValText: 0,
    diffText: '',
    phase: 'idle',
    
    
    _stopEffect: null,

    destroy() {
        if (this._stopEffect) {
            Alpine.release(this._stopEffect);
            this._stopEffect = null;
        }
    },

    init() {
        let oldVal = this.countObj.unreadCount;
        this.displayCount = oldVal;
        
        this._stopEffect = Alpine.effect(() => {
            const newVal = this.countObj.unreadCount;
            if (newVal === oldVal) return;
            
            if (newVal > oldVal && this.phase === 'idle') {
                this.animate(newVal, oldVal);
            } else {
                this.displayCount = newVal;
            }
            oldVal = newVal;
        });
    },

    async animate(newVal, oldVal) {
        this.oldValText = oldVal;
        this.newValText = newVal;
        this.diffText = '+' + (newVal - oldVal);
        
        this.phase = 'spin1';
        await new Promise(r => setTimeout(r, 400));
        
        this.phase = 'spin2';
        await new Promise(r => setTimeout(r, 400));
        
        this.displayCount = newVal;
        this.phase = 'idle';
    }
}"
     x-cloak>

  @if ($variant === 'badge')
    <flux:badge variant="outline" color="blue" size="{{ $size }}"
      x-show="displayCount > 0 || phase !== 'idle'"
      class="shrink-0 overflow-hidden">
        <div class="grid [grid-template-areas:'stack'] place-items-center relative leading-none">
            <!-- Old Value -->
            <span class="[grid-area:stack]"
                  :class="phase === 'spin1' ? '-translate-y-full opacity-0 transition-all duration-300' : (phase === 'idle' ? '' : 'hidden')"
                  x-text="phase === 'idle' ? displayCount : oldValText"></span>

            <!-- Diff Value -->
            <span class="[grid-area:stack] text-teal-300 font-bold"
                  :class="phase === 'idle' ? 'translate-y-full opacity-0' : (phase === 'spin1' ? 'translate-y-0 opacity-100 transition-all duration-300' : '-translate-y-full opacity-0 transition-all duration-300')"
                  x-show="phase !== 'idle'"
                  x-text="diffText"></span>

            <!-- New Value -->
            <span class="[grid-area:stack]"
                  :class="phase === 'spin2' ? 'translate-y-0 opacity-100 transition-all duration-300' : 'translate-y-full opacity-0'"
                  x-show="phase !== 'idle'"
                  x-text="newValText"></span>
        </div>
    </flux:badge>

  @elseif ($variant === 'status')
    {{-- Status text: "5 New updates" / "All caught up" --}}
    <template x-if="countObj.unreadCount > 0">
      <flux:text class="text-blue-400">
        <span x-text="countObj.unreadCount"></span> New 
        <span x-text="countObj.unreadCount === 1 ? 'update' : 'updates'"></span>
      </flux:text>
    </template>
    <template x-if="countObj.unreadCount <= 0">
      <flux:text variant="subtle">All caught up</flux:text>
    </template>

  @elseif ($variant === 'text')
    {{-- Inline text: "8 unread" --}}
    <flux:text x-show="countObj.unreadCount > 0" x-text="`${countObj.unreadCount} unread`"></flux:text>
    <flux:text variant="subtle" x-show="countObj.unreadCount <= 0">No unread updates</flux:text>
  @elseif ($variant === 'number')
    <flux:text x-show="countObj.unreadCount > 0" x-text="`${countObj.unreadCount}`" class="text-[10pt] font-mono !text-blue-400 !leading-none"></flux:text>
  @elseif ($variant === 'dot')
    <div x-show="countObj.unreadCount > 0" class="size-[5px] rounded-full bg-blue-500 shrink-0"></div>
  @endif
</div>
