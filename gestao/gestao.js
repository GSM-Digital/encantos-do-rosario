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

  const coverInput = document.querySelector('[data-cover-input]');
  const coverPreview = document.querySelector('[data-cover-preview]');
  coverInput?.addEventListener('change', () => {
    const file = coverInput.files?.[0];
    if (!file || !coverPreview) return;
    coverPreview.src = URL.createObjectURL(file);
    coverPreview.hidden = false;
    document.querySelector('[data-media-empty]')?.setAttribute('hidden', '');
  });

  const categories = JSON.parse(document.querySelector('#taxonomy-data')?.textContent || '[]');
  const currentSubcategory = JSON.parse(document.querySelector('#editing-subcategory')?.textContent || '""');
  const categorySelect = document.querySelector('[data-category-select]');
  const subcategorySelect = document.querySelector('[data-subcategory-select]');
  const newCategory = document.querySelector('[data-new-category]');
  const newSubcategory = document.querySelector('[data-new-subcategory]');
  const progress = document.querySelector('[data-progress]');
  const title = document.querySelector('[data-preview-title]');
  const updateSubcategories = () => {
    if (!subcategorySelect) return;
    const selected = categories.find((item) => item.id === categorySelect.value);
    subcategorySelect.replaceChildren(new Option('Sem subcategoria', ''));
    (selected?.subcategories || []).filter((item) => item.active || item.id === currentSubcategory).forEach((item) => subcategorySelect.add(new Option(item.name, item.id)));
    subcategorySelect.add(new Option('+ Criar subcategoria', '__new'));
    if (selected?.subcategories?.some((item) => item.id === currentSubcategory)) subcategorySelect.value = currentSubcategory;
  };
  categorySelect?.addEventListener('change', () => {
    newCategory.hidden = categorySelect.value !== '__new';
    newCategory.required = !newCategory.hidden;
    updateSubcategories();
    updateProgress();
  });
  subcategorySelect?.addEventListener('change', () => {
    newSubcategory.hidden = subcategorySelect.value !== '__new';
    newSubcategory.required = !newSubcategory.hidden;
    updateProgress();
  });
  const updateProgress = () => {
    if (!progress) return;
    const done = [Boolean(coverInput?.files?.length || (coverPreview?.src && !coverPreview.hidden)), Boolean(title?.value.trim()), Boolean(categorySelect?.value), Boolean(subcategorySelect?.value || newSubcategory?.value.trim())].filter(Boolean).length;
    progress.textContent = `${done} de 4 informações da peça preenchidas. ${done === 4 ? 'Pronta para salvar como rascunho.' : 'Continue no seu ritmo.'}`;
    const liveTitle = document.querySelector('[data-live-title]');
    const liveCategory = document.querySelector('[data-live-category]');
    if (liveTitle) liveTitle.textContent = title?.value.trim() || 'Nome da peça';
    if (liveCategory) liveCategory.textContent = categorySelect?.selectedOptions?.[0]?.textContent || 'Categoria';
  };
  [coverInput, title, newCategory, newSubcategory].forEach((element) => element?.addEventListener('input', updateProgress));
  updateSubcategories();
  updateProgress();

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
    if (form.elements.bulk_mode.value === 'delete' && !confirm(`Excluir ${ids.length} produto(s)? Os arquivos de fotos serão preservados.`)) event.preventDefault();
  });

  document.querySelectorAll('[data-confirm-archive]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!confirm('Deseja alterar a visibilidade deste produto?')) event.preventDefault();
    });
  });
})();
