#!/usr/bin/env python3
"""Self-contained test suite for the Local PC HTTPS stack (Issue #17)."""

from __future__ import annotations

import http.client
import http.server
import importlib.util
import json
import os
import re
import socket
import ssl
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parent.parent
PROXY_SCRIPT = REPO_ROOT / "scripts" / "https-proxy.py"
DEPLOY_SCRIPT = REPO_ROOT / "scripts" / "deploy-local-https.sh"
COMPOSE_FILE = REPO_ROOT / "docker-compose.local.yml"
DOCKERFILE_LOCAL = REPO_ROOT / "docker" / "Dockerfile.local"
CADDYFILE_LOCAL = REPO_ROOT / "docker" / "Caddyfile.local"


def find_free_port() -> int:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.bind(("127.0.0.1", 0))
        return int(s.getsockname()[1])


class _EchoUpstreamHandler(http.server.BaseHTTPRequestHandler):
    """Tiny local HTTP echo upstream recording hits and emitting multi-cookies/redirects."""

    protocol_version = "HTTP/1.1"
    received_paths: list[str] = []

    def log_message(self, format: str, *args: object) -> None:  # noqa: A002
        pass

    def _handle(self) -> None:
        self.__class__.received_paths.append(self.path)
        length = int(self.headers.get("Content-Length", "0") or "0")
        raw_body = self.rfile.read(length) if length > 0 else b""

        if self.path.startswith("/redirect"):
            payload = b"redirecting"
            self.send_response(302)
            self.send_header("Location", "https://127.0.0.1:8443/shop/?from=redirect")
            self.send_header("Content-Length", str(len(payload)))
            self.end_headers()
            if self.command != "HEAD":
                self.wfile.write(payload)
            return

        response_obj = {
            "method": self.command,
            "path": self.path,
            "headers": {k.lower(): v for k, v in self.headers.items()},
            "body": raw_body.decode("utf-8", errors="replace"),
        }
        payload = json.dumps(response_obj).encode("utf-8")

        self.send_response(200)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Set-Cookie", "ws_cart_token=abc123; Path=/; Secure; SameSite=Lax")
        self.send_header("Set-Cookie", "ws_lang=ru; Path=/; Secure; SameSite=Lax")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(payload)

    do_GET = _handle
    do_HEAD = _handle
    do_POST = _handle
    do_PATCH = _handle
    do_DELETE = _handle


