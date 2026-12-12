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
  let lastFocusedEl = null;
  let lightboxImages = [];
  let lightboxIndex = 0;

  function openModal(id, triggerEl) {
    const modal = document.getElementById(id);
    if (!modal) return;
    lastFocusedEl = triggerEl || document.activeElement;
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
    if (lastFocusedEl && typeof lastFocusedEl.focus === 'function') {
      try { lastFocusedEl.focus(); } catch (e) {}
      lastFocusedEl = null;
    }
  }

  function renderLightboxSlide() {
    const lbImg = document.querySelector('[data-ws-lightbox-img]');
    const lbCounter = document.querySelector('[data-ws-lightbox-counter]');
    const prevBtn = document.querySelector('[data-ws-lightbox-prev]');
    const nextBtn = document.querySelector('[data-ws-lightbox-next]');
    if (!lbImg || lightboxImages.length === 0) return;

    const slide = lightboxImages[lightboxIndex] || lightboxImages[0];
    lbImg.setAttribute('src', slide.src);
    lbImg.setAttribute('alt', slide.alt || '');
    if (lbCounter) {
      lbCounter.textContent = (lightboxIndex + 1) + ' / ' + lightboxImages.length;
      lbCounter.hidden = lightboxImages.length <= 1;
    }
    if (prevBtn) prevBtn.hidden = lightboxImages.length <= 1;
    if (nextBtn) nextBtn.hidden = lightboxImages.length <= 1;
  }

  /* Footer Persistent Newsletter Subscription */
  const nlForm = document.querySelector('[data-ws-newsletter-form]');
  if (nlForm && API) {
    const nlInput = nlForm.querySelector('[data-ws-newsletter-input]');
    const nlSubmit = nlForm.querySelector('[data-ws-newsletter-submit]');
    const nlNote = document.querySelector('[data-ws-nl-note]');
    nlForm.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      const email = nlInput ? nlInput.value.trim() : '';
      if (!email) return;
      if (nlSubmit) nlSubmit.disabled = true;
      if (nlNote) {
        nlNote.textContent = '';
        nlNote.classList.remove('is-error');
      }
      try {
        const res = await API.subscribeNewsletter(email);
        if (nlNote) nlNote.textContent = (res && res.message) || 'Thank you for subscribing.';
        if (nlInput) nlInput.value = '';
      } catch (err) {
        if (nlNote) {
          nlNote.textContent = err.message || 'Please enter a valid email address.';
          nlNote.classList.add('is-error');
        }
      } finally {
        if (nlSubmit) nlSubmit.disabled = false;
      }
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
      let selColor = firstAvail ? String(firstAvail.color_name || '') : '';
      let selSize = firstAvail ? String(firstAvail.size || '') : '';

      const colorsMap = {};
      const sizesList = [];
      variants.forEach(function (v) {
        if (v.color_name && !colorsMap[v.color_name]) {
          colorsMap[v.color_name] = v.color_hex || '#D8D2C8';
        }
        if (v.size && sizesList.indexOf(String(v.size)) === -1) {
          sizesList.push(String(v.size));
        }
      });

      const colorsHtml = Object.keys(colorsMap).length > 0
        ? '<div class="ws-pdp__option">' +
            '<div class="ws-pdp__option-head"><span>Color</span><span class="ws-pdp__option-val" data-ws-qv-color-label>' + API.escapeHtml(selColor) + '</span></div>' +
            '<div class="ws-color-list">' +
              Object.keys(colorsMap).map(function (cn) {
                return '<button type="button" class="ws-color-swatch' + (cn === selColor ? ' is-selected' : '') + '" data-ws-qv-color="' + API.escapeHtml(cn) + '" title="' + API.escapeHtml(cn) + '">' +
                  '<span class="ws-color-swatch__fill" style="background-color:' + API.escapeHtml(colorsMap[cn]) + ';"></span>' +
                  '<span class="ws-sr-only">' + API.escapeHtml(cn) + '</span>' +
                '</button>';
              }).join('') +
            '</div>' +
          '</div>'
        : '';

      const sizesHtml = sizesList.length > 0
        ? '<div class="ws-pdp__option">' +
            '<div class="ws-pdp__option-head"><span>Size</span></div>' +
            '<div class="ws-size-list">' +
              sizesList.map(function (sz) {
                return '<button type="button" class="ws-size-pill' + (sz === selSize ? ' is-selected' : '') + '" data-ws-qv-size="' + API.escapeHtml(sz) + '">' + API.escapeHtml(sz) + '</button>';
              }).join('') +
            '</div>' +
          '</div>'
        : '';

      const price = firstAvail ? API.formatRub(firstAvail.price_kopecks) : API.formatRub(prod.min_price_kopecks || 0);

      qvContent.innerHTML =
        '<div class="ws-qv-grid">' +
          '<div class="ws-qv-media">' +
            '<img src="' + API.escapeHtml(prod.image || '') + '" alt="' + API.escapeHtml(prod.title || '') + '">' +
          '</div>' +
          '<div class="ws-qv-info">' +
            '<h2 class="ws-pdp__title" id="ws-qv-title">' + API.escapeHtml(prod.title || '') + '</h2>' +
            '<p class="ws-pdp__price" data-ws-qv-price>' + API.escapeHtml(price) + '</p>' +
            (prod.excerpt ? '<p class="ws-qv-excerpt">' + API.escapeHtml(prod.excerpt) + '</p>' : '') +
            colorsHtml +
            sizesHtml +
            '<button type="button" class="ws-btn ws-btn--primary ws-btn--full" data-ws-qv-add data-ws-variant-id="' + API.escapeHtml(firstAvail ? firstAvail.id : '') + '"' + (!firstAvail || Number(firstAvail.available_qty || 0) <= 0 ? ' disabled' : '') + '>Add to Bag</button>' +
            '<p class="ws-qv-link-wrap"><a class="ws-text-link" href="' + API.escapeHtml(prod.permalink || '#') + '">View Full Details</a></p>' +
          '</div>' +
        '</div>';

      const priceEl = qvContent.querySelector('[data-ws-qv-price]');
      const qvImgEl = qvContent.querySelector('.ws-qv-media img');
      const colorLabelEl = qvContent.querySelector('[data-ws-qv-color-label]');
      const addEl = qvContent.querySelector('[data-ws-qv-add]');
      const qvColorBtns = Array.from(qvContent.querySelectorAll('[data-ws-qv-color]'));
      const qvSizeBtns = Array.from(qvContent.querySelectorAll('[data-ws-qv-size]'));

      function findQvVariant(c, s) {
        return variants.find(function (v) {
          return (!c || String(v.color_name || '') === c) && (!s || String(v.size || '') === s);
        }) || null;
      }

      function syncQvState() {
        const active = findQvVariant(selColor, selSize) || variants[0] || null;
        const avail = active ? Number(active.available_qty || 0) : 0;

        qvColorBtns.forEach(function (b) {
          b.classList.toggle('is-selected', b.getAttribute('data-ws-qv-color') === selColor);
        });
        qvSizeBtns.forEach(function (b) {
          const sz = b.getAttribute('data-ws-qv-size');
          const v = findQvVariant(selColor, sz);
          const vAvail = v ? Number(v.available_qty || 0) : 0;
          b.classList.toggle('is-selected', sz === selSize);
          b.classList.toggle('is-unavailable', !v || vAvail <= 0);
        });
        if (colorLabelEl) colorLabelEl.textContent = selColor;
        if (priceEl && active) priceEl.textContent = API.formatRub(active.price_kopecks);
        if (qvImgEl && active && active.image) qvImgEl.setAttribute('src', active.image);
        if (addEl) {
          addEl.setAttribute('data-ws-variant-id', active ? String(active.id) : '');
          addEl.disabled = !active || avail <= 0;
          addEl.textContent = (!active || avail <= 0) ? 'Sold Out' : 'Add to Bag';
        }
      }

      qvColorBtns.forEach(function (b) {
        b.addEventListener('click', function () {
          selColor = b.getAttribute('data-ws-qv-color') || '';
          const match = findQvVariant(selColor, selSize);
          if (!match || Number(match.available_qty || 0) <= 0) {
            const fb = variants.find(function (v) { return String(v.color_name || '') === selColor && Number(v.available_qty || 0) > 0; });
            if (fb && fb.size) selSize = String(fb.size);
          }
          syncQvState();
        });
      });

      qvSizeBtns.forEach(function (b) {
        b.addEventListener('click', function () {
          selSize = b.getAttribute('data-ws-qv-size') || '';
          syncQvState();
        });
      });

      syncQvState();

      if (addEl && Cart) {
        addEl.addEventListener('click', async function () {
          const vid = addEl.getAttribute('data-ws-variant-id');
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

    const lbTrigger = ev.target.closest('[data-ws-lightbox-open]');
    if (lbTrigger) {
      ev.preventDefault();
      const galleryWrap = lbTrigger.closest('[data-ws-pdp-gallery]');
      const imgs = galleryWrap ? Array.from(galleryWrap.querySelectorAll('img')) : [lbTrigger.querySelector('img')].filter(Boolean);
      lightboxImages = imgs.map(function (im) {
        return { src: im.getAttribute('src') || '', alt: im.getAttribute('alt') || '' };
      }).filter(function (s) { return Boolean(s.src); });
      const clickedIdx = Number(lbTrigger.getAttribute('data-ws-lightbox-index') || 0);
      lightboxIndex = Math.max(0, Math.min(clickedIdx, lightboxImages.length - 1));
      renderLightboxSlide();
      openModal('ws-lightbox-modal', lbTrigger);
      return;
    }

    if (ev.target.closest('[data-ws-lightbox-prev]')) {
      if (lightboxImages.length > 1) {
        lightboxIndex = (lightboxIndex - 1 + lightboxImages.length) % lightboxImages.length;
        renderLightboxSlide();
      }
      return;
    }

    if (ev.target.closest('[data-ws-lightbox-next]')) {
      if (lightboxImages.length > 1) {
        lightboxIndex = (lightboxIndex + 1) % lightboxImages.length;
        renderLightboxSlide();
      }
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
      return;
    }
    const lb = document.getElementById('ws-lightbox-modal');
    if (lb && lb.classList.contains('is-open') && lightboxImages.length > 1) {
      if (ev.key === 'ArrowLeft') {
        lightboxIndex = (lightboxIndex - 1 + lightboxImages.length) % lightboxImages.length;
        renderLightboxSlide();
      } else if (ev.key === 'ArrowRight') {
        lightboxIndex = (lightboxIndex + 1) % lightboxImages.length;
        renderLightboxSlide();
      }
    }
  });
})(window, document);
