<?php

namespace App\Http\Controllers;

use App\Services\ChangelogService;

class ChangelogController extends Controller
{
    /**
     * Standalone entry point.
     * This handles requests like /changelog/v1.0.0 directly from the browser URL bar
     * and renders the release notes in a clean, isolated page.
     */
    public function show(string $version, ChangelogService $changelogService)
    {
        return $this->render($version, $changelogService);
    }

    /**
     * Iframe render point.
     * This just renders the raw Markdown HTML inside an isolated Blade layout.
     */
    public function render(string $version, ChangelogService $changelogService)
    {
        $release = $changelogService->getRelease($version);
        $content = $changelogService->getReleaseContent($version);

        if (! $release || ! $content) {
            abort(404, 'Changelog version or content not found.');
        }

        return view('changelog.render', [
            'version' => $version,
            'release' => $release, // Array from manifest (date, features, etc)
            'meta' => $content['meta'], // Array from Markdown YAML
            'html' => $content['html'], // Parsed HTML
            'icon' => 'megaphone-fill',
            'title' => 'Changelog',
        ]);
    }
}
