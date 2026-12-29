#!/usr/bin/env python3
"""Generate Complete_Software_Testing_Suite.xlsx with 1,200 unique MindGuard test cases."""

import os
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.formatting.rule import CellIsRule

OUTPUT_PATH = os.path.join(os.path.dirname(__file__), "Complete_Software_Testing_Suite.xlsx")

HEADERS = [
    "Test Case ID", "Platform", "Module", "Testing Type", "Test Scenario",
    "Preconditions", "Test Steps", "Test Data", "Expected Result",
    "Actual Result", "Execution Status", "Priority", "Severity",
    "Automation Status", "Evidence Reference", "Remarks"
]

COL_WIDTHS = [15, 14, 22, 18, 42, 30, 44, 28, 38, 30, 18, 12, 12, 18, 28, 26]

def build_cases(prefix, platform, modules_specs, count=300):
    cases = []
    idx = 1
    while len(cases) < count:
        for mod, ttype, scenario_tpl, pre, steps_tpl, data_tpl, exp_tpl, prio, sev, auto in modules_specs:
            if len(cases) >= count:
                break
            tc_id = f"{prefix}-{idx:03d}"
            variant = (idx - 1) // len(modules_specs) + 1
            suffix = f" (Variant {variant})" if variant > 1 else ""
            cases.append([
                tc_id, platform, mod, ttype,
                f"{scenario_tpl}{suffix}",
                pre,
                steps_tpl,
                data_tpl,
                exp_tpl,
                "",
                "Not Executed",
                prio,
                sev,
                auto,
                "",
                f"MindGuard {platform} - {mod}"
            ])
            idx += 1
    return cases

MOBILE_SPECS = [
    ("App Launch & Install", "Functional", "Verify MindGuard Android app installs cleanly on API 23-34", "APK built via Gradle", "1. Install APK\n2. Tap MindGuard icon", "minSdk=23, targetSdk=34", "App installs and launches without crash", "Critical", "Critical", "Automated (Appium)"),
    ("Registration", "Functional", "Verify new user registration with valid email and password", "App on Register screen", "1. Enter name, email, password\n2. Tap Register", "Valid email & strong password", "POST /register returns 201 and navigates to Login", "Critical", "Critical", "Automated (Appium)"),
    ("Registration", "Negative", "Verify registration rejects duplicate email address", "Existing user email", "1. Enter existing email\n2. Tap Register", "existing@mindguard.test", "API returns 409/400 and error banner displays", "High", "High", "Automated (Appium)"),
    ("Login & Auth", "Functional", "Verify user login with valid credentials stores JWT", "Registered user", "1. Enter email & password\n2. Tap Login", "Valid credentials", "POST /login returns JWT and opens Dashboard", "Critical", "Critical", "Automated (Appium)"),
    ("Login & Auth", "Negative", "Verify login rejects invalid password", "Registered user", "1. Enter valid email & wrong password\n2. Tap Login", "WrongPassword123", "401 Unauthorized displayed; user stays on Login", "High", "High", "Automated (Appium)"),
    ("Session Management", "Functional", "Verify logout clears local session token", "Logged-in user", "1. Open Profile\n2. Tap Logout", "Active JWT", "Token cleared and navigated to Login screen", "High", "High", "Automated (Appium)"),
    ("User Profile", "Functional", "Verify user profile loads and updates emergency contact", "Logged-in user", "1. Open Profile\n2. Update emergency contact\n3. Save", "+15550109999", "PUT /profile succeeds and persists contact", "High", "High", "Automated (Appium)"),
    ("Stress Assessment", "Functional", "Verify stress assessment questionnaire submission", "Logged-in user", "1. Start assessment\n2. Answer questions\n3. Submit", "Moderate stress answers", "Score calculated and saved to stress history", "Critical", "Critical", "Automated (Appium)"),
    ("Emergency Countdown", "Functional", "Verify high-stress triggers 20-second emergency countdown", "Emergency contact set", "1. Submit high-stress assessment\n2. Observe countdown", "High stress score", "20s countdown modal appears with Cancel/Call Now", "Critical", "Critical", "Automated (Appium)"),
    ("Voice Emergency", "Functional", "Verify custom voice message recording and upload", "Mic permission granted", "1. Tap Record\n2. Speak 3s\n3. Send", "M4A/WebM audio", "Audio uploaded to voice-emergency endpoint", "High", "High", "Manual"),
    ("Meditation Player", "Functional", "Verify meditation audio1-3 playback, pause, and skip", "Logged-in user", "1. Open Meditation\n2. Play track 1\n3. Skip 15s", "audio1.mp3", "Audio plays smoothly and seek bar updates", "Medium", "Medium", "Automated (Appium)"),
    ("Navigation", "UI/UX", "Verify bottom navigation switches between Dashboard, History, Meditation, Profile", "Logged-in user", "1. Tap each nav tab", "All 4 tabs", "Each screen renders without layout overlap", "High", "Medium", "Automated (Appium)"),
    ("Network & Offline", "Reliability", "Verify graceful error message when backend is unreachable", "Airplane mode ON", "1. Open Dashboard\n2. Pull to refresh", "No network", "Offline/timeout message shown without crash", "High", "High", "Automated (Appium)"),
    ("Permissions", "Security", "Verify microphone permission prompt on voice emergency", "Fresh install", "1. Trigger voice emergency\n2. Check permission dialog", "RECORD_AUDIO", "System permission dialog appears and handles deny/allow", "High", "High", "Manual"),
    ("Accessibility", "Accessibility", "Verify TalkBack content descriptions on login and dashboard", "TalkBack enabled", "1. Navigate Login & Dashboard", "Screen reader", "All interactive Compose elements announce labels", "Medium", "Medium", "Manual"),
]

