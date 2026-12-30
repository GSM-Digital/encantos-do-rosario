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
  const maxPhotos = Number(editorForm?.dataset.maxPhotos || 5);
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
  const allowedType = (file) => ['image/jpeg', 'image/png', 'image/webp'].includes(file?.type);

  const photoGrid = document.querySelector('[data-photo-grid]');
  const photoPicker = document.querySelector('[data-photo-picker]');
  const photoFields = document.querySelector('[data-photo-fields]');
  const existingPhotos = JSON.parse(document.querySelector('#editing-photos')?.textContent || '[]');
  const photos = existingPhotos.filter(Boolean).map((path) => ({
    kind: 'existing',
    path,
    preview: `../${path}`,
  }));

  const revokePreview = (photo) => {
    if (photo?.kind === 'new' && photo.preview) URL.revokeObjectURL(photo.preview);
  };

  const renderPhotoFields = () => {
    if (!photoFields) return;
    photoFields.replaceChildren();
    const transfer = new DataTransfer();
    photos.forEach((photo) => {
      const order = document.createElement('input');
      order.type = 'hidden';
      order.name = 'photo_order[]';
      order.value = photo.kind === 'new' ? '__new__' : photo.path;
      photoFields.append(order);
      if (photo.kind === 'new' && photo.file) transfer.items.add(photo.file);
    });
    const files = document.createElement('input');
    files.type = 'file';
    files.name = 'photos_new[]';
    files.multiple = true;
    files.hidden = true;
    files.files = transfer.files;
    photoFields.append(files);
  };

  const renderPhotoGrid = () => {
    if (!photoGrid) return;
    photoGrid.replaceChildren();
    photos.forEach((photo, index) => {
      const slot = document.createElement('article');
      slot.className = 'photo-slot is-filled';
      slot.dataset.photoIndex = String(index);

      const img = document.createElement('img');
      img.src = photo.preview;
      img.alt = index === 0 ? 'Foto de capa' : `Foto ${index + 1}`;
      slot.append(img);

      if (index === 0) {
        const badge = document.createElement('span');
        badge.className = 'photo-cover-badge';
        badge.textContent = 'Capa';
        slot.append(badge);
      }

      const remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'photo-remove';
      remove.setAttribute('aria-label', `Remover foto ${index + 1}`);
      remove.textContent = '×';
      remove.addEventListener('click', () => {
        revokePreview(photos[index]);
        photos.splice(index, 1);
        hideFormError();
        renderPhotoGrid();
        updateProgress();
      });
      slot.append(remove);

      const tools = document.createElement('div');
      tools.className = 'photo-tools';
      if (index > 0) {
        const cover = document.createElement('button');
        cover.type = 'button';
        cover.className = 'photo-tool';
        cover.textContent = 'Capa';
        cover.setAttribute('aria-label', `Usar foto ${index + 1} como capa`);
        cover.addEventListener('click', () => {
          const [moved] = photos.splice(index, 1);
          photos.unshift(moved);
          renderPhotoGrid();
        });
        tools.append(cover);
      }
      if (index > 0) {
        const left = document.createElement('button');
        left.type = 'button';
        left.className = 'photo-tool';
        left.textContent = '←';
        left.setAttribute('aria-label', `Mover foto ${index + 1} para a esquerda`);
        left.addEventListener('click', () => {
          [photos[index - 1], photos[index]] = [photos[index], photos[index - 1]];
          renderPhotoGrid();
        });
        tools.append(left);
      }
      if (index < photos.length - 1) {
        const right = document.createElement('button');
        right.type = 'button';
        right.className = 'photo-tool';
        right.textContent = '→';
        right.setAttribute('aria-label', `Mover foto ${index + 1} para a direita`);
        right.addEventListener('click', () => {
          [photos[index + 1], photos[index]] = [photos[index], photos[index + 1]];
          renderPhotoGrid();
        });
        tools.append(right);
      }
      slot.append(tools);
      photoGrid.append(slot);
    });

    if (photos.length < maxPhotos) {
      const add = document.createElement('button');
      add.type = 'button';
      add.className = 'photo-slot photo-add';
      add.dataset.photoAdd = '';
      add.setAttribute('aria-label', photos.length ? 'Adicionar mais fotos' : 'Adicionar foto da peça');
      add.innerHTML = '<span aria-hidden="true">+</span><small>Adicionar</small>';
      add.addEventListener('click', () => photoPicker?.click());
      photoGrid.append(add);
    }
    renderPhotoFields();
  };

  const addSelectedFiles = (fileList) => {
    const incoming = [...(fileList || [])];
    if (!incoming.length) return;
    const room = maxPhotos - photos.length;
    if (room <= 0) {
      showFormError('Cada peça pode ter no máximo 5 fotos.');
      return;
    }
    const accepted = [];
    for (const file of incoming) {
      if (!allowedType(file)) {
        showFormError('Cada foto precisa ser JPG, PNG ou WebP.');
        return;
      }
      if (fileTooBig(file)) {
        showFormError(`Cada foto deve ter no máximo ${uploadLimitLabel}.`);
        return;
      }
      accepted.push(file);
    }
    if (accepted.length > room) {
      showFormError(`Cada peça pode ter no máximo 5 fotos. Você ainda pode adicionar ${room}.`);
    } else {
      hideFormError();
    }
    accepted.slice(0, room).forEach((file) => {
      photos.push({ kind: 'new', file, preview: URL.createObjectURL(file) });
    });
    renderPhotoGrid();
    updateProgress();
  };

  photoPicker?.addEventListener('change', () => {
    addSelectedFiles(photoPicker.files);
    photoPicker.value = '';
  });
  if (photoGrid) renderPhotoGrid();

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
  const extraCategoryLabels = [...document.querySelectorAll('[data-extra-category]')];
  const syncCategoryFields = () => {
    if (!categorySelect || !newCategory) return;
    newCategory.hidden = categorySelect.value !== '__new';
    newCategory.required = !newCategory.hidden;
  };
  const syncExtraCategories = () => {
    extraCategoryLabels.forEach((label) => {
      const input = label.querySelector('input');
      const isPrimary = label.dataset.extraCategory === categorySelect?.value;
      label.hidden = isPrimary;
      if (input) {
        input.disabled = isPrimary;
        if (isPrimary) input.checked = false;
      }
    });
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
    syncExtraCategories();
    updateProgress();
  });
  subcategorySelect?.addEventListener('change', () => {
    syncSubcategoryFields();
    updateProgress();
  });
  const updateProgress = () => {
    if (!progress) return;
    const hasPhoto = photos.length > 0;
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
  [title, newCategory, newSubcategory].forEach((element) => element?.addEventListener('input', updateProgress));
  syncCategoryFields();
  updateSubcategories();
  syncExtraCategories();
  updateProgress();

  editorForm?.addEventListener('submit', (event) => {
    applyPriceMask(true);
    renderPhotoFields();
    if (!photos.length) {
      event.preventDefault();
      showFormError('Adicione pelo menos uma foto da peça.');
      return;
    }
    if (photos.length > maxPhotos) {
      event.preventDefault();
      showFormError('Cada peça pode ter no máximo 5 fotos.');
      return;
    }
    const oversized = photos.find((photo) => photo.kind === 'new' && fileTooBig(photo.file));
    if (oversized) {
      event.preventDefault();
      showFormError(`Cada foto deve ter no máximo ${uploadLimitLabel}.`);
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
        const attached = (row.dataset.categories || row.dataset.category || '').split(',').filter(Boolean);
        const categoryMatch = category === 'todos' || attached.includes(category);
        row.hidden = !categoryMatch || Boolean(subcategory && row.dataset.subcategory !== subcategory);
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

  const personalizationForm = document.querySelector('.personalization-form');
  if (personalizationForm) {
    const csrf = personalizationForm.querySelector('input[name="csrf"]')?.value || '';
    const status = document.querySelector('[data-personalization-status]');
    let armed = null;
    let resetTimer = null;
    let deleting = false;

    const resetConfirmation = () => {
      clearTimeout(resetTimer);
      resetTimer = null;
      if (armed) {
        armed.classList.remove('is-confirming');
        armed.querySelector('.personalization-delete-text').textContent = 'Remover';
        armed.setAttribute('aria-label', 'Remover ' + armed.dataset.itemName);
        armed = null;
      }
    };

    document.addEventListener('click', (event) => {
      if (armed && !armed.contains(event.target)) resetConfirmation();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') resetConfirmation();
    });
    document.addEventListener('focusin', (event) => {
      if (armed && event.target !== armed && !armed.contains(event.target)) resetConfirmation();
    });

    personalizationForm.addEventListener('submit', (event) => {
      if (deleting) {
        event.preventDefault();
        if (status) status.textContent = 'Aguarde a exclusão terminar para salvar.';
      }
    });

    personalizationForm.querySelectorAll('[data-delete-personalization]').forEach((button) => {
      button.addEventListener('click', async (event) => {
        if (deleting || event.detail > 1) return;
        const row = button.closest('.personalization-item');
        const text = button.querySelector('.personalization-delete-text');
        if (armed !== button) {
          resetConfirmation();
          armed = button;
          button.classList.add('is-confirming');
          text.textContent = 'Confirmar';
          button.setAttribute('aria-label', 'Confirmar exclusão de ' + button.dataset.itemName);
          resetTimer = setTimeout(resetConfirmation, 4000);
          return;
        }

        resetConfirmation();
        row.querySelector('.personalization-delete-error')?.remove();
        deleting = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        text.textContent = 'Excluindo…';
        const allButtons = [...personalizationForm.querySelectorAll('[data-delete-personalization]')];
        allButtons.forEach((other) => { other.disabled = true; });

        try {
          const response = await fetch('./?aba=personalizacoes', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
              'Accept': 'application/json'
            },
            body: new URLSearchParams({
              action: 'delete_personalization',
              csrf,
              group: button.dataset.group,
              item: button.dataset.item,
              confirm: '1'
            })
          });
          let result = null;
          try { result = await response.json(); } catch (_) { /* sessão ou resposta inválida */ }
          if (!response.ok || !result || result.ok !== true) {
            throw new Error((result && result.error) || 'Não foi possível excluir esta opção. Tente novamente.');
          }
          const next = row.nextElementSibling?.querySelector('[data-delete-personalization]')
            || row.parentElement?.querySelector('input[name^="new_item_name"]');
          row.remove();
          if (status) {
            status.className = 'notice notice-success';
            status.hidden = false;
            status.textContent = 'Opção «' + button.dataset.itemName + '» excluída.';
          }
          allButtons.forEach((other) => { other.disabled = false; });
          next?.focus({ preventScroll: true });
        } catch (error) {
          const message = document.createElement('p');
          message.className = 'personalization-delete-error';
          message.setAttribute('role', 'alert');
          message.textContent = error instanceof TypeError
            ? 'Não foi possível excluir esta opção. Verifique sua conexão e tente novamente.'
            : error.message;
          row.append(message);
          button.disabled = false;
          button.removeAttribute('aria-busy');
          text.textContent = 'Remover';
        } finally {
          deleting = false;
          allButtons.forEach((other) => { other.disabled = false; });
        }
      });
    });
  }

  // Mantém a cor de Ocultar/Publicar de acordo com o texto atual do botão.
  document.querySelectorAll('.row-actions form[data-confirm-archive] .text-action').forEach((button) => {
    const syncColor = () => button.classList.toggle('text-action-hide', button.textContent.trim() === 'Ocultar');
    syncColor();
    new MutationObserver(syncColor).observe(button, { childList: true, characterData: true, subtree: true });
  });

})();
