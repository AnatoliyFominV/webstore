/**
 * Global UI interactions: mobile navigation drawer, live header search, Quick View modal, and accessible modals.
 */
(function (window, document) {
  'use strict';

  const API = window.WebstoreAPI;
  const Cart = window.WebstoreCart;
  const mobileNav = document.getElementById('ws-mobile-nav');
  const searchDrawer = document.getElementById('ws-search-drawer');
  const searchInput = searchDrawer ? searchDrawer.querySelector('[data-ws-search-input]') : null;
  const searchResults = searchDrawer ? searchDrawer.querySelector('[data-ws-search-results]') : null;
  const qvModal = document.getElementById('ws-quick-view-modal');
  const qvContent = qvModal ? qvModal.querySelector('[data-ws-qv-content]') : null;

  /* --------------------------------------------------------------------------
   * Mobile Navigation Drawer
   * ------------------------------------------------------------------------*/
  function openMobileNav() {
    if (!mobileNav) return;
    mobileNav.hidden = false;
    mobileNav.setAttribute('aria-hidden', 'false');
    document.body.classList.add('ws-lock-scroll');
    window.requestAnimationFrame(function () {
      mobileNav.classList.add('is-open');
    });
    document.querySelectorAll('[data-ws-mobile-nav-open]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'true');
    });
  }

  function closeMobileNav() {
    if (!mobileNav) return;
    mobileNav.classList.remove('is-open');
    mobileNav.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('ws-lock-scroll');
    document.querySelectorAll('[data-ws-mobile-nav-open]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
    window.setTimeout(function () {
      if (!mobileNav.classList.contains('is-open')) {
        mobileNav.hidden = true;
      }
    }, 300);
  }

  /* --------------------------------------------------------------------------
   * Header Live Search Underline Drawer
   * ------------------------------------------------------------------------*/
  let searchTimer = null;

  function openSearch() {
    if (!searchDrawer) return;
    searchDrawer.hidden = false;
    searchDrawer.setAttribute('aria-hidden', 'false');
    document.querySelectorAll('[data-ws-search-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'true');
    });
    if (searchInput) {
      window.setTimeout(function () { searchInput.focus(); }, 30);
    }
  }

  function closeSearch() {
    if (!searchDrawer) return;
    searchDrawer.hidden = true;
    searchDrawer.setAttribute('aria-hidden', 'true');
    document.querySelectorAll('[data-ws-search-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
  }

  async function runSearch(query) {
    if (!API || !searchResults) return;
    const trimmed = String(query || '').trim();
    if (!trimmed) {
      searchResults.innerHTML = '';
      return;
    }
    searchResults.innerHTML = '<p class="ws-search-status">Searching…</p>';
    try {
      const res = await API.getProducts({ search: trimmed, per_page: 6 });
      const items = Array.isArray(res && res.items) ? res.items : [];
      if (items.length === 0) {
        searchResults.innerHTML = '<p class="ws-search-status">No pieces found for "' + API.escapeHtml(trimmed) + '".</p>';
        return;
      }
      searchResults.innerHTML =
        '<ul class="ws-search-list">' +
        items.map(function (p) {
          const price = p.min_price_kopecks > 0 ? API.formatRub(p.min_price_kopecks) : '';
          return (
            '<li class="ws-search-item">' +
              '<a class="ws-search-item__link" href="' + API.escapeHtml(p.permalink || '#') + '">' +
                '<img class="ws-search-item__img" src="' + API.escapeHtml(p.image || '') + '" alt="' + API.escapeHtml(p.title || '') + '">' +
                '<span class="ws-search-item__meta">' +
                  '<span class="ws-search-item__title">' + API.escapeHtml(p.title || '') + '</span>' +
                  (price ? '<span class="ws-search-item__price">' + API.escapeHtml(price) + '</span>' : '') +
                '</span>' +
              '</a>' +
            '</li>'
          );
        }).join('') +
        '</ul>';
    } catch (e) {
      searchResults.innerHTML = '<p class="ws-search-status">Search is temporarily unavailable.</p>';
    }
  }

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(function () {
        runSearch(searchInput.value);
      }, 220);
    });
  }

  const searchForm = searchDrawer ? searchDrawer.querySelector('[data-ws-search-form]') : null;
  if (searchForm) {
    searchForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (searchInput) runSearch(searchInput.value);
    });
  }

  /* --------------------------------------------------------------------------
   * Accessible Modals & Quick View
   * ------------------------------------------------------------------------*/
  function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('ws-lock-scroll');
    window.requestAnimationFrame(function () {
      modal.classList.add('is-open');
    });
  }

  function closeAllModals() {
    document.querySelectorAll('.ws-modal.is-open').forEach(function (modal) {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('ws-lock-scroll');
      window.setTimeout(function () {
        if (!modal.classList.contains('is-open')) {
          modal.hidden = true;
        }
      }, 260);
    });
  }

  async function openQuickView(slug) {
    if (!API || !qvModal || !qvContent || !slug) return;
    qvContent.innerHTML = '<p class="ws-muted">Loading piece…</p>';
    openModal('ws-quick-view-modal');

    try {
      const prod = await API.getProduct(slug);
      const variants = Array.isArray(prod && prod.variants) ? prod.variants : [];
      const firstAvail = variants.find(function (v) { return Number(v.available_qty || 0) > 0; }) || variants[0] || null;
      const price = firstAvail ? API.formatRub(firstAvail.price_kopecks) : API.formatRub(prod.min_price_kopecks || 0);

      const optionsHtml = variants.map(function (v) {
        const avail = Number(v.available_qty || 0);
        const label = [v.color_name, v.size].filter(Boolean).join(' / ') + (avail <= 0 ? ' (Sold Out)' : '');
        const sel = firstAvail && v.id === firstAvail.id ? ' selected' : '';
        const dis = avail <= 0 ? ' disabled' : '';
        return '<option value="' + API.escapeHtml(v.id) + '" data-price="' + API.escapeHtml(v.price_kopecks) + '"' + sel + dis + '>' + API.escapeHtml(label) + '</option>';
      }).join('');

      qvContent.innerHTML =
        '<div class="ws-qv-grid">' +
          '<div class="ws-qv-media">' +
            '<img src="' + API.escapeHtml(prod.image || '') + '" alt="' + API.escapeHtml(prod.title || '') + '">' +
          '</div>' +
          '<div class="ws-qv-info">' +
            '<h2 class="ws-pdp__title" id="ws-qv-title">' + API.escapeHtml(prod.title || '') + '</h2>' +
            '<p class="ws-pdp__price" data-ws-qv-price>' + API.escapeHtml(price) + '</p>' +
            (prod.excerpt ? '<p class="ws-qv-excerpt">' + API.escapeHtml(prod.excerpt) + '</p>' : '') +
            '<label class="ws-qv-label" for="ws-qv-variant">Variant</label>' +
            '<select id="ws-qv-variant" class="ws-qv-select" data-ws-qv-variant>' + optionsHtml + '</select>' +
            '<button type="button" class="ws-btn ws-btn--primary ws-btn--full" data-ws-qv-add' + (!firstAvail || Number(firstAvail.available_qty || 0) <= 0 ? ' disabled' : '') + '>Add to Bag</button>' +
            '<p class="ws-qv-link-wrap"><a class="ws-text-link" href="' + API.escapeHtml(prod.permalink || '#') + '">View Full Details</a></p>' +
          '</div>' +
        '</div>';

      const selEl = qvContent.querySelector('[data-ws-qv-variant]');
      const priceEl = qvContent.querySelector('[data-ws-qv-price]');
      const addEl = qvContent.querySelector('[data-ws-qv-add]');

      if (selEl && priceEl) {
        selEl.addEventListener('change', function () {
          const opt = selEl.options[selEl.selectedIndex];
          if (opt && opt.getAttribute('data-price')) {
            priceEl.textContent = API.formatRub(opt.getAttribute('data-price'));
          }
        });
      }

      if (addEl && selEl && Cart) {
        addEl.addEventListener('click', async function () {
          const vid = selEl.value;
          if (!vid) return;
          addEl.disabled = true;
          addEl.textContent = 'Adding…';
          try {
            closeAllModals();
            await Cart.addItem(vid, 1);
          } catch (err) {
            addEl.disabled = false;
            addEl.textContent = 'Add to Bag';
          }
        });
      }
    } catch (e) {
      qvContent.innerHTML = '<p class="ws-muted">Unable to load piece details.</p>';
    }
  }

  /* --------------------------------------------------------------------------
   * Delegated Click & Keyboard Handlers
   * ------------------------------------------------------------------------*/
  document.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-ws-mobile-nav-open]')) {
      ev.preventDefault();
      openMobileNav();
      return;
    }
    if (ev.target.closest('[data-ws-mobile-nav-close]')) {
      closeMobileNav();
      return;
    }

    if (ev.target.closest('[data-ws-search-toggle]')) {
      ev.preventDefault();
      if (searchDrawer && !searchDrawer.hidden) {
        closeSearch();
      } else {
        openSearch();
      }
      return;
    }
    if (ev.target.closest('[data-ws-search-close]')) {
      closeSearch();
      return;
    }

    const qvBtn = ev.target.closest('[data-ws-quick-view]');
    if (qvBtn) {
      ev.preventDefault();
      ev.stopPropagation();
      openQuickView(qvBtn.getAttribute('data-ws-quick-view'));
      return;
    }

    const modalTrigger = ev.target.closest('[data-ws-modal-open]');
    if (modalTrigger) {
      ev.preventDefault();
      openModal(modalTrigger.getAttribute('data-ws-modal-open'));
      return;
    }

    if (ev.target.closest('[data-ws-modal-close]')) {
      closeAllModals();
      return;
    }

    if (searchDrawer && !searchDrawer.hidden && !ev.target.closest('#ws-search-drawer') && !ev.target.closest('[data-ws-search-toggle]')) {
      closeSearch();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      if (mobileNav && mobileNav.classList.contains('is-open')) closeMobileNav();
      if (searchDrawer && !searchDrawer.hidden) closeSearch();
      closeAllModals();
    }
  });
})(window, document);
