<?php

// app/Livewire/Concerns/HandlesSourceRename.php

namespace App\Livewire\Concerns;

use App\Events\Cache\SourcesChanged;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Traits\DispatchableNotifications;
use App\Validators\SourceValidator;
use Illuminate\Validation\ValidationException;

trait HandlesSourceRename
{
    use DispatchableNotifications;

    public function renameSource($sourceId, $newName)
    {
        try {
            if (! property_exists($this, 'userId')) {
                throw new \Exception('userId property not found in component');
            }

            $validator = SourceValidator::validateRename($this->userId, $sourceId, $newName);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            UserSourceSetting::updateOrCreate(
                ['user_id' => $this->userId, 'source_id' => $sourceId],
                ['custom_name' => $newName]
            );

            SourcesChanged::dispatch($this->userId);

            $this->dispatchCompleted(
                'Renamed successfully!',
                [],
                'source.rename',
                "source.rename.{$this->userId}.{$sourceId}",
                suppressToast: true
            );

            $this->dispatch('editable-item-renamed', [
                'itemId' => $sourceId,
                'newName' => $newName,
            ]);

            $this->updateLocalSourceName($sourceId, $newName);

        } catch (ValidationException $e) {
            $setting = UserSourceSetting::where('user_id', $this->userId)
                ->where('source_id', $sourceId)
                ->first();
            $source = Source::find($sourceId);
            $oldName = $setting?->custom_name ?: $source?->source_name ?: '';
            $oldDomain = $setting?->custom_domain ?: $source?->primary_domain ?: '';

            $this->dispatchFailed(
                $e->validator->errors()->first(),
                [
                    'rename-failed' => [
                        'sourceId' => $sourceId,
                        'oldName' => $oldName,
                        'oldDomain' => $oldDomain,
                    ],
                ],
                'source.rename'
            );
        } catch (\Throwable $e) {
            $setting = UserSourceSetting::where('user_id', $this->userId ?? auth()->id())
                ->where('source_id', $sourceId)
                ->first();
            $source = Source::find($sourceId);
            $oldName = $setting?->custom_name ?: $source?->source_name ?: '';
            $oldDomain = $setting?->custom_domain ?: $source?->primary_domain ?: '';

            $this->dispatch('rename-failed', sourceId: $sourceId, oldName: $oldName, oldDomain: $oldDomain);

            if (method_exists($this, 'handleException')) {
                $this->handleException($e, 'Source rename', ['source_id' => $sourceId], 'source.rename');
            } else {
                $this->dispatchFailed($e->getMessage(), [], 'source.rename');
            }
        }
    }

    protected function updateLocalSourceName($sourceId, $newName)
    {
        if (property_exists($this, 'sources') && is_iterable($this->sources)) {
            foreach ($this->sources as $key => $source) {
                if ($source->id == $sourceId) {
                    if (isset($source->custom_name)) {
                        $source->custom_name = $newName;
                    }
                    $this->sources[$key] = $source;
                    break;
                }
            }
        }
    }

    #[On('editable-item-renamed')]
    public function handleGlobalRename($data)
    {
        $sourceId = $data['itemId'];
        $newName = $data['newName'];

        $this->updateLocalSourceName($sourceId, $newName);
    }
}
