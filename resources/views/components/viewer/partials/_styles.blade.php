<style @cspNonce>
  @keyframes navSlideOutLeft {
    from {
      opacity: 1;
      transform: translateX(0);
      filter: blur(0);
    }
    to {
      opacity: 0;
      transform: translateX(-8px);
      filter: blur(2px);
    }
  }

  @keyframes navSlideOutRight {
    from {
      opacity: 1;
      transform: translateX(0);
      filter: blur(0);
    }
    to {
      opacity: 0;
      transform: translateX(8px);
      filter: blur(2px);
    }
  }

  @keyframes navSlideInLeft {
    from {
      opacity: 0;
      transform: translateX(-8px);
      filter: blur(2px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
      filter: blur(0);
    }
  }

  @keyframes navSlideInRight {
    from {
      opacity: 0;
      transform: translateX(8px);
      filter: blur(2px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
      filter: blur(0);
    }
  }

  /* 1. Header (Stagger 1) */
  .nav-leaving-next .nav-stagger-1 {
    animation: navSlideOutLeft 0.2s cubic-bezier(0.4, 0, 0.2, 1) forwards;
  }

  .nav-leaving-prev .nav-stagger-1 {
    animation: navSlideOutRight 0.2s cubic-bezier(0.4, 0, 0.2, 1) forwards;
  }

  .nav-entering-next .nav-stagger-1 {
    animation: navSlideInRight 0.35s cubic-bezier(0.4, 0, 0.2, 1) both;
  }

  .nav-entering-prev .nav-stagger-1 {
    animation: navSlideInLeft 0.35s cubic-bezier(0.4, 0, 0.2, 1) both;
  }

  /* 2. Content & Details (Stagger 2) - Delayed by 100ms */
  .nav-leaving-next .nav-stagger-2 {
    animation: navSlideOutLeft 0.2s cubic-bezier(0.4, 0, 0.2, 1) forwards;
    animation-delay: 0.1s;
  }

  .nav-leaving-prev .nav-stagger-2 {
    animation: navSlideOutRight 0.2s cubic-bezier(0.4, 0, 0.2, 1) forwards;
    animation-delay: 0.1s;
  }

  .nav-entering-next .nav-stagger-2 {
    animation: navSlideInRight 0.35s cubic-bezier(0.4, 0, 0.2, 1) both;
    animation-delay: 0.1s;
  }

  .nav-entering-prev .nav-stagger-2 {
    animation: navSlideInLeft 0.35s cubic-bezier(0.4, 0, 0.2, 1) both;
    animation-delay: 0.1s;
  }

  .viewer-preloader {
    position: fixed;
    top: 50%;
    left: calc(300px + (100% - 300px)/2);
    transform: translate(-50%, -50%);
    z-index: 9999;
  }
</style>
