<style @cspNonce>
  .terminal-scene {
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .terminal-window {
    width: 100%;
    max-width: 420px;
    border-radius: 4px;
    /* background: rgba(102, 102, 102, 0.35); */
    border: 1px solid rgba(255, 255, 255, .08);
    backdrop-filter: blur(6px);
    /* box-shadow: 0 10px 30px rgba(0, 0, 0, .35); */
    overflow: hidden;
  }

  .terminal-bar {
    display: flex;
    gap: 6px;
    padding: 10px;
    background: rgba(255, 255, 255, .04);
  }

  .dot {
    width: 10px;
    height: 10px;
    border-radius: 999px;
  }

  .terminal-body {
    /* padding: 16px; */
  }

  .progress {
    width: 100%;
    height: 4px;
    background: rgba(255, 255, 255, .08);
    border-radius: 999px;
    overflow: hidden;
  }

  .progress-bar {
    height: 100%;
    width: 30%;
    background: #aeaeaeff;
    animation: load 4.4s ease-in-out infinite;
  }


  @keyframes indeterminate-progress {
    0% {
      left: -35%;
      right: 100%;
    }

    60% {
      left: 100%;
      right: -90%;
    }

    100% {
      left: 100%;
      right: -90%;
    }
  }

  .animate-processing {
    position: relative;
    width: 100% !important;
  }

  .animate-processing::before {
    content: '';
    position: absolute;
    background-color: rgba(255, 255, 255, 0.5);
    top: 0;
    left: 0;
    bottom: 0;
    width: 30%;
    will-change: left, right;
    animation: indeterminate-progress 2.1s cubic-bezier(0.65, 0.815, 0.735, 0.395) infinite;
  }

  .dots::after {
    content: '';
    animation: dots 2.4s steps(3, end) infinite;
  }

  @keyframes dots {
    0% {
      content: '';
    }

    33% {
      content: '.';
    }

    66% {
      content: '..';
    }

    100% {
      content: '...';
    }
  }

  /* Retro CRT/Connection Animations */
  @keyframes scanline {
    0% {
      transform: translateY(-100%);
    }

    100% {
      transform: translateY(100%);
    }
  }

  @keyframes flicker {

    0%,
    10%,
    100% {
      opacity: 0.97;
    }

    5%,
    30%,
    70% {
      opacity: 0.9;
    }

    15% {
      opacity: 0.95;
    }

    25% {
      opacity: 0.96;
    }

    50% {
      opacity: 0.95;
    }

    85% {
      opacity: 0.98;
    }
  }

  @keyframes blink {

    0%,
    100% {
      opacity: 0.1;
    }

    50% {
      opacity: 1;
    }
  }

  .crt-screen {
    position: relative;
    overflow: hidden;
    animation: flicker 0.15s infinite;
  }

  .crt-screen::after {
    content: " ";
    display: block;
    position: absolute;
    top: 0;
    left: 0;
    bottom: 0;
    right: 0;
    background: linear-gradient(rgba(18, 16, 16, 0) 50%, rgba(0, 0, 0, 0.1) 50%),
      linear-gradient(90deg, rgba(255, 0, 0, 0.03), rgba(0, 255, 0, 0.01), rgba(0, 0, 255, 0.03));
    z-index: 2;
    background-size: 100% 2px, 3px 100%;
    pointer-events: none;
  }

  .scanline {
    width: 100%;
    height: 100%;
    z-index: 3;
    background: linear-gradient(0deg, rgba(0, 0, 0, 0) 0%, rgba(255, 255, 255, 0.1) 50%, rgba(0, 0, 0, 0) 100%);
    opacity: 0.1;
    position: absolute;
    bottom: 100%;
    animation: scanline 6s linear infinite;
  }

  .blink-dot {
    animation: blink 1.2s infinite;
  }

  .blink-dot:nth-child(2) {
    animation-delay: 0.4s;
  }

  .blink-dot:nth-child(3) {
    animation-delay: 0.8s;
  }

  @media (prefers-reduced-motion: reduce) {

    .blink-dot,
    .crt-screen,
    .scanline {
      animation: none;
    }
  }
</style>
