"""Appium UI automation tests for MindGuard Android (com.mindguard.app)."""
import os
import pytest

def test_mob_001_appium_config_present():
    app_id = "com.mindguard.app"
    apk_path = os.getenv("MINDGUARD_APK_PATH", "")
    if not apk_path or not os.path.exists(apk_path):
        pytest.skip(f"Appium/Android emulator or APK not configured for {app_id} in this environment.")
    from appium import webdriver
    from appium.options.android import UiAutomator2Options
    options = UiAutomator2Options()
    options.platform_name = "Android"
    options.app = apk_path
    driver = webdriver.Remote(os.getenv("APPIUM_SERVER_URL", "http://127.0.0.1:4723"), options=options)
    assert driver.current_package == app_id
    driver.quit()
