/**
 * Global UI interactions: mobile navigation drawer & accessible modals.
 */
(function (window, document) {
  'use strict';

  const mobileNav = document.getElementById('ws-mobile-nav');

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

    const modalTrigger = ev.target.closest('[data-ws-modal-open]');
    if (modalTrigger) {
      ev.preventDefault();
      openModal(modalTrigger.getAttribute('data-ws-modal-open'));
      return;
    }

    if (ev.target.closest('[data-ws-modal-close]')) {
      closeAllModals();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      if (mobileNav && mobileNav.classList.contains('is-open')) {
        closeMobileNav();
      }
      closeAllModals();
    }
  });
})(window, document);
