/**
 * Product Detail Page (PDP): color/size variant matrix, stock state, and Add to Bag.
 */
(function (window, document) {
  'use strict';

  const API = window.WebstoreAPI;
  const Cart = window.WebstoreCart;
  const pdpRoot = document.querySelector('[data-ws-pdp]');
  if (!API || !pdpRoot) return;

  let variants = [];
  try {
    variants = JSON.parse(pdpRoot.getAttribute('data-ws-variants') || '[]');
  } catch (e) {
    variants = [];
  }

  const priceEl = pdpRoot.querySelector('[data-ws-pdp-price]');
  const compareEl = pdpRoot.querySelector('[data-ws-pdp-compare]');
  const stockEl = pdpRoot.querySelector('[data-ws-pdp-stock]');
  const skuEl = pdpRoot.querySelector('[data-ws-pdp-sku]');
  const colorLabelEl = pdpRoot.querySelector('[data-ws-selected-color]');
  const addBtn = pdpRoot.querySelector('[data-ws-add-to-bag]');
  const feedbackEl = pdpRoot.querySelector('[data-ws-pdp-feedback]');
  const primaryImgEl = pdpRoot.querySelector('[data-ws-pdp-primary-img]');
  const restockForm = pdpRoot.querySelector('[data-ws-restock-form]');
  const restockEmail = pdpRoot.querySelector('[data-ws-restock-email]');
  const restockSubmit = pdpRoot.querySelector('[data-ws-restock-submit]');
  const restockFeedback = pdpRoot.querySelector('[data-ws-restock-feedback]');
  const colorBtns = Array.from(pdpRoot.querySelectorAll('[data-ws-color-btn]'));
  const sizeBtns = Array.from(pdpRoot.querySelectorAll('[data-ws-size-btn]'));

  function getAvailableQty(v) {
    if (!v) return 0;
    if (typeof v.available_qty === 'number') return Math.max(0, v.available_qty);
    return Math.max(0, Number(v.stock_qty || 0) - Number(v.reserved_qty || 0));
  }

  let selectedColor = '';
  let selectedSize = '';

  const initColorBtn = colorBtns.find(function (b) { return b.classList.contains('is-selected'); });
  if (initColorBtn) selectedColor = initColorBtn.getAttribute('data-ws-color-btn') || '';

  const initSizeBtn = sizeBtns.find(function (b) { return b.classList.contains('is-selected'); });
  if (initSizeBtn) selectedSize = initSizeBtn.getAttribute('data-ws-size-btn') || '';

  function findVariant(color, size) {
    return variants.find(function (v) {
      const matchColor = !color || String(v.color_name || '') === color;
      const matchSize = !size || String(v.size || '') === size;
      return matchColor && matchSize;
    }) || null;
  }

  function updateUI() {
    let active = findVariant(selectedColor, selectedSize);

    // Update size availability for selected color
    sizeBtns.forEach(function (btn) {
      const sz = btn.getAttribute('data-ws-size-btn') || '';
      const v = findVariant(selectedColor, sz);
      const avail = getAvailableQty(v);
      btn.classList.toggle('is-selected', sz === selectedSize);
      btn.setAttribute('aria-pressed', sz === selectedSize ? 'true' : 'false');
      btn.classList.toggle('is-unavailable', !v || avail <= 0);
    });

    colorBtns.forEach(function (btn) {
      const cn = btn.getAttribute('data-ws-color-btn') || '';
      btn.classList.toggle('is-selected', cn === selectedColor);
      btn.setAttribute('aria-pressed', cn === selectedColor ? 'true' : 'false');
    });

    if (colorLabelEl) {
      colorLabelEl.textContent = selectedColor;
    }

    if (!active && variants.length > 0) {
      active = variants.find(function (v) { return !selectedColor || v.color_name === selectedColor; }) || variants[0];
    }

    const avail = getAvailableQty(active);

    if (priceEl && active) {
      priceEl.textContent = active.price_kopecks > 0 ? API.formatRub(active.price_kopecks) : 'Upon request';
    }
    if (compareEl && active) {
      if (active.compare_at_kopecks && Number(active.compare_at_kopecks) > Number(active.price_kopecks)) {
        compareEl.textContent = API.formatRub(active.compare_at_kopecks);
        compareEl.hidden = false;
      } else {
        compareEl.hidden = true;
      }
    }
    if (skuEl && active && active.sku) {
      skuEl.textContent = active.sku;
    }
    if (stockEl) {
      if (!active || avail <= 0) {
        stockEl.textContent = 'Out of stock';
        stockEl.classList.add('is-out');
      } else if (avail <= 3) {
        stockEl.textContent = 'Limited availability — ' + avail + ' left';
        stockEl.classList.remove('is-out');
      } else {
        stockEl.textContent = 'In stock — ships within 1–2 business days';
        stockEl.classList.remove('is-out');
      }
    }
    if (addBtn) {
      addBtn.setAttribute('data-ws-variant-id', active ? String(active.id) : '');
      addBtn.disabled = !active || avail <= 0;
      addBtn.textContent = (!active || avail <= 0) ? 'Sold Out' : 'Add to Bag';
    }
    if (primaryImgEl && active && active.image) {
      if (primaryImgEl.getAttribute('src') !== active.image) {
        primaryImgEl.setAttribute('src', active.image);
      }
    }
    if (restockForm) {
      const isSoldOut = Boolean(active) && avail <= 0;
      restockForm.hidden = !isSoldOut;
      if (restockFeedback && !isSoldOut) {
        restockFeedback.textContent = '';
      }
    }
  }

  colorBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      selectedColor = btn.getAttribute('data-ws-color-btn') || '';
      const currentMatch = findVariant(selectedColor, selectedSize);
      if (!currentMatch || getAvailableQty(currentMatch) <= 0) {
        const fallback = variants.find(function (v) {
          return String(v.color_name || '') === selectedColor && getAvailableQty(v) > 0;
        });
        if (fallback && fallback.size) {
          selectedSize = String(fallback.size);
        }
      }
      if (restockForm && restockEmail) {
    restockForm.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      const variantId = addBtn ? addBtn.getAttribute('data-ws-variant-id') : '';
      const email = restockEmail.value.trim();
      if (!variantId || !email) {
        if (restockFeedback) {
          restockFeedback.textContent = 'Please enter a valid email address.';
          restockFeedback.classList.add('is-error');
        }
        return;
      }
      if (restockSubmit) restockSubmit.disabled = true;
      if (restockFeedback) {
        restockFeedback.textContent = '';
        restockFeedback.classList.remove('is-error');
      }
      try {
        const res = await API.subscribeRestock(variantId, email);
        if (restockFeedback) {
          restockFeedback.textContent = (res && res.message) || 'We will email you as soon as this piece returns.';
        }
        restockEmail.value = '';
      } catch (err) {
        if (restockFeedback) {
          restockFeedback.textContent = err.message || 'Unable to register restock alert.';
          restockFeedback.classList.add('is-error');
        }
      } finally {
        if (restockSubmit) restockSubmit.disabled = false;
      }
    });
  }

  updateUI();
    });
  });

  sizeBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      selectedSize = btn.getAttribute('data-ws-size-btn') || '';
      if (restockForm && restockEmail) {
    restockForm.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      const variantId = addBtn ? addBtn.getAttribute('data-ws-variant-id') : '';
      const email = restockEmail.value.trim();
      if (!variantId || !email) {
        if (restockFeedback) {
          restockFeedback.textContent = 'Please enter a valid email address.';
          restockFeedback.classList.add('is-error');
        }
        return;
      }
      if (restockSubmit) restockSubmit.disabled = true;
      if (restockFeedback) {
        restockFeedback.textContent = '';
        restockFeedback.classList.remove('is-error');
      }
      try {
        const res = await API.subscribeRestock(variantId, email);
        if (restockFeedback) {
          restockFeedback.textContent = (res && res.message) || 'We will email you as soon as this piece returns.';
        }
        restockEmail.value = '';
      } catch (err) {
        if (restockFeedback) {
          restockFeedback.textContent = err.message || 'Unable to register restock alert.';
          restockFeedback.classList.add('is-error');
        }
      } finally {
        if (restockSubmit) restockSubmit.disabled = false;
      }
    });
  }

  updateUI();
    });
  });

  if (addBtn) {
    addBtn.addEventListener('click', async function () {
      const variantId = addBtn.getAttribute('data-ws-variant-id');
      if (!variantId || !Cart) return;

      addBtn.disabled = true;
      const prevLabel = addBtn.textContent;
      addBtn.textContent = 'Adding…';
      if (feedbackEl) feedbackEl.textContent = '';

      try {
        await Cart.addItem(variantId, 1);
        if (feedbackEl) feedbackEl.textContent = 'Added to your shopping bag.';
      } catch (err) {
        if (feedbackEl) feedbackEl.textContent = err.message || 'Could not add item to bag.';
      } finally {
        addBtn.disabled = false;
        addBtn.textContent = prevLabel;
      }
    });
  }

  if (restockForm && restockEmail) {
    restockForm.addEventListener('submit', async function (ev) {
      ev.preventDefault();
      const variantId = addBtn ? addBtn.getAttribute('data-ws-variant-id') : '';
      const email = restockEmail.value.trim();
      if (!variantId || !email) {
        if (restockFeedback) {
          restockFeedback.textContent = 'Please enter a valid email address.';
          restockFeedback.classList.add('is-error');
        }
        return;
      }
      if (restockSubmit) restockSubmit.disabled = true;
      if (restockFeedback) {
        restockFeedback.textContent = '';
        restockFeedback.classList.remove('is-error');
      }
      try {
        const res = await API.subscribeRestock(variantId, email);
        if (restockFeedback) {
          restockFeedback.textContent = (res && res.message) || 'We will email you as soon as this piece returns.';
        }
        restockEmail.value = '';
      } catch (err) {
        if (restockFeedback) {
          restockFeedback.textContent = err.message || 'Unable to register restock alert.';
          restockFeedback.classList.add('is-error');
        }
      } finally {
        if (restockSubmit) restockSubmit.disabled = false;
      }
    });
  }

  updateUI();
})(window, document);