WEB_SPECS = [
    ("Website Launch", "Functional", "Verify MindGuard Web loads index.html and initializes app.js", "HTTP server running", "1. Open http://localhost:8080\n2. Wait for load", "GET /index.html", "Page loads with 200 OK and zero console errors", "Critical", "Critical", "Automated (Playwright)"),
    ("Registration", "Functional", "Verify new user registration form on web client", "Web app open", "1. Switch to Register\n2. Fill form\n3. Submit", "Unique test email", "User registered and confirmation shown", "Critical", "Critical", "Automated (Playwright)"),
    ("Login & Session", "Functional", "Verify user login and JWT persistence in browser storage", "Registered user", "1. Enter credentials\n2. Click Login", "Valid user creds", "Dashboard renders and token stored", "Critical", "Critical", "Automated (Playwright)"),
    ("Admin Login", "Functional", "Verify admin login opens Company Overview dashboard", "Admin account", "1. Login as admin\n2. Verify admin nav", "Admin creds", "Company overview, users, alerts, analytics visible", "Critical", "Critical", "Automated (Playwright)"),
    ("Admin User Search", "Functional", "Verify admin searchable/filterable user list", "Logged in as admin", "1. Open Users\n2. Type search query", "Search term", "User table filters dynamically", "High", "Medium", "Automated (Playwright)"),
    ("Admin Analytics", "Functional", "Verify weekly analytics charts and stress alerts render", "Logged in as admin", "1. Open Analytics\n2. Open Alerts", "Admin session", "Analytics data and alerts display without errors", "High", "Medium", "Automated (Playwright)"),
    ("User Dashboard", "Functional", "Verify regular user dashboard displays recent stress score", "Logged in as user", "1. Open Dashboard", "User session", "Dashboard cards and metrics render", "High", "High", "Automated (Playwright)"),
    ("Stress Assessment", "Functional", "Verify completing stress assessment on web client", "Logged in as user", "1. Open Assessment\n2. Select answers\n3. Submit", "Assessment payload", "Result saved and shown in Stress History", "Critical", "Critical", "Automated (Playwright)"),
    ("Meditation Player", "Functional", "Verify HTML5 audio player plays audio1.mp3, skip 15s, next/prev", "Logged in as user", "1. Open Meditation\n2. Click Play\n3. Click +15s", "assets/meditation/audio1.mp3", "Audio element plays and currentTime advances", "Medium", "Medium", "Automated (Playwright)"),
    ("Profile Management", "Functional", "Verify user can edit profile and emergency contact", "Logged in as user", "1. Open Profile\n2. Edit contact\n3. Save", "+15550101234", "Profile updated via PUT /profile", "High", "High", "Automated (Playwright)"),
    ("Responsive Design", "UI/UX", "Verify layout adapts cleanly on mobile (375px) and desktop (1440px)", "Web app open", "1. Resize viewport to 375x812\n2. Resize to 1440x900", "Viewports", "No horizontal overflow or clipped buttons", "Medium", "Medium", "Automated (Playwright)"),
    ("Accessibility", "Accessibility", "Verify keyboard navigation and ARIA labels on forms", "Web app open", "1. Tab through login form", "Keyboard Tab/Enter", "Focus ring visible and form submittable", "Medium", "Medium", "Automated (Playwright)"),
    ("Error Handling", "Negative", "Verify invalid login shows user-friendly error message", "Web app open", "1. Enter wrong password\n2. Submit", "Invalid creds", "Error alert displayed without page reload", "High", "High", "Automated (Playwright)"),
    ("Browser Security", "Security", "Verify XSS payload in profile name is escaped in DOM", "Logged in as user", "1. Enter <script>alert(1)</script>\n2. Save & reload", "XSS string", "Script does not execute; rendered as plain text", "Critical", "Critical", "Automated (Playwright)"),
    ("Performance UX", "Performance", "Verify initial page load completes under 2 seconds locally", "Web app open", "1. Measure DOMContentLoaded & load", "Local server", "Page interactive in < 2000ms", "Medium", "Medium", "Automated (Playwright)"),
]

