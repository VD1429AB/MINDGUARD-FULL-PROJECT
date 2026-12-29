# MindGuard Complete Software Testing Framework

## 1. Architecture Overview
- **Mobile App**: `MindGuard frontend/MindGuard-main` (Android Kotlin/Jetpack Compose, `com.mindguard.app`, Gradle)
- **Web Client**: `mindgurad_web` (Static HTML5, CSS3, Vanilla JS, Meditation MP3 assets)
- **Backend API**: `mindguard-backend` (PHP 8.1+ REST API, MySQL, Twilio SDK)

## 2. Setup & Installation
```powershell
python -m pip install -r testing/requirements.txt
playwright install chromium
```

## 3. Running Tests
- **Website E2E (Playwright)**:
  ```powershell
  pytest testing/website/tests -v --html=testing/website/reports/report.html --self-contained-html
  ```
- **Security & Static Analysis**:
  ```powershell
  pytest testing/security/scanners -v --html=testing/security/reports/report.html --self-contained-html
  ```
- **Mobile (Appium)**:
  Set `MINDGUARD_APK_PATH` and `APPIUM_SERVER_URL`, then run:
  ```powershell
  pytest testing/mobile/tests -v --html=testing/mobile/reports/report.html --self-contained-html
  ```
- **Performance (Locust)**:
  ```powershell
  locust -f testing/performance/scripts/locustfile.py --headless -u 10 -r 2 -t 30s --host http://127.0.0.1:8000
  ```

## 4. Excel Test Case Management
Generate/refresh `testing/test-cases/Complete_Software_Testing_Suite.xlsx` (1,200 test cases: `MOB-001..300`, `WEB-001..300`, `SEC-001..300`, `PERF-001..300`, plus `Summary Dashboard`):
```powershell
python testing/test-cases/generate_excel_suite.py
```

## 5. GitHub Actions Workflows
- `.github/workflows/mobile-tests.yml`
- `.github/workflows/website-tests.yml`
- `.github/workflows/security-tests.yml`
- `.github/workflows/performance-tests.yml`
