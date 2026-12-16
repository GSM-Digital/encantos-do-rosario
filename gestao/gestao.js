(() => {
  'use strict';
  const password = document.querySelector('[data-password]');
  const toggle = document.querySelector('[data-password-toggle]');
  toggle?.addEventListener('click', () => {
    const visible = password?.type === 'text';
    if (password) password.type = visible ? 'password' : 'text';
    toggle.setAttribute('aria-pressed', String(!visible));
    toggle.setAttribute('aria-label', visible ? 'Mostrar senha' : 'Ocultar senha');
  });

  const editorForm = document.querySelector('[data-editor-form]');
  const uploadLimit = Number(editorForm?.dataset.uploadLimit || 0);
  const uploadLimitLabel = editorForm?.dataset.uploadLimitLabel || '';
  const formError = document.querySelector('[data-form-error]');
  const showFormError = (message) => {
    if (!formError) return;
    formError.className = 'notice notice-error';
    formError.hidden = false;
    formError.setAttribute('role', 'alert');
    formError.textContent = message;
    formError.scrollIntoView({ block: 'nearest' });
  };
  const hideFormError = () => {
    if (!formError) return;
    formError.hidden = true;
    formError.textContent = '';
    formError.removeAttribute('role');
    formError.className = '';
  };
  const fileTooBig = (file) => uploadLimit > 0 && file && file.size > uploadLimit;

  const coverInput = document.querySelector('[data-cover-input]');
  const coverPreview = document.querySelector('[data-cover-preview]');
  const galleryInput = document.querySelector('[data-gallery-input]');
  coverInput?.addEventListener('change', () => {
    const file = coverInput.files?.[0];
    if (file && fileTooBig(file)) {
      coverInput.value = '';
      showFormError(`A imagem principal deve ter no máximo ${uploadLimitLabel}.`);
      return;
    }
    hideFormError();
    if (!file || !coverPreview) return;
    coverPreview.src = URL.createObjectURL(file);
    coverPreview.hidden = false;
    document.querySelector('[data-media-empty]')?.setAttribute('hidden', '');
  });
  galleryInput?.addEventListener('change', () => {
    const oversized = [...(galleryInput.files || [])].some((file) => fileTooBig(file));
    if (oversized) {
      galleryInput.value = '';
      showFormError(`A imagem da galeria deve ter no máximo ${uploadLimitLabel}.`);
    }
  });

  const formatPrice = (value, padCents) => {
    let raw = String(value || '').replace(/[^\d,.]/g, '');
    if (!raw) return '';
    const lastDot = raw.lastIndexOf('.');
    const lastComma = raw.lastIndexOf(',');
    if (lastComma === -1 && lastDot !== -1 && raw.indexOf('.') === lastDot && raw.length - lastDot - 1 <= 2) {
      raw = `${raw.slice(0, lastDot)},${raw.slice(lastDot + 1)}`;
    }
    const commaAt = raw.indexOf(',');
    let whole = (commaAt === -1 ? raw : raw.slice(0, commaAt)).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    let cents = commaAt === -1 ? '' : raw.slice(commaAt + 1).replace(/\D/g, '').slice(0, 2);
    if (whole.length > 5) whole = whole.slice(0, 5);
    if (whole === '' && commaAt === -1) return '';
    if (whole === '') whole = '0';
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    if (commaAt !== -1) {
      if (padCents) cents = cents.padEnd(2, '0');
      return `R$ ${grouped},${cents}`;
    }
    return padCents ? `R$ ${grouped},00` : `R$ ${grouped}`;
  };
  const priceInput = document.querySelector('[data-price-input]');
  const applyPriceMask = (padCents) => {
    if (!priceInput) return;
    const next = formatPrice(priceInput.value, padCents);
    if (priceInput.value !== next) {
      priceInput.value = next;
      const end = next.length;
      priceInput.setSelectionRange?.(end, end);
    }
  };
  priceInput?.addEventListener('input', () => applyPriceMask(false));
  priceInput?.addEventListener('blur', () => applyPriceMask(true));
  if (priceInput?.value) applyPriceMask(true);

  const categories = JSON.parse(document.querySelector('#taxonomy-data')?.textContent || '[]');
  const currentSubcategory = JSON.parse(document.querySelector('#editing-subcategory')?.textContent || '""');
  const categorySelect = document.querySelector('[data-category-select]');
  const subcategorySelect = document.querySelector('[data-subcategory-select]');
  const newCategory = document.querySelector('[data-new-category]');
  const newSubcategory = document.querySelector('[data-new-subcategory]');
  const progress = document.querySelector('[data-progress]');
  const title = document.querySelector('[data-preview-title]');
  const syncCategoryFields = () => {
    if (!categorySelect || !newCategory) return;
    newCategory.hidden = categorySelect.value !== '__new';
    newCategory.required = !newCategory.hidden;
  };
  const syncSubcategoryFields = () => {
    if (!subcategorySelect || !newSubcategory) return;
    newSubcategory.hidden = subcategorySelect.value !== '__new';
    newSubcategory.required = !newSubcategory.hidden;
  };
  const updateSubcategories = () => {
    if (!subcategorySelect) return;
    const selected = categories.find((item) => item.id === categorySelect.value);
    subcategorySelect.replaceChildren(new Option('Sem subcategoria', ''));
    (selected?.subcategories || []).filter((item) => item.active || item.id === currentSubcategory).forEach((item) => subcategorySelect.add(new Option(item.name, item.id)));
    subcategorySelect.add(new Option('+ Criar subcategoria', '__new'));
    if (currentSubcategory === '__new') subcategorySelect.value = '__new';
    else if (selected?.subcategories?.some((item) => item.id === currentSubcategory)) subcategorySelect.value = currentSubcategory;
    syncSubcategoryFields();
  };
  categorySelect?.addEventListener('change', () => {
    syncCategoryFields();
    updateSubcategories();
    updateProgress();
  });
  subcategorySelect?.addEventListener('change', () => {
    syncSubcategoryFields();
    updateProgress();
  });
  const updateProgress = () => {
    if (!progress) return;
    const hasPhoto = Boolean(coverInput?.files?.length || (coverPreview?.getAttribute('src') && !coverPreview.hidden));
    const done = [hasPhoto, Boolean(title?.value.trim()), Boolean(categorySelect?.value)].filter(Boolean).length;
    progress.textContent = done === 3
      ? 'Nome, categoria e foto preenchidos. A subcategoria é opcional. Você já pode salvar o rascunho.'
      : `${done} de 3 informações principais preenchidas. A subcategoria é opcional.`;
    const liveTitle = document.querySelector('[data-live-title]');
    const liveCategory = document.querySelector('[data-live-category]');
    if (liveTitle) liveTitle.textContent = title?.value.trim() || 'Nome da peça';
    if (liveCategory) {
      const selectedText = categorySelect?.selectedOptions?.[0]?.textContent || 'Categoria';
      liveCategory.textContent = categorySelect?.value === '__new' && newCategory?.value.trim()
        ? newCategory.value.trim()
        : selectedText;
    }
  };
  [coverInput, title, newCategory, newSubcategory].forEach((element) => element?.addEventListener('input', updateProgress));
  syncCategoryFields();
  updateSubcategories();
  updateProgress();

  editorForm?.addEventListener('submit', (event) => {
    applyPriceMask(true);
    const cover = coverInput?.files?.[0];
    if (cover && fileTooBig(cover)) {
      event.preventDefault();
      showFormError(`A imagem principal deve ter no máximo ${uploadLimitLabel}.`);
      return;
    }
    const galleryFile = [...(galleryInput?.files || [])].find((file) => fileTooBig(file));
    if (galleryFile) {
      event.preventDefault();
      showFormError(`A imagem da galeria deve ter no máximo ${uploadLimitLabel}.`);
    }
  });

  document.querySelectorAll('[data-admin-filter]').forEach((button) => {
    button.addEventListener('click', () => {
      const category = button.dataset.adminFilter;
      const subcategory = button.dataset.adminSubcategory || '';
      document.querySelectorAll('[data-admin-filter]').forEach((item) => {
        item.setAttribute('aria-pressed', String(item === button));
        if (item.dataset.adminSubcategory) item.hidden = item.dataset.adminFilter !== category;
      });
      document.querySelectorAll('[data-admin-product]').forEach((row) => {
        row.hidden = (category !== 'todos' && row.dataset.category !== category) || Boolean(subcategory && row.dataset.subcategory !== subcategory);
      });
    });
  });

  document.querySelector('[data-bulk-form]')?.addEventListener('submit', (event) => {
    const form = event.currentTarget;
    const ids = document.querySelectorAll('input[name="ids[]"]:checked');
    if (!ids.length) { event.preventDefault(); alert('Selecione pelo menos um produto.'); return; }
    if (form.elements.bulk_mode.value === 'category' && !form.elements.bulk_category.value) { event.preventDefault(); alert('Escolha a nova categoria.'); return; }
    if (form.elements.bulk_mode.value === 'delete' && !confirm(`Excluir ${ids.length} produto(s)? As fotos enviadas pelo painel também serão apagadas.`)) event.preventDefault();
  });

  document.querySelectorAll('[data-confirm-archive]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!confirm('Deseja alterar a visibilidade deste produto?')) event.preventDefault();
    });
  });
})();
