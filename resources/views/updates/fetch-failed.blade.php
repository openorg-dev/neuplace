<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <style @cspNonce>
    html, body {
      margin: 0;
      padding: 0;
      background-color: #09090b;
      color: #e4e4e7;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      -webkit-font-smoothing: antialiased;
    }

    .error-container {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: 48px 24px;
      min-height: 240px;
      box-sizing: border-box;
    }

    .error-message {
      font-size: 16px;
      line-height: 24px;
      color: #a1a1aa;
      margin: 0 0 24px 0;
    }

    .reconnect-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 12px 24px;
      font-size: 14px;
      font-weight: 500;
      color: #ffffff;
      background-color: #27272a;
      border-radius: 9999px;
      text-decoration: none;
      border: 0;
      cursor: pointer;
      font-family: inherit;
      transition: background-color 0.15s ease;
    }

    .reconnect-link:hover {
      background-color: #3f3f46;
    }
  </style>
</head>
<body>
  <div class="error-container">
    <p class="error-message">This email couldn't be loaded from Gmail.</p>

    @if ($reconnectRequired ?? false)
      {{-- The frame is sandboxed without top navigation, so a target="_top" link is
           blocked. The button asks the app window to start the reconnect; the app
           only accepts this from its own reader frame and navigates to a fixed route. --}}
      <button type="button" class="reconnect-link" data-reconnect-google>
        Reconnect Google
      </button>
    @endif
  </div>

  <script @cspNonce>
    let lastReportedHeight = 0;
    let reportTimeout;

    function reportHeight() {
        if (reportTimeout) clearTimeout(reportTimeout);
        reportTimeout = setTimeout(() => {
            const container = document.querySelector('.error-container');
            let height = container ? container.offsetHeight : document.documentElement.scrollHeight;

            if (Math.abs(height - lastReportedHeight) > 5) {
                lastReportedHeight = height;
                window.parent.postMessage({
                    type: 'iframe-resize',
                    height: height
                }, '*');
            }
        }, 150);
    }

    if (document.readyState === 'complete') {
        reportHeight();
    } else {
        window.addEventListener('load', reportHeight);
    }

    const reconnectButton = document.querySelector('[data-reconnect-google]');
    if (reconnectButton) {
        reconnectButton.addEventListener('click', () => {
            window.parent.postMessage({ type: 'google-reconnect' }, '*');
        });
    }

    const resizeObserver = new ResizeObserver(() => reportHeight());
    resizeObserver.observe(document.body);

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            window.parent.postMessage({ type: 'viewer-escape' }, '*');
            e.preventDefault();
        }
    });
  </script>
</body>
</html>
