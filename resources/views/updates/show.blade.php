<!DOCTYPE html>
<html>

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  {!! $emailStyles !!}

  <style @cspNonce>
    /* Global Reset & Base */
    html,
    body {
      margin: 0 !important;
      padding: 0 !important;
      /*
        This sandboxed opaque-origin document runs in an OOPIF. Chrome paints
        the surface of newly scrolled strips a frame or two late, filling the
        gap with this background color (emails assume white; RSS reader uses zinc-950).
      */
      background-color:
        @if($isRss)
        #09090b @else #ffffff @endif;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      -webkit-font-smoothing: antialiased;
    }

    /* Scrollbar Optimization */
    ::-webkit-scrollbar {
      width: 6px;
    }

    ::-webkit-scrollbar-track {
      background: transparent;
    }

    ::-webkit-scrollbar-thumb {
      background: rgba(161, 161, 170, 0.2);
      border-radius: 16px;
    }

    ::-webkit-scrollbar-thumb:hover {
      background: rgba(161, 161, 170, 0.4);
    }

    .email-paper {
      margin: 0 auto;
      padding: 0;
      box-sizing: border-box;
      display: flow-root;
    }

    @media (max-width: 849px) {
      html,
      body {
        width: 100% !important;
        max-width: 100vw !important;
        height: auto !important;
      }
      .email-paper {
        max-width: 100% !important;
        width: 100% !important;
        overflow-x: hidden !important;
      }
    }

    /* premium RSS Reader Styles */
    @if($isRss)
      .rss-content-wrapper {
        color: #d4d4d8;
        /* zinc-300 for soft reading */
        line-height: 1.8;
        font-size: 1.125rem;
        letter-spacing: -0.011em;
        animation: fadeIn 0.6s ease-out;

        /* Container Logic (Pure CSS) */
        max-width: 896px; /* Match max-w-4xl (896px) */
        margin: 0 auto;

        padding-left: 1rem;
        padding-right: 1rem;
        
        box-sizing: border-box;
      }

      @media (min-width: 768px) {
        .rss-content-wrapper {
          padding-left: 2rem;
          padding-right: 2rem;
        }
      }

      @keyframes fadeIn {
        from {
          opacity: 0;
        }

        to {
          opacity: 1;
        }
      }

      .rss-content-wrapper h1,
      .rss-content-wrapper h2,
      .rss-content-wrapper h3 {
        color: #fafafa;
        /* zinc-50 */
        font-weight: 700;
        line-height: 1.25;
        margin-top: 3rem;
        margin-bottom: 1.5rem;
        letter-spacing: -0.025em;
      }

      .rss-content-wrapper p {
        margin-bottom: 1.75rem;
      }

      .rss-content-wrapper a {
        color: #818cf8;
        /* indigo-400 */
        text-decoration: underline;
        text-underline-offset: 4px;
        text-decoration-thickness: 1px;
        transition: color 0.2s;
      }

      .rss-content-wrapper a:hover {
        color: #a5b4fc;
        /* indigo-300 */
      }

      .rss-content-wrapper img {
        max-width: 100% !important;
        height: auto !important;
        border-radius: 16px;
        margin: 2.5rem auto;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3), 0 10px 10px -5px rgba(0, 0, 0, 0.2);
        display: block;
      }

      .rss-content-wrapper blockquote {
        border-left: 4px solid #4f46e5;
        /* indigo-600 */
        padding-left: 1.5rem;
        font-style: italic;
        color: #a1a1aa;
        /* zinc-400 */
        margin: 2.5rem 0;
        font-size: 1.2rem;
      }

      .rss-content-wrapper ul,
      .rss-content-wrapper ol {
        margin-bottom: 1.75rem;
        padding-left: 1.5rem;
      }

      .rss-content-wrapper li {
        margin-bottom: 0.75rem;
      }

      /* RSS Footer & Button Styles */
      .rss-footer-container {
        margin-top: 4rem;
        padding-top: 3rem;
        padding-bottom: 4rem;
        border-top: 1px solid rgba(255, 255, 255, 0.05);
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        max-width: 600px;
        margin-left: auto;
        margin-right: auto;
      }

      .rss-footer-text {
        color: #71717a;
        font-size: 0.875rem;
        margin-bottom: 2rem;
        letter-spacing: 0.01em;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
        line-height: 1.5;
      }

      .rss-primary-button {
        display: inline-flex;
        align-items: center;
        gap: 0.625rem;
        background-color: #2563eb;
        color: #ffffff !important;
        padding: 0.75rem 1.75rem;
        border-radius: 0.75rem;
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none !important;
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        box-shadow: 0 10px 15px -3px rgba(37, 99, 235, 0.2);
      }

      .rss-primary-button:hover {
        background-color: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 20px 25px -5px rgba(37, 99, 235, 0.3);
      }

      .rss-primary-button svg {
        width: 1.125rem;
        height: 1.125rem;
      }

    @endif
  </style>