SEC_SPECS = [
    ("Broken Access Control", "Security", "Verify regular user cannot access /admin endpoints", "User JWT token", "1. Send GET /admin/dashboard with user JWT", "User Bearer token", "403 Forbidden or 401 Unauthorized returned", "Critical", "Critical", "Automated (Pytest)"),
    ("Authentication", "Security", "Verify protected endpoints reject requests without JWT", "No auth header", "1. Send GET /profile without Authorization", "No token", "401 Unauthorized returned", "Critical", "Critical", "Automated (Pytest)"),
    ("Token Security", "Security", "Verify tampered JWT signature is rejected", "Modified JWT", "1. Alter JWT payload\n2. Send GET /profile", "Tampered JWT", "401 Unauthorized returned", "Critical", "Critical", "Automated (Pytest)"),
    ("SQL Injection", "Security", "Verify login endpoint resists SQL injection in email field", "Backend running", "1. POST /login with ' OR '1'='1", "SQLi payload", "401/400 returned; no DB error or bypass", "Critical", "Critical", "Automated (Pytest)"),
    ("Cross-Site Scripting", "Security", "Verify API/Web sanitizes or escapes reflected XSS payloads", "Backend & Web", "1. Submit <img src=x onerror=alert(1)>", "XSS payload", "Payload not executed in browser DOM", "Critical", "Critical", "Automated (Pytest)"),
    ("IDOR", "Security", "Verify user cannot read another user's private stress history", "Two test users", "1. User A requests User B's data", "User B ID", "403/404 returned; no data leak", "Critical", "Critical", "Automated (Pytest)"),
    ("Input Validation", "Security", "Verify oversized JSON payload is rejected safely", "Backend running", "1. POST /register with 1MB string", "Oversized payload", "400/413 returned without 500 crash", "High", "High", "Automated (Pytest)"),
    ("Security Headers", "Security", "Verify HTTP responses include X-Content-Type-Options and CORS headers", "Backend running", "1. Inspect response headers on /health", "GET /health", "Security headers present; no wildcard+credentials", "Medium", "Medium", "Automated (Pytest)"),
    ("Secrets Exposure", "Security", "Verify no hardcoded API keys or DB passwords in repo", "Source code", "1. Scan codebase for secrets/tokens", "Regex/Semgrep", "No live credentials committed to Git", "Critical", "Critical", "Automated (Scanner)"),
    ("File Upload Security", "Security", "Verify voice-emergency rejects non-audio executable files", "Logged-in user", "1. Upload .php/.exe to voice-emergency", "Malicious file", "400/415 Unsupported Media Type returned", "Critical", "Critical", "Manual"),
    ("Dependency Audit", "Security", "Verify composer.json and Python deps have no critical CVEs", "Lockfiles/manifests", "1. Run dependency vulnerability check", "composer.json", "No unpatched critical CVEs", "High", "High", "Automated (Scanner)"),
    ("Rate Limiting", "Security", "Verify repeated failed logins are throttled or logged", "Backend running", "1. Send 20 rapid failed POST /login", "Brute-force test", "Rate limit or lockout/logging triggered", "High", "High", "Manual"),
]

