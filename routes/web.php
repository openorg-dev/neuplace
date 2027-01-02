<?php

use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\EmailRenderController;
use App\Http\Controllers\GoogleAuthorizationController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\McpTokenLayerController;
use App\Http\Controllers\MediaScreenController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\SourceFeedbackController;
use App\Http\Controllers\SourceIconController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\UserTimezoneController;
use App\Livewire\Sources\DiscoveriesList;
use App\Livewire\Sources\Index;
use App\Livewire\Sources\Show;
use App\Livewire\Topics\TopicSources;
use App\Livewire\UserUpdates;
use App\Livewire\Viewer\AsideLayer;
use App\Models\Integration;
use App\Services\Tagging\TaggingVocabulary;
use App\Services\Viewer\ViewerStackBuilder;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Volt\Volt;

// Public: source icon images with HTTP cache headers (no auth required)
// Static assets — intentionally excluded from throttle middleware
Route::get('/source-icons/{sourceId}', [SourceIconController::class, 'show'])
    ->where('sourceId', '[0-9]+')
    ->name('source-icons.show');

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('updates.index');
    }

    return redirect()->route('login');
})->name('home');

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toIso8601ZuluString(),
    ]);
});

Route::get('/welcome', function () {
    $doneInits = Integration::where('user_id', auth()->id())->where('phase', 'done')->count();
    if ($doneInits > 0) {
        return redirect()->route('updates.index');
    }

    return view('onboarding.welcome');
})->middleware(['auth'])->name('welcome');

Route::post('/me/timezone', UserTimezoneController::class)
    ->middleware(['auth', 'throttle:30,1'])
    ->name('user.timezone.update');

// Data handling step removed — privacy mode is now default
Route::get('/integrations/data-handling', fn () => redirect()->route('integrations.gmail'))
    ->middleware(['auth'])->name('integration.data-handling');

// Media screen (experimental): a second screen that plays YouTube videos sent from the reader.
Route::middleware(['auth'])->group(function () {
    Route::get('/media', [MediaScreenController::class, 'show'])->name('media.screen');
    Route::post('/media/play', [MediaScreenController::class, 'play'])
        ->middleware('throttle:30,1')->name('media.play');
});

// Email render — session/auth middleware YOK (signed URL auth)
$renderRoute = Route::middleware(['throttle:120,1'])
    ->withoutMiddleware([
        StartSession::class,
        AddQueuedCookiesToResponse::class,
        ShareErrorsFromSession::class,
        ValidateCsrfToken::class,
    ]);

$renderRoute->group(function () {
    Route::get('/emails/{email}/render', [EmailRenderController::class, 'show'])
        ->name('emails.render')
        ->withTrashed();
});

