#!/usr/bin/env python3
"""Playwright screenshot & lightweight interaction helper for visual QA (Designer, CEO, Tester).

Usage:
  ~/.local/share/webstore-playwright/.venv/bin/python scripts/screenshot.py \
      --url https://www.makieclothier.com/ \
      --out /path/to/shot.png \
      --width 1440 --height 900 [--full-page] [--wait-ms 1500] [--click "selector"] [--hover "selector"]
"""

import argparse
import json
import sys
from pathlib import Path
from playwright.sync_api import sync_playwright


def main() -> int:
    parser = argparse.ArgumentParser(description="Capture browser screenshots for vision audits.")
    parser.add_argument("--url", required=True, help="Target URL to open")
    parser.add_argument("--out", required=True, help="Output PNG path")
    parser.add_argument("--width", type=int, default=1440, help="Viewport width")
    parser.add_argument("--height", type=int, default=900, help="Viewport height")
    parser.add_argument("--full-page", action="store_true", help="Capture full scrollable page")
    parser.add_argument("--wait-ms", type=int, default=1200, help="Extra wait after load (ms)")
    parser.add_argument("--click", action="append", default=[], help="CSS selector(s) to click sequentially before screenshot")
    parser.add_argument("--hover", default=None, help="CSS selector to hover before screenshot")
    parser.add_argument("--dump-metrics", action="store_true", help="Print JSON page metrics (title, fonts, errors)")
    args = parser.parse_args()

    out_path = Path(args.out)
    out_path.parent.mkdir(parents=True, exist_ok=True)

    console_errors = []
    page_errors = []

    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        context = browser.new_context(
            viewport={"width": args.width, "height": args.height},
            device_scale_factor=1,
            user_agent="Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
        )
        page = context.new_page()
        page.on("console", lambda msg: console_errors.append(msg.text) if msg.type == "error" else None)
        page.on("pageerror", lambda err: page_errors.append(str(err)))

        response = page.goto(args.url, wait_until="domcontentloaded", timeout=30000)
        try:
            page.wait_for_load_state("networkidle", timeout=8000)
        except Exception:
            pass
        page.wait_for_timeout(args.wait_ms)

        for sel in args.click:
            page.locator(sel).first.click(timeout=8000)
            page.wait_for_timeout(500)

        if args.hover:
            page.locator(args.hover).first.hover(timeout=8000)
            page.wait_for_timeout(400)

        page.screenshot(path=str(out_path), full_page=args.full_page)

        metrics = {
            "url": page.url,
            "status": response.status if response else None,
            "title": page.title(),
            "viewport": {"width": args.width, "height": args.height},
            "out": str(out_path),
            "console_errors": console_errors,
            "page_errors": page_errors,
        }
        browser.close()

    if args.dump_metrics:
        print(json.dumps(metrics, indent=2, ensure_ascii=False))
    else:
        print(f"Saved screenshot: {out_path} (HTTP {metrics['status']}, title={metrics['title']!r})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
