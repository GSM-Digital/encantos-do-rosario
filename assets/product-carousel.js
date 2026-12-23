(() => {
  'use strict';

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"]/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'
  })[character]);

  const photosOf = (product) => {
    const photos = [];
    const add = (src) => {
      const value = String(src || '').trim();
      if (value && !photos.includes(value)) photos.push(value);
    };
    add(product?.image);
    (Array.isArray(product?.gallery) ? product.gallery : []).forEach(add);
    return photos.slice(0, 5);
  };

  const markup = (product, options = {}) => {
    const photos = photosOf(product);
    const alt = escapeHtml(product?.alt || product?.title || '');
    const loading = options.loading || 'lazy';
    const fetchPriority = options.fetchPriority ? ` fetchpriority="${escapeHtml(options.fetchPriority)}"` : '';
    if (photos.length <= 1) {
      const src = escapeHtml(photos[0] || product?.image || '');
      return `<figure class="product-card-media"><img src="${src}" width="900" height="900" loading="${loading}"${fetchPriority} decoding="async" alt="${alt}"></figure>`;
    }
    const slides = photos.map((src, index) => (
      `<img class="product-carousel-image" src="${escapeHtml(src)}" width="900" height="900" loading="${index === 0 ? loading : 'lazy'}" decoding="async" alt="${alt}" ${index === 0 ? '' : 'hidden'}>`
    )).join('');
    const dots = photos.map((_, index) => (
      `<button class="product-carousel-dot" type="button" data-carousel-dot="${index}" aria-label="Foto ${index + 1} de ${photos.length}" aria-current="${index === 0 ? 'true' : 'false'}"></button>`
    )).join('');
    const thumbs = photos.map((src, index) => (
      `<button class="product-carousel-thumb" type="button" data-carousel-thumb="${index}" aria-label="Ver foto ${index + 1}" aria-current="${index === 0 ? 'true' : 'false'}"><img src="${escapeHtml(src)}" alt=""></button>`
    )).join('');
    return `<figure class="product-card-media" data-product-carousel data-carousel-index="0">
      <div class="product-carousel-stage">${slides}
        <button class="product-carousel-nav product-carousel-prev" type="button" data-carousel-prev aria-label="Foto anterior">‹</button>
        <button class="product-carousel-nav product-carousel-next" type="button" data-carousel-next aria-label="Próxima foto">›</button>
        <div class="product-carousel-dots">${dots}</div>
      </div>
      <div class="product-carousel-thumbs">${thumbs}</div>
    </figure>`;
  };

  const show = (root, nextIndex) => {
    const images = [...root.querySelectorAll('.product-carousel-image')];
    if (!images.length) return;
    const index = (nextIndex + images.length) % images.length;
    root.dataset.carouselIndex = String(index);
    images.forEach((image, imageIndex) => {
      image.hidden = imageIndex !== index;
    });
    root.querySelectorAll('[data-carousel-dot]').forEach((dot) => {
      dot.setAttribute('aria-current', String(Number(dot.dataset.carouselDot) === index));
    });
    root.querySelectorAll('[data-carousel-thumb]').forEach((thumb) => {
      thumb.setAttribute('aria-current', String(Number(thumb.dataset.carouselThumb) === index));
    });
  };

  const bind = (scope = document) => {
    scope.querySelectorAll('[data-product-carousel]').forEach((root) => {
      if (root.dataset.carouselBound === 'true') return;
      root.dataset.carouselBound = 'true';
      const current = () => Number(root.dataset.carouselIndex || 0);
      root.querySelector('[data-carousel-prev]')?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        show(root, current() - 1);
      });
      root.querySelector('[data-carousel-next]')?.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        show(root, current() + 1);
      });
      root.querySelectorAll('[data-carousel-dot], [data-carousel-thumb]').forEach((control) => {
        control.addEventListener('click', (event) => {
          event.preventDefault();
          event.stopPropagation();
          show(root, Number(control.dataset.carouselDot ?? control.dataset.carouselThumb));
        });
      });
      let startX = 0;
      let startY = 0;
      root.addEventListener('pointerdown', (event) => {
        startX = event.clientX;
        startY = event.clientY;
      });
      root.addEventListener('pointerup', (event) => {
        const dx = event.clientX - startX;
        const dy = event.clientY - startY;
        if (Math.abs(dx) < 36 || Math.abs(dx) < Math.abs(dy)) return;
        show(root, current() + (dx < 0 ? 1 : -1));
      });
    });
  };

  window.EncantosCarousel = { photosOf, markup, bind };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => bind(document), { once: true });
  } else {
    bind(document);
  }
})();
