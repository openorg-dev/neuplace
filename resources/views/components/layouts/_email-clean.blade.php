<!DOCTYPE html>
<html lang="tr">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <!-- 1. Scrollbar styles (inlined since no external CSS is loaded) -->
  <style @cspNonce>
    body {
      margin: 0;
      padding: 0;
      background-color: #ffffff;
      color: #000000;
      font-family: sans-serif;
    }

    ::-webkit-scrollbar {
      width: 6px;
    }

    ::-webkit-scrollbar-track {
      background: transparent;
    }

    ::-webkit-scrollbar-thumb {
      background: #d4d4d8;
      border-radius: 3px;
    }

    .email-wrapper {
      max-width: 100%;
      margin: 0 auto;
      padding: 20px;
      overflow-x: auto;
    }
  </style>

  {!! $emailStyles !!}
</head>

<body>

  <div class="email-wrapper">
    <div style="margin: 0 auto; width:100%;">
      {!! $bodyContent !!}
    </div>
  </div>

  <!-- app.js is not loaded here, so Livewire/Alpine are unavailable; postMessage works with plain JS. -->
  <script @cspNonce>
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        if (window.parent) {
          window.parent.postMessage({ type: 'viewer-escape' }, window.location.origin);
          e.preventDefault();
        }
      }
    });

    // Open links in a new tab instead of inside the iframe
    document.addEventListener('DOMContentLoaded', () => {
      const links = document.querySelectorAll('a');
      links.forEach(link => {
        link.setAttribute('target', '_blank');
        link.setAttribute('rel', 'noopener noreferrer');
      });
    });
  </script>
</body>

</html>