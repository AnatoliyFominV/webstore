/**
 * Webstore Atelier REST API client for /wp-json/webstore/v1/*
 */
(function (window) {
  'use strict';

  const cfg = window.WebstoreConfig || {};
  const BASE = (cfg.restUrl || '/wp-json/webstore/v1').replace(/\/+$/, '');
  const TOKEN_KEY = 'ws_cart_token_backup';

  function getStoredCartToken() {
    try {
      return window.sessionStorage.getItem(TOKEN_KEY) || '';
    } catch (e) {
      return '';
    }
  }

  function setStoredCartToken(token) {
    if (!token) return;
    try {
      window.sessionStorage.setItem(TOKEN_KEY, String(token));
    } catch (e) {
      // Ignore storage errors in private mode.
    }
  }

  function clearStoredCartToken() {
    try {
      window.sessionStorage.removeItem(TOKEN_KEY);
    } catch (e) {
      // Ignore storage errors.
    }
  }

  function formatRub(kopecks) {
    const num = Number(kopecks || 0);
    const rubles = num / 100;
    const hasDecimals = num % 100 !== 0;
    const fixed = hasDecimals ? rubles.toFixed(2) : Math.round(rubles).toString();
    const parts = fixed.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return parts.join('.') + ' ₽';
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  async function request(path, options) {
    const opts = Object.assign({ method: 'GET', headers: {} }, options || {});
    const headers = Object.assign({ Accept: 'application/json' }, opts.headers);

    if (cfg.nonce) {
      headers['X-WP-Nonce'] = cfg.nonce;
    }

    const cartToken = getStoredCartToken();
    if (cartToken) {
      headers['X-WS-Cart-Token'] = cartToken;
    }

    let body = opts.body;
    if (body && typeof body === 'object' && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    const response = await window.fetch(BASE + path, {
      method: opts.method,
      headers: headers,
      body: body,
      credentials: 'same-origin',
    });

    const text = await response.text();
    let data = null;
    try {
      data = text ? JSON.parse(text) : null;
    } catch (e) {
      data = { message: text || 'Unexpected server response' };
    }

    if (data && data.cart_token) {
      setStoredCartToken(data.cart_token);
    }

    if (!response.ok) {
      const errMsg = (data && (data.message || data.error)) || 'Request failed (' + response.status + ')';
      const err = new Error(errMsg);
      err.status = response.status;
      err.data = data;
      throw err;
    }

    return data;
  }

  window.WebstoreAPI = {
    request: request,
    formatRub: formatRub,
    escapeHtml: escapeHtml,
    clearCartToken: clearStoredCartToken,

    getProducts: function (params) {
      const qs = new URLSearchParams();
      Object.keys(params || {}).forEach(function (k) {
        if (params[k] !== undefined && params[k] !== null && params[k] !== '') {
          qs.set(k, String(params[k]));
        }
      });
      const suffix = qs.toString() ? '?' + qs.toString() : '';
      return request('/products' + suffix);
    },

    getProduct: function (slug) {
      return request('/products/' + encodeURIComponent(slug));
    },

    getCart: function (shippingMethod) {
      const qs = shippingMethod ? '?shipping_method=' + encodeURIComponent(shippingMethod) : '';
      return request('/cart' + qs);
    },

    applyPromo: function (code, shippingMethod) {
      return request('/cart/promo', {
        method: 'POST',
        body: { code: String(code || '').trim(), shipping_method: shippingMethod || 'courier' },
      });
    },

    removePromo: function (shippingMethod) {
      const qs = shippingMethod ? '?shipping_method=' + encodeURIComponent(shippingMethod) : '';
      return request('/cart/promo' + qs, {
        method: 'DELETE',
      });
    },

    addCartItem: function (variantId, quantity) {
      return request('/cart/items', {
        method: 'POST',
        body: { variant_id: Number(variantId), quantity: Number(quantity || 1) },
      });
    },

    updateCartItem: function (itemId, quantity) {
      return request('/cart/items/' + encodeURIComponent(itemId), {
        method: 'PATCH',
        body: { quantity: Number(quantity) },
      });
    },

    removeCartItem: function (itemId) {
      return request('/cart/items/' + encodeURIComponent(itemId), {
        method: 'DELETE',
      });
    },

    checkout: function (payload) {
      return request('/checkout', {
        method: 'POST',
        body: payload,
      });
    },

    getOrder: function (orderNumber, token) {
      const qs = new URLSearchParams({ token: String(token || '') });
      return request('/orders/' + encodeURIComponent(orderNumber) + '?' + qs.toString());
    },

    retryOrderPayment: function (orderNumber, token, paymentMode) {
      const body = { token: String(token || '') };
      if (paymentMode) {
        body.payment_mode = paymentMode;
        body.payment_modes = [paymentMode];
      }
      return request('/orders/' + encodeURIComponent(orderNumber) + '/retry-payment', {
        method: 'POST',
        body: body,
      });
    },

    restoreOrderCart: function (orderNumber, token) {
      return request('/orders/' + encodeURIComponent(orderNumber) + '/restore-cart', {
        method: 'POST',
        body: { token: String(token || '') },
      });
    },

    subscribeRestock: function (variantId, email) {
      return request('/restock-alerts', {
        method: 'POST',
        body: { variant_id: Number(variantId), email: String(email || '').trim() },
      });
    },

    lookupOrder: function (orderNumber, email) {
      return request('/orders/lookup', {
        method: 'POST',
        body: {
          order_number: String(orderNumber || '').trim(),
          email: String(email || '').trim(),
        },
      });
    },

    subscribeNewsletter: function (email, locale) {
      return request('/newsletter', {
        method: 'POST',
        body: {
          email: String(email || '').trim(),
          locale: locale || (cfg.lang || 'en'),
        },
      });
    },
  };
})(window);