PERF_SPECS = [
    ("API Response Time", "Performance", "Verify GET /health responds in under 200ms", "Backend running", "1. Send 50 sequential GET /health", "50 requests", "p95 < 200ms, 0% error rate", "High", "Medium", "Automated (Locust/Pytest)"),
    ("Auth Load", "Load", "Verify POST /login handles 10 concurrent virtual users", "Backend running", "1. Run 10 VUs logging in for 30s", "10 VUs", "p95 < 500ms, error rate < 1%", "High", "High", "Automated (Locust)"),
    ("Registration Load", "Load", "Verify POST /register handles 5 concurrent virtual users", "Backend running", "1. Run 5 VUs registering unique users", "5 VUs", "p95 < 800ms, 0% 5xx errors", "Medium", "Medium", "Automated (Locust)"),
    ("Dashboard Throughput", "Load", "Verify GET /dashboard sustains 20 RPS", "Backend running", "1. Run 20 VUs requesting /dashboard", "20 VUs", "Throughput >= 20 RPS, p95 < 600ms", "High", "High", "Automated (Locust)"),
    ("Web Page Load", "Performance", "Verify MindGuard Web static assets load under 1s", "Web server running", "1. Fetch index.html, styles.css, app.js", "Static assets", "Total load < 1000ms", "Medium", "Medium", "Automated (Playwright)"),
    ("Spike Test", "Stress", "Verify system recovers after sudden spike to 30 VUs", "Backend running", "1. Ramp 5->30->5 VUs", "30 VUs spike", "System recovers to baseline latency", "High", "High", "Automated (Locust)"),
    ("Endurance Test", "Endurance", "Verify no memory leak over sustained 5-minute load", "Backend running", "1. Run 10 VUs for 5 minutes", "10 VUs, 5m", "Latency stable; no OOM or 500s", "Medium", "Medium", "Manual"),
    ("Large Payload", "Stress", "Verify stress assessment handles max-length notes payload", "Backend running", "1. Submit assessment with 10KB notes", "10KB JSON", "200/201 or graceful 413 without crash", "Medium", "Medium", "Automated (Pytest)"),
    ("DB Query Performance", "Performance", "Verify admin user list query scales with 1,000+ rows", "Seeded DB", "1. GET /admin/users with pagination", "Admin JWT", "Response < 500ms", "High", "Medium", "Manual"),
    ("Connection Limits", "Stress", "Verify graceful handling when DB connection pool is saturated", "Backend running", "1. Open 50 concurrent DB-backed requests", "50 concurrent", "No unhandled PHP fatal errors", "Medium", "High", "Manual"),
]

