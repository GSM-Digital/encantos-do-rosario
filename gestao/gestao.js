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

  document.querySelectorAll('[data-confirm-archive]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!confirm('Deseja alterar a visibilidade deste produto?')) event.preventDefault();
    });
  });
})();
