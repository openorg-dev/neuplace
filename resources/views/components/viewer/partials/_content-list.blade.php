<!-- INTERNAL CONTENT (NATIVE LISTS) -->
<template x-if="layer.type === 'list'">
  <div class="" x-init="const url = new URL(layer.url, window.location.origin);
  url.searchParams.set('layerKey', layer.uniqueKey);
  url.searchParams.set('fragment', '1');
  
  fetch(url.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(res => {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
      })
      .then(data => {
          setTimeout(() => {
              const target = $refs.content || $el.querySelector('.js-layer-content');
              if (target) {
                  const parser = new DOMParser();
                  const doc = parser.parseFromString(data, 'text/html');
                  doc.querySelectorAll('script').forEach(s => s.remove());
                  target.innerHTML = doc.body.innerHTML;
              }
              layer.loading = false;
              $store.stackViewer.setNavigating(false);
          }, 100);
      })
      .catch(err => {
          console.error('Fragment load failure:', err);
          layer.loading = false;
          $store.stackViewer.setNavigating(false);
      });">
    <div x-ref="content" class="w-full mx-auto js-layer-content" wire:ignore></div>
  </div>
</template>