</head>

<body>

  <div class="email-paper">
    <div class="@if(!$isRss) w-full max-w-4xl mx-auto py-0 @else pt-10 pb-24 @endif">
      @if($showExcerpt)
        <div class="rss-excerpt-container">
          <div class="rss-content-wrapper" style="@if($isRss) margin-bottom: 2.5rem; @endif">
            @if($showFeaturedImage)
              <a href="{{ $originalUrl ?? '#' }}" target="_blank" rel="noopener noreferrer" style="display: block;">
                <img src="{{ $email->thumbnail }}" alt="Featured Image" style="margin-top: 0; margin-bottom: 3rem;">
              </a>
            @endif
            {!! $bodyContent !!}
          </div>
        </div>
      @else
        <div class="@if($isRss) rss-content-wrapper @endif text-zinc-200" style="@if($isRss) margin-bottom: 2.5rem; @endif">
          @if($showFeaturedImage)
            <a href="{{ $originalUrl ?? '#' }}" target="_blank" rel="noopener noreferrer" style="display: block;">
              <img src="{{ $email->thumbnail }}" alt="Featured Image" style="margin-top: 0; margin-bottom: 3rem;">
            </a>
          @endif
          {!! $bodyContent !!}
        </div>
      @endif

      @if($isRss && !empty($originalUrl))
        <div class="rss-footer-container">
          <p class="rss-footer-text">
            @if($showExcerpt)
              This is a summary. Read the full article on the original website.
            @else
              View the original source for the full experience.
            @endif
          </p>
          <a href="{{ $originalUrl }}" target="_blank" rel="noopener noreferrer" class="rss-primary-button">
            Read Full Article
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"
              stroke-width="2.5">
              <path stroke-linecap="round" stroke-linejoin="round"
                d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
            </svg>
          </a>
        </div>
      @endif
    </div>
  </div>

  <script @cspNonce>
    let lastReportedHeight = 0;
    let reportTimeout;
    
    function reportHeight() {
        if (reportTimeout) clearTimeout(reportTimeout);
        reportTimeout = setTimeout(() => {
            const paper = document.querySelector('.email-paper');
            let height = paper ? paper.offsetHeight : document.documentElement.scrollHeight;
            
            if (Math.abs(height - lastReportedHeight) > 5) {
                lastReportedHeight = height;
                window.parent.postMessage({ 
                    type: 'iframe-resize', 
                    height: height 
                }, '*');
            }
        }, 150); // 150ms debounce
    }

    if (document.readyState === 'complete') {
        reportHeight();
    } else {
        window.addEventListener('load', reportHeight);
    }

    // Re-measure on dynamic content changes (e.g. lazy-loaded images)
    const resizeObserver = new ResizeObserver(() => reportHeight());
    resizeObserver.observe(document.body);
    
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            window.parent.postMessage({ type: 'viewer-escape' }, '*');
            e.preventDefault();
        }
    });

    // Media screen: when the reader says media mode is on, YouTube links are
    // handed to the parent (which sends them to the user's /media screen)
    // instead of opening a new tab. Off by default: links behave as before.
    let mediaMode = false;

    function countYouTubeLinks() {
        let count = 0;
        document.querySelectorAll('a[href]').forEach((a) => {
            if (youtubeVideoId(a.href)) count++;
        });
        return count;
    }

    function announceMediaLinks() {
        window.parent.postMessage({ type: 'media-links', count: countYouTubeLinks() }, '*');
    }

    window.addEventListener('message', (e) => {
        if (e.source === window.parent && e.data?.type === 'media-mode') {
            mediaMode = e.data.enabled === true;
            announceMediaLinks();
        }
    });

    if (document.readyState === 'complete') {
        announceMediaLinks();
    } else {
        window.addEventListener('load', announceMediaLinks);
    }

    function youtubeVideoId(href) {
        let url;
        try { url = new URL(href); } catch { return null; }
        const host = url.hostname.replace(/^(www\.|m\.)/, '');
        let id = null;
        if (host === 'youtu.be') {
            id = url.pathname.slice(1).split('/')[0];
        } else if (host === 'youtube.com' || host === 'youtube-nocookie.com') {
            if (url.pathname === '/watch') {
                id = url.searchParams.get('v');
            } else {
                const m = url.pathname.match(/^\/(?:shorts|embed|live)\/([^/?#]+)/);
                id = m ? m[1] : null;
            }
        }
        return id && /^[A-Za-z0-9_-]{11}$/.test(id) ? id : null;
    }

    document.addEventListener('click', (e) => {
        if (!mediaMode) return;
        const link = e.target.closest('a[href]');
        const videoId = link ? youtubeVideoId(link.href) : null;
        if (!videoId) return;
        e.preventDefault();
        window.parent.postMessage({ type: 'media-open', videoId }, '*');
    }, true);

    // Swipe gestures inside iframe detection (Scoped to mobile/tablet viewports)
    if (window.innerWidth < 850) {
        let touchStartX = 0;
        let touchStartY = 0;
        let isValidSwipe = false;

        document.addEventListener('touchstart', (e) => {
            isValidSwipe = false;
            if (e.touches && e.touches.length !== 1) return;
            if (e.target.closest('input, textarea, select')) return;
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
            isValidSwipe = true;
        }, { passive: true });

        document.addEventListener('touchmove', (e) => {
            if (!isValidSwipe) return;
            if (e.touches && e.touches.length !== 1) return;
            
            const diffX = e.touches[0].clientX - touchStartX;
            const diffY = e.touches[0].clientY - touchStartY;
            
            // If primarily horizontal swipe (over 5px threshold), lock scrolling to prevent page dragging
            if (Math.abs(diffX) > Math.abs(diffY) && Math.abs(diffX) > 5) {
                if (e.cancelable) {
                    e.preventDefault();
                }
            }
        }, { passive: false });

        document.addEventListener('touchend', (e) => {
            if (!isValidSwipe) return;
            isValidSwipe = false;
            if (e.target.closest('input, textarea, select')) return;
            if (!e.changedTouches || e.changedTouches.length === 0) return;
            
            const diffX = e.changedTouches[0].clientX - touchStartX;
            const diffY = e.changedTouches[0].clientY - touchStartY;
            const minSwipeDistance = 50;
            const maxVerticalDeviation = 40;
            
            if (Math.abs(diffX) > minSwipeDistance && Math.abs(diffY) < maxVerticalDeviation) {
                const direction = diffX < 0 ? 'left' : 'right';
                window.parent.postMessage({ 
                    type: 'viewer-swipe', 
                    direction: direction 
                }, '*');
            }
        }, { passive: true });
    }
  </script>

</body>

</html>