Route::middleware(['auth', 'throttle:120,1,main_app'])->group(function () {

    // UPDATES & MODES (Pointing to controller for canonical stack builder)
    Route::get('/updates', [UpdateController::class, 'index'])
        ->defaults('mode', 'updates')
        ->name('updates.index');

    Route::get('/saved', [UpdateController::class, 'index'])
        ->defaults('mode', 'saved')
        ->name('saved.index');

    Route::get('/recently-read', [UpdateController::class, 'index'])
        ->defaults('mode', 'recently-read')
        ->name('recently-read.index');

    Route::get('/trash', [UpdateController::class, 'index'])
        ->defaults('mode', 'trash')
        ->name('trash.index');

    Route::get('/favorites', [UpdateController::class, 'index'])
        ->defaults('mode', 'favorites')
        ->name('feed.favorites');

    Route::get('/watchlist', [UpdateController::class, 'index'])
        ->defaults('mode', 'watchlist')
        ->name('feed.watchlist');

    Route::get('/unread', [UpdateController::class, 'index'])
        ->defaults('mode', 'unread')
        ->name('unread.index');

    Route::get('/discoveries', [UpdateController::class, 'index'])
        ->defaults('mode', 'discoveries')
        ->name('discoveries.index');

    // Mobil aside tam ekran liste adresi (/updates/list, /favorites/list, /watchlist/list)
    Route::get('/{context}/list', function (Request $request, string $context) {
        $aside = collect(config('asides.asides', []))
            ->first(fn ($a) => $a['context'] === $context && ! empty($a['component']) && empty($a['requires']));
        abort_unless($aside !== null, 404);

        $routeName = match ($context) {
            'favorites' => 'feed.favorites',
            'watchlist' => 'feed.watchlist',
            default => 'updates.index',
        };

        $baseRequest = Request::create(route($routeName));
        $baseRequest->setUserResolver(fn () => $request->user());
        $baseRequest->setRouteResolver(fn () => app('router')->getRoutes()->match($baseRequest));

        $builder = app(ViewerStackBuilder::class);
        $stack = $builder->buildFromRequest($baseRequest)->toArray();
        $mode = $builder->getRootMode($baseRequest);

        $stack[] = [
            'type' => 'list',
            'context' => 'aside',
            'overlay' => true,
            'mobileOnly' => true,
            'title' => $aside['heading'] ?: 'Browse',
            'url' => route('viewer.aside', $aside['id']),
            'historyPath' => "/{$context}/list",
            'uniqueKey' => 'layer-aside-'.$aside['id'].'-'.bin2hex(random_bytes(4)),
        ];

        View::share('viewerDeepLinkStack', $stack);

        return view('updates.index', ['mode' => $mode]);
    })->whereIn('context', ['updates', 'favorites', 'watchlist'])->name('aside.list');

    // DEEP LINKS (Unified)
    Route::get('/{mode}/view/{publicId}', [UpdateController::class, 'show'])
        ->whereIn('mode', ['updates', 'saved', 'recently-read', 'trash', 'unread', 'discoveries', 'favorites', 'watchlist'])
        ->name('updates.show');

    // VIEWERS (Iframe Context)
    Route::prefix('viewer')->group(function () {
        Route::get('/updates', UserUpdates::class)
            ->defaults('mode', 'updates')
            ->defaults('layout', 'viewer')
            ->name('updates.viewer');

        Route::get('/saved', UserUpdates::class)
            ->defaults('mode', 'saved')
            ->defaults('layout', 'viewer')
            ->name('saved.viewer');

        Route::get('/recently-read', UserUpdates::class)
            ->defaults('mode', 'recently-read')
            ->defaults('layout', 'viewer')
            ->name('recently-read.viewer');

        Route::get('/trash', UserUpdates::class)
            ->defaults('mode', 'trash')
            ->defaults('layout', 'viewer')
            ->name('trash.viewer');

        Route::get('/unread', UserUpdates::class)
            ->defaults('mode', 'unread')
            ->defaults('layout', 'viewer')
            ->name('unread.viewer');

        Route::get('/favorites', UserUpdates::class)
            ->defaults('mode', 'favorites')
            ->defaults('layout', 'viewer')
            ->name('favorites.viewer');

        Route::get('/watchlist', UserUpdates::class)
            ->defaults('mode', 'watchlist')
            ->defaults('layout', 'viewer')
            ->name('watchlist.viewer');

        Route::get('/discoveries', DiscoveriesList::class)
            ->defaults('mode', 'discoveries')
            ->defaults('layout', 'viewer')
            ->name('discoveries.viewer');
    });

    // Sources
    Route::prefix('sources')->name('sources.')->group(
        function () {
            Route::get('/', [SourceController::class, 'index'])->name('index')->defaults('mode', 'sources');

            // Modal deep-link (opens modal over Dashboard on F5)
            Route::get('/{source:slug}/latest', [SourceController::class, 'quickView'])->name('quickView')->defaults('mode', 'sources');

            // Viewer iframe content (bare HTML list)
            Route::get('/{source:slug}/viewer', [SourceController::class, 'viewerForSource'])->name('viewer');

            // Edit overlay (fragment and F5 deep-link)
            Route::get('/{source:id}/edit', [SourceController::class, 'edit'])->name('edit');

            // Update detail deep-link (/sources/sentry/view/XYZ123)
            Route::get('/{source:slug}/view/{publicId}', [UpdateController::class, 'showFromSource'])->name('updates.show');

            Route::get('/{source:slug}', Show::class)->name('show');
        }
    );

    // Topics — overlay opened when clicking a topic tag in a source header
    Route::get('/topics/{topic}/viewer', [TopicController::class, 'viewer'])
        ->middleware('auto-tagging')->name('topics.viewer');

    // Browser URL for deep-linking and F5 refresh; fragment routes alone return bare HTML
    // and 404 on reload. Uses View::share instead of ViewerStackBuilder for this flat deep-link.
    $topicDeepLinkStack = function (string $topic): array {
        $vocabulary = app(TaggingVocabulary::class);
        abort_unless($vocabulary->isBrowsableTag($topic), 404);

        return [
            // Base Updates layer: the viewer is only considered open when multiple layers exist,
            // and closing the topic layer returns here.
            [
                'type' => 'list',
                'title' => 'Updates',
                'context' => 'updates',
                'url' => route('updates.viewer'),
                'uniqueKey' => 'layer-root-updates-'.bin2hex(random_bytes(4)),
            ],
            [
                'type' => 'list',
                'title' => $vocabulary->tagLabel($topic),
                'context' => 'topics',
                'topic' => $topic,
                'url' => route('topics.viewer', $topic),
                'uniqueKey' => 'layer-modal-topic-'.bin2hex(random_bytes(4)),
            ],
        ];
    };

    Route::get('/topics/{topic}', function (string $topic) use ($topicDeepLinkStack) {
        View::share('viewerDeepLinkStack', $topicDeepLinkStack($topic));

        return view('updates.index', ['mode' => 'updates']);
    })->middleware('auto-tagging')->name('topics.show');

    // All topics of the followed sources, opened from "More" under "Top topics".
    Route::get('/topics', function () {
        View::share('viewerDeepLinkStack', [
            // Same base as /sources, so closing Topics returns to Sources and then to Updates.
            [
                'type' => 'list',
                'title' => 'Updates',
                'context' => 'updates',
                'url' => route('updates.viewer'),
                'uniqueKey' => 'layer-root-updates-'.bin2hex(random_bytes(4)),
            ],
            [
                'type' => 'list',
                'title' => 'Sources',
                'context' => 'sources',
                'url' => route('viewer.sources.index'),
                'uniqueKey' => 'layer-modal-sources-'.bin2hex(random_bytes(4)),
            ],
            [
                'type' => 'list',
                'title' => 'Topics',
                'context' => 'topics',
                'url' => route('viewer.topics.index'),
                'uniqueKey' => 'layer-modal-topics-'.bin2hex(random_bytes(4)),
            ],
        ]);

        return view('updates.index', ['mode' => 'updates']);
    })->middleware('auto-tagging')->name('topics.index');

    // Topic sources list stacked above the topic layer so closing it returns to the topic.
    Route::get('/topics/{topic}/sources', function (string $topic) use ($topicDeepLinkStack) {
        $stack = $topicDeepLinkStack($topic);
        $stack[] = [
            'type' => 'list',
            'title' => app(TaggingVocabulary::class)->tagLabel($topic).' sources',
            'context' => 'topics',
            'topic' => $topic,
            'topicView' => 'sources',
            'url' => route('viewer.topics.sources', $topic),
            'uniqueKey' => 'layer-modal-topic-sources-'.bin2hex(random_bytes(4)),
        ];

        View::share('viewerDeepLinkStack', $stack);

        return view('updates.index', ['mode' => 'updates']);
    })->middleware('auto-tagging')->name('topics.sources');

    // Viewer sources (route-config-based layout)
    Route::prefix('viewer/sources')->name('viewer.sources.')->group(function () {
        Route::get('/', Index::class)->name('index')->defaults('layout', 'viewer');
        Route::get('/{source:slug}/latest', [SourceController::class, 'latestFragment'])->name('latest');
        Route::get('/{source:slug}', Show::class)->name('show')->defaults('layout', 'viewer');
    });

    Route::get('/viewer/topics', App\Livewire\Topics\Index::class)
        ->middleware('auto-tagging')->name('viewer.topics.index')->defaults('layout', 'viewer');

    // List opened from "N sources this week" in the topic header.
    Route::get('/viewer/topics/{topic}/sources', TopicSources::class)
        ->middleware('auto-tagging')->name('viewer.topics.sources')->defaults('layout', 'viewer');

    // Mobile aside layer (renders a config/asides.php component as a full-screen list).
    Route::get('/viewer/aside/{aside}', AsideLayer::class)
        ->name('viewer.aside')->defaults('layout', 'viewer');

    // Search page (opens Search overlay over Dashboard on F5)
    Route::get('/search', [SearchController::class, 'index'])->name('search.index')->defaults('mode', 'search');

    // Search iframe content
    Route::get('/search/viewer', [SearchController::class, 'viewer'])->name('search.viewer');

    // Search result detail deep-link (/search/view/XYZ123)
    Route::get('/search/view/{publicId}', [SearchController::class, 'showFromSearch'])
        ->defaults('mode', 'search')
        ->name('search.show');

    // Feedback
    Route::post('/sources/feedback', [SourceFeedbackController::class, 'store'])->name('feedback.source.store');

    // Changelog
    Route::prefix('changelog')->group(
        function () {
            // Deep-link entry (builds iframe stack on F5)
            Route::get('/{version}', [ChangelogController::class, 'show'])->name('changelog.show');

            // Iframe content (rendered HTML/Markdown only)
            Route::get('/{version}/render', [ChangelogController::class, 'render'])->name('changelog.render');
        }
    );

    Route::get('/pulse-demo', function () {
        return view('pulse-demo');
    })->name('pulse.demo');
});

