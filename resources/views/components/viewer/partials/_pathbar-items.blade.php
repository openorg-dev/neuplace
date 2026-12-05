{{-- Path items rendered by pathbar.blade.php; Alpine scope comes from the pathbar root. --}}
    
    @if ($mode === 'mobile')
      <div class="flex items-center">
        <!-- Ellipsis / Dropdown (Always collapsed on mobile) -->
        <flux:dropdown>
          <flux:button variant="ghost" class="!rounded-full text-zinc-400 hover:text-white px-2 cursor-pointer" title="Active Layers">
            <x-phosphor-dots-three class="size-4" />
          </flux:button>

          <flux:menu class="bg-zinc-800 border-zinc-700 min-w-[200px]">
            <template x-for="itemObj in dropdownItems" :key="itemObj.item.layerKey">
              <flux:menu.item @click="$store.stackViewer.jumpTo(itemObj.realIndex)" class="hover:bg-zinc-700 cursor-pointer">
                <span class="capitalize" x-text="itemObj.item.type === 'iframe'
    ? (itemObj.item.title || itemObj.item.slug || itemObj.item.publicId || 'Update')
    : (itemObj.item.sourceId
        ? ($store.sourceState.get(itemObj.item.sourceId).sourceName || itemObj.item.title || 'Source')
        : (itemObj.item.title || itemObj.item.context || 'Layer'))"></span>
              </flux:menu.item>
            </template>
          </flux:menu>
        </flux:dropdown>
      </div>
    @elseif (($layout ?? 'horizontal') === 'vertical')
      <div class="flex flex-col items-start gap-1 w-full min-w-0">
        <template x-for="(node, i) in visibleItems" :key="node.isEllipsis ? 'ellipsis' : node.item.layerKey">
          <div class="w-full min-w-0">
            <template x-if="node.isEllipsis">
              <flux:dropdown>
                <flux:button variant="subtle" size="xs" square class="cursor-pointer" title="Earlier layers">
                  <x-phosphor-dots-three class="size-3.5" />
                </flux:button>
                <flux:menu class="min-w-[200px]">
                  <template x-for="hidden in hiddenItems" :key="hidden.item.layerKey">
                    <flux:menu.item @click="$store.stackViewer.jumpTo(hidden.realIndex)" class="cursor-pointer">
                      <span class="capitalize" x-text="layerLabel(hidden.item)"></span>
                    </flux:menu.item>
                  </template>
                </flux:menu>
              </flux:dropdown>
            </template>

            {{-- First layer at top, current layer at bottom: ghost (white); earlier layers subtle (gray). --}}
            <template x-if="!node.isEllipsis">
              <div class="w-full min-w-0">
                <flux:button x-show="node.pos === n - 1" variant="ghost" size="xs" class="w-full justify-start! cursor-default" aria-current="page">
                  <span x-text="layerLabel(node.item)" class="truncate block capitalize"></span>
                </flux:button>
                <flux:button x-show="node.pos !== n - 1" @click="$store.stackViewer.jumpTo(node.realIndex)" variant="subtle" size="xs" class="w-full justify-start! cursor-pointer" x-bind:title="layerLabel(node.item)">
                  <span x-text="layerLabel(node.item)" class="truncate block capitalize"></span>
                </flux:button>
              </div>
            </template>
          </div>
        </template>
      </div>
    @else
      <div class="flex items-center">
        <template x-for="(node, i) in visibleItems" :key="node.isEllipsis ? 'ellipsis' : node.item.layerKey">
          <div class="flex items-center shrink-0">
            <template x-if="i > 0">
              <x-phosphor-caret-right class="size-3 text-zinc-500" />
            </template>

            <template x-if="node.isEllipsis">
              <flux:dropdown>
                <flux:button variant="subtle" size="xs" square class="cursor-pointer" title="All layers">
                  <x-phosphor-dots-three class="size-3.5" />
                </flux:button>
                <flux:menu class="min-w-[200px]">
                  <template x-for="hidden in hiddenItems" :key="hidden.item.layerKey">
                    <flux:menu.item @click="$store.stackViewer.jumpTo(hidden.realIndex)" class="cursor-pointer">
                      <span class="capitalize" x-text="layerLabel(hidden.item)"></span>
                    </flux:menu.item>
                  </template>
                </flux:menu>
              </flux:dropdown>
            </template>

            {{-- Last item is the current layer: ghost (white); earlier layers subtle (gray). --}}
            <template x-if="!node.isEllipsis">
              <div class="flex items-center">
                <flux:button x-show="node.pos === n - 1" variant="ghost" size="xs" class="cursor-default" aria-current="page">
                  <span x-text="layerLabel(node.item)" class="max-w-[160px] truncate block capitalize"></span>
                </flux:button>
                <flux:button x-show="node.pos !== n - 1" @click="$store.stackViewer.jumpTo(node.realIndex)" variant="subtle" size="xs" class="cursor-pointer" x-bind:title="layerLabel(node.item)">
                  <span x-text="layerLabel(node.item)" class="max-w-[160px] truncate block capitalize"></span>
                </flux:button>
              </div>
            </template>
          </div>
        </template>
      </div>
    @endif

