#!/usr/bin/env python3
"""Zero-dependency Python 3 stdlib HTTPS reverse proxy for Local PC staging.

Terminates TLS on 127.0.0.1:<port>, enforces proxy-edge 403 deny rules for
SQLite/config/dotfiles, injects standard X-Forwarded-* headers, and forwards
requests to the local PHP WordPress backend preserving multi-Set-Cookie,
Location redirects, query strings, and request bodies.
"""

from __future__ import annotations

import argparse
import http.client
import http.server
import os
import posixpath
import re
import signal
import ssl
import subprocess
import sys
import threading
import urllib.parse
from pathlib import Path

HOP_BY_HOP_HEADERS = frozenset(
    {
        "connection",
        "keep-alive",
        "proxy-authenticate",
        "proxy-authorization",
        "te",
        "trailers",
        "transfer-encoding",
        "upgrade",
    }
)

BLOCKED_PATH_PATTERNS = (
    re.compile(r"^/wp-content/database(/|$)", re.IGNORECASE),
    re.compile(r"\.sqlite", re.IGNORECASE),
    re.compile(r"(^|/)\.ht", re.IGNORECASE),
    re.compile(r"^/wp-config\.php(/|$)", re.IGNORECASE),
)


class _BadRequestError(ValueError):
    """Raised when an HTTP request has malformed framing headers or chunk sizes."""


def is_blocked_path(raw_target: str) -> bool:
    """Return True if request target matches sensitive SQLite/config/dotfile paths."""
    if raw_target.startswith("/"):
        raw_path = raw_target.split("?", 1)[0].split("#", 1)[0] or "/"
    else:
        raw_path = urllib.parse.urlsplit(raw_target).path or "/"

    decoded = raw_path
    for _ in range(2):
        unquoted = urllib.parse.unquote(decoded)
        if unquoted == decoded:
            break
        decoded = unquoted

    decoded = decoded.replace("\\", "/")
    collapsed = re.sub(r"/+", "/", decoded)
    normalized = posixpath.normpath(collapsed)
    normalized = re.sub(r"/+", "/", normalized)
    if not normalized.startswith("/"):
        normalized = "/" + normalized

    candidates = (raw_path, decoded, collapsed, normalized)
    for candidate in candidates:
        for pattern in BLOCKED_PATH_PATTERNS:
            if pattern.search(candidate):
                return True
    return False


def ensure_tls_certificate(cert_path: Path, key_path: Path) -> None:
    """Auto-generate a self-signed OpenSSL SAN certificate if missing."""
    if cert_path.is_file() and key_path.is_file() and cert_path.stat().st_size > 0 and key_path.stat().st_size > 0:
        return

    cert_path.parent.mkdir(parents=True, exist_ok=True)
    key_path.parent.mkdir(parents=True, exist_ok=True)

    cmd = [
        "openssl",
        "req",
        "-x509",
        "-newkey",
        "rsa:2048",
        "-nodes",
        "-sha256",
        "-days",
        "365",
        "-keyout",
        str(key_path),
        "-out",
        str(cert_path),
        "-subj",
        "/CN=localhost",
        "-addext",
        "subjectAltName=DNS:localhost,IP:127.0.0.1",
    ]
    proc = subprocess.run(cmd, capture_output=True, text=True)
    if proc.returncode != 0:
        raise RuntimeError(f"OpenSSL certificate generation failed: {proc.stderr.strip()}")

    os.chmod(key_path, 0o600)


class _TLSReverseProxyServer(http.server.ThreadingHTTPServer):
    allow_reuse_address = True
    daemon_threads = True

    def __init__(
        self,
        server_address: tuple[str, int],
        handler_class: type[http.server.BaseHTTPRequestHandler],
        *,
        ssl_context: ssl.SSLContext,
        backend_host: str,
        backend_port: int,
        upstream_timeout: float = 30.0,
        quiet: bool = False,
    ) -> None:
        self.backend_host = backend_host
        self.backend_port = backend_port
        self.upstream_timeout = upstream_timeout
        self.quiet = quiet
        super().__init__(server_address, handler_class)
        self.socket = ssl_context.wrap_socket(
            self.socket,
            server_side=True,
            do_handshake_on_connect=False,
        )

    def process_request_thread(self, request: ssl.SSLSocket, client_address: tuple[str, int]) -> None:
        try:
            request.do_handshake()
        except (ssl.SSLError, OSError):
            self.shutdown_request(request)
            return
        super().process_request_thread(request, client_address)


