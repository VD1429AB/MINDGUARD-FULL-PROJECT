"""Playwright E2E tests for MindGuard Web (mindgurad_web)."""
import os
import threading
import functools
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
import pytest
from playwright.sync_api import sync_playwright

WEB_DIR = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", "..", "mindgurad_web"))

@pytest.fixture(scope="module")
def web_url():
    env_url = os.getenv("WEB_BASE_URL")
    if env_url:
        yield env_url
        return
    handler = functools.partial(SimpleHTTPRequestHandler, directory=WEB_DIR)
    server = ThreadingHTTPServer(("127.0.0.1", 0), handler)
    port = server.server_address[1]
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    yield f"http://127.0.0.1:{port}"
    server.shutdown()

def test_web_001_page_loads_without_console_errors(web_url):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        page = browser.new_page()
        errors = []
        page.on("pageerror", lambda err: errors.append(str(err)))
        resp = page.goto(web_url, wait_until="domcontentloaded")
        assert resp.status == 200
        assert "MindGuard" in page.title()
        assert len(errors) == 0, f"Console errors: {errors}"
        browser.close()

def test_web_002_responsive_mobile_and_desktop(web_url):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        page = browser.new_page()
        for width, height in [(375, 812), (1440, 900)]:
            page.set_viewport_size({"width": width, "height": height})
            page.goto(web_url, wait_until="domcontentloaded")
            overflow = page.evaluate("document.documentElement.scrollWidth > window.innerWidth")
            assert not overflow, f"Horizontal overflow at {width}x{height}"
        browser.close()

def test_web_003_meditation_assets_accessible(web_url):
    import requests
    for track in ["audio1.mp3", "audio2.mp3", "audio3.mp3"]:
        r = requests.head(f"{web_url}/assets/meditation/{track}", timeout=5)
        assert r.status_code == 200, f"Missing meditation track: {track}"

def test_web_004_performance_dom_load_under_2s(web_url):
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        page = browser.new_page()
        page.goto(web_url, wait_until="load")
        timing = page.evaluate("performance.timing.loadEventEnd - performance.timing.navigationStart")
        assert timing < 2000, f"Slow page load: {timing}ms"
        browser.close()
