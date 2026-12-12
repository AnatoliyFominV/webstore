#!/usr/bin/env python3
"""
End-to-End Playwright Storefront & Tochka Sandbox Payment Test Suite.

Covers:
  1. API health & catalog readiness (/wp-json/webstore/v1/health, /products)
  2. Homepage (1440x900): HTTP 200, editorial content, images loaded, zero JS/console errors
  3. Shop page & filtering (/shop/): HTTP 200, product cards, category/filter interaction
  4. Product Detail Page (PDP): HTTP 200, variant selection, Add to Cart -> Cart Drawer
  5. Full Checkout -> Tochka Bank Sandbox Pay (Card) -> RS256 Webhook -> Order Confirmation (PAID) + Cart Reset
  6. Full Checkout -> Tochka Bank Sandbox Pay (SBP QR) -> RS256 Webhook -> Order Confirmation (PAID)
  7. Live Webhook security probe (malformed / alg:none / rogue signature rejected with 400/401)
  8. Mobile viewport integrity (390x844) across Homepage, Shop, PDP, and Checkout (no horizontal overflow)

Usage:
  LD_LIBRARY_PATH="$HOME/.local/sysroot/usr/lib/x86_64-linux-gnu:$HOME/.local/sysroot/lib/x86_64-linux-gnu" \
    "$HOME/.local/share/webstore-playwright/.venv/bin/python" tests/e2e_storefront.py \
    --url http://127.0.0.1:8080
"""

from __future__ import annotations

import argparse
import base64
import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from typing import Any

from playwright.sync_api import BrowserContext, Page, sync_playwright


class E2ERunner:
    def __init__(self, base_url: str, screenshots_dir: Path | None = None) -> None:
        self.base_url = base_url.rstrip("/")
        self.screenshots_dir = screenshots_dir
        if self.screenshots_dir:
            self.screenshots_dir.mkdir(parents=True, exist_ok=True)
        self.results: list[dict[str, Any]] = []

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


