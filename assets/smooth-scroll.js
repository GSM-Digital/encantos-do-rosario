/* ======================================================================
   ROLAGEM SUAVE COMPARTILHADA — Encantos do Rosário
   Lenis é carregado progressivamente em desktop, tablet e mobile.
   Reduced Motion, Save-Data ou falha da CDN preservam a rolagem nativa.
   ====================================================================== */
(() => {
  'use strict';

  const VERSION = '1.3.26';
  const CDN = `https://unpkg.com/lenis@${VERSION}/dist`;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;

  let lenis = null;
  let assetPromise = null;
  let generation = 0;

  const isEligible = () => (
    !reducedMotion.matches &&
    !(connection && connection.saveData)
  );

  const loadStyle = () => new Promise((resolve, reject) => {
    if (document.getElementById('lenis-styles')) return resolve();

    const link = document.createElement('link');
    link.id = 'lenis-styles';
    link.rel = 'stylesheet';
    link.href = `${CDN}/lenis.css`;
    link.onload = resolve;
    link.onerror = (error) => {
      link.remove();
      reject(error);
    };
    document.head.append(link);
  });

  const loadScript = () => new Promise((resolve, reject) => {
    if (typeof window.Lenis === 'function') return resolve();

    const script = document.createElement('script');
    script.id = 'lenis-runtime';
    script.src = `${CDN}/lenis.min.js`;
    script.async = true;
    script.onload = resolve;
    script.onerror = (error) => {
      script.remove();
      reject(error);
    };
    document.head.append(script);
  });

  const loadAssets = () => {
    if (!assetPromise) {
      assetPromise = Promise.all([loadStyle(), loadScript()]).catch((error) => {
        assetPromise = null;
        throw error;
      });
    }
    return assetPromise;
  };

  const destroy = () => {
    generation += 1;
    if (lenis) {
      lenis.destroy();
      lenis = null;
    }
    document.documentElement.removeAttribute('data-smooth-scroll');
  };

  const reconcile = async () => {
    const currentGeneration = ++generation;

    if (!isEligible()) {
      destroy();
      return;
    }

    if (lenis) return;

    try {
      await loadAssets();
      if (currentGeneration !== generation || !isEligible() || lenis) return;
      if (typeof window.Lenis !== 'function') return;

      lenis = new window.Lenis({
        autoRaf: true,
        autoResize: true,
        duration: 1.15,
        smoothWheel: true,
        wheelMultiplier: .85,
        touchMultiplier: 1.05,
        syncTouch: true,
        syncTouchLerp: .075,
        touchInertiaExponent: 1.7,
        anchors: true,
        overscroll: true,
        respectReducedMotion: true,
        stopInertiaOnNavigate: true
      });

      document.documentElement.dataset.smoothScroll = 'ready';
      dispatchEvent(new CustomEvent('encantos:smoothscrollready'));
    } catch (_) {
      document.documentElement.removeAttribute('data-smooth-scroll');
    }
  };

  const listenForChanges = (mediaQuery) => {
    if (mediaQuery.addEventListener) mediaQuery.addEventListener('change', reconcile);
    else mediaQuery.addListener(reconcile);
  };

  const onReady = () => {
    listenForChanges(reducedMotion);
    if (connection && connection.addEventListener) {
      connection.addEventListener('change', reconcile);
    }

    /* Integra CTAs que precisam controlar uma duração específica. */
    addEventListener('encantos:scroll-to', (event) => {
      const detail = event.detail;
      if (!lenis || !detail || !detail.target) return;

      detail.handled = true;
      lenis.scrollTo(detail.target, {
        duration: detail.duration || 2.4,
        easing: (progress) => progress < .5
          ? 4 * progress * progress * progress
          : 1 - Math.pow(-2 * progress + 2, 3) / 2,
        immediate: false,
        lock: false,
        force: true
      });
    });

    /* Painéis modais travam a página, mas preservam suas regiões internas. */
    addEventListener('encantos:scroll-lock', (event) => {
      if (!lenis) return;
      if (event.detail?.locked) lenis.stop();
      else lenis.start();
    });

    addEventListener('pagehide', destroy, { once: true });
    reconcile();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onReady, { once: true });
  } else {
    onReady();
  }
})();