class _ReverseProxyHandler(http.server.BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    server: _TLSReverseProxyServer  # type: ignore[assignment]

    def log_message(self, format: str, *args: object) -> None:  # noqa: A002
        if not self.server.quiet:
            super().log_message(format, *args)

    def _read_request_body(self) -> bytes | None:
        transfer_encoding = (self.headers.get("Transfer-Encoding") or "").lower()
        if "chunked" in transfer_encoding:
            chunks: list[bytes] = []
            while True:
                line = self.rfile.readline().strip()
                if not line:
                    break
                size_token = line.split(b";", 1)[0].strip()
                if not size_token or not re.fullmatch(rb"[0-9A-Fa-f]+", size_token):
                    raise _BadRequestError("Invalid chunk size")
                try:
                    chunk_size = int(size_token, 16)
                except ValueError as exc:
                    raise _BadRequestError("Invalid chunk size") from exc
                if chunk_size < 0:
                    raise _BadRequestError("Negative chunk size")
                if chunk_size == 0:
                    while True:
                        trailer = self.rfile.readline()
                        if trailer in (b"", b"\r\n", b"\n"):
                            break
                    break
                data = self.rfile.read(chunk_size)
                if len(data) < chunk_size:
                    raise _BadRequestError("Truncated chunked body")
                chunks.append(data)
                crlf = self.rfile.read(2)  # trailing CRLF
                if crlf not in (b"\r\n", b"\n"):
                    raise _BadRequestError("Malformed chunk terminator")
            return b"".join(chunks)

        content_length_headers = self.headers.get_all("Content-Length")
        if content_length_headers:
            parsed_lengths: set[int] = set()
            for raw_val in content_length_headers:
                stripped = raw_val.strip()
                if not re.fullmatch(r"[0-9]+", stripped):
                    raise _BadRequestError("Invalid Content-Length")
                try:
                    length = int(stripped)
                except ValueError as exc:
                    raise _BadRequestError("Invalid Content-Length") from exc
                if length < 0:
                    raise _BadRequestError("Negative Content-Length")
                parsed_lengths.add(length)
            if len(parsed_lengths) != 1:
                raise _BadRequestError("Conflicting Content-Length headers")
            length = next(iter(parsed_lengths))
            return self.rfile.read(length) if length > 0 else b""
        return None

    def _send_simple_error(self, status: int, message: str) -> None:
        body = message.encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "text/plain; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Connection", "close")
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(body)

    def _proxy(self) -> None:
        if is_blocked_path(self.path):
            self._send_simple_error(403, "403 Forbidden")
            return

        try:
            body = self._read_request_body()
        except _BadRequestError as exc:
            self._send_simple_error(400, f"400 Bad Request: {exc}")
            return

        connection_tokens = {
            tok.strip().lower()
            for val in self.headers.get_all("Connection", [])
            for tok in val.split(",")
            if tok.strip()
        }
        skip_req_headers = HOP_BY_HOP_HEADERS | connection_tokens | {
            "host",
            "x-forwarded-proto",
            "x-forwarded-host",
            "x-forwarded-port",
            "x-forwarded-for",
        }

        upstream_headers: dict[str, str] = {}
        for key, value in self.headers.items():
            low = key.lower()
            if low in skip_req_headers:
                continue
            if low == "content-length" and body is not None:
                continue
            if low in upstream_headers:
                if low == "cookie":
                    upstream_headers[low] = f"{upstream_headers[low]}; {value}"
                else:
                    upstream_headers[low] = f"{upstream_headers[low]}, {value}"
            else:
                upstream_headers[low] = value

        bind_host, bind_port = self.server.server_address[:2]
        client_host_header = self.headers.get("Host") or f"{bind_host}:{bind_port}"
        client_ip = self.client_address[0]
        existing_xff_list = self.headers.get_all("X-Forwarded-For") or []
        xff_parts = [v.strip() for v in existing_xff_list if v.strip()] + [client_ip]
        xff = ", ".join(xff_parts)

        forward_headers: dict[str, str] = dict(upstream_headers)
        forward_headers["Host"] = client_host_header
        forward_headers["X-Forwarded-Proto"] = "https"
        forward_headers["X-Forwarded-Host"] = client_host_header
        forward_headers["X-Forwarded-Port"] = str(bind_port)
        forward_headers["X-Forwarded-For"] = xff
        forward_headers["Connection"] = "close"

        if body is not None:
            forward_headers["Content-Length"] = str(len(body))

        conn = http.client.HTTPConnection(
            self.server.backend_host,
            self.server.backend_port,
            timeout=self.server.upstream_timeout,
        )
        try:
            conn.request(self.command, self.path, body=body, headers=forward_headers)
            resp = conn.getresponse()
            resp_body = b"" if self.command == "HEAD" else resp.read()
        except OSError as exc:
            self._send_simple_error(502, f"502 Bad Gateway: {exc}")
            return
        finally:
            conn.close()

        resp_conn_tokens = {
            tok.strip().lower()
            for val in resp.headers.get_all("Connection", [])
            for tok in val.split(",")
            if tok.strip()
        }
        skip_resp_headers = HOP_BY_HOP_HEADERS | resp_conn_tokens

        try:
            self.send_response(resp.status, resp.reason)
            has_content_length = False
            for key, value in resp.headers.items():
                low = key.lower()
                if low in skip_resp_headers:
                    continue
                if low == "content-length":
                    if self.command == "HEAD":
                        self.send_header(key, value)
                        has_content_length = True
                    continue
                self.send_header(key, value)

            no_body_status = (100 <= resp.status < 200) or resp.status in (204, 304)
            if self.command != "HEAD" and not no_body_status:
                self.send_header("Content-Length", str(len(resp_body)))
            elif self.command == "HEAD" and not has_content_length and not no_body_status:
                self.send_header("Content-Length", "0")

            self.send_header("Connection", "close")
            self.end_headers()

            if self.command != "HEAD" and not no_body_status and resp_body:
                self.wfile.write(resp_body)
        except (BrokenPipeError, ConnectionResetError, ssl.SSLError, OSError):
            pass

    do_GET = _proxy
    do_HEAD = _proxy
    do_POST = _proxy
    do_PUT = _proxy
    do_PATCH = _proxy
    do_DELETE = _proxy
    do_OPTIONS = _proxy


