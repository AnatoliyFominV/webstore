/**
 * Single-page Checkout (Tochka Bank payment mode selection) & Order Confirmation poller.
 */
(function (window, document) {
  'use strict';

  const API = window.WebstoreAPI;
  const Cart = window.WebstoreCart;
  if (!API) return;

  /* --------------------------------------------------------------------------
   * 1. Checkout Page
   * ------------------------------------------------------------------------*/
  const checkoutRoot = document.querySelector('[data-ws-checkout]');
  if (checkoutRoot) {
    const form = checkoutRoot.querySelector('[data-ws-checkout-form]');
    const grid = checkoutRoot.querySelector('[data-ws-checkout-grid]');
    const emptyBox = checkoutRoot.querySelector('[data-ws-checkout-empty]');
    const errorBox = checkoutRoot.querySelector('[data-ws-checkout-error]');
    const submitBtn = checkoutRoot.querySelector('[data-ws-checkout-submit]');
    const addressWrap = checkoutRoot.querySelector('[data-ws-address-fields]');
    const summaryItemsEl = checkoutRoot.querySelector('[data-ws-summary-items]');
    const subtotalEl = checkoutRoot.querySelector('[data-ws-summary-subtotal]');
    const shippingEl = checkoutRoot.querySelector('[data-ws-summary-shipping]');
    const totalEl = checkoutRoot.querySelector('[data-ws-summary-total]');

    function updateRadioCardStyles(groupName) {
      checkoutRoot.querySelectorAll('input[name="' + groupName + '"]').forEach(function (input) {
        const card = input.closest('.ws-radio-card');
        if (card) card.classList.toggle('is-selected', input.checked);
      });
    }

    function syncShippingVisibility() {
      const checked = checkoutRoot.querySelector('input[name="shipping_method"]:checked');
      const method = checked ? checked.value : 'courier';
      const isPickup = method === 'pickup';
      if (addressWrap) {
        addressWrap.hidden = isPickup;
        addressWrap.querySelectorAll('input[name="city"], input[name="street"]').forEach(function (inp) {
          inp.required = !isPickup;
        });
      }
      updateRadioCardStyles('shipping_method');
    }

    function renderSummary(cart) {
      const items = (cart && Array.isArray(cart.items)) ? cart.items : [];
      if (items.length === 0) {
        if (grid) grid.hidden = true;
        if (emptyBox) emptyBox.hidden = false;
        return;
      }

      if (grid) grid.hidden = false;
      if (emptyBox) emptyBox.hidden = true;

      if (summaryItemsEl) {
        summaryItemsEl.innerHTML = items.map(function (it) {
          const variant = [it.color_name, it.size].filter(Boolean).join(' / ');
          return (
            '<li class="ws-summary-item">' +
              '<div>' +
                '<span class="ws-summary-item__title">' + API.escapeHtml(it.title) + '</span>' +
                '<span class="ws-summary-item__meta">' + API.escapeHtml(variant) + ' &times; ' + API.escapeHtml(it.quantity) + '</span>' +
              '</div>' +
              '<span class="ws-summary-item__price">' + API.escapeHtml(API.formatRub(it.line_total_kopecks || (it.unit_price_kopecks * it.quantity))) + '</span>' +
            '</li>'
          );
        }).join('');
      }

      if (subtotalEl) subtotalEl.textContent = API.formatRub(cart.subtotal_kopecks || 0);
      if (shippingEl) shippingEl.textContent = Number(cart.shipping_kopecks || 0) > 0 ? API.formatRub(cart.shipping_kopecks) : 'Complimentary';
      if (totalEl) totalEl.textContent = API.formatRub(cart.total_kopecks || cart.subtotal_kopecks || 0);
    }

    checkoutRoot.addEventListener('change', function (ev) {
      if (ev.target.name === 'shipping_method') {
        syncShippingVisibility();
      }
      if (ev.target.name === 'payment_mode') {
        updateRadioCardStyles('payment_mode');
      }
    });

    if (Cart) {
      Cart.subscribe(renderSummary);
      Cart.refresh();
    }
    syncShippingVisibility();
    updateRadioCardStyles('payment_mode');

    if (form) {
      form.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (errorBox) {
          errorBox.hidden = true;
          errorBox.textContent = '';
        }

        const fd = new FormData(form);
        const customerName = String(fd.get('customer_name') || '').trim();
        const customerEmail = String(fd.get('customer_email') || '').trim();
        const customerPhone = String(fd.get('customer_phone') || '').trim();
        const shippingMethod = String(fd.get('shipping_method') || 'courier');
        const paymentMode = String(fd.get('payment_mode') || 'card');
        const city = String(fd.get('city') || '').trim();
        const street = String(fd.get('street') || '').trim();

        if (!customerName || !customerEmail || !customerPhone) {
          if (errorBox) {
            errorBox.textContent = 'Please complete your name, email, and phone number.';
            errorBox.hidden = false;
          }
          return;
        }

        if (shippingMethod !== 'pickup' && (!city || !street)) {
          if (errorBox) {
            errorBox.textContent = 'Please provide your delivery city and street address.';
            errorBox.hidden = false;
          }
          return;
        }

        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'Connecting to Tochka Bank…';
        }

        try {
          const payload = {
            customer_name: customerName,
            customer_email: customerEmail,
            customer_phone: customerPhone,
            shipping_method: shippingMethod,
            shipping_address: {
              city: shippingMethod === 'pickup' ? 'Moscow' : city,
              street: shippingMethod === 'pickup' ? 'Atelier Showroom' : street,
              postal_code: String(fd.get('postal_code') || '').trim(),
              apartment: String(fd.get('apartment') || '').trim(),
            },
            customer_note: String(fd.get('customer_note') || '').trim(),
            payment_mode: paymentMode,
            payment_modes: [paymentMode],
          };

          const result = await API.checkout(payload);
          const redirectUrl = result.payment_link || result.paymentLink || result.order_url;

          if (redirectUrl) {
            API.clearCartToken();
            window.location.assign(redirectUrl);
            return;
          }

          throw new Error('Payment link was not returned by the server.');
        } catch (err) {
          if (errorBox) {
            errorBox.textContent = err.message || 'Unable to initiate checkout. Please try again.';
            errorBox.hidden = false;
          }
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Pay with Tochka Bank';
          }
        }
      });
    }
  }

  /* --------------------------------------------------------------------------
   * 2. Order Confirmation Page
   * ------------------------------------------------------------------------*/
  const confirmRoot = document.querySelector('[data-ws-order-confirmation]');
  if (confirmRoot) {
    const orderNumber = confirmRoot.getAttribute('data-ws-order-number') || '';
    const token = confirmRoot.getAttribute('data-ws-order-token') || '';
    const container = confirmRoot.querySelector('[data-ws-order-container]');

    function renderOrder(order) {
      if (!container || !order) return;
      const status = String(order.status || 'pending');
      const statusLabel = status.replace(/_/g, ' ').toUpperCase();
      const isPaid = ['paid', 'authorized', 'processing', 'shipped'].indexOf(status) !== -1;
      const items = Array.isArray(order.items) ? order.items : [];
      const shopUrl = (window.WebstoreConfig && window.WebstoreConfig.shopUrl) || '/shop/';

      const itemsHtml = items.map(function (it) {
        const title = it.title_snapshot || it.title || '';
        const variant = it.variant_snapshot || [it.color_name, it.size].filter(Boolean).join(' / ');
        return (
          '<li class="ws-order-item">' +
            '<div>' +
              '<span class="ws-order-item__title">' + API.escapeHtml(title) + '</span>' +
              '<span class="ws-order-item__meta">' + API.escapeHtml(variant) + ' &times; ' + API.escapeHtml(it.quantity || 1) + '</span>' +
            '</div>' +
            '<span class="ws-order-item__price">' + API.escapeHtml(API.formatRub(it.line_total_kopecks || 0)) + '</span>' +
          '</li>'
        );
      }).join('');

      const retryHtml = (!isPaid && order.tochka_payment_link)
        ? '<p class="ws-confirmation__retry"><a class="ws-btn ws-btn--primary" href="' + API.escapeHtml(order.tochka_payment_link) + '">Complete Payment via Tochka Bank</a></p>'
        : '';

      container.innerHTML =
        '<p class="ws-eyebrow">Order Confirmation</p>' +
        '<h1 class="ws-confirmation__title">' + (isPaid ? 'Thank you for your order' : 'Order Received') + '</h1>' +
        '<div class="ws-confirmation__meta">' +
          '<div><span class="ws-meta-label">Order Number</span><strong data-ws-order-num-display>' + API.escapeHtml(order.order_number || orderNumber) + '</strong></div>' +
          '<div><span class="ws-meta-label">Status</span><span class="ws-status-badge ws-status-badge--' + API.escapeHtml(status) + '" data-ws-order-status>' + API.escapeHtml(statusLabel) + '</span></div>' +
          '<div><span class="ws-meta-label">Total</span><strong>' + API.escapeHtml(API.formatRub(order.total_kopecks || 0)) + '</strong></div>' +
        '</div>' +
        (itemsHtml ? '<ul class="ws-order-items">' + itemsHtml + '</ul>' : '') +
        '<div class="ws-confirmation__details">' +
          '<p><strong>Client:</strong> ' + API.escapeHtml(order.customer_name || '') + ' (' + API.escapeHtml(order.customer_email || '') + ')</p>' +
          retryHtml +
        '</div>' +
        '<div class="ws-confirmation__actions"><a class="ws-btn ws-btn--outline" href="' + API.escapeHtml(shopUrl) + '">Continue Shopping</a></div>';
    }

    if (orderNumber && token) {
      let attempts = 0;
      const poll = async function () {
        try {
          const order = await API.getOrder(orderNumber, token);
          renderOrder(order);
          if (Cart) Cart.refresh();
          if (order && order.status === 'awaiting_payment' && attempts < 4) {
            attempts += 1;
            window.setTimeout(poll, 2000);
          }
        } catch (e) {
          // Leave SSR markup intact if present.
        }
      };
      poll();
    }
  }
})(window, document);