class TestLocalHttpsProxy(unittest.TestCase):
    upstream_server: http.server.ThreadingHTTPServer
    upstream_thread: threading.Thread
    upstream_port: int
    proxy_port: int
    proxy_proc: subprocess.Popen[str]
    temp_dir: tempfile.TemporaryDirectory[str]
    cert_path: Path
    key_path: Path

    @classmethod
    def setUpClass(cls) -> None:
        if not PROXY_SCRIPT.is_file():
            raise AssertionError(f"Missing proxy script: {PROXY_SCRIPT}")

        cls.temp_dir = tempfile.TemporaryDirectory(prefix="webstore-https-test-")
        tls_dir = Path(cls.temp_dir.name) / "tls"
        cls.cert_path = tls_dir / "test.crt"
        cls.key_path = tls_dir / "test.key"

        _EchoUpstreamHandler.received_paths = []
        cls.upstream_port = find_free_port()
        cls.upstream_server = http.server.ThreadingHTTPServer(
            ("127.0.0.1", cls.upstream_port),
            _EchoUpstreamHandler,
        )
        cls.upstream_thread = threading.Thread(
            target=cls.upstream_server.serve_forever,
            daemon=True,
        )
        cls.upstream_thread.start()

        cls.proxy_port = find_free_port()
        cls.proxy_proc = subprocess.Popen(
            [
                sys.executable,
                str(PROXY_SCRIPT),
                "--host",
                "127.0.0.1",
                "--port",
                str(cls.proxy_port),
                "--backend-host",
                "127.0.0.1",
                "--backend-port",
                str(cls.upstream_port),
                "--cert",
                str(cls.cert_path),
                "--key",
                str(cls.key_path),
            ],
            stdout=subprocess.PIPE,
            stderr=subprocess.PIPE,
            text=True,
        )

        # Wait until TLS listener accepts connections
        deadline = time.time() + 10.0
        last_err: Exception | None = None
        while time.time() < deadline:
            if cls.proxy_proc.poll() is not None:
                out, err = cls.proxy_proc.communicate()
                raise AssertionError(
                    f"https-proxy.py exited early ({cls.proxy_proc.returncode}):\nSTDOUT:\n{out}\nSTDERR:\n{err}"
                )
            try:
                ctx = ssl._create_unverified_context()
                with socket.create_connection(("127.0.0.1", cls.proxy_port), timeout=1.0) as raw:
                    with ctx.wrap_socket(raw, server_hostname="localhost"):
                        last_err = None
                        break
            except OSError as exc:
                last_err = exc
                time.sleep(0.1)

        if last_err is not None:
            cls.tearDownClass()
            raise AssertionError(f"Proxy failed to start TLS listener: {last_err}")

    @classmethod
    def tearDownClass(cls) -> None:
        if hasattr(cls, "proxy_proc") and cls.proxy_proc.poll() is None:
            cls.proxy_proc.terminate()
            try:
                cls.proxy_proc.wait(timeout=5)
            except subprocess.TimeoutExpired:
                cls.proxy_proc.kill()
                cls.proxy_proc.wait(timeout=5)
        if hasattr(cls, "upstream_server"):
            cls.upstream_server.shutdown()
            cls.upstream_server.server_close()
        if hasattr(cls, "temp_dir"):
            cls.temp_dir.cleanup()

    def _https_request(
        self,
        method: str,
        path: str,
        body: bytes | None = None,
        headers: dict[str, str] | None = None,
    ) -> tuple[int, http.client.HTTPMessage, bytes]:
        ctx = ssl._create_unverified_context()
        conn = http.client.HTTPSConnection("127.0.0.1", self.proxy_port, context=ctx, timeout=5)
        try:
            conn.request(method, path, body=body, headers=headers or {})
            resp = conn.getresponse()
            data = resp.read()
            return resp.status, resp.headers, data
        finally:
            conn.close()

    def test_tls_handshake_and_autogenerated_san_cert(self) -> None:
        self.assertTrue(self.cert_path.is_file(), "Proxy must auto-generate TLS certificate")
        self.assertTrue(self.key_path.is_file(), "Proxy must auto-generate TLS private key")

        # Verify SAN contains DNS:localhost and IP:127.0.0.1
        proc = subprocess.run(
            ["openssl", "x509", "-in", str(self.cert_path), "-noout", "-ext", "subjectAltName"],
            check=True,
            capture_output=True,
            text=True,
        )
        san_output = proc.stdout
        self.assertIn("DNS:localhost", san_output)
        self.assertIn("IP Address:127.0.0.1", san_output)

        # Verify TLS handshake succeeds with cert trusted directly as CA
        ctx = ssl.create_default_context(cafile=str(self.cert_path))
        with socket.create_connection(("127.0.0.1", self.proxy_port), timeout=5) as raw:
            with ctx.wrap_socket(raw, server_hostname="localhost") as tls_sock:
                self.assertIsNotNone(tls_sock.version())

    def test_forwarded_headers_and_multi_set_cookie_preserved(self) -> None:
        status, headers, raw = self._https_request("GET", "/wp-json/webstore/v1/health?probe=1")
        self.assertEqual(status, 200)

        data = json.loads(raw.decode("utf-8"))
        self.assertEqual(data["method"], "GET")
        self.assertEqual(data["path"], "/wp-json/webstore/v1/health?probe=1")
        self.assertEqual(data["headers"].get("x-forwarded-proto"), "https")
        self.assertEqual(data["headers"].get("x-forwarded-host"), f"127.0.0.1:{self.proxy_port}")
        self.assertEqual(data["headers"].get("x-forwarded-for"), "127.0.0.1")

        cookies = headers.get_all("Set-Cookie") or []
        self.assertEqual(len(cookies), 2, f"Expected 2 Set-Cookie headers, got: {cookies}")
        self.assertTrue(any("ws_cart_token=abc123" in c for c in cookies))
        self.assertTrue(any("ws_lang=ru" in c for c in cookies))

    def test_post_patch_delete_and_location_redirect_round_trip(self) -> None:
        payload = json.dumps({"variant_id": 42, "qty": 2}).encode("utf-8")
        status, _, raw = self._https_request(
            "POST",
            "/wp-json/webstore/v1/cart?lang=ru",
            body=payload,
            headers={"Content-Type": "application/json"},
        )
        self.assertEqual(status, 200)
        data = json.loads(raw.decode("utf-8"))
        self.assertEqual(data["method"], "POST")
        self.assertEqual(data["path"], "/wp-json/webstore/v1/cart?lang=ru")
        self.assertEqual(json.loads(data["body"]), {"variant_id": 42, "qty": 2})

        # PATCH
        patch_payload = json.dumps({"qty": 3}).encode("utf-8")
        status, _, raw = self._https_request(
            "PATCH",
            "/wp-json/webstore/v1/cart/item/42",
            body=patch_payload,
            headers={"Content-Type": "application/json"},
        )
        self.assertEqual(status, 200)
        self.assertEqual(json.loads(raw.decode("utf-8"))["method"], "PATCH")

        # DELETE
        status, _, raw = self._https_request("DELETE", "/wp-json/webstore/v1/cart/item/42")
        self.assertEqual(status, 200)
        self.assertEqual(json.loads(raw.decode("utf-8"))["method"], "DELETE")

        # Redirect Location preserved without following
        status, headers, _ = self._https_request("GET", "/redirect")
        self.assertEqual(status, 302)
        self.assertEqual(headers.get("Location"), "https://127.0.0.1:8443/shop/?from=redirect")

    def _raw_https_request(self, raw_request: bytes) -> tuple[int, bytes]:
        ctx = ssl._create_unverified_context()
        with socket.create_connection(("127.0.0.1", self.proxy_port), timeout=5) as raw_sock:
            with ctx.wrap_socket(raw_sock, server_hostname="localhost") as tls_sock:
                tls_sock.sendall(raw_request)
                chunks: list[bytes] = []
                while True:
                    chunk = tls_sock.recv(4096)
                    if not chunk:
                        break
                    chunks.append(chunk)
        response = b"".join(chunks)
        status_line = response.split(b"\r\n", 1)[0].decode("ascii", errors="replace")
        parts = status_line.split(" ", 2)
        if len(parts) < 2 or not parts[1].isdigit():
            raise AssertionError(f"Unexpected raw HTTP response status line: {status_line!r}")
        return int(parts[1]), response

    def test_sensitive_paths_blocked_at_proxy_edge(self) -> None:
        before_count = len(_EchoUpstreamHandler.received_paths)
        blocked_paths = [
            "/wp-content/database/.ht.sqlite",
            "//wp-content/database/.ht.sqlite",
            "//wp-content/database/export",
            "///wp-content/database/",
            "/wp-content//database/secret",
            "/wp-content/database/",
            "/wp-content/database/backup.sqlite-wal",
            "/data.sqlite",
            "/data.sqlite-shm",
            "/.htaccess",
            "/subdir/.htpasswd",
            "/wp-config.php",
            "//wp-config.php",
            "///wp-config.php",
            "/%2fwp-config.php",
            "/WP-CONFIG.PHP",
            "/wp-content/foo/../database/%2eht.sqlite",
        ]
        for path in blocked_paths:
            status, _, _ = self._https_request("GET", path)
            self.assertEqual(status, 403, f"Expected 403 for blocked path {path}, got {status}")

        self.assertEqual(
            len(_EchoUpstreamHandler.received_paths),
            before_count,
            "Blocked paths must be rejected at the proxy edge without reaching upstream",
        )

    def test_invalid_content_length_and_chunked_sizes_return_400(self) -> None:
        before_count = len(_EchoUpstreamHandler.received_paths)
        malformed_requests = [
            (
                "non-numeric Content-Length",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Content-Length: abc\r\n"
                b"Connection: close\r\n\r\n",
            ),
            (
                "negative Content-Length",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Content-Length: -5\r\n"
                b"Connection: close\r\n\r\n",
            ),
            (
                "empty Content-Length",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Content-Length: \r\n"
                b"Connection: close\r\n\r\n",
            ),
            (
                "conflicting Content-Length",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Content-Length: 4\r\n"
                b"Content-Length: 8\r\n"
                b"Connection: close\r\n\r\n"
                b"test",
            ),
            (
                "non-hex chunk size",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Transfer-Encoding: chunked\r\n"
                b"Connection: close\r\n\r\n"
                b"ZZZZ\r\nhello\r\n0\r\n\r\n",
            ),
            (
                "negative chunk size",
                b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
                b"Host: 127.0.0.1\r\n"
                b"Transfer-Encoding: chunked\r\n"
                b"Connection: close\r\n\r\n"
                b"-4\r\nhello\r\n0\r\n\r\n",
            ),
        ]
        for label, raw_req in malformed_requests:
            status, _ = self._raw_https_request(raw_req)
            self.assertEqual(status, 400, f"Expected 400 for {label}, got {status}")

        self.assertEqual(
            len(_EchoUpstreamHandler.received_paths),
            before_count,
            "Malformed body framing requests must be rejected with 400 without reaching upstream",
        )

    def test_is_blocked_path_collapses_multiple_slashes_directly(self) -> None:
        spec = importlib.util.spec_from_file_location("https_proxy_mod", PROXY_SCRIPT)
        self.assertIsNotNone(spec)
        assert spec is not None and spec.loader is not None
        mod = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(mod)

        for blocked in (
            "//wp-content/database/.ht.sqlite",
            "//wp-content/database/export",
            "///wp-content///database/foo",
            "/wp-content//database/secret",
            "//wp-config.php",
            "///wp-config.php?foo=bar",
            "/%2fwp-config.php",
            "/%2f%2fwp-content/database/x",
            "/.htaccess",
            "/backup.sqlite",
        ):
            self.assertTrue(
                mod.is_blocked_path(blocked),
                f"is_blocked_path({blocked!r}) must return True",
            )

        for allowed in (
            "/",
            "/shop/",
            "/wp-json/webstore/v1/health",
            "/wp-content/uploads/2026/coat.svg",
        ):
            self.assertFalse(
                mod.is_blocked_path(allowed),
                f"is_blocked_path({allowed!r}) must return False",
            )

    def test_valid_chunked_request_round_trip(self) -> None:
        raw_req = (
            b"POST /wp-json/webstore/v1/cart HTTP/1.1\r\n"
            b"Host: 127.0.0.1\r\n"
            b"Content-Type: application/json\r\n"
            b"Transfer-Encoding: chunked\r\n"
            b"Connection: close\r\n\r\n"
            b"5\r\n{\"a\":\r\n"
            b"2\r\n1}\r\n"
            b"0\r\n\r\n"
        )
        status, raw_resp = self._raw_https_request(raw_req)
        self.assertEqual(status, 200)
        body_bytes = raw_resp.split(b"\r\n\r\n", 1)[1]
        data = json.loads(body_bytes.decode("utf-8"))
        self.assertEqual(json.loads(data["body"]), {"a": 1})


