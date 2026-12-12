/**
 * Shop / Category Archive instant REST filtering (category, size, color, sort).
 */
(function (window, document) {
  'use strict';

  const API = window.WebstoreAPI;
  const shopRoot = document.querySelector('[data-ws-shop]');
  if (!API || !shopRoot) return;

  const gridEl = shopRoot.querySelector('[data-ws-product-grid]');
  const countEl = shopRoot.querySelector('[data-ws-shop-count]');
  const titleEl = shopRoot.querySelector('[data-ws-shop-title]');
  const sizeSelect = shopRoot.querySelector('[data-ws-filter-size]');
  const colorSelect = shopRoot.querySelector('[data-ws-filter-color]');
  const sortSelect = shopRoot.querySelector('[data-ws-filter-sort]');
  const resetBtns = shopRoot.querySelectorAll('[data-ws-filter-reset]');
  const catBtns = shopRoot.querySelectorAll('[data-ws-filter-category]');

  const state = {
    category: '',
    size: sizeSelect ? sizeSelect.value : '',
    color: colorSelect ? colorSelect.value : '',
    sort: sortSelect ? sortSelect.value : 'newest',
  };

  catBtns.forEach(function (btn) {
    if (btn.classList.contains('is-active')) {
      state.category = btn.getAttribute('data-ws-filter-category') || '';
    }
  });

  function updateResetVisibility() {
    const hasFilters = Boolean(state.category || state.size || state.color || (state.sort && state.sort !== 'newest'));
    resetBtns.forEach(function (btn) {
      if (btn.closest('.ws-filter-bar')) {
        btn.hidden = !hasFilters;
      }
    });
  }

  function syncUrl() {
    const url = new URL(window.location.href);
    ['category', 'size', 'color', 'sort'].forEach(function (key) {
      if (state[key] && !(key === 'sort' && state[key] === 'newest')) {
        url.searchParams.set(key, state[key]);
      } else {
        url.searchParams.delete(key);
      }
    });
    window.history.replaceState({}, '', url.toString());
  }

  function renderCard(prod) {
    const title = API.escapeHtml(prod.title || '');
    const permalink = API.escapeHtml(prod.permalink || '#');
    const image = API.escapeHtml(prod.image || '');
    const price = prod.min_price_kopecks > 0 ? API.formatRub(prod.min_price_kopecks) : 'Upon request';
    const sizes = Array.isArray(prod.sizes) ? prod.sizes : [];
    const colors = Array.isArray(prod.colors) ? prod.colors : [];
    const soldOut = prod.in_stock === false;

    const sizesHtml = sizes.length > 0
      ? '<span class="ws-card__hover-sizes">' + sizes.map(function (s) { return '<span>' + API.escapeHtml(s) + '</span>'; }).join('') + '</span>'
      : '';

    const swatchesHtml = colors.length > 0
      ? '<span class="ws-card__swatches">' + colors.map(function (c) {
          return '<span class="ws-swatch-dot" title="' + API.escapeHtml(c.name || '') + '" style="background-color:' + API.escapeHtml(c.hex || '#D8D2C8') + ';"></span>';
        }).join('') + '</span>'
      : '';

    return (
      '<article class="ws-card' + (soldOut ? ' is-sold-out' : '') + '" data-ws-product-id="' + API.escapeHtml(prod.id) + '">' +
        '<a class="ws-card__link" href="' + permalink + '">' +
          '<div class="ws-card__media">' +
            '<img class="ws-card__img ws-card__img--primary" src="' + image + '" alt="' + title + '" loading="lazy" decoding="async">' +
            (soldOut ? '<span class="ws-card__badge">Sold Out</span>' : '') +
            '<div class="ws-card__hover-bar">' +
              sizesHtml +
              (prod.slug ? '<button type="button" class="ws-card__qv-btn" data-ws-quick-view="' + API.escapeHtml(prod.slug) + '">Quick View</button>' : '') +
            '</div>' +
          '</div>' +
          '<div class="ws-card__meta">' +
            '<div class="ws-card__header-row">' +
              '<h3 class="ws-card__title">' + title + '</h3>' +
              '<span class="ws-card__price">' + API.escapeHtml(price) + '</span>' +
            '</div>' +
            '<div class="ws-card__sub-row">' +
              swatchesHtml +
            '</div>' +
          '</div>' +
        '</a>' +
      '</article>'
    );
  }

  function populateFacets(facets) {
    if (!facets) return;
    if (sizeSelect && Array.isArray(facets.sizes) && facets.sizes.length > 0) {
      const cur = state.size;
      const existing = Array.from(sizeSelect.options).map(function (o) { return o.value; });
      facets.sizes.forEach(function (sz) {
        if (existing.indexOf(String(sz)) === -1) {
          const opt = document.createElement('option');
          opt.value = String(sz);
          opt.textContent = String(sz);
          sizeSelect.appendChild(opt);
        }
      });
      sizeSelect.value = cur;
    }
    if (colorSelect && Array.isArray(facets.colors) && facets.colors.length > 0) {
      const cur = state.color;
      const existing = Array.from(colorSelect.options).map(function (o) { return o.value; });
      facets.colors.forEach(function (c) {
        const name = typeof c === 'object' ? (c.name || '') : String(c);
        if (name && existing.indexOf(name) === -1) {
          const opt = document.createElement('option');
          opt.value = name;
          opt.textContent = name;
          colorSelect.appendChild(opt);
        }
      });
      colorSelect.value = cur;
    }
  }

  async function loadProducts() {
    if (!gridEl) return;
    gridEl.classList.add('is-loading');
    updateResetVisibility();
    syncUrl();

    try {
      const res = await API.getProducts({
        category: state.category,
        size: state.size,
        color: state.color,
        sort: state.sort,
        per_page: 48,
      });
      const items = Array.isArray(res && res.items) ? res.items : [];
      populateFacets(res && res.facets);

      if (countEl) {
        const total = typeof res.total === 'number' ? res.total : items.length;
        countEl.textContent = total === 1 ? '1 piece' : total + ' pieces';
      }

      if (items.length === 0) {
        gridEl.innerHTML =
          '<div class="ws-empty-state">' +
            '<p>No pieces match your current selection.</p>' +
            '<button type="button" class="ws-btn ws-btn--outline" data-ws-filter-reset>View All Pieces</button>' +
          '</div>';
      } else {
        gridEl.innerHTML = items.map(renderCard).join('');
      }
    } catch (e) {
      // Keep current SSR content if API temporarily unavailable.
    } finally {
      gridEl.classList.remove('is-loading');
    }
  }

  catBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      state.category = btn.getAttribute('data-ws-filter-category') || '';
      catBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      if (titleEl) {
        titleEl.textContent = state.category ? btn.textContent.trim() : 'Collection';
      }
      loadProducts();
    });
  });

  if (sizeSelect) {
    sizeSelect.addEventListener('change', function () {
      state.size = sizeSelect.value;
      loadProducts();
    });
  }

  if (colorSelect) {
    colorSelect.addEventListener('change', function () {
      state.color = colorSelect.value;
      loadProducts();
    });
  }

  if (sortSelect) {
    sortSelect.addEventListener('change', function () {
      state.sort = sortSelect.value;
      loadProducts();
    });
  }

  shopRoot.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-ws-filter-reset]')) {
      state.category = '';
      state.size = '';
      state.color = '';
      state.sort = 'newest';
      catBtns.forEach(function (b) {
        b.classList.toggle('is-active', (b.getAttribute('data-ws-filter-category') || '') === '');
      });
      if (sizeSelect) sizeSelect.value = '';
      if (colorSelect) colorSelect.value = '';
      if (sortSelect) sortSelect.value = 'newest';
      if (titleEl) titleEl.textContent = 'Collection';
      loadProducts();
    }
  });

  updateResetVisibility();
})(window, document);
