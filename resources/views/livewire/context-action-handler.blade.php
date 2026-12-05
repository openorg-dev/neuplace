<div x-data="{
      get isOpen() { return Alpine.store('contextAction') ? Alpine.store('contextAction').isOpen : false; },
      get position() { return Alpine.store('contextAction') ? Alpine.store('contextAction').position : {x:0, y:0}; },
      get actions() { return Alpine.store('contextAction') ? Alpine.store('contextAction').actions : []; },
      init() {},
      open(payload) { Alpine.store('contextAction').open(payload); },
      close() { Alpine.store('contextAction').close(); },
      handleEvent(e) { this.open(e.detail); },
      runAction(action) {
        const ctx = Alpine.store('contextAction');
        console.log(action.event + ' ' + ctx.targetId);
        $wire.dispatch(action.event, { sourceId: ctx.targetId });
        ctx.close();
      }
    }" 
    x-init="init()" 
    x-on:context-action.window="handleEvent($event)">
  <template x-if="isOpen">
    <div x-show="isOpen" x-transition.opacity.duration.150ms
      class="fixed bg-zinc-800 border border-zinc-700 rounded-md shadow-lg py-1 min-w-[160px] z-[9999]"
      :style="'left:' + position.x + 'px; top:' + position.y + 'px'" @click.outside="close()">
      <template x-for="action in actions" :key="action.name">
        <button class="w-full text-left px-3 py-2 text-sm hover:bg-white/10 flex items-center space-x-2"
          @click="runAction(action)">
          <span x-text="action.label"></span>
        </button>
      </template>
    </div>
  </template>
</div>


<script @cspNonce>
  if (!window.registerContextStore) {
    window.registerContextStore = () => {
      if (window.Alpine && !window.Alpine.store('contextAction')) {
        window.Alpine.store('contextAction', {
          isOpen: false,
          position: { x: 0, y: 0 },
          actions: [],
          targetId: null,

          open(payload) {
            this.position = payload.position ?? { x: 0, y: 0 };
            this.actions = payload.actions ?? [];
            this.targetId = payload.targetId ?? null;
            this.isOpen = true;
          },

          close() {
            this.isOpen = false;
            this.actions = [];
            this.targetId = null;
          }
        });
      }
    };
  }

  if (window.Alpine) {
    window.registerContextStore();
  } else {
    document.addEventListener('alpine:init', window.registerContextStore);
  }
</script>