def _validate_yaml_syntax(text: str) -> dict[str, object] | None:
    """Validate YAML via PyYAML if installed, else strict stdlib structural validation."""
    try:
        import yaml  # type: ignore[import-not-found]
    except ImportError:
        yaml = None

    if yaml is not None:
        parsed = yaml.safe_load(text)
        if not isinstance(parsed, dict):
            raise AssertionError("docker-compose.local.yml must parse to a YAML mapping")
        return parsed

    # Strict stdlib YAML syntax checks (tabs, unmatched quotes/brackets, top-level keys)
    top_level_keys: list[str] = []
    for lineno, raw_line in enumerate(text.splitlines(), start=1):
        if "\t" in raw_line:
            raise AssertionError(f"YAML line {lineno} contains tab indentation")
        stripped = raw_line.strip()
        if not stripped or stripped.startswith("#"):
            continue
        indent = len(raw_line) - len(raw_line.lstrip(" "))
        if indent % 2 != 0:
            raise AssertionError(f"YAML line {lineno} has odd indentation ({indent} spaces)")
        if stripped.count('"') % 2 != 0:
            raise AssertionError(f"YAML line {lineno} has unbalanced double quotes: {raw_line}")
        if stripped.count("[") != stripped.count("]"):
            raise AssertionError(f"YAML line {lineno} has unbalanced brackets: {raw_line}")
        if indent == 0:
            if not re.match(r"^[A-Za-z0-9_-]+:\s*(#.*)?$", stripped):
                raise AssertionError(f"Invalid top-level YAML mapping at line {lineno}: {raw_line}")
            top_level_keys.append(stripped.split(":", 1)[0])
    if "services" not in top_level_keys or "volumes" not in top_level_keys:
        raise AssertionError(f"Expected top-level 'services' and 'volumes' keys, got: {top_level_keys}")
    return None