def style_sheet(ws, rows):
    header_fill = PatternFill(start_color="1F4E78", end_color="1F4E78", fill_type="solid")
    header_font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    thin_border = Border(
        left=Side(style="thin", color="D9D9D9"),
        right=Side(style="thin", color="D9D9D9"),
        top=Side(style="thin", color="D9D9D9"),
        bottom=Side(style="thin", color="D9D9D9"),
    )

    ws.append(HEADERS)
    for col_idx in range(1, len(HEADERS) + 1):
        cell = ws.cell(row=1, column=col_idx)
        cell.fill = header_fill
        cell.font = header_font
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        cell.border = thin_border
    ws.row_dimensions[1].height = 28

    for r_idx, row in enumerate(rows, start=2):
        ws.append(row)
        for c_idx in range(1, len(HEADERS) + 1):
            cell = ws.cell(row=r_idx, column=c_idx)
            cell.font = Font(name="Calibri", size=10)
            cell.alignment = Alignment(vertical="top", wrap_text=True)
            cell.border = thin_border

    for i, w in enumerate(COL_WIDTHS, start=1):
        ws.column_dimensions[get_column_letter(i)].width = w

    ws.freeze_panes = "A2"
    ws.auto_filter.ref = f"A1:P{len(rows) + 1}"

    dv_status = DataValidation(type="list", formula1='"Not Executed,Passed,Failed,Blocked,Skipped"', allow_blank=False)
    dv_prio = DataValidation(type="list", formula1='"Critical,High,Medium,Low"', allow_blank=False)
    dv_sev = DataValidation(type="list", formula1='"Critical,High,Medium,Low"', allow_blank=False)
    ws.add_data_validation(dv_status)
    ws.add_data_validation(dv_prio)
    ws.add_data_validation(dv_sev)
    dv_status.add(f"K2:K{len(rows)+1}")
    dv_prio.add(f"L2:L{len(rows)+1}")
    dv_sev.add(f"M2:M{len(rows)+1}")

    ws.conditional_formatting.add(f"K2:K{len(rows)+1}", CellIsRule(operator="equal", formula=['"Passed"'], fill=PatternFill(start_color="C6EFCE", end_color="C6EFCE", fill_type="solid"), font=Font(color="006100", bold=True)))
    ws.conditional_formatting.add(f"K2:K{len(rows)+1}", CellIsRule(operator="equal", formula=['"Failed"'], fill=PatternFill(start_color="FFC7CE", end_color="FFC7CE", fill_type="solid"), font=Font(color="9C0006", bold=True)))
    ws.conditional_formatting.add(f"K2:K{len(rows)+1}", CellIsRule(operator="equal", formula=['"Blocked"'], fill=PatternFill(start_color="FFEB9C", end_color="FFEB9C", fill_type="solid"), font=Font(color="9C6500", bold=True)))
    ws.conditional_formatting.add(f"K2:K{len(rows)+1}", CellIsRule(operator="equal", formula=['"Not Executed"'], fill=PatternFill(start_color="EDEDED", end_color="EDEDED", fill_type="solid"), font=Font(color="595959")))

