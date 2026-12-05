@props(['size' => 'sm'])

<template x-if="layer.originalUrl">
  <flux:button
    variant="ghost"
    :size="$size"
    square
    data-test="reader-copy-link"
    x-data="{
      copied: false,
      timeout: null,
      init() {
        this.$watch('layer.publicId', () => {
          clearTimeout(this.timeout);
          this.copied = false;
        });
      },
      copy() {
        clearTimeout(this.timeout);
        navigator.clipboard?.writeText(layer.originalUrl).then(() => {
          this.copied = true;
          this.timeout = setTimeout(() => { this.copied = false; }, 1500);
        }).catch(() => {});
      }
    }"
    x-bind:title="copied ? 'Copied' : 'Copy link'"
    x-bind:aria-label="copied ? 'Copied' : 'Copy link'"
    @click="copy()"
  >
    <x-phosphor-link x-show="!copied" class="size-5" />
    <x-phosphor-check x-show="copied" x-cloak class="size-5" />
  </flux:button>
</template>
