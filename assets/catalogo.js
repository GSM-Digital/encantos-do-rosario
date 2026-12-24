/* ======================================================================
   CATÁLOGO — filtros, seleção persistente, painel e animações da página
   Sem checkout: o PHP registra a seleção no Trello para atendimento humano.
   ====================================================================== */
(() => {
  'use strict';

  const STORAGE_KEY = 'encantos_catalog_selection_v1';
  const MAX_QUANTITY = 99;
  const WHATSAPP_NUMBER = '5562981112376';
  const PRICES = Object.freeze({
    premiumUpgrade: 15,
    contrapinoUpgrade: 15,
    nameResin: 5,
    nameMetalLetter: 3,
    nameMetalMinimum: 10,
    photo: 20,
    mysteries: 25,
    pendant: 5
  });

  let PRODUCTS = {
    'rosario-rosa-da-promessa': {
      title: 'Rosário Rosa da Promessa',
      image: 'assets/produto-rosario-blush-450.jpg',
      alt: 'Rosário artesanal de contas rosadas', basePrice: 60, category: 'tercos'
    },
    'rosario-perola-da-graca': {
      title: 'Rosário Pérola da Graça',
      image: 'assets/produto-rosario-perolas-450.jpg',
      alt: 'Rosário artesanal de pérolas claras', basePrice: 60, category: 'tercos'
    },
    'rosario-azul-sereno': {
      title: 'Rosário Azul Sereno',
      image: 'assets/produto-rosario-sereno-450.jpg',
      alt: 'Rosário artesanal de contas azul-sereno', basePrice: 60, category: 'tercos'
    },
    'dezena-manto-de-maria': {
      title: 'Dezena Manto de Maria',
      image: 'assets/produto-dezena-perolas-450.jpg',
      alt: 'Dezena artesanal de pérolas', basePrice: 60, category: 'tercos'
    }
  };

  const LABELS = Object.freeze({
    line: Object.freeze({ classica: 'Clássica', premium: 'Premium' }),
    assembly: Object.freeze({ cordao: 'Cordão', contrapino: 'Contrapino' }),
    metal: Object.freeze({ prata: 'Prata', dourado: 'Dourado', 'ouro-velho': 'Ouro velho' }),
    nameType: Object.freeze({ nenhum: 'Sem nome', resina: 'Nome em resina', metal: 'Nome em metal' })
  });

  const DEFAULT_CONFIG = Object.freeze({
    line: 'classica', assembly: 'cordao', metal: 'dourado', nameType: 'nenhum',
    personalizedName: '', photo: false, mysteries: false, pendants: 0
  });

  const formatCurrency = (value) => new Intl.NumberFormat('pt-BR', {
    style: 'currency', currency: 'BRL'
  }).format(value);

  const normalizeName = (value) => String(value || '')
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 20);

  const normalizeConfig = (raw = {}) => ({
    line: raw.line === 'premium' ? 'premium' : 'classica',
    assembly: raw.assembly === 'contrapino' ? 'contrapino' : 'cordao',
    metal: ['prata', 'dourado', 'ouro-velho'].includes(raw.metal) ? raw.metal : 'dourado',
    nameType: ['resina', 'metal'].includes(raw.nameType) ? raw.nameType : 'nenhum',
    personalizedName: normalizeName(raw.personalizedName),
    photo: Boolean(raw.photo),
    mysteries: Boolean(raw.mysteries),
    pendants: Math.min(20, Math.max(0, Number.parseInt(raw.pendants, 10) || 0))
  });

  let PERSONALIZATION_GROUPS = [];
  const personalizationItem = (groupId, itemId) => (PERSONALIZATION_GROUPS.find((group) => group.id === groupId)?.items || []).find((item) => item.id === itemId);
  const personalizationPrice = (groupId, itemId, letters = 0, quantity = 1) => {
    const item = personalizationItem(groupId, itemId);
    if (!item) return null;
    if (item.pricing === 'included') return 0;
    if (item.pricing === 'per_letter') return letters ? Math.max(Number(item.minimum || 0), letters * Number(item.price || 0)) : 0;
    if (item.pricing === 'quantity') return quantity * Number(item.price || 0);
    return Number(item.price || 0);
  };

  const calculatePrice = (rawConfig, productId) => {
    const config = normalizeConfig(rawConfig);
    const letters = config.personalizedName.length;
    const productBase = Number(PRODUCTS[productId]?.basePrice ?? 60);
    const lineUpgrade = personalizationPrice('line', config.line);
    const assemblyUpgrade = personalizationPrice('assembly', config.assembly);
    const base = productBase
      + (lineUpgrade === null ? (config.line === 'premium' ? PRICES.premiumUpgrade : 0) : lineUpgrade)
      + (assemblyUpgrade === null ? (config.assembly === 'contrapino' ? PRICES.contrapinoUpgrade : 0) : assemblyUpgrade);
    let name = 0;
    const dynamicName = personalizationPrice('nameType', config.nameType, letters);
    if (dynamicName !== null) name = dynamicName;
    else {
      if (config.nameType === 'resina' && letters) name = PRICES.nameResin;
      if (config.nameType === 'metal' && letters) name = Math.max(PRICES.nameMetalMinimum, letters * PRICES.nameMetalLetter);
    }
    const photo = config.photo ? (personalizationPrice('extras', 'photo') ?? PRICES.photo) : 0;
    const mysteries = config.mysteries ? (personalizationPrice('extras', 'mysteries') ?? PRICES.mysteries) : 0;
    const pendants = config.pendants * (personalizationPrice('pendants', 'pendant', 0, 1) ?? PRICES.pendant);
    return { total: base + name + photo + mysteries + pendants, base, name, photo, mysteries, pendants, letters };
  };

  const describeConfig = (rawConfig) => {
    const config = normalizeConfig(rawConfig);
    return [
      LABELS.line[config.line],
      LABELS.assembly[config.assembly],
      LABELS.metal[config.metal],
      config.nameType !== 'nenhum' && config.personalizedName
        ? `${LABELS.nameType[config.nameType]}: ${config.personalizedName}`
        : '',
      config.photo ? 'Medalha com foto pessoal' : '',
      config.mysteries ? 'Placa dos Mistérios' : '',
      config.pendants ? `${config.pendants} ${config.pendants === 1 ? 'pingente adicional' : 'pingentes adicionais'}` : ''
    ].filter(Boolean).join(' · ');
  };

  const configurationKey = (productId, config) => {
    const normalized = normalizeConfig(config);
    return [productId, normalized.line, normalized.assembly, normalized.metal, normalized.nameType,
      normalized.personalizedName, Number(normalized.photo), Number(normalized.mysteries), normalized.pendants].join('|');
  };

  const clampQuantity = (value) => {
    const quantity = Number.parseInt(value, 10);
    return Number.isFinite(quantity) ? Math.min(MAX_QUANTITY, Math.max(0, quantity)) : 0;
  };

  const loadSelection = () => {
    let parsed = null;
    try { parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'); } catch (_) {}

    const selection = {};
    if (!parsed || typeof parsed !== 'object') return selection;

    /* Migra automaticamente a seleção simples da primeira versão. */
    if (!Array.isArray(parsed)) {
      Object.keys(PRODUCTS).forEach((productId) => {
        const quantity = clampQuantity(parsed[productId]);
        if (!quantity) return;
        const config = { ...DEFAULT_CONFIG };
        const key = configurationKey(productId, config);
        selection[key] = { key, productId, config, quantity, unitPrice: calculatePrice(config, productId).total };
      });
      return selection;
    }

    parsed.forEach((raw) => {
      if (!raw || !PRODUCTS[raw.productId]) return;
      const quantity = clampQuantity(raw.quantity);
      if (!quantity) return;
      const config = normalizeConfig(raw.config);
      const key = configurationKey(raw.productId, config);
      selection[key] = { key, productId: raw.productId, config, quantity, unitPrice: calculatePrice(config, raw.productId).total };
    });
    return selection;
  };

  const saveSelection = (selection) => {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(Object.values(selection))); } catch (_) {}
  };

  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"]/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'
  })[character]);

  const loadManagedProducts = async () => {
    try {
      const response = await fetch('api/produtos.php', { cache: 'no-store', headers: { Accept: 'application/json' } });
      const payload = await response.json();
      if (!response.ok || !payload.ok || !Array.isArray(payload.products)) return null;
      return payload;
    } catch (_) {
      return null;
    }
  };

  const renderManagedCatalog = (grid, products) => {
    if (!grid || !Array.isArray(products)) return;
    const cards = products.map((product, index) => `
      <article class="product-card motion-reveal ${index % 4 ? `motion-delay-${Math.min(index % 4, 3)}` : ''}" id="produto-${escapeHtml(product.id)}" data-product-id="${escapeHtml(product.id)}" data-product-category="${escapeHtml(product.category)}" role="listitem">
        <a class="product-card-media-link" href="produto.html?id=${encodeURIComponent(product.id)}"><figure class="product-card-media"><img src="${escapeHtml(product.image)}" width="900" height="900" loading="${index === 0 ? 'eager' : 'lazy'}" decoding="async" alt="${escapeHtml(product.alt || product.title)}"></figure></a>
        <div class="product-card-body">
          <p class="product-card-category">${escapeHtml(product.category_label || product.category)}</p>
          <h3 class="product-card-title">${escapeHtml(product.title)}</h3>
          <p class="product-card-description">${escapeHtml(product.description)}</p>
          <p class="product-card-price">A partir de <strong>${formatCurrency(Number(product.base_price || 0))}</strong></p>
          <div class="selection-control" data-selection-control="${escapeHtml(product.id)}"></div>
        </div>
      </article>`).join('');
    grid.innerHTML = cards + `<div class="products-empty" data-products-empty ${products.length ? 'hidden' : ''} role="status"><div><strong>Novas peças em breve.</strong><span>Ainda não há produtos cadastrados nesta categoria.</span></div></div>`;
  };

  const onReady = async () => {
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const desktopNav = matchMedia('(min-width: 900px)');
    const header = document.querySelector('[data-site-header]');
    const menuToggle = document.querySelector('[data-menu-toggle]');
    const headerNav = document.querySelector('[data-header-nav]');
    const productsGrid = document.querySelector('[data-products-grid]');
    const managedData = await loadManagedProducts();
    const managedProducts = managedData?.products;
    PERSONALIZATION_GROUPS = managedData?.personalizations?.groups || [];
    if (managedProducts) {
      PRODUCTS = Object.fromEntries(managedProducts.map((product) => [product.id, {
        ...product,
        image: product.thumbnail || product.image,
        basePrice: Number(product.base_price || 0)
      }]));
      renderManagedCatalog(productsGrid, managedProducts);
    }
    const productsFilter = document.querySelector('[data-products-filter]');
    if (managedProducts && Array.isArray(managedData.categories) && productsFilter) {
      productsFilter.innerHTML = '<button class="products-filter-button" type="button" data-category="todos" aria-pressed="true">Todos</button>' + managedData.categories.map((category) =>
        `<button class="products-filter-button" type="button" data-category="${escapeHtml(category.id)}" aria-pressed="false">${escapeHtml(category.name)}</button>` + (category.subcategories || []).filter((sub) => sub.active).map((sub) =>
          `<button class="products-filter-button" type="button" data-category="${escapeHtml(category.id)}" data-subcategory="${escapeHtml(sub.id)}" aria-pressed="false" style="display:none">${escapeHtml(sub.name)}</button>`).join('')
      ).join('');
    }
    const getProductCards = () => productsGrid ? [...productsGrid.querySelectorAll('[data-product-id]')] : [];
    let productCards = getProductCards();
    const sortSelect = document.querySelector('[data-products-sort]');
    const productPrice = (product) => {
      const price = Number(product?.base_price ?? product?.basePrice ?? 0);
      return Number.isFinite(price) && price > 0 ? price : null;
    };
    const recencyValue = (product, fallbackIndex) => {
      const stamp = Date.parse(product?.updated_at || product?.created_at || '');
      if (Number.isFinite(stamp)) return stamp;
      const position = Number(product?.position);
      if (Number.isFinite(position) && position > 0) return position;
      return fallbackIndex;
    };
    const compareProducts = (a, b, mode, indexA, indexB) => {
      if (mode === 'menor-preco' || mode === 'maior-preco') {
        const priceA = productPrice(a);
        const priceB = productPrice(b);
        if (priceA === null && priceB === null) return 0;
        if (priceA === null) return 1;
        if (priceB === null) return -1;
        return mode === 'menor-preco' ? priceA - priceB : priceB - priceA;
      }
      if (mode === 'nome-az' || mode === 'nome-za') {
        const compared = String(a?.title || '').localeCompare(String(b?.title || ''), 'pt-BR', { sensitivity: 'base' });
        return mode === 'nome-az' ? compared : -compared;
      }
      const featuredA = a?.featured ? 1 : 0;
      const featuredB = b?.featured ? 1 : 0;
      if (featuredA !== featuredB) return featuredB - featuredA;
      return recencyValue(b, indexB) - recencyValue(a, indexA);
    };
    const applyProductSort = () => {
      if (!productsGrid) return;
      const mode = sortSelect?.value || 'relevantes';
      const cards = getProductCards();
      const decorated = cards.map((card, index) => {
        const product = managedProducts?.find((item) => item.id === card.dataset.productId) || PRODUCTS[card.dataset.productId] || {
          id: card.dataset.productId,
          title: card.querySelector('.product-card-title')?.textContent || '',
          base_price: 0,
          featured: false,
          position: index + 1
        };
        return { card, product, index };
      });
      decorated.sort((left, right) => compareProducts(left.product, right.product, mode, left.index, right.index) || left.index - right.index);
      const empty = productsGrid.querySelector('[data-products-empty]');
      decorated.forEach(({ card }) => productsGrid.append(card));
      if (empty) productsGrid.append(empty);
      productCards = getProductCards();
    };
    applyProductSort();
    sortSelect?.addEventListener('change', applyProductSort);
    const emptyState = document.querySelector('[data-products-empty]');
    const drawer = document.querySelector('[data-selection-drawer]');
    const drawerItems = document.querySelector('[data-selection-items]');
    const overlay = document.querySelector('[data-selection-overlay]');
    const openButton = document.querySelector('[data-selection-open]');
    const closeButton = document.querySelector('[data-selection-close]');
    const continueButton = document.querySelector('[data-selection-continue]');
    const selectionStatus = document.querySelector('[data-selection-status]');
    const leadSummary = document.querySelector('[data-lead-summary]');
    const leadContact = document.querySelector('[data-lead-contact]');
    const leadForm = document.querySelector('[data-lead-form]');
    const leadBack = document.querySelector('[data-lead-back]');
    const leadSubmit = document.querySelector('[data-lead-submit]');
    const leadName = document.querySelector('[data-lead-name]');
    const leadPhone = document.querySelector('[data-lead-phone]');
    const leadSuccess = document.querySelector('[data-lead-success]');
    const configDrawer = document.querySelector('[data-config-drawer]');
    const configOverlay = document.querySelector('[data-config-overlay]');
    const configClose = document.querySelector('[data-config-close]');
    const configForm = document.querySelector('[data-config-form]');
    const configProductTitle = document.querySelector('[data-config-product-title]');
    const configImage = document.querySelector('[data-config-image]');
    const configBreakdown = document.querySelector('[data-config-breakdown]');
    const configTotal = document.querySelector('[data-config-total]');
    const configSubmit = document.querySelector('[data-config-submit]');
    const nameWrap = document.querySelector('[data-name-wrap]');
    const nameInput = document.querySelector('[data-config-name]');
    const nameRule = document.querySelector('[data-name-rule]');
    const letterCount = document.querySelector('[data-letter-count]');
    const pendantCount = document.querySelector('[data-pendant-count]');
    const currentYear = document.querySelector('[data-current-year]');
    const scrollFillWords = document.querySelectorAll('[data-scroll-outline]');

    let selection = loadSelection();
    let lastDrawerTrigger = null;
    let lastConfigTrigger = null;
    let activeProductId = null;
    let editingSelectionKey = null;
    let pendantQuantity = 0;
    let lastScrollY = Math.max(0, scrollY);
    let lastDirection = 0;
    let directionTravel = 0;
    let headerFramePending = false;
    let fillFramePending = false;
    let lockedScrollY = 0;

    let scrollLockCount = 0;
    const setPageScrollLock = (locked) => {
      if (locked) {
        scrollLockCount += 1;
        if (scrollLockCount > 1) return;
        lockedScrollY = Math.max(0, scrollY);
        document.documentElement.classList.add('is-panel-scroll-locked');
        document.body.style.position = 'fixed';
        document.body.style.top = `-${lockedScrollY}px`;
        document.body.style.right = '0';
        document.body.style.left = '0';
        document.body.style.width = '100%';
      } else {
        scrollLockCount = Math.max(0, scrollLockCount - 1);
        if (scrollLockCount > 0) return;
        document.documentElement.classList.remove('is-panel-scroll-locked');
        document.body.style.removeProperty('position');
        document.body.style.removeProperty('top');
        document.body.style.removeProperty('right');
        document.body.style.removeProperty('left');
        document.body.style.removeProperty('width');
        scrollTo(0, lockedScrollY);
      }
      dispatchEvent(new CustomEvent('encantos:scroll-lock', { detail: { locked } }));
    };

    if (currentYear) currentYear.textContent = String(new Date().getFullYear());

    /* Header inteligente: desaparece ao descer e reaparece ao subir. */
    if (header) {
      const menuIsOpen = () => header.classList.contains('is-menu-open');
      const setMenuState = (open, returnFocus = false) => {
        header.classList.toggle('is-menu-open', open);
        header.classList.remove('is-hidden');
        menuToggle?.setAttribute('aria-expanded', String(open));
        menuToggle?.setAttribute('aria-label', open ? 'Fechar menu de navegação' : 'Abrir menu de navegação');
        headerNav?.setAttribute('aria-hidden', String(!open && !desktopNav.matches));
        if (returnFocus) menuToggle?.focus();
      };

      const updateHeader = () => {
        headerFramePending = false;
        const currentY = Math.max(0, scrollY);
        const delta = currentY - lastScrollY;
        const direction = delta > 0 ? 1 : delta < 0 ? -1 : 0;
        header.classList.toggle('is-scrolled', currentY > 10);

        if (currentY <= 12 || menuIsOpen()) {
          header.classList.remove('is-hidden');
          directionTravel = 0;
        } else if (direction) {
          if (direction !== lastDirection) directionTravel = 0;
          directionTravel += Math.abs(delta);
          if (direction > 0 && currentY > 96 && directionTravel >= 18) {
            header.classList.add('is-hidden');
            directionTravel = 0;
          } else if (direction < 0 && directionTravel >= 8) {
            header.classList.remove('is-hidden');
            directionTravel = 0;
          }
          lastDirection = direction;
        }
        lastScrollY = currentY;
      };

      const requestHeaderUpdate = () => {
        if (headerFramePending) return;
        headerFramePending = true;
        requestAnimationFrame(updateHeader);
      };

      menuToggle?.addEventListener('click', () => setMenuState(!menuIsOpen()));
      headerNav?.addEventListener('click', (event) => { if (event.target.closest('a')) setMenuState(false); });
      document.addEventListener('click', (event) => { if (menuIsOpen() && !header.contains(event.target)) setMenuState(false); });
      document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && menuIsOpen()) setMenuState(false, true); });
      const reconcileNav = () => setMenuState(false);
      if (desktopNav.addEventListener) desktopNav.addEventListener('change', reconcileNav);
      else desktopNav.addListener(reconcileNav);
      addEventListener('scroll', requestHeaderUpdate, { passive: true });
      updateHeader();
    }

    /* Entradas fade-up idênticas às seções da Home. */
    const motionSections = document.querySelectorAll('.section-motion');
    const motionObserver = !reducedMotion && 'IntersectionObserver' in window
      ? new IntersectionObserver((entries) => {
          entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('is-visible');
            motionObserver.unobserve(entry.target);
          });
        }, { threshold: .12, rootMargin: '0px 0px -8% 0px' })
      : null;

    motionSections.forEach((section) => {
      const items = section.querySelectorAll('.motion-reveal');
      if (!items.length) return;
      if (!motionObserver) {
        items.forEach((item) => item.classList.add('is-visible'));
        return;
      }
      section.setAttribute('data-motion-ready', '');
      items.forEach((item) => motionObserver.observe(item));
    });

    /* Lettering por scroll do Design System V3. */
    const updateScrollFill = () => {
      fillFramePending = false;
      scrollFillWords.forEach((word) => {
        let progress = 1;
        if (!reducedMotion) {
          const rect = word.getBoundingClientRect();
          progress = 1 - (rect.top - innerHeight * .25) / (innerHeight * .55);
        }
        const normalized = Math.min(1, Math.max(0, progress));
        word.style.setProperty('--outline-clip', `${(100 - normalized * 125).toFixed(2)}%`);
      });
    };

    const requestScrollFill = () => {
      if (fillFramePending) return;
      fillFramePending = true;
      requestAnimationFrame(updateScrollFill);
    };
    addEventListener('scroll', requestScrollFill, { passive: true });
    addEventListener('resize', requestScrollFill, { passive: true });
    updateScrollFill();

    /* Filtros: somente produtos reais; sem duplicações ou placeholders. */
    if (productsFilter && productsGrid) {
      const controls = [...productsFilter.querySelectorAll('[data-category]')];

      const showCategory = (category, activeControl, { moveControl = true } = {}) => {
        let visibleCount = 0;
        getProductCards().forEach((card) => {
          const subcategory = activeControl?.dataset.subcategory || '';
          const product = managedProducts?.find((item) => item.id === card.dataset.productId);
          const attached = Array.isArray(product?.categories) && product.categories.length ? product.categories : [card.dataset.productCategory];
          const visible = (category === 'todos' || attached.includes(category)) && (!subcategory || product?.subcategory_id === subcategory);
          card.hidden = !visible;
          if (visible) visibleCount += 1;
        });

        controls.forEach((control) => {
          control.setAttribute('aria-pressed', String(control === activeControl));
          if (control.dataset.subcategory) control.style.display = category === control.dataset.category ? '' : 'none';
        });
        if (emptyState) emptyState.hidden = visibleCount !== 0;
        productsGrid.setAttribute('aria-label', visibleCount ? `${visibleCount} produtos exibidos` : 'Nenhum produto nesta categoria');

        if (moveControl) {
          activeControl?.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest', inline: 'center' });
        }
      };

      controls.forEach((control, index) => {
        control.addEventListener('click', () => showCategory(control.dataset.category, control));
        control.addEventListener('keydown', (event) => {
          const previous = event.key === 'ArrowLeft' || event.key === 'ArrowUp';
          const next = event.key === 'ArrowRight' || event.key === 'ArrowDown';
          if (!previous && !next && event.key !== 'Home' && event.key !== 'End') return;
          event.preventDefault();
          let targetIndex = index;
          if (previous) targetIndex = (index - 1 + controls.length) % controls.length;
          if (next) targetIndex = (index + 1) % controls.length;
          if (event.key === 'Home') targetIndex = 0;
          if (event.key === 'End') targetIndex = controls.length - 1;
          controls[targetIndex].focus();
        });
      });

      const categoryFromUrl = new URLSearchParams(location.search).get('categoria');
      const urlControl = controls.find((control) => control.dataset.category === categoryFromUrl);
      if (urlControl) showCategory(categoryFromUrl, urlControl, { moveControl: false });
    }

    const getTotal = () => Object.values(selection).reduce((sum, item) => sum + clampQuantity(item.quantity), 0);
    const getEstimatedValue = () => Object.values(selection).reduce((sum, item) => sum + item.unitPrice * item.quantity, 0);
    const formatItems = (quantity) => `${quantity} ${quantity === 1 ? 'item' : 'itens'}`;

    const changeQuantity = (key, delta) => {
      const item = selection[key];
      if (!item) return;
      const next = clampQuantity(item.quantity + delta);
      if (next > 0) item.quantity = next;
      else delete selection[key];
      saveSelection(selection);
      renderSelection();
    };

    const renderCardControls = () => {
      document.querySelectorAll('[data-selection-control]').forEach((control) => {
        const id = control.dataset.selectionControl;
        const product = PRODUCTS[id];
        const productItems = Object.values(selection).filter((item) => item.productId === id);
        const quantity = productItems.reduce((sum, item) => sum + item.quantity, 0);
        if (!product) return;

        if (!quantity) {
          control.innerHTML = `<a class="selection-add" href="produto.html?id=${encodeURIComponent(id)}" aria-label="Ver e personalizar ${product.title}">Ver e personalizar</a>`;
          return;
        }

        control.innerHTML = `
          <div class="product-selection-state" aria-label="${formatItems(quantity)} de ${product.title} na seleção">
            <span class="product-selection-check" aria-hidden="true">✓</span>
            <span class="product-selection-copy"><strong>Adicionado à seleção</strong><span>${formatItems(quantity)} configurados</span></span>
            <button class="product-selection-view" type="button" data-selection-open>Ver seleção</button>
          </div>
          <a class="selection-add selection-add--another" href="produto.html?id=${encodeURIComponent(id)}" aria-label="Ver e personalizar ${product.title}">Ver e personalizar</a>`;
      });
    };

    const renderDrawer = () => {
      if (!drawerItems) return;
      const selectedEntries = Object.values(selection).filter((item) => PRODUCTS[item.productId] && item.quantity > 0);

      if (!selectedEntries.length) {
        drawerItems.innerHTML = `<div class="selection-empty"><strong>Sua seleção está vazia.</strong><p>Adicione uma peça para reunir aqui os produtos sobre os quais deseja conversar.</p></div>`;
        return;
      }

      drawerItems.innerHTML = selectedEntries.map((item) => {
        const product = PRODUCTS[item.productId];
        const configText = describeConfig(item.config);
        return `
          <article class="selection-item" data-drawer-product="${item.productId}">
            <img class="selection-item-image" src="${product.image}" width="78" height="78" loading="lazy" decoding="async" alt="${product.alt}">
            <div>
              <h3 class="selection-item-title">${product.title}</h3>
              <p class="selection-item-config">${configText}</p>
              <p class="selection-item-price">${formatCurrency(item.unitPrice * item.quantity)} estimados</p>
              <div class="selection-item-tools">
                <div class="selection-item-quantity" aria-label="Quantidade de ${product.title}">
                  <button type="button" data-selection-action="decrease" data-selection-key="${item.key}" aria-label="Diminuir quantidade de ${product.title}">−</button>
                  <span aria-live="polite">${item.quantity}</span>
                  <button type="button" data-selection-action="increase" data-selection-key="${item.key}" aria-label="Aumentar quantidade de ${product.title}">+</button>
                </div>
                <button class="selection-edit" type="button" data-selection-action="edit" data-selection-key="${item.key}">Editar</button>
                <button class="selection-remove" type="button" data-selection-action="remove" data-selection-key="${item.key}">Remover</button>
              </div>
            </div>
          </article>`;
      }).join('');
    };

    function renderSelection() {
      const total = getTotal();
      document.querySelectorAll('[data-selection-label-count]').forEach((node) => { node.textContent = formatItems(total); });
      document.querySelectorAll('[data-selection-badge]').forEach((node) => { node.textContent = String(total); });
      document.querySelectorAll('[data-selection-total]').forEach((node) => { node.textContent = formatItems(total); });
      document.querySelectorAll('[data-selection-value]').forEach((node) => { node.textContent = formatCurrency(getEstimatedValue()); });
      if (continueButton) continueButton.disabled = total === 0;
      if (selectionStatus) selectionStatus.textContent = '';
      renderCardControls();
      renderDrawer();
    }

    const getDrawerFocusable = () => drawer
      ? [...drawer.querySelectorAll('button:not(:disabled), input:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])')]
      : [];
    const getConfigFocusable = () => configDrawer
      ? [...configDrawer.querySelectorAll('button:not(:disabled), input:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])')]
      : [];

    const setSelectionStatus = (message = '', type = '') => {
      if (!selectionStatus) return;
      selectionStatus.textContent = message;
      selectionStatus.classList.toggle('is-error', type === 'error');
      selectionStatus.classList.toggle('is-success', type === 'success');
    };

    const showLeadSummary = ({ clearStatus = true } = {}) => {
      drawer?.classList.remove('is-submitted');
      if (leadSummary) leadSummary.hidden = false;
      if (leadContact) leadContact.hidden = true;
      if (leadForm) leadForm.hidden = false;
      if (leadSuccess) leadSuccess.hidden = true;
      if (clearStatus) setSelectionStatus();
    };

    const showLeadContact = () => {
      if (!getTotal()) return;
      if (leadSummary) leadSummary.hidden = true;
      if (leadContact) leadContact.hidden = false;
      if (leadForm) leadForm.hidden = false;
      if (leadSuccess) leadSuccess.hidden = true;
      setSelectionStatus();
      setTimeout(() => leadName?.focus(), reducedMotion ? 0 : 160);
    };

    const openDrawer = (trigger = openButton, { alreadyLocked = false } = {}) => {
      if (!drawer || !overlay) return;
      lastDrawerTrigger = trigger;
      showLeadSummary();
      if (!alreadyLocked) setPageScrollLock(true);
      document.body.classList.add('is-drawer-open');
      drawer.classList.add('is-open');
      overlay.classList.add('is-visible');
      drawer.setAttribute('aria-hidden', 'false');
      setTimeout(() => closeButton?.focus(), reducedMotion ? 0 : 180);
    };

    const closeDrawer = ({ returnFocus = true, keepLocked = false } = {}) => {
      if (!drawer || !overlay || !drawer.classList.contains('is-open')) return;
      document.body.classList.remove('is-drawer-open');
      drawer.classList.remove('is-open');
      overlay.classList.remove('is-visible');
      drawer.setAttribute('aria-hidden', 'true');
      if (!keepLocked) setPageScrollLock(false);
      if (returnFocus) lastDrawerTrigger?.focus();
      lastDrawerTrigger = null;
    };

    const formatPhoneInput = (value) => {
      const digits = String(value || '').replace(/\D/g, '').slice(0, 11);
      if (digits.length <= 2) return digits;
      if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
      if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
      return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
    };

    const buildLeadPayload = () => ({
      name: leadName?.value.trim() || '',
      phone: leadPhone?.value.trim() || '',
      website: leadForm?.elements.website?.value || '',
      consent: Boolean(leadForm?.elements.consent?.checked),
      sourceUrl: location.href,
      items: Object.values(selection).filter((item) => PRODUCTS[item.productId] && item.quantity > 0).map((item) => ({
        productId: item.productId,
        quantity: clampQuantity(item.quantity),
        config: normalizeConfig(item.config)
      }))
    });

    const buildWhatsAppUrl = (customerName, submittedSelection) => {
      const items = Object.values(submittedSelection)
        .filter((item) => PRODUCTS[item.productId] && item.quantity > 0);
      const total = items.reduce((sum, item) => {
        return sum + calculatePrice(item.config, item.productId).total * clampQuantity(item.quantity);
      }, 0);
      const lines = [
        `Olá, Aline! Tudo bem? Meu nome é ${customerName}.`,
        '',
        'Separei estas peças no catálogo da Encantos do Rosário:'
      ];

      items.forEach((item, index) => {
        const product = PRODUCTS[item.productId];
        const quantity = clampQuantity(item.quantity);
        const itemTotal = calculatePrice(item.config, item.productId).total * quantity;
        lines.push(
          '',
          `${index + 1}. ${product.title}${quantity > 1 ? ` — ${quantity} unidades` : ''}`,
          `Configuração: ${describeConfig(item.config)}`,
          `Valor estimado: ${formatCurrency(itemTotal)}`
        );
      });

      lines.push(
        '',
        `Total estimado: ${formatCurrency(total)}`,
        '',
        'Você pode confirmar a disponibilidade e me orientar sobre o prazo e os próximos passos para concluir o pedido?'
      );

      return `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(lines.join('\n'))}`;
    };

    const readConfigForm = () => {
      const data = configForm ? new FormData(configForm) : new FormData();
      return normalizeConfig({
        line: data.get('line'), assembly: data.get('assembly'), metal: data.get('metal'),
        nameType: data.get('nameType'), personalizedName: data.get('personalizedName'),
        photo: data.has('photo'), mysteries: data.has('mysteries'), pendants: pendantQuantity
      });
    };

    const updateConfigurator = () => {
      if (!configForm) return;
      const config = readConfigForm();
      const price = calculatePrice(config, activeProductId);
      const nameSelected = config.nameType !== 'nenhum';
      if (nameWrap) nameWrap.hidden = !nameSelected;
      if (letterCount) letterCount.textContent = String(price.letters);
      if (pendantCount) pendantCount.textContent = String(config.pendants);
      if (nameRule) {
        nameRule.textContent = config.nameType === 'metal'
          ? 'R$ 3 por letra · mínimo R$ 10'
          : config.nameType === 'resina' ? 'R$ 5 por nome' : 'Informe o nome';
      }
      const lines = [
        [`${LABELS.line[config.line]} · ${LABELS.assembly[config.assembly]}`, price.base],
        price.name ? [`${LABELS.nameType[config.nameType]} · ${price.letters} letras`, price.name] : null,
        price.photo ? ['Medalha com foto', price.photo] : null,
        price.mysteries ? ['Placa dos Mistérios', price.mysteries] : null,
        price.pendants ? [`${config.pendants} ${config.pendants === 1 ? 'pingente' : 'pingentes'}`, price.pendants] : null
      ].filter(Boolean);
      if (configBreakdown) configBreakdown.innerHTML = lines.map(([label, value]) => `<div class="config-price-line"><span>${label}</span><strong>${formatCurrency(value)}</strong></div>`).join('');
      if (configTotal) configTotal.textContent = formatCurrency(price.total);
    };

    const resetConfigurator = () => {
      configForm?.reset();
      pendantQuantity = 0;
      if (nameInput) nameInput.value = '';
      updateConfigurator();
    };

    const fillConfigurator = (rawConfig) => {
      if (!configForm) return;
      const config = normalizeConfig(rawConfig);
      const setRadio = (name, value) => {
        const input = configForm.querySelector(`input[name="${name}"][value="${value}"]`);
        if (input) input.checked = true;
      };
      setRadio('line', config.line);
      setRadio('assembly', config.assembly);
      setRadio('metal', config.metal);
      setRadio('nameType', config.nameType);
      if (nameInput) nameInput.value = config.personalizedName;
      const photoInput = configForm.querySelector('input[name="photo"]');
      const mysteriesInput = configForm.querySelector('input[name="mysteries"]');
      if (photoInput) photoInput.checked = config.photo;
      if (mysteriesInput) mysteriesInput.checked = config.mysteries;
      pendantQuantity = config.pendants;
      updateConfigurator();
    };

    const openConfigurator = (productId, trigger, { selectionKey = null, alreadyLocked = false } = {}) => {
      const product = PRODUCTS[productId];
      if (!product || !configDrawer || !configOverlay) return;
      activeProductId = productId;
      editingSelectionKey = selectionKey;
      lastConfigTrigger = trigger;
      resetConfigurator();
      if (selectionKey && selection[selectionKey]) fillConfigurator(selection[selectionKey].config);
      if (configProductTitle) configProductTitle.textContent = product.title;
      if (configImage) { configImage.src = product.image; configImage.alt = product.alt; }
      if (configSubmit) configSubmit.textContent = selectionKey ? 'Salvar alterações' : 'Adicionar esta configuração à seleção';
      if (!alreadyLocked) setPageScrollLock(true);
      document.body.classList.add('is-config-open');
      configDrawer.classList.add('is-open');
      configOverlay.classList.add('is-visible');
      configDrawer.setAttribute('aria-hidden', 'false');
      setTimeout(() => configClose?.focus(), reducedMotion ? 0 : 180);
    };

    const closeConfigurator = ({ returnFocus = true, keepLocked = false } = {}) => {
      if (!configDrawer?.classList.contains('is-open')) return;
      document.body.classList.remove('is-config-open');
      configDrawer.classList.remove('is-open');
      configOverlay?.classList.remove('is-visible');
      configDrawer.setAttribute('aria-hidden', 'true');
      if (!keepLocked) setPageScrollLock(false);
      if (returnFocus) lastConfigTrigger?.focus();
      activeProductId = null;
      editingSelectionKey = null;
      lastConfigTrigger = null;
    };

    configForm?.addEventListener('input', updateConfigurator);
    configForm?.addEventListener('change', updateConfigurator);
    nameInput?.addEventListener('input', () => nameInput.setCustomValidity(''));
    document.querySelector('[data-pendant-decrease]')?.addEventListener('click', () => { pendantQuantity = Math.max(0, pendantQuantity - 1); updateConfigurator(); });
    document.querySelector('[data-pendant-increase]')?.addEventListener('click', () => { pendantQuantity = Math.min(20, pendantQuantity + 1); updateConfigurator(); });
    configForm?.addEventListener('submit', (event) => {
      event.preventDefault();
      if (!activeProductId) return;
      const config = readConfigForm();
      if (config.nameType !== 'nenhum' && !config.personalizedName) {
        nameInput?.focus();
        nameInput?.setCustomValidity('Digite o nome da personalização.');
        nameInput?.reportValidity();
        return;
      }
      nameInput?.setCustomValidity('');
      const key = configurationKey(activeProductId, config);
      if (editingSelectionKey) {
        const previousItem = selection[editingSelectionKey];
        const quantity = previousItem?.quantity || 1;
        if (editingSelectionKey !== key) delete selection[editingSelectionKey];
        if (selection[key] && editingSelectionKey !== key) selection[key].quantity = clampQuantity(selection[key].quantity + quantity);
        else selection[key] = { key, productId: activeProductId, config, quantity, unitPrice: calculatePrice(config, activeProductId).total };
      } else if (selection[key]) selection[key].quantity = clampQuantity(selection[key].quantity + 1);
      else selection[key] = { key, productId: activeProductId, config, quantity: 1, unitPrice: calculatePrice(config, activeProductId).total };
      saveSelection(selection);
      renderSelection();
      const completedTrigger = lastConfigTrigger;
      closeConfigurator({ returnFocus: false, keepLocked: true });
      openDrawer(completedTrigger || openButton, { alreadyLocked: true });
    });

    document.addEventListener('click', (event) => {
      const configTrigger = event.target.closest('[data-config-open]');
      if (configTrigger) {
        openConfigurator(configTrigger.dataset.productId, configTrigger);
        return;
      }

      const actionButton = event.target.closest('[data-selection-action]');
      if (actionButton) {
        const key = actionButton.dataset.selectionKey;
        const action = actionButton.dataset.selectionAction;
        if (action === 'edit' && selection[key]) {
          const item = selection[key];
          closeDrawer({ returnFocus: false, keepLocked: true });
          openConfigurator(item.productId, actionButton, { selectionKey: key, alreadyLocked: true });
          return;
        }
        if (action === 'increase') changeQuantity(key, 1);
        if (action === 'decrease') changeQuantity(key, -1);
        if (action === 'remove') {
          delete selection[key];
          saveSelection(selection);
          renderSelection();
        }
        return;
      }

      const drawerTrigger = event.target.closest('[data-selection-open]');
      if (drawerTrigger) openDrawer(drawerTrigger);
    });

    closeButton?.addEventListener('click', closeDrawer);
    overlay?.addEventListener('click', closeDrawer);
    configClose?.addEventListener('click', () => closeConfigurator());
    configOverlay?.addEventListener('click', () => closeConfigurator());
    continueButton?.addEventListener('click', showLeadContact);
    leadBack?.addEventListener('click', () => {
      showLeadSummary();
      continueButton?.focus();
    });
    leadPhone?.addEventListener('input', () => {
      leadPhone.value = formatPhoneInput(leadPhone.value);
      leadPhone.setCustomValidity('');
    });
    leadName?.addEventListener('input', () => leadName.setCustomValidity(''));
    leadForm?.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (!getTotal()) {
        showLeadSummary();
        setSelectionStatus('Adicione pelo menos uma peça antes de continuar.', 'error');
        return;
      }

      const phoneDigits = String(leadPhone?.value || '').replace(/\D/g, '');
      if (leadPhone && (phoneDigits.length < 10 || phoneDigits.length > 11)) {
        leadPhone.setCustomValidity('Informe um WhatsApp válido com DDD.');
      }
      if (!leadForm.checkValidity()) {
        leadForm.reportValidity();
        return;
      }

      if (leadSubmit) {
        leadSubmit.disabled = true;
        leadSubmit.textContent = 'Enviando…';
      }
      setSelectionStatus('Enviando sua seleção com segurança…');

      try {
        const leadPayload = buildLeadPayload();
        const whatsappUrl = buildWhatsAppUrl(leadPayload.name, selection);
        const response = await fetch('api/criar-lead.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify(leadPayload)
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.ok) {
          if (result.field === 'name') leadName?.focus();
          if (result.field === 'phone') leadPhone?.focus();
          if (result.field === 'consent') leadForm.elements.consent?.focus();
          throw new Error(result.message || 'Não foi possível enviar sua seleção agora.');
        }

        selection = {};
        saveSelection(selection);
        renderSelection();
        leadForm.reset();
        drawer?.classList.add('is-submitted');
        if (leadSummary) leadSummary.hidden = true;
        if (leadContact) leadContact.hidden = false;
        if (leadForm) leadForm.hidden = true;
        if (leadSuccess) leadSuccess.hidden = false;
        setSelectionStatus();
        leadSuccess?.querySelector('strong')?.focus?.();
        setTimeout(() => window.location.assign(whatsappUrl), reducedMotion ? 0 : 650);
      } catch (error) {
        setSelectionStatus(error instanceof Error ? error.message : 'Falha de conexão. Tente novamente.', 'error');
      } finally {
        if (leadSubmit) {
          leadSubmit.disabled = false;
          leadSubmit.textContent = 'Enviar seleção';
        }
      }
    });

    document.addEventListener('keydown', (event) => {
      if (configDrawer?.classList.contains('is-open')) {
        if (event.key === 'Escape') { event.preventDefault(); closeConfigurator(); return; }
        if (event.key === 'Tab') {
          const focusable = getConfigFocusable();
          if (!focusable.length) return;
          const first = focusable[0];
          const last = focusable[focusable.length - 1];
          if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
          else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
        return;
      }
      if (!drawer?.classList.contains('is-open')) return;
      if (event.key === 'Escape') {
        event.preventDefault();
        closeDrawer();
        return;
      }
      if (event.key !== 'Tab') return;
      const focusable = getDrawerFocusable();
      if (!focusable.length) return;
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    renderSelection();

    /* FAQ com fechamento e abertura sequenciais, como na Home. */
    const faqList = document.querySelector('.faq-list');
    const faqItems = faqList ? [...faqList.querySelectorAll('.faq-item')] : [];
    if (faqList && faqItems.length && !reducedMotion && Element.prototype.animate) {
      faqList.setAttribute('data-animated', '');
      faqItems.forEach((item) => item.removeAttribute('name'));
      let sequence = Promise.resolve();

      const animateItem = (item, expand) => new Promise((resolve) => {
        const summary = item.querySelector('.faq-question');
        const answer = item.querySelector('.faq-answer');
        if (!summary || !answer) { item.open = expand; resolve(); return; }
        const startHeight = item.offsetHeight;
        item.style.height = `${startHeight}px`;
        item.style.overflow = 'hidden';
        item.classList.add('is-animating');
        item.classList.toggle('is-closing', !expand);
        if (expand) item.open = true;
        const endHeight = expand ? item.scrollHeight : summary.offsetHeight;
        const easing = 'cubic-bezier(.16, 1, .3, 1)';
        const contentAnimation = answer.animate(
          expand
            ? [{ opacity: 0, transform: 'translateY(-8px)' }, { opacity: 1, transform: 'none' }]
            : [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(-6px)' }],
          { duration: expand ? 420 : 240, easing, fill: 'both' }
        );
        const heightAnimation = item.animate({ height: [`${startHeight}px`, `${endHeight}px`] }, { duration: expand ? 520 : 360, easing });
        let finished = false;
        const finish = () => {
          if (finished) return;
          finished = true;
          if (!expand) item.open = false;
          item.style.removeProperty('height');
          item.style.removeProperty('overflow');
          item.classList.remove('is-animating', 'is-closing');
          contentAnimation.cancel();
          resolve();
        };
        heightAnimation.addEventListener('finish', finish, { once: true });
        heightAnimation.addEventListener('cancel', finish, { once: true });
      });

      faqItems.forEach((item) => {
        const summary = item.querySelector('.faq-question');
        summary?.addEventListener('click', (event) => {
          event.preventDefault();
          const shouldOpen = !item.open;
          sequence = sequence.then(async () => {
            if (!shouldOpen) { await animateItem(item, false); return; }
            const currentlyOpen = faqItems.find((candidate) => candidate !== item && candidate.open);
            if (currentlyOpen) await animateItem(currentlyOpen, false);
            await animateItem(item, true);
          });
        });
      });
    }

    /* Abre e destaca o produto recebido da Home por query string. */
    const requestedId = new URLSearchParams(location.search).get('produto');
    const requestedCard = requestedId
      ? productCards.find((card) => card.dataset.productId === requestedId) || null
      : null;
    if (requestedCard) {
      const allControl = productsFilter?.querySelector('[data-category="todos"]');
      allControl?.click();
      let alreadyFocused = false;

      const focusRequestedProduct = () => {
        if (alreadyFocused) return;
        alreadyFocused = true;
        const request = { target: requestedCard, duration: 1.8, handled: false };
        dispatchEvent(new CustomEvent('encantos:scroll-to', { detail: request }));
        if (!request.handled) requestedCard.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'center' });
        requestedCard.classList.add('is-url-highlighted');
        setTimeout(() => requestedCard.classList.remove('is-url-highlighted'), reducedMotion ? 50 : 2100);
      };

      addEventListener('encantos:smoothscrollready', focusRequestedProduct, { once: true });
      setTimeout(focusRequestedProduct, 700);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onReady, { once: true });
  } else {
    onReady();
  }
})();
