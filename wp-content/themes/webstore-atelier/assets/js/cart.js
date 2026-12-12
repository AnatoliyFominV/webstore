/**
 * Slide-over Cart Drawer controller & shared cart state.
 */
(function (window, document) {
  'use strict';

  const API = window.WebstoreAPI;
  if (!API) return;

  let currentCart = null;
  let activeShippingMethod = 'courier';
  const listeners = [];

  const drawer = document.getElementById('ws-cart-drawer');
  const itemsList = drawer ? drawer.querySelector('[data-ws-cart-items]') : null;
  const emptyBox = drawer ? drawer.querySelector('[data-ws-cart-empty]') : null;
  const footerBox = drawer ? drawer.querySelector('[data-ws-cart-footer]') : null;
  const subtotalEl = drawer ? drawer.querySelector('[data-ws-cart-subtotal]') : null;
  const inlineCountEl = drawer ? drawer.querySelector('[data-ws-cart-count-inline]') : null;
  const shipBar = drawer ? drawer.querySelector('[data-ws-shipping-progress]') : null;
  const shipBarText = drawer ? drawer.querySelector('[data-ws-shipping-progress-text]') : null;
  const shipBarFill = drawer ? drawer.querySelector('[data-ws-shipping-progress-fill]') : null;

  function notify(cart) {
    currentCart = cart;
    listeners.forEach(function (fn) {
      try {
        fn(cart);
      } catch (e) {
        // Keep other listeners unaffected.
      }
    });
  }

  function updateCountBadges(count) {
    const safeCount = Number(count || 0);
    document.querySelectorAll('[data-ws-cart-count]').forEach(function (el) {
      el.textContent = String(safeCount);
    });
    if (inlineCountEl) {
      inlineCountEl.textContent = '(' + safeCount + ')';
    }
  }

  function renderCart(cart) {
    const items = (cart && Array.isArray(cart.items)) ? cart.items : [];
    const itemCount = cart && typeof cart.item_count === 'number'
      ? cart.item_count
      : items.reduce(function (sum, it) { return sum + Number(it.quantity || 0); }, 0);

    updateCountBadges(itemCount);

    if (!drawer || !itemsList) return;

    if (items.length === 0) {
      itemsList.innerHTML = '';
      if (emptyBox) emptyBox.hidden = false;
      if (footerBox) footerBox.hidden = true;
      if (shipBar) shipBar.hidden = true;
      return;
    }

    if (emptyBox) emptyBox.hidden = true;
    if (footerBox) footerBox.hidden = false;
    if (subtotalEl) {
      subtotalEl.textContent = API.formatRub(cart.subtotal_kopecks || 0);
    }

    if (shipBar && shipBarText && shipBarFill) {
      const threshold = Number(
        cart.free_shipping_threshold_kopecks ||
        (window.WebstoreConfig && window.WebstoreConfig.freeShippingThresholdKopecks) ||
        1500000
      );
      const subtotal = Number(cart.subtotal_kopecks || 0);
      const remaining = typeof cart.free_shipping_remaining_kopecks === 'number'
        ? cart.free_shipping_remaining_kopecks
        : Math.max(0, threshold - subtotal);
      const pct = Math.min(100, Math.round((subtotal / Math.max(1, threshold)) * 100));
      shipBar.hidden = false;
      shipBarFill.style.width = pct + '%';
      shipBarText.textContent = remaining > 0
        ? 'Add ' + API.formatRub(remaining) + ' more for complimentary courier delivery'
        : 'Complimentary courier delivery unlocked';
    }

    itemsList.innerHTML = items.map(function (item) {
      const variantLabel = [item.color_name, item.size].filter(Boolean).join(' / ');
      const imgHtml = item.image
        ? '<img src="' + API.escapeHtml(item.image) + '" alt="' + API.escapeHtml(item.title) + '">'
        : '<div class="ws-cart-item__placeholder"></div>';

      return (
        '<li class="ws-cart-item" data-ws-cart-item-id="' + API.escapeHtml(item.id) + '">' +
          '<div class="ws-cart-item__media">' + imgHtml + '</div>' +
          '<div class="ws-cart-item__info">' +
            '<div class="ws-cart-item__top">' +
              '<span class="ws-cart-item__title">' + API.escapeHtml(item.title) + '</span>' +
              '<button type="button" class="ws-cart-item__remove" data-ws-cart-remove="' + API.escapeHtml(item.id) + '" aria-label="Remove item">Remove</button>' +
            '</div>' +
            (variantLabel ? '<p class="ws-cart-item__variant">' + API.escapeHtml(variantLabel) + '</p>' : '') +
            '<div class="ws-cart-item__bottom">' +
              '<div class="ws-qty" aria-label="Quantity">' +
                '<button type="button" class="ws-qty__btn" data-ws-qty-dec="' + API.escapeHtml(item.id) + '" data-ws-qty-cur="' + API.escapeHtml(item.quantity) + '" aria-label="Decrease quantity">&minus;</button>' +
                '<span class="ws-qty__val">' + API.escapeHtml(item.quantity) + '</span>' +
                '<button type="button" class="ws-qty__btn" data-ws-qty-inc="' + API.escapeHtml(item.id) + '" data-ws-qty-cur="' + API.escapeHtml(item.quantity) + '" aria-label="Increase quantity">+</button>' +
              '</div>' +
              '<span class="ws-cart-item__price">' + API.escapeHtml(API.formatRub(item.line_total_kopecks || (item.unit_price_kopecks * item.quantity))) + '</span>' +
            '</div>' +
          '</div>' +
        '</li>'
      );
    }).join('');
  }

  function openDrawer() {
    if (!drawer) return;
    drawer.hidden = false;
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('ws-lock-scroll');
    window.requestAnimationFrame(function () {
      drawer.classList.add('is-open');
    });
    document.querySelectorAll('[data-ws-cart-open]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'true');
    });
  }

  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('ws-lock-scroll');
    document.querySelectorAll('[data-ws-cart-open]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
    window.setTimeout(function () {
      if (!drawer.classList.contains('is-open')) {
        drawer.hidden = true;
      }
    }, 320);
  }

  async function refresh(shippingMethod) {
    if (shippingMethod) {
      activeShippingMethod = shippingMethod;
    }
    try {
      const cart = await API.getCart(activeShippingMethod);
      renderCart(cart);
      notify(cart);
      return cart;
    } catch (e) {
      return currentCart;
    }
  }

  function applyState(cart) {
    if (!cart) return;
    renderCart(cart);
    notify(cart);
  }

  async function addItem(variantId, quantity) {
    const cart = await API.addCartItem(variantId, quantity || 1);
    renderCart(cart);
    notify(cart);
    openDrawer();
    return cart;
  }

  async function updateQty(itemId, nextQty) {
    const cart = nextQty <= 0
      ? await API.removeCartItem(itemId)
      : await API.updateCartItem(itemId, nextQty);
    renderCart(cart);
    notify(cart);
    return cart;
  }

  if (drawer) {
    drawer.addEventListener('click', function (ev) {
      const closeTarget = ev.target.closest('[data-ws-cart-close]');
      if (closeTarget) {
        closeDrawer();
        return;
      }

      const removeBtn = ev.target.closest('[data-ws-cart-remove]');
      if (removeBtn) {
        removeBtn.disabled = true;
        updateQty(removeBtn.getAttribute('data-ws-cart-remove'), 0).catch(function () {
          removeBtn.disabled = false;
        });
        return;
      }

      const decBtn = ev.target.closest('[data-ws-qty-dec]');
      if (decBtn) {
        const cur = Number(decBtn.getAttribute('data-ws-qty-cur') || 1);
        decBtn.disabled = true;
        updateQty(decBtn.getAttribute('data-ws-qty-dec'), cur - 1).catch(function () {
          decBtn.disabled = false;
        });
        return;
      }

      const incBtn = ev.target.closest('[data-ws-qty-inc]');
      if (incBtn) {
        const cur = Number(incBtn.getAttribute('data-ws-qty-cur') || 1);
        incBtn.disabled = true;
        updateQty(incBtn.getAttribute('data-ws-qty-inc'), cur + 1).catch(function () {
          incBtn.disabled = false;
        });
      }
    });
  }

  document.addEventListener('click', function (ev) {
    const openBtn = ev.target.closest('[data-ws-cart-open]');
    if (openBtn) {
      ev.preventDefault();
      refresh().then(openDrawer);
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && drawer && drawer.classList.contains('is-open')) {
      closeDrawer();
    }
  });

  window.WebstoreCart = {
    refresh: refresh,
    applyState: applyState,
    addItem: addItem,
    updateQty: updateQty,
    open: openDrawer,
    close: closeDrawer,
    getState: function () { return currentCart; },
    subscribe: function (fn) {
      listeners.push(fn);
      if (currentCart) fn(currentCart);
    },
  };

  refresh();
})(window, document);
