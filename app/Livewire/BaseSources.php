<?php

namespace App\Livewire;

use App\Domain\Sources\DTO\SourceDTO;
use App\Models\Source;
use App\Models\UserSourceSetting;
use App\Services\SourceService;
use App\Traits\WithAuthorizationChecks;
use App\Validators\SourceValidator;
use App\View\Components\Avatar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

abstract class BaseSources extends BaseComponent
{
    use WithAuthorizationChecks;

    protected SourceService $sourceService;

    /** @var Collection<int, array> */
    public Collection $sources;

    /** @var array<int, array> */
    public array $counts = [];

    public bool $isLoading = false;

    public bool $hasError = false;

    public string $errorMessage = '';

    abstract protected function loadSources(bool $useCache = true): Collection;

    /**
     * --------------------------------
     * BOOT
     * --------------------------------
     */
    public function boot(SourceService $sourceService): void
    {
        $this->sourceService = $sourceService;

        $this->sources = collect();
        $this->counts = [];
    }

    /**
     * --------------------------------
     * MOUNT
     * --------------------------------
     */
    public function mount(): void
    {
        try {
            $this->loadInitialSources();
        } catch (\Throwable $e) {
            $this->handleException($e, 'Mount BaseSources');
        }
    }

    /**
     * --------------------------------
     * INITIAL LOAD
     * --------------------------------
     */
    protected function loadInitialSources(bool $useCache = true): void
    {
        $this->isLoading = true;
        $this->hasError = false;

        try {
            $this->sources = $this->loadSources($useCache)
                ->map(fn ($s) => SourceDTO::fromModel($s)->toArray());

            $this->counts = $this->prepareCounts($this->sources);

            $this->dispatch(
                'ui.init.source.counts',
                counts: $this->counts
            );

            $this->preloadSourceAvatars($this->sources);
        } catch (\Throwable $e) {
            Log::error('loadInitialSources failed: '.$e->getMessage()."\n".$e->getTraceAsString());
            $this->hasError = true;
            $this->errorMessage = 'Failed to load sources';

            $this->sources = collect();
            $this->counts = [];

            throw $e;
        } finally {
            $this->isLoading = false;
        }
    }

    /**
     * --------------------------------
     * COUNTS MAP (ID → UNREAD)
     * --------------------------------
     */
    protected function prepareCounts(Collection $sources): array
    {
        return $sources->mapWithKeys(function ($s) {
            return [
                $s['id'] => [
                    'unread' => (int) ($s['unread_count'] ?? 0),
                    'read' => (int) ($s['read_count'] ?? 0),
                    'total' => (int) ($s['total_count'] ?? 0),
                    'engagement' => (int) ($s['engaged_count'] ?? 0),
                ],
            ];
        })->toArray();
    }

    /**
     * --------------------------------
     * AVATAR PRELOAD
     * --------------------------------
     */
    protected function preloadSourceAvatars(Collection $sources): void
    {
        $domains = $sources
            ->filter(fn ($s) => empty($s['avatar_url']))
            ->pluck('domain')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! empty($domains)) {
            Avatar::preloadFavicons($domains);
        }
    }

    protected function renameSource($sourceId, $newName, callable $reload)
    {
        $setting = UserSourceSetting::where('user_id', Auth()->id())
            ->where('source_id', $sourceId)
            ->first();
        $source = Source::find($sourceId);

        $oldName = $setting?->custom_name ?: $source?->source_name ?: '';
        $oldDomain = $setting?->custom_domain ?: $source?->primary_domain ?: '';

        try {
            $this->authorizeAction(Source::class, $sourceId, 'update');

            $validator = SourceValidator::validateRename(Auth()->id(), $sourceId, $newName);

            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            app(SourceService::class)->updateSourceMeta(
                Auth()->id(),
                $sourceId,
                name: $newName
            );

            $reload(false);
            $this->notifyUser(
                type: 'source.renamed',
                message: 'Renamed successfully!',
                displayMode: 'toast',
                dedupKey: 'source.renamed.'.auth()->id().".{$sourceId}",
                suppressToast: true
            );
            $this->dispatch('source-updated', $this->sourceType);

            $this->dispatch('editable-item-renamed', [
                'itemId' => $sourceId,
                'newName' => $newName,
            ]);
        } catch (ValidationException $e) {
            $this->notifyUser(
                type: 'system.error',
                message: $e->validator->errors()->first(),
                displayMode: 'toast'
            );
            $this->dispatch('rename-failed', sourceId: $sourceId, oldName: $oldName, oldDomain: $oldDomain);
        } catch (\Exception $e) {
            $this->notifyUser(
                type: 'system.error',
                message: $e->getMessage(),
                displayMode: 'toast'
            );
            $this->dispatch('rename-failed', sourceId: $sourceId, oldName: $oldName, oldDomain: $oldDomain);
        } finally {
            $reload(false);
        }
    }
}
