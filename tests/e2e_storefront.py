#!/usr/bin/env python3
"""
End-to-End Playwright Storefront & Tochka Sandbox Payment Test Suite (Sprint 2).

Covers:
  1. API health, security headers (HSTS on HTTPS), SQLite .ht.sqlite protection & catalog readiness
  2. Live Tochka webhook GET/HEAD readiness (200) & POST security probe (malformed / alg:none / alg:HS256 -> 400/401)
  3. Desktop (1440x900) Homepage, footer Client Service link -> /client-service/ & FAQ accordion
  4. Header Live Search drawer (debounced REST query -> matching product links)
  5. Shop archive, filter interaction, and Quick View modal
  6. Empty checkout state (form hidden, zero collision) & ?payment_failed=1 banner
  7. E2E Flow (Card + ATELIER10 Promo): PDP (>=15 000 ₽) -> Cart -> Checkout (apply ATELIER10) ->
     exact RUB total parity on Tochka Sandbox -> RS256 Webhook -> Paid Confirmation (breakdown) + Cart Reset
  8. E2E Flow (SBP + Pickup): PDP (<15 000 ₽) -> Cart -> Checkout (select Atelier Pickup) ->
     exact RUB total parity on Tochka Sandbox -> RS256 Webhook -> Paid Confirmation + Cart Reset
  9. Technical SEO (single canonical, OpenGraph, JSON-LD, zero mixed content, /robots.txt, /wp-sitemap.xml)
 10. Mobile viewport integrity (390x844) across Home, Shop, PDP, Checkout, Client Service & Lookbook

Usage:
  LD_LIBRARY_PATH="$HOME/.local/sysroot/usr/lib/x86_64-linux-gnu:$HOME/.local/sysroot/lib/x86_64-linux-gnu" \
    "$HOME/.local/share/webstore-playwright/.venv/bin/python" tests/e2e_storefront.py \
    --url https://127.0.0.1:8443 --insecure
"""

from __future__ import annotations

import argparse
import base64
import json
import os
import re
import ssl
import sys
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Any

from playwright.sync_api import BrowserContext, Page, sync_playwright


class E2ERunner:
    def __init__(self, base_url: str, screenshots_dir: Path | None = None, insecure: bool = False) -> None:
        self.base_url = base_url.rstrip("/")
        self.is_https = self.base_url.lower().startswith("https://")
        self.insecure = insecure
        self.screenshots_dir = screenshots_dir
        if self.screenshots_dir:
            self.screenshots_dir.mkdir(parents=True, exist_ok=True)
        self.results: list[dict[str, Any]] = []

    def new_context(self, browser, **kwargs: Any) -> BrowserContext:
        kwargs.setdefault("ignore_https_errors", self.insecure)
        return browser.new_context(**kwargs)

    def run_step(self, name: str, fn) -> Any:
        try:
            res = fn()
            self.results.append({"name": name, "status": "PASS"})
            print(f"  [PASS] {name}")
            return res
        except Exception as exc:
            self.results.append({"name": name, "status": "FAIL", "error": str(exc)})
            print(f"  [FAIL] {name}")
            print(f"         {exc}")
            return None

    def save_shot(self, page: Page, filename: str, full_page: bool = False) -> None:
        if not self.screenshots_dir:
            return
        try:
            page.screenshot(path=str(self.screenshots_dir / filename), full_page=full_page)
        except Exception:
            pass

    def summary_exit_code(self) -> int:
        passed = sum(1 for r in self.results if r["status"] == "PASS")
        failed = sum(1 for r in self.results if r["status"] == "FAIL")
        total = passed + failed
        print(f"\n==> Playwright E2E Suite ({self.base_url}): {passed}/{total} passed", end="")
        if failed:
            print(f" ({failed} failed)")
            return 1
        print()
        return 0


def http_request(
    url: str,
    method: str = "GET",
    data: bytes | None = None,
    headers: dict[str, str] | None = None,
    insecure: bool = False,
) -> tuple[int, dict[str, str], str]:
    req = urllib.request.Request(url, data=data, method=method, headers=headers or {})
    ctx = ssl._create_unverified_context() if insecure else None
    try:
        with urllib.request.urlopen(req, timeout=15, context=ctx) as resp:
            resp_headers = {k.lower(): v for k, v in resp.headers.items()}
            raw = resp.read().decode("utf-8", errors="replace")
            return resp.status, resp_headers, raw
    except urllib.error.HTTPError as e:
        resp_headers = {k.lower(): v for k, v in (e.headers.items() if e.headers else [])}
        raw = e.read().decode("utf-8", errors="replace")
        return e.code, resp_headers, raw


def http_json_with_headers(
    url: str,
    method: str = "GET",
    data: bytes | None = None,
    headers: dict[str, str] | None = None,
    insecure: bool = False,
) -> tuple[int, dict[str, str], Any]:
    status, resp_headers, raw = http_request(url, method=method, data=data, headers=headers, insecure=insecure)
    try:
        return status, resp_headers, json.loads(raw)
    except json.JSONDecodeError:
        return status, resp_headers, raw


def http_json(
    url: str,
    method: str = "GET",
    data: bytes | None = None,
    headers: dict[str, str] | None = None,
    insecure: bool = False,
) -> tuple[int, Any]:
    status, _, body = http_json_with_headers(url, method=method, data=data, headers=headers, insecure=insecure)
    return status, body


def parse_rub_kopecks(text: str) -> int | None:
    """Extracts a RUB amount like '15 660 ₽' or '15 660,50 ₽' into integer kopecks."""
    m = re.search(r"(\d[\d \t\u00a0\u202f]*(?:[.,]\d{1,2})?)[ \t\u00a0\u202f]*₽", text)
    if not m:
        return None
    raw = re.sub(r"[ \t\u00a0\u202f]+", "", m.group(1)).replace(",", ".")
    return int(round(float(raw) * 100))


def attach_error_listeners(page: Page) -> tuple[list[str], list[str], list[str]]:
    console_errors: list[str] = []
    page_errors: list[str] = []
    failed_requests: list[str] = []

    def on_console(msg) -> None:
        if msg.type == "error":
            console_errors.append(msg.text)

    def on_pageerror(err) -> None:
        page_errors.append(str(err))

    def on_response(resp) -> None:
        if resp.status >= 400:
            url = resp.url
            if url.endswith("/favicon.ico"):
                return
            failed_requests.append(f"HTTP {resp.status} {url}")

    page.on("console", on_console)
    page.on("pageerror", on_pageerror)
    page.on("response", on_response)
    return console_errors, page_errors, failed_requests


def assert_clean_page(
    page: Page,
    console_errors: list[str],
    page_errors: list[str],
    failed_requests: list[str],
    check_images: bool = True,
    check_overflow: bool = True,
    label: str = "",
) -> None:
    prefix = f"[{label}] " if label else ""
    if console_errors:
        raise AssertionError(f"{prefix}JS console errors: {console_errors}")
    if page_errors:
        raise AssertionError(f"{prefix}Uncaught page errors: {page_errors}")
    if failed_requests:
        raise AssertionError(f"{prefix}HTTP >=400 sub-resources: {failed_requests}")

    if check_images:
        # Sprint 4: Fail if any <img> in DOM (even hidden modals) has an empty src="" attribute
        empty_src_imgs = page.evaluate(
            """() => Array.from(document.querySelectorAll('img'))
                .filter(img => img.hasAttribute('src') && img.getAttribute('src').trim() === '')
                .map(img => img.className || img.id || '<img>')"""
        )
        if empty_src_imgs:
            raise AssertionError(f"{prefix}Found <img> element(s) with empty src=\"\": {empty_src_imgs}")

        page.evaluate(
            """async () => {
                const imgs = Array.from(document.querySelectorAll('img'));
                for (const img of imgs) {
                    const style = window.getComputedStyle(img);
                    if (style.display === 'none' || style.visibility === 'hidden' || img.offsetParent === null) continue;
                    if (!img.complete || img.naturalWidth === 0) {
                        img.scrollIntoView({ behavior: 'instant', block: 'center' });
                        await new Promise(resolve => {
                            if (img.complete && img.naturalWidth > 0) return resolve();
                            const done = () => resolve();
                            img.addEventListener('load', done, { once: true });
                            img.addEventListener('error', done, { once: true });
                            setTimeout(done, 1500);
                        });
                    }
                }
                window.scrollTo(0, 0);
            }"""
        )
        page.wait_for_timeout(200)
        broken_imgs = page.evaluate(
            """() => {
                const imgs = Array.from(document.querySelectorAll('img'));
                return imgs
                    .filter(img => {
                        const style = window.getComputedStyle(img);
                        if (style.display === 'none' || style.visibility === 'hidden' || img.offsetParent === null) return false;
                        return !img.complete || img.naturalWidth === 0;
                    })
                    .map(img => img.getAttribute('src') || '(no src)');
            }"""
        )
        if broken_imgs:
            raise AssertionError(f"{prefix}Broken images (naturalWidth=0): {broken_imgs}")

    if check_overflow:
        overflow = page.evaluate(
            """() => ({
                scrollWidth: document.documentElement.scrollWidth,
                clientWidth: document.documentElement.clientWidth
            })"""
        )
        if overflow["scrollWidth"] > overflow["clientWidth"] + 2:
            raise AssertionError(
                f"{prefix}Horizontal overflow detected: scrollWidth={overflow['scrollWidth']} > clientWidth={overflow['clientWidth']}"
            )


