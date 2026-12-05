<x-layouts.blank title="Media screen">
  <div class="fixed inset-0 bg-black text-zinc-400 flex items-center justify-center"
    x-data="{
      started: false,
      videoId: null,
      playKey: 0,
      start() {
        this.started = true;
        const userId = document.querySelector('meta[name=user-id]')?.content;
        if (!userId || !window.Echo) return;

        const channel = window.Echo.private(`user.${userId}`);

        channel.listen('.media.play', (e) => {
          if (/^[A-Za-z0-9_-]{11}$/.test(e.videoId)) {
            this.videoId = e.videoId;
            this.playKey++;
          }
          if (e.requestId) {
            channel.whisper('media-ack', { requestId: e.requestId });
          }
        });

        const sendOnline = () => channel.whisper('media-online', {});

        channel.subscribed(sendOnline);
        if (channel.subscription?.subscribed) {
          sendOnline();
        }
        setInterval(sendOnline, 10000);

        channel.listenForWhisper('media-ping', sendOnline);

        window.addEventListener('pagehide', () => {
          channel.whisper('media-offline', {});
        });
      },
      get src() {
        return this.videoId
          ? `https://www.youtube-nocookie.com/embed/${this.videoId}?autoplay=1&rel=0`
          : '';
      },
    }">

    <template x-if="!started">
      <div class="text-center space-y-4">
        <p class="text-lg text-zinc-300">{{ __('Media screen') }}</p>
        <p class="text-sm">{{ __('Videos you send from the reader will play here.') }}</p>
        <flux:button variant="primary" @click="start()">{{ __('Start') }}</flux:button>
      </div>
    </template>

    <template x-if="started && !videoId">
      <p class="text-sm">{{ __('Media screen, waiting…') }}</p>
    </template>

    <template x-if="videoId" :key="videoId + '-' + playKey">
      <iframe :key="videoId + '-' + playKey" class="absolute inset-0 w-full h-full border-0" :src="src"
        allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen
        referrerpolicy="strict-origin-when-cross-origin"></iframe>
    </template>
  </div>
</x-layouts.blank>