def http_json(url: str, method: str = "GET", data: bytes | None = None, headers: dict[str, str] | None = None) -> tuple[int, Any]:
    req = urllib.request.Request(url, data=data, method=method, headers=headers or {})
    try:
        with urllib.request.urlopen(req, timeout=15) as resp:
            raw = resp.read().decode("utf-8", errors="replace")
            try:
                return resp.status, json.loads(raw)
            except json.JSONDecodeError:
                return resp.status, raw
    except urllib.error.HTTPError as e:
        raw = e.read().decode("utf-8", errors="replace")
        try:
            return e.code, json.loads(raw)
        except json.JSONDecodeError:
            return e.code, raw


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
            # Ignore favicon 404s if theme hasn't set one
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
        # Scroll through the page so loading="lazy" below-the-fold images are fetched & verified
        page.evaluate(
            """async () => {
                const imgs = Array.from(document.querySelectorAll('img'));
                for (const img of imgs) {
                    if (img.loading === 'lazy' && (!img.complete || img.naturalWidth === 0)) {
                        img.scrollIntoView({ behavior: 'instant', block: 'center' });
                        await new Promise(r => setTimeout(r, 80));
                    }
                }
                window.scrollTo(0, 0);
            }"""
        )
        page.wait_for_timeout(300)
        broken_imgs = page.evaluate(
            """() => {
                const imgs = Array.from(document.querySelectorAll('img'));
                return imgs
                    .filter(img => {
                        const style = window.getComputedStyle(img);
                        if (style.display === 'none' || style.visibility === 'hidden') return false;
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
    # Last resort: wait briefly on combined selector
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
) -> dict[str, Any]:
    """
    Runs PDP -> Select Variant -> Add to Cart -> Checkout -> Tochka Sandbox Pay (Card or SBP)
    -> Order Confirmation (PAID) -> Cart reset verification.
    """
    page = context.new_page()
    console_errors, page_errors, failed_requests = attach_error_listeners(page)
    try:
        # 1. Open PDP
        resp = page.goto(product_url, wait_until="domcontentloaded", timeout=20000)
        assert resp is not None and resp.status == 200, f"PDP returned HTTP {resp.status if resp else None}"
        page.wait_for_load_state("networkidle", timeout=8000)

        # Select an available variant button/swatch/select if present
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

        # Click Add to Cart / Add to Bag
        add_btn = find_first_visible(
            page,
            [
                "[data-add-to-cart]",
                "button.ws-add-to-cart",
                "button#ws-add-to-cart",
                "button:has-text('Add to Bag')",
                "button:has-text('Add to Cart')",
                "button:has-text('В корзину')",
                "button:has-text('Добавить')",
            ],
            timeout_ms=5000,
        )
        assert add_btn is not None, f"Could not find Add to Cart button on PDP {product_url}"
        add_btn.click()
        page.wait_for_timeout(900)
        runner.save_shot(page, f"{shot_prefix}_pdp_added.png")

        assert_clean_page(page, console_errors, page_errors, failed_requests, label=f"{payment_method} PDP")

        # 2. Navigate to Checkout (prioritize CTA inside open Cart Drawer so backdrop doesn't intercept)
        checkout_cta = find_first_visible(
            page,
            [
                "#ws-cart-drawer [data-ws-cart-checkout]",
                "#ws-cart-drawer a[href*='/checkout']",
                "[data-ws-cart-checkout]",
                "button:has-text('Checkout')",
                "a:has-text('Checkout')",
                "a:has-text('Оформить')",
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

        # Fill checkout form fields
        assert fill_first_matching(
            page,
            ["input[name='customer_name']", "input[name='name']", "#customer_name", "input[autocomplete='name']"],
            "Anna Ivanova",
        ), "Checkout customer_name input not found"
        assert fill_first_matching(
            page,
            ["input[name='customer_email']", "input[name='email']", "#customer_email", "input[type='email']"],
            "anna.qa@example.com",
        ), "Checkout customer_email input not found"
        assert fill_first_matching(
            page,
            ["input[name='customer_phone']", "input[name='phone']", "#customer_phone", "input[type='tel']"],
            "+79991234567",
        ), "Checkout customer_phone input not found"
        fill_first_matching(
            page,
            ["input[name='city']", "input[name='shipping_city']", "#shipping_city", "#city"],
            "Moscow",
        )
        fill_first_matching(
            page,
            ["input[name='street']", "input[name='address']", "input[name='shipping_street']", "#shipping_street", "#street"],
            "Patriarshie 12",
        )
        fill_first_matching(
            page,
            ["input[name='postal_code']", "input[name='zip']", "#postal_code"],
            "123001",
        )

        # Choose payment mode (card or sbp)
        if payment_method == "sbp":
            sbp_radio = find_first_visible(
                page,
                [
                    "input[value='sbp']",
                    "label:has-text('SBP')",
                    "label:has-text('СБП')",
                    "[data-payment-mode='sbp']",
                ],
                timeout_ms=2000,
            )
            if sbp_radio is not None:
                sbp_radio.click()
        else:
            card_radio = find_first_visible(
                page,
                [
                    "input[value='card']",
                    "label:has-text('Card')",
                    "label:has-text('Карт')",
                    "[data-payment-mode='card']",
                ],
                timeout_ms=2000,
            )
            if card_radio is not None:
                card_radio.click()

        runner.save_shot(page, f"{shot_prefix}_checkout_filled.png")

        # Submit checkout form -> redirects to Tochka Bank Sandbox page
        submit_btn = find_first_visible(
            page,
            [
                "button[type='submit']",
                "[data-checkout-submit]",
                "button:has-text('Pay')",
                "button:has-text('Place Order')",
                "button:has-text('Оплатить')",
            ],
            timeout_ms=4000,
        )
        assert submit_btn is not None, "Checkout submit button not found"

        submit_btn.click()
        page.wait_for_url("**/sandbox-pay/**", timeout=20000)
        page.wait_for_load_state("domcontentloaded", timeout=15000)
        page.wait_for_timeout(400)
        runner.save_shot(page, f"{shot_prefix}_tochka_sandbox.png")

        # 3. Complete payment on Tochka Bank Sandbox Simulator
        if payment_method == "sbp":
            pay_btn = find_first_visible(
                page,
                [
                    "[data-testid='tochka-pay-sbp']",
                    "button[value='approve_sbp']",
                    "button[value='sbp']",
                    "button[data-pay-method='sbp']",
                    "button:has-text('SBP')",
                    "button:has-text('СБП')",
                ],
                timeout_ms=5000,
            )
        else:
            pay_btn = find_first_visible(
                page,
                [
                    "[data-testid='tochka-pay-card']",
                    "button[value='approve_card']",
                    "button[value='card']",
                    "button[data-pay-method='card']",
                    "button:has-text('Card')",
                    "button:has-text('Карт')",
                ],
                timeout_ms=5000,
            )
        assert pay_btn is not None, f"Tochka sandbox '{payment_method}' pay button not found at {page.url}"

        pay_btn.click()
        page.wait_for_url("**/order-confirmation/**", timeout=20000)
        page.wait_for_load_state("networkidle", timeout=10000)
        page.wait_for_timeout(600)
        runner.save_shot(page, f"{shot_prefix}_order_confirmation.png")

        # 4. Verify Order Confirmation page & PAID state via URL params + DOM + REST API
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

        # Verify authoritative backend order state via REST API
        ord_status, ord_data = http_json(
            f"{runner.base_url}/wp-json/webstore/v1/orders/{urllib.parse.quote(order_number)}?token={urllib.parse.quote(access_token)}"
        )
        assert ord_status == 200, f"Order API lookup returned HTTP {ord_status}: {ord_data}"
        assert isinstance(ord_data, dict) and ord_data.get("status") == "paid", (
            f"Expected order status 'paid' after sandbox payment, got {ord_data!r}"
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
        return {"order_number": order_number, "status": ord_data.get("status")}
    finally:
        page.close()


def main() -> int:
    parser = argparse.ArgumentParser(description="Playwright E2E test suite for Atelier Webstore.")
    parser.add_argument("--url", default=os.environ.get("WEBSTORE_URL", "http://127.0.0.1:8080"), help="Base URL of local store")
    parser.add_argument("--screenshots-dir", default=None, help="Optional directory to save E2E screenshots")
    args = parser.parse_args()

    shots_dir = Path(args.screenshots_dir) if args.screenshots_dir else None
    runner = E2ERunner(args.url, shots_dir)

    print(f"Running Playwright E2E Suite against {runner.base_url}")

    # Step 1: Health & Catalog API Readiness
    catalog_holder: dict[str, Any] = {}

    def check_apis() -> None:
        status, health = http_json(f"{runner.base_url}/wp-json/webstore/v1/health")
        assert status == 200, f"/health returned HTTP {status}: {health}"
        assert isinstance(health, dict), f"/health did not return JSON object: {health}"
        assert health.get("status") == "ok", f"Unexpected health.status: {health}"
        assert str(health.get("journal_mode", "")).lower() == "wal", f"Expected SQLite WAL mode, got: {health}"

        p_status, catalog = http_json(f"{runner.base_url}/wp-json/webstore/v1/products")
        assert p_status == 200, f"/products returned HTTP {p_status}: {catalog}"
        assert isinstance(catalog, dict) and catalog.get("items"), f"Catalog /products empty: {catalog}"
        catalog_holder["catalog"] = catalog

    runner.run_step("API: /health (SQLite WAL) & /products (seeded catalog)", check_apis)

    # Step 2: Live Webhook Security Probe
    def check_webhook_security() -> None:
        wh_url = f"{runner.base_url}/wp-json/webstore-tochka/v1/webhook"
        # Malformed body
        st1, _ = http_json(wh_url, method="POST", data=b"not-a-jwt", headers={"Content-Type": "text/plain"})
        assert st1 in (400, 401), f"Malformed webhook returned HTTP {st1} (expected 400/401)"

        # alg=none JWT
        h = base64.urlsafe_b64encode(json.dumps({"alg": "none", "typ": "JWT"}).encode()).rstrip(b"=")
        p = base64.urlsafe_b64encode(json.dumps({"webhookType": "acquiringInternetPayment", "status": "APPROVED"}).encode()).rstrip(b"=")
        jwt_none = h + b"." + p + b"."
        st2, _ = http_json(wh_url, method="POST", data=jwt_none, headers={"Content-Type": "text/plain"})
        assert st2 in (400, 401), f"alg=none webhook returned HTTP {st2} (expected 400/401)"

        # alg=HS256 JWT
        h2 = base64.urlsafe_b64encode(json.dumps({"alg": "HS256", "typ": "JWT"}).encode()).rstrip(b"=")
        jwt_hs = h2 + b"." + p + b".fakesig"
        st3, _ = http_json(wh_url, method="POST", data=jwt_hs, headers={"Content-Type": "text/plain"})
        assert st3 in (400, 401), f"alg=HS256 webhook returned HTTP {st3} (expected 400/401)"

    runner.run_step("Security: Live Tochka webhook rejects malformed, alg=none, and alg=HS256", check_webhook_security)

    discovered_product_url: dict[str, str] = {}

    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)

        # Desktop context (1440x900)
        desktop_ctx = browser.new_context(viewport={"width": 1440, "height": 900}, device_scale_factor=1)

        # Step 3: Homepage Desktop
        def check_homepage() -> None:
            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(f"{runner.base_url}/", wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200, f"Homepage HTTP {resp.status if resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)
                assert len(page.inner_text("body").strip()) > 40, "Homepage body appears empty"
                runner.save_shot(page, "desktop_home_1440x900.png")
                assert_clean_page(page, c_err, p_err, f_req, label="Desktop Home")
            finally:
                page.close()

        runner.run_step("Desktop (1440x900): Homepage renders HTTP 200, images loaded, zero JS errors", check_homepage)

        # Step 4: Shop Page & Filtering
        def check_shop_and_filter() -> None:
            page = desktop_ctx.new_page()
            c_err, p_err, f_req = attach_error_listeners(page)
            try:
                resp = page.goto(f"{runner.base_url}/shop/", wait_until="domcontentloaded", timeout=20000)
                assert resp is not None and resp.status == 200, f"/shop/ HTTP {resp.status if resp else None}"
                page.wait_for_load_state("networkidle", timeout=8000)
                page.wait_for_timeout(400)

                # Discover a product link on the shop page
                prod_link = find_first_visible(
                    page,
                    [
                        "a[href*='/product/']",
                        "a[href*='ws_product=']",
                        ".ws-product-card a",
                        ".product-card a",
                    ],
                    timeout_ms=5000,
                )
                assert prod_link is not None, "No product card links found on /shop/"
                href = prod_link.get_attribute("href") or ""
                discovered_product_url["url"] = urllib.parse.urljoin(runner.base_url + "/", href)

                # Test a filter link/button if present (category/size/color)
                filter_el = find_first_visible(
                    page,
                    [
                        "[data-filter-category]",
                        ".ws-filter-chip",
                        ".ws-shop-filters a[href*='category=']",
                        ".ws-shop-filters button",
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

        runner.run_step("Desktop (1440x900): Shop archive & filter interaction", check_shop_and_filter)

        # Resolve product URL fallback from API if needed
        pdp_url = discovered_product_url.get("url")
        if not pdp_url and catalog_holder.get("catalog", {}).get("items"):
            first_item = catalog_holder["catalog"]["items"][0]
            pdp_url = first_item.get("permalink") or f"{runner.base_url}/product/{first_item['slug']}/"

        # Step 5: Full Checkout -> Tochka Sandbox (Card) -> Order Confirmation (PAID)
        if pdp_url:
            runner.run_step(
                "E2E Flow (Card): PDP -> Variant -> Cart -> Checkout -> Tochka Sandbox Card -> Paid Confirmation",
                lambda: run_checkout_journey(runner, desktop_ctx, pdp_url, "card", "card"),
            )

            # Fresh context for clean second checkout (SBP QR)
            sbp_ctx = browser.new_context(viewport={"width": 1440, "height": 900}, device_scale_factor=1)
            try:
                runner.run_step(
                    "E2E Flow (SBP): PDP -> Variant -> Cart -> Checkout -> Tochka Sandbox SBP -> Paid Confirmation",
                    lambda: run_checkout_journey(runner, sbp_ctx, pdp_url, "sbp", "sbp"),
                )
            finally:
                sbp_ctx.close()
        else:
            runner.run_step("E2E Flows: Locate PDP URL", lambda: (_ for _ in ()).throw(AssertionError("No product URL found")))

        desktop_ctx.close()

        # Step 6: Mobile Viewport Integrity (390x844)
        mobile_ctx = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True)

        def check_mobile_views() -> None:
            targets = [
                ("mobile_home", f"{runner.base_url}/"),
                ("mobile_shop", f"{runner.base_url}/shop/"),
                ("mobile_checkout", f"{runner.base_url}/checkout/"),
            ]
            if pdp_url:
                targets.insert(2, ("mobile_pdp", pdp_url))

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

        runner.run_step("Mobile (390x844): Home, Shop, PDP & Checkout zero overflow and zero JS errors", check_mobile_views)
        mobile_ctx.close()
        browser.close()

    return runner.summary_exit_code()


if __name__ == "__main__":
    sys.exit(main())