class TestLocalHttpsStackConfig(unittest.TestCase):
    def test_deploy_script_bash_syntax_and_executable(self) -> None:
        self.assertTrue(DEPLOY_SCRIPT.is_file(), f"Missing launcher: {DEPLOY_SCRIPT}")
        self.assertTrue(os.access(DEPLOY_SCRIPT, os.X_OK), "deploy-local-https.sh must be executable")
        proc = subprocess.run(
            ["bash", "-n", str(DEPLOY_SCRIPT)],
            capture_output=True,
            text=True,
        )
        self.assertEqual(proc.returncode, 0, f"bash -n failed:\n{proc.stderr}")

    def test_docker_compose_local_yaml_and_invariants(self) -> None:
        self.assertTrue(COMPOSE_FILE.is_file(), f"Missing compose file: {COMPOSE_FILE}")
        content = COMPOSE_FILE.read_text(encoding="utf-8")
        parsed = _validate_yaml_syntax(content)

        # Must bind non-conflicting localhost port 8443 via LOCAL_HTTPS_PORT
        self.assertIn("127.0.0.1:${LOCAL_HTTPS_PORT:-8443}:8443", content)
        # Must not bind colliding host ports 80, 443, 8080, or 8101-8104
        for forbidden in (":80:", ":443:", ":8080:", ":8101:", ":8102:", ":8103:", ":8104:"):
            self.assertNotIn(forbidden, content, f"Colliding host port binding found: {forbidden}")

        # Must define persistent volumes for database (.ht.sqlite) and uploads
        self.assertIn("/wp-content/database", content)
        self.assertIn("/wp-content/uploads", content)
        # Must never bake sticky RESEED env into compose service (would re-reseed on container restart)
        self.assertNotIn("RESEED", content, "docker-compose.local.yml must not set sticky RESEED env")

        if parsed is not None:
            services = parsed.get("services", {})
            self.assertIn("caddy", services)
            self.assertIn("app", services)
            volumes = parsed.get("volumes", {})
            self.assertTrue(len(volumes) >= 2, "Expected persistent named volumes for database and uploads")

    def test_dockerfile_and_caddyfile_local_invariants(self) -> None:
        self.assertTrue(DOCKERFILE_LOCAL.is_file(), f"Missing Dockerfile: {DOCKERFILE_LOCAL}")
        self.assertTrue(CADDYFILE_LOCAL.is_file(), f"Missing Caddyfile: {CADDYFILE_LOCAL}")

        dockerfile = DOCKERFILE_LOCAL.read_text(encoding="utf-8")
        self.assertIn("FROM php:8.3", dockerfile)
        self.assertIn("setup-local.sh", dockerfile)
        self.assertIn("wp-router.php", dockerfile)
        # Must use selective COPY (never COPY . /app) so host .env/.local-wp/.git/.ht.sqlite never leak
        self.assertNotRegex(dockerfile, r"(?m)^\s*COPY\s+\.\s+/app\b")
        self.assertIn("COPY scripts/ /app/scripts/", dockerfile)
        self.assertIn("COPY wp-content/ /app/wp-content/", dockerfile)

        caddyfile = CADDYFILE_LOCAL.read_text(encoding="utf-8")
        self.assertIn("8443", caddyfile)
        self.assertIn("tls internal", caddyfile)
        self.assertIn("X-Forwarded-Proto", caddyfile)
        self.assertIn("X-Forwarded-Host", caddyfile)
        self.assertIn("403", caddyfile)
        self.assertIn("^/+", caddyfile)

        match = re.search(r"@blocked_paths\s+path_regexp\s+(\S+)", caddyfile)
        self.assertIsNotNone(match, "Caddyfile.local must define @blocked_paths path_regexp")
        blocked_re = re.compile(match.group(1))
        for path in (
            "/wp-content/database/.ht.sqlite",
            "//wp-content/database/.ht.sqlite",
            "//wp-content/database/export",
            "/wp-content//database/secret",
            "/wp-config.php",
            "//wp-config.php",
            "///WP-CONFIG.PHP",
            "/.htaccess",
            "/foo.sqlite",
        ):
            self.assertIsNotNone(
                blocked_re.search(path),
                f"Caddyfile.local @blocked_paths regex failed to block {path}",
            )

    def test_deploy_script_and_proxy_reject_invalid_ports_and_missing_values(self) -> None:
        invalid_deploy_invocations = [
            ["--port"],
            ["--port", ""],
            ["--port", "abc"],
            ["--port", "80"],
            ["--port", "1023"],
            ["--port", "65536"],
            ["--port", "-1"],
            ["--port", "8443;echo_injected"],
            ["--port", "--daemon"],
            ["--backend-port"],
            ["--backend-port", "443"],
            ["--backend-port", "abc"],
            ["--mode"],
            ["--mode", "--daemon"],
        ]
        for args in invalid_deploy_invocations:
            proc = subprocess.run(
                [str(DEPLOY_SCRIPT), *args],
                capture_output=True,
                text=True,
            )
            self.assertEqual(
                proc.returncode,
                2,
                f"Expected exit code 2 for deploy-local-https.sh {args}, got {proc.returncode}\n"
                f"STDOUT: {proc.stdout}\nSTDERR: {proc.stderr}",
            )

        for proxy_args in (["--port", "abc"], ["--port", "80"], ["--port", "70000"], ["--backend-port", "-1"]):
            proc = subprocess.run(
                [sys.executable, str(PROXY_SCRIPT), *proxy_args],
                capture_output=True,
                text=True,
            )
            self.assertNotEqual(
                proc.returncode,
                0,
                f"Expected non-zero exit for https-proxy.py {proxy_args}",
            )


if __name__ == "__main__":
    unittest.main(verbosity=2)
