<?php

namespace App\Livewire\Sources\Modals;

use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\SourceService;
use App\Traits\DispatchableNotifications;
use App\Traits\Updates\HasListActions;
use App\Traits\WithAuthorizationChecks;
use App\Validators\SourceValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Js;
use Livewire\Component;

class Edit extends Component
{
    use DispatchableNotifications, HasListActions, WithAuthorizationChecks;

    public ?Source $source = null;

    public array $tags = [];

    public string $url = '';

    public string $name = '';

    protected $listeners = [
        'load-source-to-edit' => 'loadSource',
    ];

    public function mount(?Source $source = null): void
    {
        if ($source && $source->exists) {
            $this->loadSource($source->id);
        } else {
            $this->source = new Source;
        }
    }

    public function loadSource(int $id): void
    {
        $sourceId = $id;
        $user = Auth::user();
        $this->source = Source::findOrFail($sourceId);

        $this->authorize('update', $this->source);

        $setting = UserSourceSetting::where('user_id', $user->id)
            ->where('source_id', $sourceId)
            ->first();

        $this->url = $setting?->custom_domain ?: $this->source->primary_domain ?: '';
        $this->name = $setting?->custom_name ?: $this->source->source_name ?: '';

        // Attach temporarily to the source model so the nested source-meta component receives it.
        $this->source->setAttribute('name', $setting?->custom_name ?: $this->source->source_name);
        $this->source->setAttribute('custom_domain', $setting?->custom_domain);
        $this->tags = $this->source->tags?->pluck('name')->toArray() ?? [];
        $this->resetValidation();
    }

    public function save(SourceService $sourceService): void
    {
        if (! $this->source) {
            return;
        }

        $user = Auth::user();
        $this->authorizeAction(\App\Models\Source::class, $this->source->id, 'update');

        try {
            SourceValidator::validateMeta(
                $user->id,
                $this->source->id,
                name: $this->name,
                url: $this->source->is_youtube ? null : $this->url
            )->validate();

            $success = $sourceService->updateSourceMeta(
                $user->id,
                $this->source->id,
                // YouTube source address is fixed to the channel and cannot be edited.
                domain: $this->source->is_youtube ? null : $this->url,
                name: $this->name
            );

            if ($success) {
                $savedDomain = $this->source->is_youtube
                    ? ($this->source->custom_domain ?: $this->source->primary_domain ?: '')
                    : $this->url;

                $this->dispatchCompleted(
                    message: 'Source updated successfully',
                    events: [],
                    type: 'source.update',
                    meta: [
                        'source_id' => $this->source->id,
                        'source_name' => $this->name,
                        'source_domain' => $savedDomain,
                    ],
                    suppressToast: true
                );

                // Update Alpine store directly via $this->js() so it runs after Livewire's response
                // in a clean JS context and triggers Alpine's reactive flush.
                $sourceId = $this->source->id;
                $jsName = Js::from($this->name);
                $jsDomain = Js::from($savedDomain);
                $this->js("
            Alpine.store('sourceState').updateMeta({$sourceId}, { 
                sourceName: {$jsName}, 
                sourceDomain: {$jsDomain} 
            });
        ");

                $this->dispatch('close-panel');
            } else {
                Log::error('Source service failed', ['user_id' => $user->id, 'source_id' => $this->source->id]);
                throw new \Exception('Service returned false');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $setting = \App\Models\UserSourceSetting::where('user_id', $user->id)
                ->where('source_id', $this->source->id)
                ->first();
            $oldName = $setting?->custom_name ?: $this->source->source_name ?: '';
            $oldDomain = $setting?->custom_domain ?: $this->source->primary_domain ?: '';

            $this->dispatch('rename-failed',
                sourceId: $this->source->id,
                oldName: $oldName,
                oldDomain: $oldDomain
            );

            foreach ($e->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }

            return;
        } catch (\Exception $e) {
            Log::error('Source update failed: '.$e->getMessage(), [
                'user_id' => $user->id,
                'source_id' => $this->source->id,
                'domain' => $this->url,
                'title' => $this->name,
            ]);

            $this->dispatchFailed(
                message: 'Sorry failed to save changes!',
                events: [
                    'rename-failed' => [
                        'sourceId' => $this->source->id,
                        'oldName' => $this->source->name,
                        'oldDomain' => $this->source->custom_domain,
                    ],
                ]
            );
        }
    }

    public function render()
    {
        return view('livewire.sources.modals.edit');
    }
}