// Route::get('dashboard/error', [Dashboard::class, 'error'])->middleware(['auth', 'verified'])->name('dashboard.error');
// Route::get('dashboard/worker', [Dashboard::class, 'worker'])->middleware(['auth', 'verified'])->name('dashboard.worker');

Route::get('/integrations/gmail', [IntegrationController::class, 'show'])->middleware(['auth'])->name('integrations.gmail');
Route::post('/integrations/gmail/sync', [IntegrationController::class, 'initialize'])->middleware(['auth', 'sync', 'throttle:5,1,gmail_sync'])->name('integrations.gmail.sync');
Route::get('/integrations/gmail/sync', fn () => redirect()->route('integrations.gmail'));
Route::post('/integrations/pause/{provider}', [IntegrationController::class, 'pause'])->middleware(['auth'])->name('integration.pause');
Route::post('/integrations/resume/{provider}', [IntegrationController::class, 'resume'])->middleware(['auth'])->name('integration.resume');
Route::post('/integrations/log-error', [IntegrationController::class, 'logError'])->middleware(['auth'])->name('integration.log-error');

Route::middleware(['auth'])->group(function () {
    Route::get('/google/connect', [GoogleAuthorizationController::class, 'redirectToGoogle'])->middleware('throttle:30,1,google_connect')->name('google.connect');
    Route::get('/google/callback', [GoogleAuthorizationController::class, 'handleGoogleCallback'])->middleware('throttle:5,1,google_callback')->name('google.callback');
    Route::post('/google/disconnect', [GoogleAuthorizationController::class, 'disconnect'])->middleware('throttle:30,1,google_disconnect')->name('google.disconnect');
    Route::get('/google/disconnect', fn () => redirect()->route('updates.index'))->middleware('throttle:30,1,google_disconnect');
});

