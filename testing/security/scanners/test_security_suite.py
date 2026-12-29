"""Security & static analysis tests for MindGuard (Backend + Web + Mobile)."""
import os
import re
import subprocess
import pytest

ROOT_DIR = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", ".."))
BACKEND_DIR = os.path.join(ROOT_DIR, "mindguard-backend")

def test_sec_001_no_hardcoded_live_secrets():
    secret_patterns = [
        re.compile(r"SK[0-9a-fA-F]{32}"),  # Twilio API Key
        re.compile(r"AC[0-9a-fA-F]{32}"),  # Twilio Account SID
        re.compile(r"-----BEGIN (RSA |EC )?PRIVATE KEY-----"),
    ]
    findings = []
    for folder in ["mindguard-backend", "mindgurad_web"]:
        target = os.path.join(ROOT_DIR, folder)
        for dirpath, _, filenames in os.walk(target):
            for fname in filenames:
                if fname.endswith((".php", ".js", ".html", ".json")):
                    fpath = os.path.join(dirpath, fname)
                    with open(fpath, "r", encoding="utf-8", errors="ignore") as f:
                        content = f.read()
                    for pat in secret_patterns:
                        if pat.search(content):
                            findings.append(f"{fpath}: matched {pat.pattern}")
    assert not findings, f"Potential hardcoded secrets found: {findings}"

def test_sec_002_php_syntax_check_all_backend_files():
    php_files = []
    for dirpath, _, filenames in os.walk(BACKEND_DIR):
        for fname in filenames:
            if fname.endswith(".php"):
                php_files.append(os.path.join(dirpath, fname))
    assert len(php_files) > 0, "No PHP files found in mindguard-backend"
    for fpath in php_files:
        res = subprocess.run(["php", "-l", fpath], capture_output=True, text=True)
        assert res.returncode == 0, f"PHP syntax error in {fpath}: {res.stderr}"

def test_sec_003_backend_api_security_if_running():
    import requests
    base_url = os.getenv("API_BASE_URL", "http://127.0.0.1:8000")
    try:
        r = requests.get(f"{base_url}/profile", timeout=2)
    except requests.RequestException:
        pytest.skip("Backend server not running locally; skipping live API security check.")
    assert r.status_code in (401, 403), f"Expected 401/403 on unauthenticated /profile, got {r.status_code}"
