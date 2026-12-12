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
    const discountRowEl = checkoutRoot.querySelector('[data-ws-summary-discount-row]');
    const discountLabelEl = checkoutRoot.querySelector('[data-ws-summary-discount-label]');
    const discountEl = checkoutRoot.querySelector('[data-ws-summary-discount]');
    const shippingEl = checkoutRoot.querySelector('[data-ws-summary-shipping]');
    const totalEl = checkoutRoot.querySelector('[data-ws-summary-total]');
    const promoInput = checkoutRoot.querySelector('[data-ws-promo-input]');
    const promoApplyBtn = checkoutRoot.querySelector('[data-ws-promo-apply]');
    const promoRemoveBtn = checkoutRoot.querySelector('[data-ws-promo-remove]');
    const promoFeedback = checkoutRoot.querySelector('[data-ws-promo-feedback]');
    const failedOrder = checkoutRoot.getAttribute('data-ws-failed-order') || '';
    const failedToken = checkoutRoot.getAttribute('data-ws-failed-token') || '';
    const recoveryCard = checkoutRoot.querySelector('[data-ws-recovery-card]');
    const retryBtn = checkoutRoot.querySelector('[data-ws-retry-payment]');
    const restoreBtn = checkoutRoot.querySelector('[data-ws-restore-cart]');
    const recoveryFeedback = checkoutRoot.querySelector('[data-ws-recovery-feedback]');
    const giftWrapCheckbox = checkoutRoot.querySelector('[data-ws-gift-wrap]');
    const giftNoteWrap = checkoutRoot.querySelector('[data-ws-gift-note-wrap]');

    function getSelectedShippingMethod() {
      const checked = checkoutRoot.querySelector('input[name="shipping_method"]:checked');
      return checked ? checked.value : 'courier';
    }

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
      const hasRecovery = Boolean(failedOrder && failedToken && recoveryCard && !recoveryCard.hidden);
      if (items.length === 0) {
        if (grid) grid.hidden = true;
        if (emptyBox) emptyBox.hidden = hasRecovery;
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
      const disc = Number(cart.discount_kopecks || 0);
      if (discountRowEl && discountEl) {
        if (disc > 0) {
          discountRowEl.hidden = false;
          if (discountLabelEl) {
            discountLabelEl.textContent = cart.promo_code ? 'Discount (' + cart.promo_code + ')' : 'Discount';
          }
          discountEl.textContent = '−' + API.formatRub(disc);
        } else {
          discountRowEl.hidden = true;
        }
      }
      if (promoInput && promoApplyBtn && promoRemoveBtn) {
        if (cart.promo_code) {
          promoInput.value = cart.promo_code;
          promoInput.disabled = true;
          promoApplyBtn.hidden = true;
          promoRemoveBtn.hidden = false;
        } else {
          promoInput.disabled = false;
          promoApplyBtn.hidden = false;
          promoRemoveBtn.hidden = true;
        }
      }
      if (shippingEl) shippingEl.textContent = Number(cart.shipping_kopecks || 0) > 0 ? API.formatRub(cart.shipping_kopecks) : 'Complimentary';
      if (totalEl) totalEl.textContent = API.formatRub(cart.total_kopecks || cart.subtotal_kopecks || 0);
    }

    checkoutRoot.addEventListener('change', function (ev) {
      if (ev.target.name === 'shipping_method') {
        syncShippingVisibility();
        if (Cart) Cart.refresh(getSelectedShippingMethod());
      }
      if (ev.target.name === 'payment_mode') {
        updateRadioCardStyles('payment_mode');
      }
      if (ev.target === giftWrapCheckbox && giftNoteWrap) {
        giftNoteWrap.hidden = !giftWrapCheckbox.checked;
      }
    });

    if (retryBtn && failedOrder && failedToken) {
      retryBtn.addEventListener('click', async function () {
        retryBtn.disabled = true;
        retryBtn.textContent = 'Connecting to Tochka Bank…';
        if (recoveryFeedback) recoveryFeedback.textContent = '';
        try {
          const res = await API.retryOrderPayment(failedOrder, failedToken);
          const link = res && (res.payment_link || res.paymentLink);
          if (link) {
            window.location.assign(link);
            return;
          }
          throw new Error('Could not retrieve payment link.');
        } catch (err) {
          if (recoveryFeedback) recoveryFeedback.textContent = err.message || 'Unable to retry payment.';
          retryBtn.disabled = false;
          retryBtn.textContent = 'Retry Payment via Tochka Bank';
        }
      });
    }

    if (restoreBtn && failedOrder && failedToken) {
      restoreBtn.addEventListener('click', async function () {
        restoreBtn.disabled = true;
        restoreBtn.textContent = 'Restoring Bag…';
        if (recoveryFeedback) recoveryFeedback.textContent = '';
        try {
          const restoredCart = await API.restoreOrderCart(failedOrder, failedToken);
          if (recoveryCard) recoveryCard.hidden = true;
          if (Cart && Cart.applyState) Cart.applyState(restoredCart);
          const cleanUrl = new URL(window.location.href);
          cleanUrl.searchParams.delete('payment_failed');
          cleanUrl.searchParams.delete('order');
          cleanUrl.searchParams.delete('token');
          window.history.replaceState({}, '', cleanUrl.toString());
        } catch (err) {
          if (recoveryFeedback) recoveryFeedback.textContent = err.message || 'Unable to restore shopping bag.';
          restoreBtn.disabled = false;
          restoreBtn.textContent = 'Restore Bag & Edit Details';
        }
      });
    }

    if (promoApplyBtn && promoInput) {
      promoApplyBtn.addEventListener('click', async function () {
        const code = promoInput.value.trim();
        if (!code) return;
        promoApplyBtn.disabled = true;
        if (promoFeedback) {
          promoFeedback.textContent = '';
          promoFeedback.classList.remove('is-error');
        }
        try {
          const updated = await API.applyPromo(code, getSelectedShippingMethod());
          if (Cart && Cart.applyState) Cart.applyState(updated);
          if (promoFeedback) {
            promoFeedback.textContent = updated.promo_label
              ? 'Applied: ' + updated.promo_code + ' (' + updated.promo_label + ')'
              : 'Promo code applied.';
          }
        } catch (err) {
          if (promoFeedback) {
            promoFeedback.textContent = err.message || 'Invalid promo code.';
            promoFeedback.classList.add('is-error');
          }
        } finally {
          promoApplyBtn.disabled = false;
        }
      });
    }

    if (promoRemoveBtn) {
      promoRemoveBtn.addEventListener('click', async function () {
        promoRemoveBtn.disabled = true;
        try {
          const updated = await API.removePromo(getSelectedShippingMethod());
          if (promoInput) promoInput.value = '';
          if (Cart && Cart.applyState) Cart.applyState(updated);
          if (promoFeedback) {
            promoFeedback.textContent = 'Promo code removed.';
            promoFeedback.classList.remove('is-error');
          }
        } catch (err) {
          if (promoFeedback) {
            promoFeedback.textContent = err.message || 'Could not remove promo code.';
            promoFeedback.classList.add('is-error');
          }
        } finally {
          promoRemoveBtn.disabled = false;
        }
      });
    }

    if (Cart) {
      Cart.subscribe(renderSummary);
      Cart.refresh(getSelectedShippingMethod());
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

        const noteParts = [];
        if (fd.get('gift_wrapping')) {
          const gn = String(fd.get('gift_note') || '').trim();
          noteParts.push(gn ? 'Linen gift wrap: ' + gn : 'Complimentary linen gift wrapping');
        }
        if (fd.get('quiet_confirmation')) {
          noteParts.push('Quiet confirmation (Email/SMS only)');
        }
        const rawNote = String(fd.get('customer_note') || '').trim();
        if (rawNote) noteParts.push(rawNote);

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
            customer_note: noteParts.join(' | '),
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

      const subK = Number(order.subtotal_kopecks || 0);
      const discK = Number(order.discount_kopecks || 0);
      const shipK = Number(order.shipping_kopecks || 0);
      const totK = Number(order.total_kopecks || 0);
      const shipMethod = String(order.shipping_method || 'courier');
      const shipMethodLabel = shipMethod.charAt(0).toUpperCase() + shipMethod.slice(1);
      const addr = order.shipping_address || {};
      const addrStr = [addr.city, addr.street, addr.apartment ? 'apt. ' + addr.apartment : '', addr.postal_code]
        .filter(Boolean)
        .join(', ');

      const totalsHtml =
        '<dl class="ws-summary-totals ws-confirmation__totals">' +
          '<div><dt>Subtotal</dt><dd>' + API.escapeHtml(API.formatRub(subK)) + '</dd></div>' +
          (discK > 0 ? '<div class="ws-summary-totals__discount"><dt>Discount</dt><dd>&minus;' + API.escapeHtml(API.formatRub(discK)) + '</dd></div>' : '') +
          '<div><dt>Shipping (' + API.escapeHtml(shipMethodLabel) + ')</dt><dd>' + (shipK > 0 ? API.escapeHtml(API.formatRub(shipK)) : 'Complimentary') + '</dd></div>' +
          '<div class="ws-summary-totals__total"><dt>Total</dt><dd>' + API.escapeHtml(API.formatRub(totK)) + '</dd></div>' +
        '</dl>';

      const trackUrl = (window.WebstoreConfig && window.WebstoreConfig.trackOrderUrl) || '/track-order/';
      const noteHtml = order.customer_note
        ? '<p data-ws-order-note><strong>Preferences / Note:</strong> ' + API.escapeHtml(order.customer_note) + '</p>'
        : '';

      container.innerHTML =
        '<p class="ws-eyebrow">Order Confirmation</p>' +
        '<h1 class="ws-confirmation__title">' + (isPaid ? 'Thank you for your order' : 'Order Received') + '</h1>' +
        '<div class="ws-confirmation__meta">' +
          '<div><span class="ws-meta-label">Order Number</span><strong data-ws-order-num-display>' + API.escapeHtml(order.order_number || orderNumber) + '</strong></div>' +
          '<div><span class="ws-meta-label">Status</span><span class="ws-status-badge ws-status-badge--' + API.escapeHtml(status) + '" data-ws-order-status>' + API.escapeHtml(statusLabel) + '</span></div>' +
          '<div><span class="ws-meta-label">Total</span><strong>' + API.escapeHtml(API.formatRub(totK)) + '</strong></div>' +
        '</div>' +
        (itemsHtml ? '<ul class="ws-order-items">' + itemsHtml + '</ul>' : '') +
        totalsHtml +
        '<div class="ws-confirmation__details">' +
          '<p><strong>Client:</strong> ' + API.escapeHtml(order.customer_name || '') + ' (' + API.escapeHtml(order.customer_email || '') + ')</p>' +
          (addrStr ? '<p><strong>Delivery:</strong> ' + API.escapeHtml(addrStr) + '</p>' : '') +
          noteHtml +
          retryHtml +
        '</div>' +
        '<div class="ws-confirmation__actions">' +
          '<a class="ws-btn ws-btn--outline" href="' + API.escapeHtml(shopUrl) + '">Continue Shopping</a>' +
          '<a class="ws-text-link" href="' + API.escapeHtml(trackUrl) + '">Track Another Order</a>' +
        '</div>';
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

  /* --------------------------------------------------------------------------
   * 3. Track Order Self-Service Lookup Page (/track-order/)
   * ------------------------------------------------------------------------*/
  const trackRoot = document.querySelector('[data-ws-track-order]');
  if (trackRoot) {
    const trackForm = trackRoot.querySelector('[data-ws-track-form]');
    const trackError = trackRoot.querySelector('[data-ws-track-error]');
    const trackResult = trackRoot.querySelector('[data-ws-track-result]');
    const trackSubmit = trackRoot.querySelector('[data-ws-track-submit]');

    if (trackForm) {
      trackForm.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (trackError) {
          trackError.hidden = true;
          trackError.textContent = '';
        }
        if (trackResult) trackResult.hidden = true;

        const fd = new FormData(trackForm);
        const orderNumber = String(fd.get('order_number') || '').trim();
        const email = String(fd.get('email') || '').trim();
        if (!orderNumber || !email) {
          if (trackError) {
            trackError.textContent = 'Please enter both your order number and email address.';
            trackError.hidden = false;
          }
          return;
        }

        if (trackSubmit) trackSubmit.disabled = true;
        try {
          const order = await API.lookupOrder(orderNumber, email);
          if (trackResult && order) {
            const status = String(order.status || 'pending');
            const statusLabel = status.replace(/_/g, ' ').toUpperCase();
            const items = Array.isArray(order.items) ? order.items : [];
            const itemsHtml = items.map(function (it) {
              return (
                '<li class="ws-order-item">' +
                  '<div><span class="ws-order-item__title">' + API.escapeHtml(it.title_snapshot || it.title || '') + '</span>' +
                  '<span class="ws-order-item__meta">' + API.escapeHtml(it.variant_snapshot || '') + ' &times; ' + API.escapeHtml(it.quantity || 1) + '</span></div>' +
                  '<span class="ws-order-item__price">' + API.escapeHtml(API.formatRub(it.line_total_kopecks || 0)) + '</span>' +
                '</li>'
              );
            }).join('');

            const retryLink = order.payment_link || order.tochka_payment_link;
            const actionsHtml =
              '<div class="ws-confirmation__actions">' +
                (order.order_url ? '<a class="ws-btn ws-btn--outline" href="' + API.escapeHtml(order.order_url) + '">View Full Receipt</a>' : '') +
                (order.retry_available && retryLink ? '<a class="ws-btn ws-btn--primary" href="' + API.escapeHtml(retryLink) + '">Retry Payment via Tochka Bank</a>' : '') +
              '</div>';

            trackResult.innerHTML =
              '<div class="ws-confirmation__meta">' +
                '<div><span class="ws-meta-label">Order Number</span><strong>' + API.escapeHtml(order.order_number) + '</strong></div>' +
                '<div><span class="ws-meta-label">Status</span><span class="ws-status-badge ws-status-badge--' + API.escapeHtml(status) + '" data-ws-track-status>' + API.escapeHtml(statusLabel) + '</span></div>' +
                '<div><span class="ws-meta-label">Total</span><strong>' + API.escapeHtml(API.formatRub(order.total_kopecks || 0)) + '</strong></div>' +
              '</div>' +
              (itemsHtml ? '<ul class="ws-order-items">' + itemsHtml + '</ul>' : '') +
              (order.customer_note ? '<p class="ws-track__note"><strong>Preferences / Note:</strong> ' + API.escapeHtml(order.customer_note) + '</p>' : '') +
              actionsHtml;
            trackResult.hidden = false;
          }
        } catch (err) {
          if (trackError) {
            trackError.textContent = err.message || 'We could not find an order matching those details.';
            trackError.hidden = false;
          }
        } finally {
          if (trackSubmit) trackSubmit.disabled = false;
        }
      });
    }
  }
})(window, document);
