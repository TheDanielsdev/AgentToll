"""Unit and end-to-end tests for client-sdk/test_agent.py."""

from __future__ import annotations

import json
import sys
import threading
import types
import unittest
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from unittest.mock import patch


def _ensure_requests_module() -> None:
    try:
        import requests  # noqa: F401
    except ImportError:
        # Lightweight stdlib shim so tests run even without pip-installed requests.
        mod = types.ModuleType("requests")

        class Response:
            def __init__(self, status_code: int, headers: dict, text: str) -> None:
                self.status_code = status_code
                self.headers = headers
                self.text = text

            def json(self):
                return json.loads(self.text)

        class Session:
            def _req(self, method: str, url: str, headers=None, json_body=None, timeout=15.0):
                data = json.dumps(json_body).encode("utf-8") if json_body is not None else None
                hdrs = dict(headers or {})
                if data is not None:
                    hdrs.setdefault("Content-Type", "application/json")
                req = urllib.request.Request(url, data=data, headers=hdrs, method=method)
                try:
                    with urllib.request.urlopen(req, timeout=timeout) as resp:
                        return Response(resp.status, dict(resp.headers), resp.read().decode("utf-8"))
                except urllib.error.HTTPError as err:
                    return Response(err.code, dict(err.headers), err.read().decode("utf-8"))

            def get(self, url, headers=None, verify=True, timeout=15.0, allow_redirects=True):
                return self._req("GET", url, headers=headers, timeout=timeout)

            def post(self, url, json=None, headers=None, verify=True, timeout=15.0):
                return self._req("POST", url, headers=headers, json_body=json, timeout=timeout)

        mod.Response = Response
        mod.Session = Session
        sys.modules["requests"] = mod


_ensure_requests_module()

SDK_DIR = Path(__file__).resolve().parent.parent / "client-sdk"
sys.path.insert(0, str(SDK_DIR))

import test_agent  # noqa: E402


class _MockWPHandler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):  # noqa: A002
        pass

    def do_GET(self):  # noqa: N802
        if self.path == "/hello-ai/":
            auth = self.headers.get("Authorization", "")
            if auth == "Bearer tok-123":
                body = b"<html><body><article><h1>Hello AI</h1><p>Unlocked content.</p></article></body></html>"
                self.send_response(200)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("X-Payment-Status", "paid")
                self.send_header("Server-Timing", "agenttoll;dur=0.50")
                self.end_headers()
                self.wfile.write(body)
                return

            challenge = json.dumps(
                {
                    "error": "payment_required",
                    "license": {"terms": "Pay per request."},
                }
            ).encode("utf-8")
            self.send_response(402)
            self.send_header("Content-Type", "application/json")
            self.send_header("X-Payment-Required", "true")
            self.send_header("X-Price-Amount", "0.005")
            self.send_header("X-Price-Currency", "USD")
            self.send_header("X-Payment-Protocol", "x402-mock")
            self.send_header("X-Payment-Endpoint", "/wp-json/agenttoll/v1/verify")
            self.send_header("X-Payment-Resource", "post:1")
            self.send_header("Server-Timing", "agenttoll;dur=0.30")
            self.end_headers()
            self.wfile.write(challenge)
            return

        self.send_response(404)
        self.end_headers()

    def do_POST(self):  # noqa: N802
        if self.path == "/wp-json/agenttoll/v1/verify":
            length = int(self.headers.get("Content-Length", "0"))
            payload = json.loads(self.rfile.read(length).decode("utf-8"))
            if payload.get("resource") == "post:1":
                grant = json.dumps(
                    {
                        "token": "tok-123",
                        "token_type": "Bearer",
                        "expires_in": 300,
                        "resource": "post:1",
                        "amount": "0.005",
                        "currency": "USD",
                        "protocol": "x402-mock",
                    }
                ).encode("utf-8")
                self.send_response(200)
                self.send_header("Content-Type", "application/json")
                self.end_headers()
                self.wfile.write(grant)
                return
        self.send_response(400)
        self.end_headers()


class TestClientSDK(unittest.TestCase):
    def test_html_to_text_skips_scripts_and_styles(self) -> None:
        html = "<html><head><title>Ignored</title></head><body><script>bad()</script><p>Hello <b>world</b></p></body></html>"
        self.assertEqual(test_agent.html_to_text(html), "Hello world")

    def test_extract_article_json_and_html(self) -> None:
        class _FakeResp:
            def __init__(self, ctype: str, text: str, data=None) -> None:
                self.headers = {"Content-Type": ctype}
                self.text = text
                self._data = data

            def json(self):
                return self._data

        html_resp = _FakeResp("text/html", "<nav>Menu</nav><article><h1>Title</h1><p>Body</p></article>")
        self.assertEqual(test_agent.extract_article(html_resp, 200), "Title Body")

        json_resp = _FakeResp(
            "application/json",
            "",
            {"title": {"rendered": "API Post"}, "content": {"rendered": "<p>REST body</p>"}},
        )
        self.assertEqual(test_agent.extract_article(json_resp, 200), "API Post\nREST body")

    def test_end_to_end_402_flow(self) -> None:
        server = HTTPServer(("127.0.0.1", 0), _MockWPHandler)
        port = server.server_address[1]
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            url = f"http://127.0.0.1:{port}/hello-ai/"
            with patch.object(sys, "argv", ["test_agent.py", url, "--ua", "GPTBot/1.0"]):
                rc = test_agent.main()
            self.assertEqual(rc, 0)
        finally:
            server.shutdown()
            server.server_close()


if __name__ == "__main__":
    unittest.main()
