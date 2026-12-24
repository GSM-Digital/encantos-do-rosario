(() => {
  'use strict';

  const WHATSAPP_NUMBER = '5562981112376';
  const formatCurrency = (value) => new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"]/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'
  })[character]);
  const params = new URLSearchParams(location.search);
  const productId = params.get('id') || params.get('slug') || '';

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

  const groupById = (groups, id) => (groups || []).find((group) => group.id === id);
  const activeItems = (group) => (group?.items || []).filter((item) => item.active !== false);
  const itemPrice = (item, letters = 0, quantity = 1) => {
    if (!item) return 0;
    if (item.pricing === 'included') return 0;
    if (item.pricing === 'per_letter') return letters ? Math.max(Number(item.minimum || 0), letters * Number(item.price || 0)) : 0;
    if (item.pricing === 'quantity') return Math.max(0, quantity) * Number(item.price || 0);
    return Number(item.price || 0);
  };
  const priceLabel = (item) => {
    if (!item || item.pricing === 'included' || Number(item.price || 0) <= 0) return 'Incluso';
    if (item.pricing === 'per_letter') return `+ ${formatCurrency(item.price)}/letra · mín. ${formatCurrency(item.minimum || 0)}`;
    return `+ ${formatCurrency(item.price)}`;
  };

  const showPhoto = (root, index) => {
    const images = [...root.querySelectorAll('[data-gallery-image]')];
    if (!images.length) return;
    const next = (index + images.length) % images.length;
    images.forEach((image, imageIndex) => image.classList.toggle('is-active', imageIndex === next));
    root.querySelectorAll('[data-gallery-thumb]').forEach((thumb) => {
      thumb.setAttribute('aria-current', String(Number(thumb.dataset.galleryThumb) === next));
    });
    root.dataset.galleryIndex = String(next);
  };

  const bindGallery = (root) => {
    root.querySelectorAll('[data-gallery-thumb]').forEach((thumb) => {
      thumb.addEventListener('click', () => showPhoto(root, Number(thumb.dataset.galleryThumb)));
    });
  };

  const renderGallery = (product) => {
    const photos = photosOf(product);
    const stage = photos.map((src, index) => (
      `<img data-gallery-image class="${index === 0 ? 'is-active' : ''}" src="${escapeHtml(src)}" alt="${escapeHtml(product.alt || product.title)}">`
    )).join('');
    const thumbs = photos.length > 1
      ? `<div class="product-gallery-thumbs">${photos.map((src, index) => (
        `<button class="product-gallery-thumb" type="button" data-gallery-thumb="${index}" aria-label="Ver foto ${index + 1}" aria-current="${index === 0 ? 'true' : 'false'}"><img src="${escapeHtml(src)}" alt=""></button>`
      )).join('')}</div>`
      : '';
    return `<div class="product-gallery" data-product-gallery data-gallery-index="0"><div class="product-gallery-stage">${stage}</div>${thumbs}</div>`;
  };

  const choiceMarkup = (group, name) => {
    const items = activeItems(group);
    const selected = items.find((item) => item.default) || items[0];
    return `<fieldset class="config-fieldset"><legend class="config-legend">${escapeHtml(group.name)}</legend><div class="config-options${items.length > 2 ? ' config-options--three' : ''}">${items.map((item) => `
      <label class="config-choice"><input type="radio" name="${escapeHtml(name)}" value="${escapeHtml(item.id)}" ${item.id === selected?.id ? 'checked' : ''}><span>${escapeHtml(item.name)}<small>${priceLabel(item)}</small></span></label>`).join('')}</div></fieldset>`;
  };

  const renderConfig = (groups) => {
    const line = groupById(groups, 'line');
    const assembly = groupById(groups, 'assembly');
    const metal = groupById(groups, 'metal');
    const nameType = groupById(groups, 'nameType');
    const extras = groupById(groups, 'extras');
    const pendants = groupById(groups, 'pendants');
    const pendant = activeItems(pendants)[0];
    return `
      ${line ? choiceMarkup(line, 'line') : ''}
      ${assembly ? choiceMarkup(assembly, 'assembly') : ''}
      ${metal ? choiceMarkup(metal, 'metal') : ''}
      ${nameType ? `${choiceMarkup(nameType, 'nameType')}
        <div class="config-name-wrap" data-name-wrap hidden>
          <label for="product-name">Nome a personalizar</label>
          <input class="config-input" id="product-name" name="personalizedName" maxlength="20" placeholder="Ex.: ANGELA" data-product-name>
        </div>` : ''}
      <fieldset class="config-fieldset"><legend class="config-legend">${escapeHtml(extras?.name || 'Adicionais')}</legend>
        ${activeItems(extras).map((item) => `<label class="config-check"><input type="checkbox" name="${escapeHtml(item.id)}" value="1"><span>${escapeHtml(item.name)}</span><strong>${priceLabel(item)}</strong></label>`).join('')}
        ${pendant ? `<div class="config-check"><span aria-hidden="true">+</span><span>${escapeHtml(pendant.name)} · ${priceLabel(pendant)}</span><div class="config-stepper"><button type="button" data-pendant-decrease>−</button><output data-pendant-count>0</output><button type="button" data-pendant-increase>+</button></div></div>` : ''}
      </fieldset>`;
  };

  const readConfig = (form, groups) => {
    const data = new FormData(form);
    const name = String(data.get('personalizedName') || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 20);
    const extras = {};
    activeItems(groupById(groups, 'extras')).forEach((item) => { extras[item.id] = data.has(item.id); });
    return {
      line: data.get('line'),
      assembly: data.get('assembly'),
      metal: data.get('metal'),
      nameType: data.get('nameType') || 'nenhum',
      personalizedName: name,
      extras,
      pendants: Number(form.dataset.pendants || 0)
    };
  };

  const calculate = (product, groups, config) => {
    const letters = config.personalizedName.length;
    let total = Number(product.base_price || 0);
    const lines = [[product.title, Number(product.base_price || 0)]];
    const addChoice = (groupId, value) => {
      const item = activeItems(groupById(groups, groupId)).find((entry) => entry.id === value);
      const price = itemPrice(item);
      total += price;
      if (item) lines.push([item.name, price]);
    };
    addChoice('line', config.line);
    addChoice('assembly', config.assembly);
    addChoice('metal', config.metal);
    const nameItem = activeItems(groupById(groups, 'nameType')).find((entry) => entry.id === config.nameType);
    if (nameItem && config.nameType !== 'nenhum' && letters) {
      const price = itemPrice(nameItem, letters);
      total += price;
      lines.push([`${nameItem.name}: ${config.personalizedName}`, price]);
    }
    Object.entries(config.extras).forEach(([id, enabled]) => {
      if (!enabled) return;
      const item = activeItems(groupById(groups, 'extras')).find((entry) => entry.id === id);
      const price = itemPrice(item);
      total += price;
      if (item) lines.push([item.name, price]);
    });
    const pendant = activeItems(groupById(groups, 'pendants'))[0];
    if (pendant && config.pendants) {
      const price = itemPrice(pendant, 0, config.pendants);
      total += price;
      lines.push([`${config.pendants} ${pendant.name}`, price]);
    }
    return { total, lines };
  };

  const describe = (groups, config) => {
    const names = [];
    ['line', 'assembly', 'metal'].forEach((groupId) => {
      const item = activeItems(groupById(groups, groupId)).find((entry) => entry.id === config[groupId]);
      if (item) names.push(item.name);
    });
    const nameItem = activeItems(groupById(groups, 'nameType')).find((entry) => entry.id === config.nameType);
    if (nameItem && config.nameType !== 'nenhum' && config.personalizedName) names.push(`${nameItem.name}: ${config.personalizedName}`);
    Object.entries(config.extras).forEach(([id, enabled]) => {
      if (!enabled) return;
      const item = activeItems(groupById(groups, 'extras')).find((entry) => entry.id === id);
      if (item) names.push(item.name);
    });
    const pendant = activeItems(groupById(groups, 'pendants'))[0];
    if (pendant && config.pendants) names.push(`${config.pendants} ${pendant.name}`);
    return names.join(' · ');
  };

  const whatsappUrl = (product, groups, config, total) => {
    const text = [
      'Olá, Aline! Tudo bem?',
      '',
      `Quero pedir esta peça: ${product.title}`,
      `Personalização: ${describe(groups, config)}`,
      `Valor estimado: ${formatCurrency(total)}`,
      '',
      'Você pode confirmar a disponibilidade e os próximos passos?'
    ].join('\n');
    return `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(text)}`;
  };

  const start = async () => {
    const root = document.querySelector('[data-product-root]');
    if (!root) return;
    try {
      const [catalogResponse, personalizationResponse] = await Promise.all([
        fetch(`api/produtos.php?v=${Date.now()}`, { cache: 'no-store', headers: { Accept: 'application/json' } }),
        fetch(`api/personalizacoes.php?v=${Date.now()}`, { cache: 'no-store', headers: { Accept: 'application/json' } })
      ]);
      const catalog = await catalogResponse.json();
      const personalizations = await personalizationResponse.json();
      const product = (catalog.products || []).find((item) => item.id === productId);
      if (!product) {
        root.innerHTML = '<div class="product-empty"><strong>Peça não encontrada.</strong><p><a href="catalogo.html">Voltar para o catálogo</a></p></div>';
        return;
      }
      const groups = personalizations.groups || catalog.personalizations?.groups || [];
      document.title = `${product.title} — Encantos do Rosário`;
      root.innerHTML = `
        <a class="product-back" href="catalogo.html">← Voltar para o catálogo</a>
        <div class="product-layout">
          ${renderGallery(product)}
          <section class="product-panel">
            <p class="product-kicker">${escapeHtml(product.category_label || product.category)}</p>
            <h1 class="product-title">${escapeHtml(product.title)}</h1>
            <p class="product-price">A partir de ${formatCurrency(Number(product.base_price || 0))}</p>
            <p class="product-description">${escapeHtml(product.description)}</p>
          </section>
          <section class="product-config">
            <h2>Personalizar e calcular</h2>
            <form data-product-form data-pendants="0">${renderConfig(groups)}</form>
            <div class="product-total"><span>Valor estimado</span><strong data-product-total>${formatCurrency(Number(product.base_price || 0))}</strong></div>
            <a class="product-whatsapp" data-product-whatsapp href="#" target="_blank" rel="noopener noreferrer">Pedir no WhatsApp</a>
          </section>
        </div>`;
      const gallery = root.querySelector('[data-product-gallery]');
      const form = root.querySelector('[data-product-form]');
      bindGallery(gallery);
      const refresh = () => {
        const nameWrap = form.querySelector('[data-name-wrap]');
        const nameType = form.querySelector('input[name="nameType"]:checked')?.value || 'nenhum';
        if (nameWrap) nameWrap.hidden = nameType === 'nenhum';
        const config = readConfig(form, groups);
        const result = calculate(product, groups, config);
        root.querySelector('[data-product-total]').textContent = formatCurrency(result.total);
        root.querySelector('[data-product-whatsapp]').href = whatsappUrl(product, groups, config, result.total);
        const count = form.querySelector('[data-pendant-count]');
        if (count) count.textContent = String(config.pendants);
      };
      form.addEventListener('input', refresh);
      form.addEventListener('change', refresh);
      form.querySelector('[data-pendant-decrease]')?.addEventListener('click', () => {
        form.dataset.pendants = String(Math.max(0, Number(form.dataset.pendants || 0) - 1));
        refresh();
      });
      form.querySelector('[data-pendant-increase]')?.addEventListener('click', () => {
        const max = activeItems(groupById(groups, 'pendants'))[0]?.max || 20;
        form.dataset.pendants = String(Math.min(max, Number(form.dataset.pendants || 0) + 1));
        refresh();
      });
      refresh();
    } catch (_) {
      root.innerHTML = '<div class="product-empty"><strong>Não foi possível carregar esta peça agora.</strong><p><a href="catalogo.html">Voltar para o catálogo</a></p></div>';
    }
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