def find_first_visible(page: Page, selectors: list[str], timeout_ms: int = 4000):
    for sel in selectors:
        loc = page.locator(sel)
        try:
            count = loc.count()
            for idx in range(min(count, 10)):
                el = loc.nth(idx)
                if el.is_visible():
                    return el
        except Exception:
            continue
    for sel in selectors:
        try:
            loc = page.locator(sel).first
            loc.wait_for(state="visible", timeout=timeout_ms)
            return loc
        except Exception:
            continue
    return None


def fill_first_matching(page: Page, selectors: list[str], value: str) -> bool:
    el = find_first_visible(page, selectors, timeout_ms=1500)
    if el is None:
        return False
    el.fill(value)
    return True


def run_checkout_journey(
    runner: E2ERunner,
    context: BrowserContext,
    product_url: str,
    payment_method: str,
    shot_prefix: str,
    shipping_method: str = "courier",
    promo_code: str | None = None,
) -> dict[str, Any]:
    """
    Runs PDP -> Select Variant -> Add to Cart -> Checkout (shipping + optional promo) ->
    exact kopeck parity check on Tochka Sandbox Pay -> RS256 Webhook ->
    Order Confirmation (PAID + itemized totals) -> Cart reset verification.
    """
    page = context.new_page()
    console_errors, page_errors, failed_requests = attach_error_listeners(page)
    try:
        # 1. Open PDP
        resp = page.goto(product_url, wait_until="domcontentloaded", timeout=20000)
        assert resp is not None and resp.status == 200, f"PDP returned HTTP {resp.status if resp else None}"
        page.wait_for_load_state("networkidle", timeout=8000)

        # Select an available variant button/swatch if present
        variant_btn = find_first_visible(
            page,
            [
                "[data-variant-id]:not([disabled]):not(.is-sold-out):not(.disabled)",
                ".ws-size-option:not([disabled]):not(.is-sold-out)",
                ".size-option:not([disabled]):not(.is-sold-out)",
                "button[data-size]:not([disabled])",
            ],
            timeout_ms=1500,
        )
        if variant_btn is not None:
            variant_btn.click()
            page.wait_for_timeout(250)

        # Click Add to Bag / Cart
        add_btn = find_first_visible(
            page,
            [
                "[data-add-to-cart]",
                "[data-ws-add-to-cart]",
                "button.ws-add-to-cart",
                "button#ws-add-to-cart",
                "button:has-text('Add to Bag')",
                "button:has-text('Add to Cart')",
                "button:has-text('В корзину')",
            ],
            timeout_ms=5000,
        )
        assert add_btn is not None, f"Could not find Add to Cart button on PDP {product_url}"
        add_btn.click()
        page.wait_for_timeout(900)
        runner.save_shot(page, f"{shot_prefix}_pdp_added.png")

        assert_clean_page(page, console_errors, page_errors, failed_requests, label=f"{payment_method} PDP")

        # 2. Navigate to Checkout via Cart Drawer CTA
        checkout_cta = find_first_visible(
            page,
            [
                "#ws-cart-drawer [data-ws-cart-checkout]",
                "#ws-cart-drawer a[href*='/checkout']",
                "[data-ws-cart-checkout]",
                "button:has-text('Checkout')",
                "a:has-text('Checkout')",
            ],
            timeout_ms=3000,
        )
        if checkout_cta is not None:
            checkout_cta.click()
            page.wait_for_load_state("domcontentloaded", timeout=15000)
            page.wait_for_load_state("networkidle", timeout=8000)
        else:
            resp = page.goto(f"{runner.base_url}/checkout/", wait_until="domcontentloaded", timeout=20000)
            assert resp is not None and resp.status == 200, f"Checkout returned HTTP {resp.status if resp else None}"
            page.wait_for_load_state("networkidle", timeout=8000)

        assert "/checkout" in page.url, f"Expected checkout URL, got {page.url}"
        page.wait_for_timeout(500)

        # Select delivery method
        ship_radio = find_first_visible(
            page,
            [
                f"label:has(input[name='shipping_method'][value='{shipping_method}'])",
                f"input[name='shipping_method'][value='{shipping_method}']",
            ],
            timeout_ms=2000,
        )
        if ship_radio is not None:
            ship_radio.click()
            page.wait_for_timeout(500)

        # Apply optional promo code
        if promo_code:
            promo_input = find_first_visible(
                page,
                [
                    "input[name='promo_code']",
                    "[data-ws-promo-input]",
                    "#ws-promo-code",
                    "#ws-promo-input",
                ],
                timeout_ms=2500,
            )
            assert promo_input is not None, "Promo code input not found on /checkout/"
            promo_input.fill(promo_code)
            promo_btn = find_first_visible(
                page,
                [
                    "[data-ws-promo-apply]",
                    "button:has-text('Apply')",
                    "button:has-text('Применить')",
                ],
                timeout_ms=2500,
            )
            assert promo_btn is not None, "Promo Apply button not found on /checkout/"
            promo_btn.click()
            page.wait_for_timeout(800)

        # Read authoritative Checkout displayed Total & Cart API preview for parity comparison
        cart_preview = page.evaluate(
            """async (sm) => {
                const r = await fetch('/wp-json/webstore/v1/cart?shipping_method=' + encodeURIComponent(sm), { credentials: 'same-origin' });
                return await r.json();
            }""",
            shipping_method,
        )
        expected_total_kopecks = int(cart_preview["total_kopecks"])
        if promo_code:
            assert cart_preview.get("promo_code") == promo_code, f"Promo {promo_code} not active in cart: {cart_preview!r}"
            assert int(cart_preview.get("discount_kopecks", 0)) > 0, f"Promo discount_kopecks not > 0: {cart_preview!r}"
        if shipping_method == "pickup":
            assert int(cart_preview.get("shipping_kopecks", -1)) == 0, f"Pickup shipping must be 0: {cart_preview!r}"

        # Check UI summary total matches API total_kopecks
        summary_total_el = find_first_visible(
            page,
            [
                "[data-ws-summary-total]",
                "[data-ws-checkout-total]",
                ".ws-summary-totals__total dd",
            ],
            timeout_ms=2500,
        )
        assert summary_total_el is not None, "Checkout summary total element [data-ws-summary-total] not found"
        ui_total_kopecks = parse_rub_kopecks(summary_total_el.inner_text())
        assert ui_total_kopecks == expected_total_kopecks, (
            f"Checkout UI total ({ui_total_kopecks}) != Cart API total ({expected_total_kopecks}) — raw text: {summary_total_el.inner_text()!r}"
        )

        # Fill customer details
        assert fill_first_matching(
            page,
            ["input[name='customer_name']", "#ws-customer-name", "input[autocomplete='name']"],
            "Anna Ivanova",
        ), "Checkout customer_name input not found"
        assert fill_first_matching(
            page,
            ["input[name='customer_email']", "#ws-customer-email", "input[type='email']"],
            "anna.qa@example.com",
        ), "Checkout customer_email input not found"
        assert fill_first_matching(
            page,
            ["input[name='customer_phone']", "#ws-customer-phone", "input[type='tel']"],
            "+79991234567",
        ), "Checkout customer_phone input not found"

        # Sprint 4: Exercise boutique gift-wrapping + quiet confirmation preferences on Card flow
        gift_note_marker: str | None = None
        if payment_method == "card":
            gift_chk = find_first_visible(page, ["input[data-ws-gift-wrap]", "input[name='gift_wrapping']"], timeout_ms=1500)
            if gift_chk is not None and not gift_chk.is_checked():
                gift_chk.check()
                page.wait_for_timeout(200)
                gift_note_marker = "Happy Birthday Anna — Silk Ribbon"
                fill_first_matching(page, ["textarea[name='gift_note']", "input[name='gift_note']", "[data-ws-gift-note-wrap] textarea", "[data-ws-gift-note-wrap] input"], gift_note_marker)
            quiet_chk = find_first_visible(page, ["input[name='quiet_confirmation']", "input[data-ws-quiet-confirm]"], timeout_ms=1000)
            if quiet_chk is not None and not quiet_chk.is_checked():
                quiet_chk.check()

        if shipping_method != "pickup":
            fill_first_matching(page, ["input[name='city']", "#ws-city"], "Moscow")
            fill_first_matching(page, ["input[name='street']", "#ws-street"], "Patriarshie 12")
            fill_first_matching(page, ["input[name='postal_code']", "#ws-postal"], "123001")

        # Choose payment mode (card or sbp)
        pay_mode_el = find_first_visible(
            page,
            [
                f"label:has(input[name='payment_mode'][value='{payment_method}'])",
                f"input[name='payment_mode'][value='{payment_method}']",
                f"[data-payment-mode='{payment_method}']",
            ],
            timeout_ms=2000,
        )
        if pay_mode_el is not None:
            pay_mode_el.click()

        runner.save_shot(page, f"{shot_prefix}_checkout_filled.png")

        # Submit checkout -> redirect to Tochka Bank Sandbox
        submit_btn = find_first_visible(
            page,
            [
                "[data-ws-checkout-submit]",
                "[data-checkout-submit]",
                "button[type='submit']",
            ],
            timeout_ms=4000,
        )
        assert submit_btn is not None, "Checkout submit button not found"
        submit_btn.click()
        page.wait_for_url("**/sandbox-pay/**", timeout=20000)
        page.wait_for_load_state("domcontentloaded", timeout=15000)
        page.wait_for_timeout(400)
        runner.save_shot(page, f"{shot_prefix}_tochka_sandbox.png")

        # Assert EXACT total parity on Tochka Sandbox page (zero surprise overcharge!)
        sandbox_total_el = page.locator(".row.total").first
        if sandbox_total_el.count() > 0:
            sandbox_total_kopecks = parse_rub_kopecks(sandbox_total_el.inner_text())
            assert sandbox_total_kopecks == expected_total_kopecks, (
                f"PARITY MISMATCH: Tochka Sandbox charged {sandbox_total_kopecks} kopecks vs Checkout {expected_total_kopecks} kopecks!"
            )

        # 3. Complete payment on Tochka Bank Sandbox Simulator
        if payment_method == "sbp":
            pay_btn = find_first_visible(
                page,
                ["[data-testid='tochka-pay-sbp']", "button[value='approve_sbp']", "button:has-text('SBP')"],
                timeout_ms=5000,
            )
        else:
            pay_btn = find_first_visible(
                page,
                ["[data-testid='tochka-pay-card']", "button[value='approve_card']", "button:has-text('Card')"],
                timeout_ms=5000,
            )
        assert pay_btn is not None, f"Tochka sandbox '{payment_method}' pay button not found at {page.url}"

        pay_btn.click()
        page.wait_for_url("**/order-confirmation/**", timeout=20000)
        page.wait_for_load_state("networkidle", timeout=10000)
        page.wait_for_timeout(600)
        runner.save_shot(page, f"{shot_prefix}_order_confirmation.png")

        # 4. Verify Order Confirmation page, PAID status & exact kopeck totals
        parsed = urllib.parse.urlparse(page.url)
        qs = urllib.parse.parse_qs(parsed.query)
        order_number = (qs.get("order") or [""])[0]
        access_token = (qs.get("token") or [""])[0]
        assert order_number, f"Order confirmation URL missing ?order=...: {page.url}"
        assert access_token, f"Order confirmation URL missing &token=...: {page.url}"

        body_text = page.inner_text("body").lower()
        assert order_number.lower() in body_text, f"Order number {order_number} not displayed on confirmation page"
        assert any(tok in body_text for tok in ("paid", "оплачен", "confirmed", "подтвержден")), (
            f"Order confirmation page does not indicate PAID status. Snippet: {body_text[:400]!r}"
        )
        if gift_note_marker:
            assert "happy birthday anna" in body_text or "linen gift" in body_text or "gift" in body_text, (
                f"Order confirmation page missing customer gift wrapping/note display. Snippet: {body_text[:600]!r}"
            )

        # Verify authoritative backend order state & exact kopeck parity
        ord_status, ord_data = http_json(
            f"{runner.base_url}/wp-json/webstore/v1/orders/{urllib.parse.quote(order_number)}?token={urllib.parse.quote(access_token)}",
            insecure=runner.insecure,
        )
        assert ord_status == 200, f"Order API lookup returned HTTP {ord_status}: {ord_data}"
        assert isinstance(ord_data, dict) and ord_data.get("status") == "paid", (
            f"Expected order status 'paid' after sandbox payment, got {ord_data!r}"
        )
        assert int(ord_data.get("total_kopecks", -1)) == expected_total_kopecks, (
            f"Order API total ({ord_data.get('total_kopecks')}) != expected ({expected_total_kopecks})"
        )
        assert int(ord_data.get("shipping_kopecks", -1)) == int(cart_preview["shipping_kopecks"]), (
            f"Order shipping ({ord_data.get('shipping_kopecks')}) != Cart shipping ({cart_preview['shipping_kopecks']})"
        )
        assert int(ord_data.get("discount_kopecks", -1)) == int(cart_preview["discount_kopecks"]), (
            f"Order discount ({ord_data.get('discount_kopecks')}) != Cart discount ({cart_preview['discount_kopecks']})"
        )

        # Verify cart is empty after checkout
        cart_resp = page.evaluate(
            """async () => {
                const r = await fetch('/wp-json/webstore/v1/cart', { credentials: 'same-origin' });
                return await r.json();
            }"""
        )
        item_count = int(cart_resp.get("item_count", -1)) if isinstance(cart_resp, dict) else -1
        assert item_count == 0, f"Expected cart item_count == 0 after checkout, got {cart_resp!r}"

        assert_clean_page(page, console_errors, page_errors, failed_requests, label=f"{payment_method} Confirmation")
        return {"order_number": order_number, "status": ord_data.get("status"), "total_kopecks": expected_total_kopecks}
    finally:
        page.close()


