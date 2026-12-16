<?php

return [
    'items' => [
        [
            'context' => 'updates',
            'label' => 'Updates',
            'click' => "if (\$store.stackViewer.stack.length > 0) { \$store.stackViewer.closeAll(); } else { window.scrollTo({ top: 0, behavior: 'smooth' }); }",
        ],
        // Favorites hidden from the main nav for now (2026-12-16); route and viewer stay.
        // [
        //     'context' => 'favorites',
        //     'label' => 'Favorites',
        //     'click' => "Livewire.dispatch('ui.stack.push', { type: 'list', context: 'favorites', title: 'Favorites', icon: 'star', url: '".route('favorites.viewer')."' })",
        // ],
        [
            'context' => 'sources',
            'label' => 'Sources',
            'click' => "Livewire.dispatch('ui.stack.push', { type: 'list', context: 'sources', title: 'Sources', icon: 'circle-stack', url: '".route('viewer.sources.index')."' })",
        ],
        // [
        //     'context' => 'history',
        //     'label' => 'History',
        //     'click' => '',
        // ],
    ],
    'search' => [
        'context' => 'search',
        'label' => 'Search',
        'click' => "if (\$store.stackViewer.currentContext === 'search') { const searchInput = document.querySelector('[x-model=searchQuery], input[type=search], input[placeholder*=Search]'); if (searchInput) searchInput.focus(); return; } const sourceSlug = (\$store.stackViewer.activeLayer && \$store.stackViewer.activeLayer.sourceSlug) ? \$store.stackViewer.activeLayer.sourceSlug : (window.currentSourceSlug || null); const params = new URLSearchParams(); if (sourceSlug) params.set('source', sourceSlug); const baseUrl = '".route('search.viewer')."'; const searchUrl = params.toString() ? `\${baseUrl}?\${params.toString()}` : baseUrl; \$store.stackViewer.push({ type: 'list', context: 'search', title: 'Search', icon: 'magnifying-glass', url: searchUrl, sourceSlug: sourceSlug });",
    ],
];