Route::middleware(['auth', 'throttle:60,1'])->prefix('settings')->group(function () {

    // Register iframe viewer before the catch-all page route to avoid route collision.
    Route::get('/viewer', [SettingsController::class, 'viewer'])->name('settings.viewer');

    Route::get('/mcp-tokens/create', [McpTokenLayerController::class, 'create'])
        ->name('settings.mcp-tokens.create');

    Route::get('/mcp-tokens/{token}/edit', [McpTokenLayerController::class, 'edit'])
        ->where('token', '[0-9]{1,18}')
        ->name('settings.mcp-tokens.edit');

    Route::get('/{page?}', [SettingsController::class, 'index'])
        ->where('page', 'profile|integrations|retention|appearance|content|aside|media-screen|shortcuts|ai|system')
        ->defaults('mode', 'settings')
        ->name('settings.index');
});

// User Preferences API
Route::post('/user/preferences', function (Request $request) {
    $allowedKeys = ['sidebar_collapsed'];
    $input = $request->all();

    if ($input === [] || array_diff(array_keys($input), $allowedKeys) !== []) {
        throw ValidationException::withMessages([
            'preferences' => __('Unsupported preference key.'),
        ]);
    }

    $validated = $request->validate([
        'sidebar_collapsed' => ['required', 'boolean'],
    ]);

    $user = auth()->user();
    $prefs = $user->preferences ?? [];
    $prefs['sidebar_collapsed'] = (bool) $validated['sidebar_collapsed'];
    $user->update(['preferences' => $prefs]);

    return response()->json(['success' => true]);
})->middleware(['auth'])->name('user.preferences.update');

// Integration detail pages (StackViewer fragments)
Route::middleware(['auth', 'throttle:60,1,youtube_integration'])->prefix('integrations')->group(function () {
    // Fragment route (loaded inside StackViewer via AJAX)
    Volt::route('/viewer', 'integrations.google-viewer')->name('integrations.viewer');

    // Legacy URL: integrations now live in Settings.
    Route::get('/', fn () => redirect()->route('settings.index', ['page' => 'integrations']))->name('integrations.index');

    Route::get('/youtube', function () {
        return view('integrations.youtube.youtube-import');
    })->name('integrations.youtube');

    Route::post('/youtube/sync', [IntegrationController::class, 'syncYouTube'])->name('integrations.youtube.sync');
});

// Google Social Login Routes
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/auth/google/redirect', [SocialLoginController::class, 'redirect'])->name('google.login');
});

Route::middleware(['auth', 'throttle:10,1'])->group(function () {
    Route::get('/auth/google/reauth', [SocialLoginController::class, 'reauth'])->name('google.reauth');
});

Route::get('/auth/google/callback', [SocialLoginController::class, 'callback'])
    ->middleware('throttle:10,1');

require __DIR__.'/auth.php';