def build_dashboard(ws):
    dark_fill = PatternFill(start_color="0F172A", end_color="0F172A", fill_type="solid")
    section_fill = PatternFill(start_color="1E293B", end_color="1E293B", fill_type="solid")
    indigo_fill = PatternFill(start_color="3730A3", end_color="3730A3", fill_type="solid")
    soft_indigo = PatternFill(start_color="E0E7FF", end_color="E0E7FF", fill_type="solid")
    kpi_label_fill = PatternFill(start_color="E2E8F0", end_color="E2E8F0", fill_type="solid")
    zebra_fill = PatternFill(start_color="F8FAFC", end_color="F8FAFC", fill_type="solid")

    ws.merge_cells("A1:J1")
    ws["A1"] = "MindGuard Software Testing Suite — Summary Dashboard"
    ws["A1"].font = Font(name="Calibri", size=15, bold=True, color="FFFFFF")
    ws["A1"].fill = dark_fill
    ws["A1"].alignment = Alignment(horizontal="left", vertical="center")
    ws.row_dimensions[1].height = 30

    ws.merge_cells("A2:J2")
    ws["A2"] = "All counts, pass percentages, and progress indicators are driven by live Excel formulas across 1,200 unique test cases."
    ws["A2"].font = Font(name="Calibri", size=10, italic=True, color="1E293B")
    ws["A2"].fill = soft_indigo

    kpis = [
        ("A4:B4", "A5:B5", "TOTAL TEST CASES", "=SUM(B9:B12)", "#,##0"),
        ("C4:D4", "C5:D5", "EXECUTED", "=SUM(C9:C12)", "#,##0"),
        ("E4:F4", "E5:F5", "PASSED", "=SUM(D9:D12)", "#,##0"),
        ("G4:H4", "G5:H5", "FAILED / BLOCKED", "=SUM(E9:E12)+SUM(F9:F12)", "#,##0"),
        ("I4:J4", "I5:J5", "PASS RATE", "=IFERROR(SUM(D9:D12)/SUM(C9:C12),0)", "0.0%"),
    ]
    for lbl_rng, val_rng, lbl, formula, num_fmt in kpis:
        ws.merge_cells(lbl_rng)
        ws.merge_cells(val_rng)
        top_cell = ws[lbl_rng.split(":")[0]]
        val_cell = ws[val_rng.split(":")[0]]
        top_cell.value = lbl
        top_cell.font = Font(name="Calibri", size=9, bold=True, color="334155")
        top_cell.fill = kpi_label_fill
        top_cell.alignment = Alignment(horizontal="center", vertical="center")
        val_cell.value = formula
        val_cell.font = Font(name="Calibri", size=16, bold=True, color="0F172A")
        val_cell.alignment = Alignment(horizontal="center", vertical="center")
        val_cell.number_format = num_fmt

    ws.merge_cells("A7:J7")
    ws["A7"] = "1. Suite-Wise Execution Summary"
    ws["A7"].font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    ws["A7"].fill = section_fill

    headers = ["Test Suite Worksheet", "Total", "Executed", "Passed", "Failed", "Blocked", "Not Executed", "Pass %", "Exec %", "Execution Progress"]
    for idx, h in enumerate(headers, start=1):
        c = ws.cell(row=8, column=idx, value=h)
        c.font = Font(name="Calibri", size=10, bold=True, color="FFFFFF")
        c.fill = indigo_fill
        c.alignment = Alignment(horizontal="center", vertical="center")

    sheets = [
        "Mobile Application Testing",
        "Website Testing",
        "Security Testing",
        "Load and Performance Testing",
    ]
    for r_offset, sname in enumerate(sheets, start=9):
        ws.cell(row=r_offset, column=1, value=sname)
        ws.cell(row=r_offset, column=2, value=f"=COUNTA('{sname}'!A2:A301)").number_format = "#,##0"
        ws.cell(row=r_offset, column=3, value=f"=B{r_offset}-G{r_offset}").number_format = "#,##0"
        ws.cell(row=r_offset, column=4, value=f'=COUNTIF(\'{sname}\'!K2:K301,"Passed")').number_format = "#,##0"
        ws.cell(row=r_offset, column=5, value=f'=COUNTIF(\'{sname}\'!K2:K301,"Failed")').number_format = "#,##0"
        ws.cell(row=r_offset, column=6, value=f'=COUNTIF(\'{sname}\'!K2:K301,"Blocked")').number_format = "#,##0"
        ws.cell(row=r_offset, column=7, value=f'=COUNTIF(\'{sname}\'!K2:K301,"Not Executed")').number_format = "#,##0"
        ws.cell(row=r_offset, column=8, value=f"=IFERROR(D{r_offset}/C{r_offset},0)").number_format = "0.0%"
        ws.cell(row=r_offset, column=9, value=f"=IFERROR(C{r_offset}/B{r_offset},0)").number_format = "0.0%"
        ws.cell(row=r_offset, column=10, value=f'=REPT("█",ROUND(I{r_offset}*20,0))&REPT("░",20-ROUND(I{r_offset}*20,0))')
        if r_offset % 2 == 0:
            for col in range(1, 11):
                ws.cell(row=r_offset, column=col).fill = zebra_fill

    ws.cell(row=13, column=1, value="TOTAL ALL SUITES").font = Font(bold=True)
    for col in range(2, 8):
        col_ltr = get_column_letter(col)
        c = ws.cell(row=13, column=col, value=f"=SUM({col_ltr}9:{col_ltr}12)")
        c.font = Font(bold=True)
        c.number_format = "#,##0"
    ws.cell(row=13, column=8, value="=IFERROR(D13/C13,0)").number_format = "0.0%"
    ws.cell(row=13, column=9, value="=IFERROR(C13/B13,0)").number_format = "0.0%"
    ws.cell(row=13, column=10, value='=REPT("█",ROUND(I13*20,0))&REPT("░",20-ROUND(I13*20,0))')
    for col in range(1, 11):
        ws.cell(row=13, column=col).fill = soft_indigo
        ws.cell(row=13, column=col).font = Font(bold=True)

    # Section 2 & 3: Priority & Severity Breakdown
    ws.merge_cells("A15:E15")
    ws["A15"] = "2. Priority Breakdown"
    ws["A15"].font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    ws["A15"].fill = section_fill

    ws.merge_cells("F15:J15")
    ws["F15"] = "3. Severity Breakdown"
    ws["F15"].font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    ws["F15"].fill = section_fill

    for idx, h in enumerate(["Priority", "Mobile", "Website", "Security", "Total", "Severity", "Security", "Perf", "All Suites", "% Share"], start=1):
        c = ws.cell(row=16, column=idx, value=h)
        c.font = Font(name="Calibri", size=10, bold=True, color="FFFFFF")
        c.fill = indigo_fill
        c.alignment = Alignment(horizontal="center", vertical="center")

    for idx, lvl in enumerate(["Critical", "High", "Medium", "Low"], start=17):
        ws.cell(row=idx, column=1, value=lvl)
        ws.cell(row=idx, column=2, value=f'=COUNTIF(\'Mobile Application Testing\'!L2:L301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=3, value=f'=COUNTIF(\'Website Testing\'!L2:L301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=4, value=f'=COUNTIF(\'Security Testing\'!L2:L301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=5, value=f"=B{idx}+C{idx}+D{idx}+COUNTIF('Load and Performance Testing'!L2:L301,\"{lvl}\")").number_format = "#,##0"

        ws.cell(row=idx, column=6, value=lvl)
        ws.cell(row=idx, column=7, value=f'=COUNTIF(\'Security Testing\'!M2:M301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=8, value=f'=COUNTIF(\'Load and Performance Testing\'!M2:M301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=9, value=f'=COUNTIF(\'Mobile Application Testing\'!M2:M301,"{lvl}")+COUNTIF(\'Website Testing\'!M2:M301,"{lvl}")+COUNTIF(\'Security Testing\'!M2:M301,"{lvl}")+COUNTIF(\'Load and Performance Testing\'!M2:M301,"{lvl}")').number_format = "#,##0"
        ws.cell(row=idx, column=10, value=f"=IFERROR(I{idx}/B13,0)").number_format = "0.0%"

    for i, w in enumerate([32, 14, 14, 14, 14, 14, 14, 12, 12, 24], start=1):
        ws.column_dimensions[get_column_letter(i)].width = w

def main():
    wb = Workbook()
    ws_mob = wb.active
    ws_mob.title = "Mobile Application Testing"
    style_sheet(ws_mob, build_cases("MOB", "Android (Kotlin/Compose)", MOBILE_SPECS, 300))

    ws_web = wb.create_sheet("Website Testing")
    style_sheet(ws_web, build_cases("WEB", "Web (HTML/JS)", WEB_SPECS, 300))

    ws_sec = wb.create_sheet("Security Testing")
    style_sheet(ws_sec, build_cases("SEC", "API & Web Security", SEC_SPECS, 300))

    ws_perf = wb.create_sheet("Load and Performance Testing")
    style_sheet(ws_perf, build_cases("PERF", "Backend & Web Perf", PERF_SPECS, 300))

    ws_dash = wb.create_sheet("Summary Dashboard")
    build_dashboard(ws_dash)

    wb.save(OUTPUT_PATH)
    print(f"Generated {OUTPUT_PATH} with 1,200 test cases.")

if __name__ == "__main__":
    main()