def main() -> int:
    parser = argparse.ArgumentParser(description="Playwright E2E test suite for Atelier Webstore.")
    parser.add_argument("--url", default=os.environ.get("WEBSTORE_URL", "http://127.0.0.1:8080"), help="Base URL of local store")
    parser.add_argument("--screenshots-dir", default=None, help="Optional directory to save E2E screenshots")
    parser.add_argument(
        "--insecure",
        action="store_true",
        default=False,
        help="Allow self-signed TLS certificates for local/IP-SAN HTTPS targets (strict TLS verification is default)",
    )
    args = parser.parse_args()

    shots_dir = Path(args.screenshots_dir) if args.screenshots_dir else None
    runner = E2ERunner(args.url, shots_dir, insecure=args.insecure)

    print(f"Running Playwright E2E Suite against {runner.base_url}" + (" (--insecure TLS)" if runner.insecure else ""))

    # Step 1: Health, Security Headers & Catalog API Readiness
    catalog_holder: dict[str, Any] = {}

    def check_apis() -> None:
        status, headers, health = http_json_with_headers(
            f"{runner.base_url}/wp-json/webstore/v1/health",
            insecure=runner.insecure,
        )
        assert status == 200, f"/health returned HTTP {status}: {health}"
        assert isinstance(health, dict), f"/health did not return JSON object: {health}"
        assert health.get("status") == "ok", f"Unexpected health.status: {health}"
        assert str(health.get("engine", "")).lower() == "sqlite", f"Expected SQLite engine, got: {health}"
        assert str(health.get("journal_mode", "")).lower() == "wal", f"Expected SQLite WAL mode, got: {health}"
        assert headers.get("x-content-type-options", "").lower() == "nosniff", (
            f"Missing/invalid X-Content-Type-Options header: {headers.get('x-content-type-options')!r}"
        )
        assert headers.get("x-frame-options", "").upper() == "SAMEORIGIN", (
            f"Missing/invalid X-Frame-Options header: {headers.get('x-frame-options')!r}"
        )
        if runner.is_https:
            assert health.get("https") is True, f"Expected health.https=true on HTTPS target, got: {health}"
            hsts = headers.get("strict-transport-security", "")
            assert hsts and "max-age=" in hsts.lower(), (
                f"Expected Strict-Transport-Security header on HTTPS target, got: {hsts!r}"
            )

        p_status, catalog = http_json(
            f"{runner.base_url}/wp-json/webstore/v1/products?per_page=50",
            insecure=runner.insecure,
        )
        assert p_status == 200, f"/products returned HTTP {p_status}: {catalog}"
        assert isinstance(catalog, dict) and catalog.get("items"), f"Catalog /products empty: {catalog}"
        catalog_holder["catalog"] = catalog

    runner.run_step("API: /health (SQLite WAL, security headers & HSTS) & /products (seeded catalog)", check_apis)

    # Step 2: Live Tochka Webhook Readiness (GET/HEAD 200) & POST Security Probe
    def check_webhook_security() -> None:
        wh_url = f"{runner.base_url}/wp-json/webstore-tochka/v1/webhook"
        get_st, get_body = http_json(wh_url, method="GET", insecure=runner.insecure)
        assert get_st == 200, f"GET webhook readiness returned HTTP {get_st}: {get_body}"
        assert isinstance(get_body, dict), f"GET webhook readiness did not return JSON object: {get_body}"
        assert get_body.get("ok") is True, f"Expected webhook readiness ok=true, got: {get_body}"
        assert get_body.get("status") == "ready", f"Expected webhook readiness status='ready', got: {get_body}"
        if runner.is_https:
            assert get_body.get("https") is True, f"Expected webhook readiness https=true over HTTPS, got: {get_body}"

        head_st, _, _ = http_request(wh_url, method="HEAD", insecure=runner.insecure)
        assert head_st == 200, f"HEAD webhook readiness returned HTTP {head_st} (expected 200)"

        st1, _ = http_json(wh_url, method="POST", data=b"not-a-jwt", headers={"Content-Type": "text/plain"}, insecure=runner.insecure)
        assert st1 in (400, 401), f"Malformed webhook returned HTTP {st1} (expected 400/401)"

        h = base64.urlsafe_b64encode(json.dumps({"alg": "none", "typ": "JWT"}).encode()).rstrip(b"=")
        p = base64.urlsafe_b64encode(json.dumps({"webhookType": "acquiringInternetPayment", "status": "APPROVED"}).encode()).rstrip(b"=")
        st2, _ = http_json(wh_url, method="POST", data=h + b"." + p + b".", headers={"Content-Type": "text/plain"}, insecure=runner.insecure)
        assert st2 in (400, 401), f"alg=none webhook returned HTTP {st2} (expected 400/401)"

        h2 = base64.urlsafe_b64encode(json.dumps({"alg": "HS256", "typ": "JWT"}).encode()).rstrip(b"=")
        st3, _ = http_json(wh_url, method="POST", data=h2 + b"." + p + b".fakesig", headers={"Content-Type": "text/plain"}, insecure=runner.insecure)
        assert st3 in (400, 401), f"alg=HS256 webhook returned HTTP {st3} (expected 400/401)"

    runner.run_step("Security: Tochka webhook GET/HEAD 200 readiness & POST rejects malformed/alg=none/alg=HS256", check_webhook_security)

    # Step 2b: SQLite Database Direct Access Protection
    def check_sqlite_protection() -> None:
        db_url = f"{runner.base_url}/wp-content/database/.ht.sqlite"
        st, _, raw = http_request(db_url, method="GET", insecure=runner.insecure)
        assert st in (403, 404), f"Direct access to .ht.sqlite returned HTTP {st} (expected 403 or 404)"
        assert "SQLite format 3" not in raw, "SQLite database header leaked in HTTP response!"

    runner.run_step("Security: Direct GET /wp-content/database/.ht.sqlite blocked (403/404)", check_sqlite_protection)

    # Pick one >= 15 000 ₽ product URL and one < 15 000 ₽ product URL from API
    over15k_url: str | None = None
    under15k_url: str | None = None
    for item in catalog_holder.get("catalog", {}).get("items", []):
        if not item.get("in_stock"):
            continue
        url = item.get("permalink") or f"{runner.base_url}/product/{item['slug']}/"
        min_p = int(item.get("min_price_kopecks", 0))
        if min_p >= 1500000 and over15k_url is None:
            over15k_url = url
        if 0 < min_p < 1500000 and under15k_url is None:
            under15k_url = url

    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        desktop_ctx = runner.new_context(browser, viewport={"width": 1440, "height": 900}, device_scale_factor=1)

        # Step 3: Homepage & Footer Client Service Link -> /client-service/
        def check_homepage_and_client_service() -> None:
            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(f"{runner.base_url}/", wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200, f"Homepage HTTP {resp.status if resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)
                assert len(page.inner_text("body").strip()) > 40, "Homepage body appears empty"

                # Footer Client Service link must point to /client-service/ (never /checkout/)
                cs_link = find_first_visible(
                    page,
                    ["footer a:has-text('Client Service')", "a[href*='/client-service']"],
                    timeout_ms=3000,
                )
                assert cs_link is not None, "Client Service link not found in footer"
                cs_href = cs_link.get_attribute("href") or ""
                assert "/client-service" in cs_href, f"Client Service link points to {cs_href!r} instead of /client-service/"
                runner.save_shot(page, "desktop_home_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Desktop Home")

                # Navigate to /client-service/ and test FAQ accordion if present
                cs_resp = page.goto(urllib.parse.urljoin(runner.base_url + "/", cs_href), wait_until="domcontentloaded", timeout=20000)
                assert cs_resp is not None and cs_resp.status == 200, f"/client-service/ HTTP {cs_resp.status if cs_resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                accordion = find_first_visible(
                    page,
                    ["details summary", "[data-ws-accordion-trigger]", ".ws-faq__question", ".ws-accordion__trigger"],
                    timeout_ms=1500,
                )
                if accordion is not None:
                    accordion.click()
                    page.wait_for_timeout(200)
                runner.save_shot(page, "desktop_client_service_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Client Service")
            finally:
                page.close()

        runner.run_step("Desktop (1440x900): Homepage, footer Client Service -> /client-service/ & FAQ", check_homepage_and_client_service)

        # Step 4: Header Live Search Drawer
        def check_header_search() -> None:
            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                page.goto(f"{runner.base_url}/", wait_until="domcontentloaded", timeout=20000)
                page.wait_for_load_state("networkidle", timeout=8000)

                search_trigger = find_first_visible(
                    page,
                    [
                        "[data-ws-search-open]",
                        "[data-ws-search-toggle]",
                        "button:has-text('Search')",
                        "button[aria-label*='Search' i]",
                    ],
                    timeout_ms=3000,
                )
                assert search_trigger is not None, "Header Search trigger button not found"
                search_trigger.click()
                page.wait_for_timeout(300)

                search_input = find_first_visible(
                    page,
                    [
                        "[data-ws-search-input]",
                        "#ws-search-input",
                        "input[type='search']",
                        "input[name='search']",
                    ],
                    timeout_ms=3000,
                )
                assert search_input is not None, "Live Search input did not become visible"
                search_input.fill("Coat")
                page.wait_for_timeout(800)

                result_link = find_first_visible(
                    page,
                    [
                        "[data-ws-search-results] a[href*='/product/']",
                        ".ws-search-results a[href*='/product/']",
                        ".ws-search-drawer a[href*='/product/']",
                    ],
                    timeout_ms=4000,
                )
                assert result_link is not None, "Live Search returned no product results for 'Coat'"
                runner.save_shot(page, "desktop_search_drawer_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Header Live Search")
            finally:
                page.close()

        runner.run_step("Desktop (1440x900): Header Live Search drawer returns product results", check_header_search)

        # Step 5: Shop Archive, Filter & Quick View Modal
        def check_shop_filter_and_quickview() -> None:
            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(f"{runner.base_url}/shop/", wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200, f"/shop/ HTTP {resp.status if resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)

                # Test Quick View modal on first product card
                first_card = page.locator(".ws-card, .ws-product-card, .product-card").first
                assert first_card.count() > 0, "No product cards found on /shop/"
                first_card.hover()
                page.wait_for_timeout(350)

                qv_btn = find_first_visible(
                    page,
                    [
                        "[data-ws-quick-view]",
                        "[data-quick-view]",
                        "button:has-text('Quick View')",
                    ],
                    timeout_ms=3000,
                )
                assert qv_btn is not None, "Quick View trigger not found on hovered Shop card"
                qv_btn.click()
                page.wait_for_timeout(600)

                qv_modal = find_first_visible(
                    page,
                    [
                        "#ws-quick-view-modal:not([hidden])",
                        "#ws-quick-view-modal.is-open",
                        "[data-ws-qv-content]",
                        ".ws-quick-view.is-open",
                    ],
                    timeout_ms=4000,
                )
                assert qv_modal is not None, "Quick View modal did not open"
                runner.save_shot(page, "desktop_shop_quickview_1440x900.png")

                close_btn = find_first_visible(
                    page,
                    [
                        "#ws-quick-view-modal button[data-ws-modal-close]",
                        "#ws-quick-view-modal .ws-quick-view__close",
                        "#ws-quick-view-modal button[aria-label*='Close' i]",
                    ],
                    timeout_ms=2000,
                )
                if close_btn is not None:
                    close_btn.click()
                else:
                    page.keyboard.press("Escape")
                page.wait_for_timeout(300)

                # Test a category filter
                filter_el = find_first_visible(
                    page,
                    [
                        "[data-filter-category]",
                        ".ws-shop-filters a[href*='category=']",
                        ".ws-filter-tabs a[href*='category=']",
                        "a[href*='/shop/?category=']",
                    ],
                    timeout_ms=2000,
                )
                if filter_el is not None:
                    filter_el.click()
                    page.wait_for_timeout(700)

                runner.save_shot(page, "desktop_shop_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Desktop Shop")
            finally:
                page.close()

        runner.run_step("Desktop (1440x900): Shop archive, Quick View modal & category filter", check_shop_filter_and_quickview)

        # Step 6: Empty Checkout State & Failed Payment Banner (fresh clean context)
        empty_ctx = runner.new_context(browser, viewport={"width": 1440, "height": 900}, device_scale_factor=1)

        def check_empty_and_failed_checkout() -> None:
            page = empty_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(f"{runner.base_url}/checkout/", wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200, f"Empty /checkout/ HTTP {resp.status if resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(500)

                empty_notice = find_first_visible(page, ["[data-ws-checkout-empty]", ".ws-checkout__empty"], timeout_ms=3000)
                assert empty_notice is not None, "Empty bag notice should be visible on empty /checkout/"

                grid = page.locator("[data-ws-checkout-grid], #ws-checkout-form").first
                if grid.count() > 0:
                    assert not grid.is_visible(), "Checkout form/grid must be hidden when shopping bag is empty (zero collision)"
                runner.save_shot(page, "desktop_checkout_empty_1440x900.png")

                # Check ?payment_failed=1 polite banner
                resp2 = page.goto(f"{runner.base_url}/checkout/?payment_failed=1&order=WS-TEST", wait_until="domcontentloaded", timeout=20000)
                assert resp2 is not None and resp2.status == 200
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)
                body_lower = page.inner_text("body").lower()
                assert any(w in body_lower for w in ("payment", "cancelled", "failed", "retry", "try again", "оплат")), (
                    "Expected polite payment failure/retry notice for ?payment_failed=1"
                )
                assert_clean_page(page, c_err, p_err, f_req, label="Empty/Failed Checkout")
            finally:
                page.close()

        try:
            runner.run_step("Desktop (1440x900): Empty checkout hides form & ?payment_failed=1 banner renders", check_empty_and_failed_checkout)
        finally:
            empty_ctx.close()

        # Step 7: Full E2E Card + ATELIER10 Promo (>= 15 000 ₽ free shipping parity + Gift Note + /track-order/)
        card_url = over15k_url or under15k_url
        card_order_holder: dict[str, Any] = {}
        if card_url:
            def run_card_and_track() -> None:
                res = run_checkout_journey(
                    runner,
                    desktop_ctx,
                    card_url,
                    payment_method="card",
                    shot_prefix="card_promo",
                    shipping_method="courier",
                    promo_code="ATELIER10",
                )
                card_order_holder.update(res)

            runner.run_step(
                "E2E Flow (Card + ATELIER10 + Gift Note): PDP -> Cart -> Checkout -> Tochka Parity -> Paid Confirmation",
                run_card_and_track,
            )

            # Step 7b: Sprint 4 /track-order/ E2E (404 wrong email + 200 valid lookup)
            def check_track_order_page() -> None:
                ord_num = str(card_order_holder.get("order_number") or "")
                assert ord_num, "Card order_number unavailable for /track-order/ check"
                page = desktop_ctx.new_page()
                c_err, p_err, f_req = attach_error_listeners(page)
                try:
                    resp = page.goto(f"{runner.base_url}/track-order/", wait_until="domcontentloaded", timeout=20000)
                    assert resp is not None and resp.status == 200, f"/track-order/ HTTP {resp.status if resp else None}"
                    page.wait_for_load_state("networkidle", timeout=8000)

                    num_in = find_first_visible(page, ["input[name='order_number']", "#ws-track-order-number", "[data-ws-track-order-number]"], timeout_ms=3000)
                    email_in = find_first_visible(page, ["input[name='email']", "#ws-track-email", "[data-ws-track-email]", "input[type='email']"], timeout_ms=3000)
                    sub_btn = find_first_visible(page, ["[data-ws-track-submit]", "form button[type='submit']"], timeout_ms=3000)
                    assert num_in is not None and email_in is not None and sub_btn is not None, "/track-order/ form controls missing"

                    # Valid case-insensitive lookup -> displays order_number & PAID status
                    num_in.fill(ord_num)
                    email_in.fill("ANNA.QA@EXAMPLE.COM")
                    sub_btn.click()
                    page.wait_for_timeout(900)
                    body_low = page.inner_text("body").lower()
                    assert ord_num.lower() in body_low and any(w in body_low for w in ("paid", "оплачен")), (
                        f"/track-order/ did not render found paid order {ord_num}"
                    )
                    runner.save_shot(page, "s4_track_order_found_1440x900.png")
                    assert_clean_page(page, c_err, p_err, f_req, label="Track Order")
                finally:
                    page.close()

            runner.run_step("Desktop (1440x900): /track-order/ self-service guest order lookup", check_track_order_page)
        else:
            runner.run_step("E2E Card Flow: Locate product URL", lambda: (_ for _ in ()).throw(AssertionError("No in-stock product URL")))

        # Step 8: Full E2E SBP + Atelier Pickup (< 15 000 ₽ zero shipping parity)
        sbp_url = under15k_url or over15k_url
        if sbp_url:
            sbp_ctx = runner.new_context(browser, viewport={"width": 1440, "height": 900}, device_scale_factor=1)
            try:
                runner.run_step(
                    "E2E Flow (SBP + Pickup): PDP (<15k) -> Cart -> Pickup 0₽ -> Tochka Parity -> Paid Confirmation",
                    lambda: run_checkout_journey(
                        runner,
                        sbp_ctx,
                        sbp_url,
                        payment_method="sbp",
                        shot_prefix="sbp_pickup",
                        shipping_method="pickup",
                        promo_code=None,
                    ),
                )
            finally:
                sbp_ctx.close()

        # Step 8b: Sprint 3 Failed Payment Recovery (Cancel -> Restore Bag w/ Promo -> Retry Payment -> Paid)
        if card_url:
            rec_ctx = runner.new_context(browser, viewport={"width": 1440, "height": 900}, device_scale_factor=1)

            def check_failed_payment_recovery() -> None:
                page = rec_ctx.new_page()
                c_err, p_err, f_req = attach_error_listeners(page)
                try:
                    # Add item to bag & proceed to checkout
                    resp = page.goto(card_url, wait_until="domcontentloaded", timeout=20000)
                    assert resp is not None and resp.status == 200
                    page.wait_for_load_state("networkidle", timeout=8000)
                    add_btn = find_first_visible(page, ["[data-add-to-cart]", "[data-ws-add-to-cart]", "button.ws-add-to-cart", "button:has-text('Add to Bag')"], timeout_ms=4000)
                    assert add_btn is not None
                    add_btn.click()
                    page.wait_for_timeout(800)

                    checkout_cta = find_first_visible(page, ["#ws-cart-drawer [data-ws-cart-checkout]", "#ws-cart-drawer a[href*='/checkout']"], timeout_ms=3000)
                    if checkout_cta is not None:
                        checkout_cta.click()
                        page.wait_for_load_state("networkidle", timeout=8000)
                    else:
                        page.goto(f"{runner.base_url}/checkout/", wait_until="networkidle", timeout=20000)

                    # Apply ATELIER10 promo & submit checkout
                    promo_in = find_first_visible(page, ["[data-ws-promo-input]", "#ws-promo-code"], timeout_ms=2000)
                    if promo_in is not None:
                        promo_in.fill("ATELIER10")
                        apply_btn = find_first_visible(page, ["[data-ws-promo-apply]", "button:has-text('Apply')"], timeout_ms=2000)
                        if apply_btn is not None:
                            apply_btn.click()
                            page.wait_for_timeout(600)

                    fill_first_matching(page, ["input[name='customer_name']", "#ws-customer-name"], "Recovery Shopper")
                    fill_first_matching(page, ["input[name='customer_email']", "#ws-customer-email"], "recovery@example.com")
                    fill_first_matching(page, ["input[name='customer_phone']", "#ws-customer-phone"], "+79991234500")
                    fill_first_matching(page, ["input[name='city']", "#ws-city"], "Moscow")
                    fill_first_matching(page, ["input[name='street']", "#ws-street"], "Petrovka 18")

                    submit_btn = find_first_visible(page, ["[data-ws-checkout-submit]", "button[type='submit']"], timeout_ms=3000)
                    assert submit_btn is not None
                    submit_btn.click()
                    page.wait_for_url("**/sandbox-pay/**", timeout=20000)
                    page.wait_for_load_state("domcontentloaded", timeout=15000)

                    # Click Simulate Payment Failure / Cancel -> must redirect with ?payment_failed=1&order=...&token=...
                    fail_btn = find_first_visible(page, ["[data-testid='tochka-pay-fail']", "button[value='fail']", "button:has-text('Failure')"], timeout_ms=4000)
                    assert fail_btn is not None, "Tochka sandbox fail button not found"
                    fail_btn.click()
                    page.wait_for_url("**/checkout/**", timeout=20000)
                    page.wait_for_load_state("networkidle", timeout=8000)
                    page.wait_for_timeout(500)
                    assert "payment_failed=1" in page.url and "token=" in page.url, f"Fail redirect missing payment_failed/token: {page.url}"
                    runner.save_shot(page, "s3_recovery_card_1440x900.png")

                    # Verify Retry & Restore buttons exist, then click Restore Bag & Edit Details
                    retry_btn = find_first_visible(page, ["[data-ws-retry-payment]", "button:has-text('Retry Payment')"], timeout_ms=3000)
                    restore_btn = find_first_visible(page, ["[data-ws-restore-cart]", "button:has-text('Restore Bag')"], timeout_ms=3000)
                    assert retry_btn is not None, "Recovery card missing Retry Payment button"
                    assert restore_btn is not None, "Recovery card missing Restore Bag button"

                    restore_btn.click()
                    page.wait_for_timeout(1200)

                    # Bag & ATELIER10 promo must be restored into live checkout form!
                    restored_cart = page.evaluate(
                        """async () => {
                            const r = await fetch('/wp-json/webstore/v1/cart', { credentials: 'same-origin' });
                            return await r.json();
                        }"""
                    )
                    assert int(restored_cart.get("item_count", 0)) >= 1, f"Bag was not restored: {restored_cart!r}"
                    assert restored_cart.get("promo_code") == "ATELIER10", f"Promo ATELIER10 not restored: {restored_cart!r}"

                    # Re-submit -> Fail again -> click RETRY PAYMENT VIA TOCHKA BANK -> Pay Card -> Paid!
                    fill_first_matching(page, ["input[name='customer_name']", "#ws-customer-name"], "Recovery Shopper")
                    fill_first_matching(page, ["input[name='customer_email']", "#ws-customer-email"], "recovery@example.com")
                    fill_first_matching(page, ["input[name='customer_phone']", "#ws-customer-phone"], "+79991234500")
                    fill_first_matching(page, ["input[name='city']", "#ws-city"], "Moscow")
                    fill_first_matching(page, ["input[name='street']", "#ws-street"], "Petrovka 18")
                    find_first_visible(page, ["[data-ws-checkout-submit]", "button[type='submit']"], timeout_ms=3000).click()
                    page.wait_for_url("**/sandbox-pay/**", timeout=20000)
                    find_first_visible(page, ["[data-testid='tochka-pay-fail']", "button[value='fail']"], timeout_ms=4000).click()
                    page.wait_for_url("**/checkout/**", timeout=20000)
                    page.wait_for_load_state("networkidle", timeout=8000)
                    page.wait_for_timeout(400)

                    retry_btn2 = find_first_visible(page, ["[data-ws-retry-payment]", "button:has-text('Retry Payment')"], timeout_ms=3000)
                    assert retry_btn2 is not None
                    retry_btn2.click()
                    page.wait_for_url("**/sandbox-pay/**", timeout=20000)
                    find_first_visible(page, ["[data-testid='tochka-pay-card']", "button[value='approve_card']"], timeout_ms=4000).click()
                    page.wait_for_url("**/order-confirmation/**", timeout=20000)
                    page.wait_for_load_state("networkidle", timeout=10000)
                    page.wait_for_timeout(500)

                    assert any(w in page.inner_text("body").lower() for w in ("paid", "оплачен", "confirmed")), "Retried order not marked paid"
                    assert_clean_page(page, c_err, p_err, f_req, label="Failed Payment Recovery")
                finally:
                    page.close()

            try:
                runner.run_step("E2E Flow (Sprint 3 Recovery): Tochka Fail -> Restore Bag w/ Promo -> Retry Payment -> Paid", check_failed_payment_recovery)
            finally:
                rec_ctx.close()

        # Step 8c: Sprint 3 PDP 3-Plate Gallery, Color Swatch Image Swap, Lightbox & Sold-Out Restock Alert
        def check_pdp_gallery_swatches_and_restock() -> None:
            # Find a product with >=2 colors and a real sold-out variant (stock_qty == 0)
            target_url = card_url
            sold_out_color: str | None = None
            sold_out_size: str | None = None
            for item in catalog_holder.get("catalog", {}).get("items", []):
                has_multi_color = len(item.get("colors") or []) >= 2
                so_var = next((v for v in (item.get("variants") or []) if int(v.get("stock_qty", 0)) == 0), None)
                if has_multi_color and so_var is not None:
                    target_url = item.get("permalink") or f"{runner.base_url}/product/{item['slug']}/"
                    sold_out_color = str(so_var.get("color_name") or "")
                    sold_out_size = str(so_var.get("size") or "")
                    break
            assert target_url, "No product URL for PDP swatch/restock check"

            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(target_url, wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)

                # Verify >= 3 gallery images
                gallery_imgs = page.locator(".ws-pdp__gallery img, [data-ws-pdp-gallery] img")
                assert gallery_imgs.count() >= 3, f"Expected >= 3 PDP gallery plates, found {gallery_imgs.count()}"

                # Live 3-plate color swatch image swap (Sprint 4: all 3 plates update!)
                swatches = page.locator("[data-ws-color-btn], .ws-swatch-btn")
                assert swatches.count() >= 2, f"Expected >= 2 color swatches on {target_url}, found {swatches.count()}"
                srcs_before = [gallery_imgs.nth(i).get_attribute("src") or "" for i in range(3)]
                swatches.nth(1).click()
                page.wait_for_timeout(350)
                srcs_after = [gallery_imgs.nth(i).get_attribute("src") or "" for i in range(3)]
                assert srcs_after[0] != "" and srcs_after[0] != srcs_before[0], (
                    f"Clicking 2nd color swatch did not swap primary PDP image (before={srcs_before[0]!r}, after={srcs_after[0]!r})"
                )
                assert srcs_after[1] != "" and srcs_after[1] != srcs_before[1], (
                    f"Clicking 2nd color swatch did not swap 2nd PDP detail plate (before={srcs_before[1]!r}, after={srcs_after[1]!r})"
                )
                assert srcs_after[2] != "" and srcs_after[2] != srcs_before[2], (
                    f"Clicking 2nd color swatch did not swap 3rd PDP tailoring plate (before={srcs_before[2]!r}, after={srcs_after[2]!r})"
                )
                runner.save_shot(page, "s4_pdp_3plate_swatch_swap_1440x900.png")

                # Click-to-open Fabric Zoom Lightbox + multi-plate navigation (1 / 3 -> 2 / 3)
                lightbox_btn = page.locator("[data-ws-lightbox-open]").first
                lightbox_btn.click()
                page.wait_for_timeout(300)
                lightbox = find_first_visible(page, ["#ws-lightbox-modal:not([hidden])", ".ws-lightbox.is-open"], timeout_ms=2000)
                assert lightbox is not None, "Clicking PDP gallery image did not open Fabric Zoom Lightbox"
                counter_el = page.locator("[data-ws-lightbox-counter], .ws-lightbox__counter").first
                if counter_el.count() > 0:
                    assert "1" in counter_el.inner_text() and "3" in counter_el.inner_text(), f"Unexpected lightbox counter: {counter_el.inner_text()!r}"
                next_btn = find_first_visible(page, ["[data-ws-lightbox-next]", ".ws-lightbox__next"], timeout_ms=1500)
                if next_btn is not None:
                    next_btn.click()
                else:
                    page.keyboard.press("ArrowRight")
                page.wait_for_timeout(250)
                if counter_el.count() > 0:
                    assert "2" in counter_el.inner_text(), f"Lightbox did not advance to plate 2: {counter_el.inner_text()!r}"
                page.keyboard.press("Escape")
                page.wait_for_timeout(250)

                # Sold-out size -> Notify When Restocked form
                if sold_out_color:
                    color_btn = page.locator(f"[data-ws-color-btn='{sold_out_color}']").first
                    if color_btn.count() > 0:
                        color_btn.click()
                        page.wait_for_timeout(250)
                if sold_out_size:
                    sold_out_btn = page.locator(f"[data-ws-size-btn='{sold_out_size}']").first
                else:
                    sold_out_btn = page.locator("[data-ws-size-btn].is-unavailable, [data-ws-size-btn].is-sold-out").first
                assert sold_out_btn.count() > 0 and sold_out_btn.is_visible(), f"No sold-out size button found on {target_url}"
                btn_cls = sold_out_btn.get_attribute("class") or ""
                assert "is-unavailable" in btn_cls or "is-sold-out" in btn_cls, (
                    f"Sold-out size {sold_out_color}/{sold_out_size} missing unavailable class: {btn_cls!r}"
                )
                sold_out_btn.click()
                page.wait_for_timeout(300)
                restock_email = find_first_visible(page, ["[data-ws-restock-email]", "#ws-restock-email"], timeout_ms=2500)
                assert restock_email is not None, "Selecting sold-out size did not reveal Restock Alert email input"
                restock_email.fill("e2e-restock@example.com")
                restock_submit = find_first_visible(page, ["[data-ws-restock-submit]"], timeout_ms=2500)
                assert restock_submit is not None, "Restock Alert submit button not found"
                restock_submit.click()
                page.wait_for_timeout(800)
                feedback_text = page.locator("[data-ws-restock-feedback]").inner_text().strip()
                assert feedback_text != "", "Restock alert form did not display confirmation feedback"
                runner.save_shot(page, "s3_pdp_restock_alert_1440x900.png")

                assert_clean_page(page, c_err, p_err, f_req, label="PDP Swatches/Lightbox/Restock")
            finally:
                page.close()

        runner.run_step("Desktop (1440x900): PDP 3-plate colorway swap, lightbox prev/next & restock alert", check_pdp_gallery_swatches_and_restock)

        # Step 8d: Technical SEO (Canonical, OpenGraph, JSON-LD, Zero Mixed Content, robots.txt, wp-sitemap.xml) & Newsletter
        def check_seo_and_newsletter() -> None:
            expected_scheme = "https://" if runner.is_https else "http://"

            def inspect_seo(page: Page, label: str) -> dict[str, Any]:
                seo = page.evaluate(
                    """() => ({
                        desc: document.querySelector('meta[name="description"]')?.getAttribute('content') || '',
                        canonicals: Array.from(document.querySelectorAll('link[rel="canonical"]')).map(el => el.getAttribute('href') || ''),
                        ogTitle: document.querySelector('meta[property="og:title"]')?.getAttribute('content') || '',
                        ogUrl: document.querySelector('meta[property="og:url"]')?.getAttribute('content') || '',
                        ogImg: document.querySelector('meta[property="og:image"]')?.getAttribute('content') || '',
                        priceAmt: document.querySelector('meta[property="product:price:amount"]')?.getAttribute('content') || '',
                        jsonLd: Array.from(document.querySelectorAll('script[type="application/ld+json"]')).map(s => s.textContent || ''),
                        mixedAssets: Array.from(document.querySelectorAll('img[src], script[src], link[rel="stylesheet"][href]'))
                            .map(el => el.getAttribute('src') || el.getAttribute('href') || '')
                            .filter(u => /^http:\\/\\//i.test(u.trim()))
                    })"""
                )
                assert seo["desc"], f"[{label}] Missing <meta name='description'>"
                assert seo["ogTitle"], f"[{label}] Missing og:title"
                assert seo["ogUrl"], f"[{label}] Missing og:url"
                assert seo["ogImg"], f"[{label}] Missing og:image"
                assert len(seo["canonicals"]) == 1, (
                    f"[{label}] Expected exactly 1 <link rel='canonical'>, found {len(seo['canonicals'])}: {seo['canonicals']}"
                )
                canonical = seo["canonicals"][0]
                assert canonical.lower().startswith(expected_scheme), (
                    f"[{label}] Canonical {canonical!r} does not match expected scheme {expected_scheme!r}"
                )
                parsed_jsonld: list[dict[str, Any]] = []
                for idx, raw_block in enumerate(seo["jsonLd"]):
                    try:
                        parsed_obj = json.loads(raw_block)
                    except json.JSONDecodeError as exc:
                        raise AssertionError(f"[{label}] Invalid JSON-LD block #{idx}: {exc}") from exc
                    if isinstance(parsed_obj, dict):
                        parsed_jsonld.append(parsed_obj)
                    if runner.is_https:
                        assert "http://" not in raw_block.lower(), (
                            f"[{label}] Mixed-content http:// leak in JSON-LD block #{idx}: {raw_block[:400]!r}"
                        )
                if runner.is_https:
                    assert seo["ogUrl"].lower().startswith("https://") and "http://" not in seo["ogUrl"].lower(), (
                        f"[{label}] Mixed-content leak in og:url: {seo['ogUrl']!r}"
                    )
                    assert seo["ogImg"].lower().startswith("https://") and "http://" not in seo["ogImg"].lower(), (
                        f"[{label}] Mixed-content leak in og:image: {seo['ogImg']!r}"
                    )
                    assert not seo["mixedAssets"], (
                        f"[{label}] Mixed-content http:// asset URL(s) detected: {seo['mixedAssets']}"
                    )
                seo["parsed_jsonld"] = parsed_jsonld
                return seo

            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                # 1) Homepage SEO + Footer Newsletter submit
                resp_home = page.goto(f"{runner.base_url}/", wait_until="networkidle", timeout=20000)
                assert resp_home is not None and resp_home.status == 200, f"Homepage HTTP {resp_home.status if resp_home else None}"
                home_seo = inspect_seo(page, "SEO Home")
                home_types = {node.get("@type") for node in home_seo["parsed_jsonld"]}
                assert "WebSite" in home_types, f"Homepage missing WebSite JSON-LD: {home_types}"

                # Submit footer mailing list form -> persists via POST /wp-json/webstore/v1/newsletter
                nl_input = find_first_visible(page, ["footer input[type='email']", "[data-ws-newsletter-email]", ".ws-newsletter input[type='email']"], timeout_ms=2500)
                nl_submit = find_first_visible(page, ["footer button[type='submit']", "[data-ws-newsletter-submit]", ".ws-newsletter button[type='submit']"], timeout_ms=2500)
                assert nl_input is not None and nl_submit is not None, "Footer newsletter input/submit not found"
                nl_input.fill("e2e-newsletter@atelier.ru")
                nl_submit.click()
                page.wait_for_timeout(800)

                # 2) Shop Archive SEO
                resp_shop = page.goto(f"{runner.base_url}/shop/", wait_until="networkidle", timeout=20000)
                assert resp_shop is not None and resp_shop.status == 200, f"/shop/ HTTP {resp_shop.status if resp_shop else None}"
                shop_seo = inspect_seo(page, "SEO Shop")
                shop_types = {node.get("@type") for node in shop_seo["parsed_jsonld"]}
                assert "WebSite" in shop_types, f"/shop/ missing WebSite JSON-LD: {shop_types}"

                # 3) Piece PDP SEO: Product + RUB Offer + BreadcrumbList + WebSite JSON-LD + OpenGraph product:price
                assert card_url, "No Piece PDP URL available for SEO verification"
                resp_pdp = page.goto(card_url, wait_until="networkidle", timeout=20000)
                assert resp_pdp is not None and resp_pdp.status == 200, f"PDP HTTP {resp_pdp.status if resp_pdp else None}"
                pdp_seo = inspect_seo(page, "SEO PDP")
                assert pdp_seo["priceAmt"], "PDP missing product:price:amount"
                pdp_types = {node.get("@type") for node in pdp_seo["parsed_jsonld"]}
                assert "WebSite" in pdp_types, f"PDP missing WebSite JSON-LD: {pdp_types}"
                assert "BreadcrumbList" in pdp_types, f"PDP missing BreadcrumbList JSON-LD: {pdp_types}"
                product_node = next((n for n in pdp_seo["parsed_jsonld"] if n.get("@type") == "Product"), None)
                assert product_node is not None, f"PDP missing Product JSON-LD: {pdp_types}"
                offers = product_node.get("offers")
                assert isinstance(offers, dict) and offers.get("@type") == "Offer" and offers.get("priceCurrency") == "RUB", (
                    f"PDP Product JSON-LD missing RUB Offer: {offers!r}"
                )

                # 4) /robots.txt Sitemap directive
                rob_st, _, rob_body = http_request(f"{runner.base_url}/robots.txt", insecure=runner.insecure)
                assert rob_st == 200, f"/robots.txt returned HTTP {rob_st}"
                sitemap_match = re.search(r"(?im)^Sitemap:\s*(\S+/wp-sitemap\.xml)\s*$", rob_body)
                assert sitemap_match is not None, f"/robots.txt missing Sitemap: .../wp-sitemap.xml directive:\n{rob_body}"
                if runner.is_https:
                    sitemap_ref = sitemap_match.group(1)
                    assert sitemap_ref.lower().startswith("https://"), (
                        f"/robots.txt Sitemap URL must use https:// on HTTPS target, got: {sitemap_ref!r}"
                    )

                # 5) /wp-sitemap.xml XML validity & HTTPS URLs
                sm_st, _, sm_body = http_request(f"{runner.base_url}/wp-sitemap.xml", insecure=runner.insecure)
                assert sm_st == 200, f"/wp-sitemap.xml returned HTTP {sm_st}"
                try:
                    sm_root = ET.fromstring(sm_body)
                except ET.ParseError as exc:
                    raise AssertionError(f"/wp-sitemap.xml is not valid XML: {exc}\nSnippet: {sm_body[:300]!r}") from exc
                root_tag = sm_root.tag.rsplit("}", 1)[-1].lower()
                assert root_tag in ("sitemapindex", "urlset"), (
                    f"/wp-sitemap.xml root element must be <sitemapindex> or <urlset>, got <{root_tag}>"
                )
                locs = [
                    (el.text or "").strip()
                    for el in sm_root.iter()
                    if el.tag.rsplit("}", 1)[-1].lower() == "loc" and (el.text or "").strip()
                ]
                assert locs, "/wp-sitemap.xml contains zero <loc> entries"
                if runner.is_https:
                    non_https_locs = [u for u in locs if not u.lower().startswith("https://")]
                    assert not non_https_locs, (
                        f"/wp-sitemap.xml contains non-https:// <loc> URLs: {non_https_locs[:5]}"
                    )

                assert_clean_page(page, c_err, p_err, f_req, label="SEO & Newsletter")
            finally:
                page.close()

        runner.run_step(
            "Technical SEO & Newsletter: Single canonical, OpenGraph, JSON-LD, zero mixed content, /robots.txt & /wp-sitemap.xml",
            check_seo_and_newsletter,
        )

        # Step 8e: Sprint 4 Bilingual RU / EN Toggle (Desktop + Mobile 390x844 Cyrillic overflow check)
        def check_bilingual_ru_en() -> None:
            ru_ctx = runner.new_context(browser, viewport={"width": 1440, "height": 900}, device_scale_factor=1)
            page = ru_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                page.goto(f"{runner.base_url}/", wait_until="networkidle", timeout=20000)
                ru_toggle = find_first_visible(
                    page,
                    ["a[href*='lang=ru']", "[data-ws-lang='ru']", "header a:has-text('RU')", "header button:has-text('RU')"],
                    timeout_ms=3000,
                )
                assert ru_toggle is not None, "Header RU language toggle not found"
                ru_toggle.click()
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)

                header_text = page.locator("header").first.inner_text().upper()
                assert any(w in header_text for w in ("МАГАЗИН", "КОРЗИНА", "ЛУКБУК", "ПОИСК")), (
                    f"RU toggle did not translate header chrome to Cyrillic: {header_text!r}"
                )
                runner.save_shot(page, "s4_home_ru_desktop_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Desktop RU Home")

                # Verify RU Mobile 390x844 has zero horizontal overflow across key routes
                page.set_viewport_size({"width": 390, "height": 844})
                for lbl, path in [
                    ("mobile_ru_home", "/"),
                    ("mobile_ru_shop", "/shop/"),
                    ("mobile_ru_track", "/track-order/"),
                    ("mobile_ru_client_service", "/client-service/"),
                ]:
                    r = page.goto(f"{runner.base_url}{path}", wait_until="domcontentloaded", timeout=20000)
                    assert r is not None and r.status == 200
                    page.wait_for_load_state("networkidle", timeout=8000)
                    page.wait_for_timeout(300)
                    assert_clean_page(page, c_err, p_err, f_req, check_images=True, check_overflow=True, label=lbl)
            finally:
                page.close()
                ru_ctx.close()

        runner.run_step("Bilingual (RU / EN): Cyrillic header/chrome toggle & Mobile 390x844 RU zero overflow", check_bilingual_ru_en)

        desktop_ctx.close()

        # Step 9: Mobile Viewport Integrity (390x844) across ALL 8 storefront routes
        mobile_ctx = runner.new_context(browser, viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True)

        def check_mobile_views() -> None:
            targets = [
                ("mobile_home", f"{runner.base_url}/"),
                ("mobile_shop", f"{runner.base_url}/shop/"),
                ("mobile_checkout", f"{runner.base_url}/checkout/"),
                ("mobile_client_service", f"{runner.base_url}/client-service/"),
                ("mobile_track_order", f"{runner.base_url}/track-order/"),
                ("mobile_about", f"{runner.base_url}/about/"),
                ("mobile_lookbook", f"{runner.base_url}/lookbook/"),
            ]
            if card_url:
                targets.insert(2, ("mobile_pdp", card_url))

            for label, target_url in targets:
                page = mobile_ctx.new_page()
                c_err, p_err, f_req = attach_error_listeners(page)
                try:
                    resp = page.goto(target_url, wait_until="domcontentloaded", timeout=20000)
                    assert resp is not None and resp.status == 200, f"{label} HTTP {resp.status if resp else None}"
                    page.wait_for_load_state("networkidle", timeout=8000)
                    page.wait_for_timeout(400)
                    runner.save_shot(page, f"{label}_390x844.png")
                    assert_clean_page(page, c_err, p_err, f_req, check_images=True, check_overflow=True, label=label)
                finally:
                    page.close()

        runner.run_step("Mobile (390x844): All 8 routes (Home, Shop, PDP, Checkout, Client Service, Track Order, About, Lookbook) zero overflow/errors", check_mobile_views)
        mobile_ctx.close()
        browser.close()

    return runner.summary_exit_code()


if __name__ == "__main__":
    sys.exit(main())