def _parse_port(value: str) -> int:
    if not re.fullmatch(r"[0-9]+", value):
        raise argparse.ArgumentTypeError(f"Invalid port '{value}': must match ^[0-9]+$ in range 1024..65535")
    port = int(value)
    if port < 1024 or port > 65535:
        raise argparse.ArgumentTypeError(f"Port {port} out of allowed range 1024..65535")
    return port


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    repo_root = Path(__file__).resolve().parent.parent
    default_tls_dir = repo_root / ".local-wp" / "tls"

    parser = argparse.ArgumentParser(
        description="Stdlib Python 3 HTTPS reverse proxy for Atelier Webstore local staging."
    )
    parser.add_argument("--host", default="127.0.0.1", help="TLS listen host (default: 127.0.0.1)")
    parser.add_argument("--port", type=_parse_port, default=8443, help="TLS listen port (default: 8443)")
    parser.add_argument("--backend-host", default="127.0.0.1", help="Upstream PHP host (default: 127.0.0.1)")
    parser.add_argument("--backend-port", type=_parse_port, default=8444, help="Upstream PHP port (default: 8444)")
    parser.add_argument("--tls-dir", type=Path, default=default_tls_dir, help="Directory for auto-generated TLS cert/key")
    parser.add_argument("--cert", type=Path, default=None, help="Explicit TLS certificate PEM path")
    parser.add_argument("--key", type=Path, default=None, help="Explicit TLS private key PEM path")
    parser.add_argument("--timeout", type=float, default=30.0, help="Upstream HTTP timeout in seconds")
    parser.add_argument("--quiet", action="store_true", help="Suppress per-request access logs")
    return parser.parse_args(argv)


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)
    cert_path = args.cert if args.cert is not None else args.tls_dir / "localhost.crt"
    key_path = args.key if args.key is not None else args.tls_dir / "localhost.key"

    ensure_tls_certificate(cert_path, key_path)

    ssl_ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ssl_ctx.minimum_version = ssl.TLSVersion.TLSv1_2
    ssl_ctx.load_cert_chain(certfile=str(cert_path), keyfile=str(key_path))

    httpd = _TLSReverseProxyServer(
        (args.host, args.port),
        _ReverseProxyHandler,
        ssl_context=ssl_ctx,
        backend_host=args.backend_host,
        backend_port=args.backend_port,
        upstream_timeout=args.timeout,
        quiet=args.quiet,
    )

    def _shutdown_handler(_signum: int, _frame: object) -> None:
        threading.Thread(target=httpd.shutdown, daemon=True).start()

    signal.signal(signal.SIGTERM, _shutdown_handler)
    signal.signal(signal.SIGINT, _shutdown_handler)

    print(
        f"[https-proxy] Listening on https://{args.host}:{args.port} -> "
        f"http://{args.backend_host}:{args.backend_port} (cert={cert_path})",
        flush=True,
    )
    try:
        httpd.serve_forever()
    finally:
        httpd.server_close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
