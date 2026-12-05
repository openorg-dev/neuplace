<x-layouts.app>

  <header x-data="{ showFeedbackForm: false }">

    <div class="flex justify-between items-center p-6">
      <div class="flex items-center gap-3">

        <x-avatar :name="$source->source_name" :domain="$source->primary_domain" size="lg" />
        <flux:heading size="xl" class="">{{ $source->display_name }}</flux:heading>

      </div>

      <livewire:favorite-toggle :source-id="$source->id" />

      {{-- <livewire:favorite-toggle :source-id="$source->id" /> --}}
      {{--
      <flux:button icon="star" variant="ghost" icon:variant="{{ $source->isFavorited() ? 'solid' : 'outline' }}"
        x-on:click="
              document.dispatchEvent(new CustomEvent('frontend-toggle-favorite', { 
                detail: { 
                  sourceId: {{$source->id}},
                  isFavorite: {{$source->isFavorited()}}
                } 
              }));" /> --}}

    </div>

    <flux:separator />

    <div class="px-6 py-4">
      @if ($source->primary_domain)
        <div class="flex space-x-3 items-center">
          <flux:button size="xs" variant="filled" href="{{ $source->primary_domain_url }}" icon:trailing="arrow-up-right"
            rel="noopener noreferrer" target="_blank">
            {{ $source->primary_domain }}
          </flux:button>

          <flux:button size="xs" icon="ellipsis-horizontal" variant="subtle"
            x-on:click="showFeedbackForm = !showFeedbackForm" x-bind:class="showFeedbackForm ? 'bg-zinc-600' : ''" />
        </div>
      @else
        <div class="flex space-x-1 items-center">
          <flux:text size="sm" class="flex items-center gap-2">
            Processing...
            <flux:tooltip toggleable>
              <flux:button icon="information-circle" size="sm" variant="ghost" />
              <flux:tooltip.content class="max-w-[20rem] space-y-2">
                <p>For US businesses, enter your 9-digit Employer Identification Number (EIN) without hyphens.</p>
                <p>For European companies, enter your VAT number including the country prefix (e.g., DE123456789).</p>
              </flux:tooltip.content>
            </flux:tooltip>
          </flux:text>
        </div>
      @endif


    </div>

    <div x-cloak x-show="showFeedbackForm" x-transition:enter="transition ease-out duration-300"
      x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="px-6 py-8">

      <div class="space-y-12">

        <div class="mb-12 w-96">
          <flux:heading size="xl" class="flex items-center gap-2 text-purple-400 ">
            Quality feedback
          </flux:heading>
          <flux:text class="mt-2">Report any issues with domain validation or tagging to help us enhance accuracy.
          </flux:text>
        </div>

        <!-- Domain -->
        <div>

          <form method="post" x-data="{
              tagging: 'valid',
              domain: 'valid',
              feedback: '',
              maxChars: 255,
              loading: false,
              get remaining() { return this.maxChars - this.feedback.length },
              {{-- get feedbackRequired() {
                  return this.tagging === 'not_valid' || this.domain === 'not_valid';
              } --}}
          }" x-on:submit.prevent="
              {{-- if (feedbackRequired && !feedback.trim()) {
                  alert('⚠️ Please provide feedback if you marked something as not valid.');
                  return;
              } --}}

              loading = true;

              fetch('{{ route('feedback.source.store') }}', {
                  method: 'POST',
                  headers: {
                      'Content-Type': 'application/json',
                      'X-CSRF-TOKEN': '{{ csrf_token() }}',
                  },
                  body: JSON.stringify({
                      source_id: {{ $source->id }},
                      tagging_status: tagging,
                      domain_status: domain,
                      user_feedback: feedback,
                  })
              })
              .then(r => r.json())
              .then(data => {
                  //console.log('✅ Feedback sent:', data);
                  
                  // Feedback is handled by backend NotificationService

                  // Formu kapat ve resetle                  
                  tagging = 'valid';
                  domain = 'valid';
                  feedback = '';

                  setTimeout(() => {
                      showFeedbackForm = false;
                  }, 500);
              })
              .catch(error => {
                  console.error('❌ Feedback error:', error);
                  
                  // Error handling or toast skip if we want backend to handle it? 
                  // For fetch errors (network), we should probably keep a local toast if we want.
                  // But the user wants unification. 
                  // Actually, let's just leave it for now or use the new system.
              })
              .finally(() => {
                  loading = false;
              })
          ">
            @csrf

            <div class="space-y-8">
              <flux:fieldset class="w-96  gap-4">
                <flux:text class="mb-3">Domain is: </flux:text>

                <flux:radio.group name="domain_status" x-model="domain">
                  <flux:radio value="valid" label="Good" icon="check-circle" checked />
                  <flux:radio value="not_valid" label="Not good" icon="x-circle" />
                </flux:radio.group>
              </flux:fieldset>

              <!-- Tagging -->
              <flux:fieldset class="w-96  gap-4">

                <flux:text class="mb-3">Tagging is: </flux:text>

                <flux:radio.group name="tagging_status" x-model="tagging">
                  <flux:radio value="valid" label="Good" icon="wrench" icon="check-circle" checked />
                  <flux:radio value="not_valid" label="Not good" icon="x-circle" />
                </flux:radio.group>

              </flux:fieldset>

              <flux:fieldset class="w-96 mt-8 mb-8">
                <flux:textarea placeholder="Share your thoughts" x-model="feedback" maxlength="255" />
                <flux:text class="text-xs text-gray-500 mt-1" x-text="remaining + ' characters left'">
                </flux:text>
                {{-- <template x-if="feedbackRequired">
                  <flux:text class="text-xs text-red-500">* Required if marked not valid</flux:text>
                </template> --}}
              </flux:fieldset>
            </div>

            <div class="flex gap-2">
              <flux:button type="submit" variant="primary" x-bind:loading="loading" x-bind:disabled="loading">
                Send
              </flux:button>
              <flux:button type="button" variant="subtle" x-on:click="showFeedbackForm = false"
                x-bind:disabled="loading">
                Cancel
              </flux:button>
            </div>


          </form>
        </div>
      </div>

    </div>

    <flux:separator />

  </header>

  <livewire:updates :source-id="$source->id" />


</x-layouts.app>