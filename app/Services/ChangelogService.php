<?php

namespace App\Services;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

class ChangelogService
{
    protected string $manifestPath;

    protected string $changelogsPath;

    public function __construct()
    {
        $this->changelogsPath = resource_path('changelogs');
        $this->manifestPath = $this->changelogsPath.'/releases.json';
    }

    /**
     * Read the releases.json manifest and return it as an array.
     */
    public function getManifest(): array
    {
        return Cache::tags(['changelog'])->rememberForever('changelog.manifest', function () {
            if (! File::exists($this->manifestPath)) {
                return [];
            }

            $json = File::get($this->manifestPath);

            return json_decode($json, true) ?? [];
        });
    }

    /**
     * Get the latest version entry from the JSON manifest.
     */
    public function getLatestRelease(): ?array
    {
        $manifest = $this->getManifest();

        return $manifest[0] ?? null; // Assumes newest release is first in the JSON file.
    }

    /**
     * Find a specific version entry in the manifest.
     */
    public function getRelease(string $version): ?array
    {
        $manifest = $this->getManifest();

        foreach ($manifest as $release) {
            if ($release['version'] === $version) {
                return $release;
            }
        }

        return null;
    }

    /**
     * Read a changelog Markdown file, parse YAML front-matter and HTML body, and cache it.
     */
    public function getReleaseContent(string $version): ?array
    {
        return Cache::tags(['changelog'])->rememberForever("changelog.content.{$version}", function () use ($version) {
            $filePath = $this->changelogsPath."/{$version}.md";

            if (! File::exists($filePath)) {
                return null;
            }

            $content = File::get($filePath);

            // Split front-matter (YAML) from body
            $pattern = '/^---\s*[\r\n]+(.*?)\s*[\r\n]+---\s*[\r\n]+(.*)$/s';

            $meta = [];
            $markdownBody = $content;

            if (preg_match($pattern, $content, $matches)) {
                try {
                    // Parse YAML using Laravel's included Symfony Yaml component
                    $meta = Yaml::parse($matches[1]);
                } catch (\Exception $e) {
                    \Log::warning("Changelog parsing error for {$version}: ".$e->getMessage());
                }
                $markdownBody = $matches[2];
            }

            // Convert Markdown to clean HTML
            $html = Str::markdown($markdownBody);

            // Transform HTML to Flux components and render via Blade
            $fluxifiedHtml = $this->fluxify($html);
            $finalHtml = Blade::render($fluxifiedHtml);

            return [
                'meta' => $meta,
                'html' => $finalHtml,
            ];
        });
    }

    /**
     * Transforms standard HTML tags into premium Flux components.
     */
    protected function fluxify(string $html): string
    {
        $replacements = [
            '/<h2>(.*?)<\/h2>/is' => '<flux:heading size="lg" class="mt-10 mb-4">$1</flux:heading>',
            '/<h3>(.*?)<\/h3>/is' => '<flux:heading class="mt-8 mb-3">$1</flux:heading>',
            '/<p>(.*?)<\/p>/is' => '<flux:text class="mb-5 leading-relaxed text-zinc-400">$1</flux:text>',
            '/<ul>(.*?)<\/ul>/is' => '<ul class="space-y-3 mb-8 ml-4">$1</ul>',
            '/<li>(.*?)<\/li>/is' => '<li class="flex gap-3 text-zinc-300"><span class="text-teal-500/50 mt-1.5 flex-shrink-0">•</span><span>$1</span></li>',
            '/<strong>(.*?)<\/strong>/is' => '<flux:text weight="semibold" class="text-zinc-100">$1</flux:text>',
            '/<em>(.*?)<\/em>/is' => '<span class="italic text-zinc-400">$1</span>',
            '/<a (.*?)>(.*?)<\/a>/is' => '<flux:link $1 variant="subtle">$2</flux:link>',
            '/<code>(.*?)<\/code>/is' => '<flux:badge size="sm" variant="outline" class="font-mono text-teal-400/90 bg-teal-400/5 px-1.5 border-teal-500/10">$1</flux:badge>',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $html = preg_replace($pattern, $replacement, $html);
        }

        return $html;
    }

    /**
     * Clear all changelog caches after deployment.
     */
    public function flushCache(): void
    {
        Cache::tags(['changelog'])->flush();
    }
}
