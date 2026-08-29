(() => {
  'use strict';

  const STORAGE_KEY = 'encantos_cookie_consent_v1';
  const COOKIE_KEY = 'encantos_cookie_consent';
  const VERSION = 1;
  const CONSENT_LIFETIME = 365 * 24 * 60 * 60 * 1000;
  const LEGAL_URL = 'privacidade-e-termos.html#cookies';

  let currentConsent = null;
  let clarityLoaded = false;
  let settingsTrigger = null;

  const safeJsonParse = (value) => {
    try { return JSON.parse(value); } catch (_) { return null; }
  };

  const readCookie = () => {
    const prefix = `${COOKIE_KEY}=`;
    const entry = document.cookie.split('; ').find((item) => item.startsWith(prefix));
    return entry ? decodeURIComponent(entry.slice(prefix.length)) : '';
  };

  const readConsent = () => {
    let stored = '';
    try { stored = localStorage.getItem(STORAGE_KEY) || ''; } catch (_) {}
    if (!stored) stored = readCookie();

    const consent = safeJsonParse(stored);
    if (
      !consent ||
      consent.version !== VERSION ||
      typeof consent.analytics !== 'boolean' ||
      !Number.isFinite(consent.expiresAt) ||
      consent.expiresAt <= Date.now()
    ) return null;

    return consent;
  };

  const writeConsent = (analytics) => {
    const consent = {
      version: VERSION,
      necessary: true,
      analytics: Boolean(analytics),
      updatedAt: new Date().toISOString(),
      expiresAt: Date.now() + CONSENT_LIFETIME
    };
    const serialized = JSON.stringify(consent);

    try {
      localStorage.setItem(STORAGE_KEY, serialized);
    } catch (_) {
      const secure = location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = `${COOKIE_KEY}=${encodeURIComponent(serialized)}; Max-Age=${CONSENT_LIFETIME / 1000}; Path=/; SameSite=Lax${secure}`;
    }

    return consent;
  };

  const getClarityProjectId = () => (
    document.querySelector('meta[name="ms-clarity-project-id"]')?.content.trim() || ''
  );

  const loadClarity = () => {
    const projectId = getClarityProjectId();
    if (!projectId || clarityLoaded || document.querySelector('[data-clarity-runtime]')) return;

    clarityLoaded = true;
    window.clarity = window.clarity || function clarityQueue() {
      (window.clarity.q = window.clarity.q || []).push(arguments);
    };

    const script = document.createElement('script');
    script.async = true;
    script.dataset.clarityRuntime = '';
    script.referrerPolicy = 'strict-origin-when-cross-origin';
    script.src = `https://www.clarity.ms/tag/${encodeURIComponent(projectId)}`;
    document.head.append(script);
  };

  const createBanner = () => {
    const banner = document.createElement('section');
    banner.className = 'cookie-consent';
    banner.hidden = true;
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-modal', 'false');
    banner.setAttribute('aria-labelledby', 'cookie-consent-title');
    banner.setAttribute('aria-describedby', 'cookie-consent-description');
    banner.innerHTML = `
      <div class="cookie-consent__shell">
        <div class="cookie-consent__intro">
          <p class="cookie-consent__kicker">Sua privacidade</p>
          <h2 class="cookie-consent__title" id="cookie-consent-title">Cookies com transparência.</h2>
          <p class="cookie-consent__description" id="cookie-consent-description">
            Usamos armazenamento necessário para lembrar sua escolha. Com sua autorização,
            também usamos o Microsoft Clarity para entender a navegação e melhorar o site.
            <a href="${LEGAL_URL}">Política de Privacidade e Termos de Uso</a>.
          </p>
        </div>

        <div class="cookie-consent__preferences" data-cookie-preferences>
          <div class="cookie-consent__preferences-inner">
            <div class="cookie-consent__categories">
              <div class="cookie-category">
                <div class="cookie-category__copy">
                  <strong>Necessários</strong>
                  <span>Guardam sua escolha de privacidade e mantêm recursos essenciais.</span>
                </div>
                <span class="cookie-category__status">Sempre ativos</span>
              </div>

              <div class="cookie-category">
                <div class="cookie-category__copy">
                  <strong>Medição de experiência</strong>
                  <span>Permite análises agregadas e gravações de navegação pelo Microsoft Clarity.</span>
                </div>
                <label class="cookie-switch">
                  <input type="checkbox" data-cookie-analytics aria-label="Permitir cookies de medição de experiência">
                  <span class="cookie-switch__track" aria-hidden="true"></span>
                </label>
              </div>
            </div>
          </div>
        </div>

        <div class="cookie-consent__actions">
          <button class="cookie-consent__button cookie-consent__button--secondary" type="button" data-cookie-reject>
            Somente necessários
          </button>
          <button class="cookie-consent__button cookie-consent__button--text" type="button" data-cookie-configure aria-expanded="false">
            Configurar
          </button>
          <button class="cookie-consent__button cookie-consent__button--primary" type="button" data-cookie-accept>
            Aceitar todos
          </button>
        </div>
      </div>
    `;
    document.body.append(banner);
    return banner;
  };

  const onReady = () => {
    currentConsent = readConsent();
    if (currentConsent?.analytics) loadClarity();

    const banner = createBanner();
    const analyticsControl = banner.querySelector('[data-cookie-analytics]');
    const configureButton = banner.querySelector('[data-cookie-configure]');
    const rejectButton = banner.querySelector('[data-cookie-reject]');
    const acceptButton = banner.querySelector('[data-cookie-accept]');

    const setConfiguring = (configuring) => {
      banner.classList.toggle('is-configuring', configuring);
      configureButton.setAttribute('aria-expanded', String(configuring));
      configureButton.textContent = configuring ? 'Ocultar opções' : 'Configurar';
      if (configuring) setTimeout(() => analyticsControl.focus(), 80);
    };

    const showBanner = ({ configure = false, trigger = null } = {}) => {
      settingsTrigger = trigger;
      analyticsControl.checked = Boolean(currentConsent?.analytics);
      banner.hidden = false;
      setConfiguring(configure);
      requestAnimationFrame(() => banner.classList.add('is-visible'));
    };

    const hideBanner = () => {
      banner.classList.remove('is-visible');
      setTimeout(() => { banner.hidden = true; }, 330);
      if (settingsTrigger) {
        settingsTrigger.focus();
        settingsTrigger = null;
      }
    };

    const applyChoice = (analytics) => {
      const previouslyEnabled = Boolean(currentConsent?.analytics);
      currentConsent = writeConsent(analytics);
      hideBanner();

      if (analytics) {
        loadClarity();
      } else if (previouslyEnabled && clarityLoaded) {
        /* Recarregar encerra a sessão analítica e impede novo carregamento. */
        setTimeout(() => location.reload(), 360);
      }

      dispatchEvent(new CustomEvent('encantos:consentchange', {
        detail: { analytics: Boolean(analytics) }
      }));
    };

    rejectButton.addEventListener('click', () => applyChoice(false));
    acceptButton.addEventListener('click', () => applyChoice(true));
    configureButton.addEventListener('click', () => {
      if (banner.classList.contains('is-configuring')) {
        applyChoice(analyticsControl.checked);
      } else {
        setConfiguring(true);
        configureButton.textContent = 'Salvar preferências';
      }
    });

    document.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-cookie-settings]');
      if (!trigger) return;
      event.preventDefault();
      showBanner({ configure: true, trigger });
      configureButton.textContent = 'Salvar preferências';
    });

    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && currentConsent && !banner.hidden) hideBanner();
    });

    if (!currentConsent) showBanner();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', onReady, { once: true });
  } else {
    onReady();
  }
})();
