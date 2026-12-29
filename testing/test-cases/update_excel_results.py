#!/usr/bin/env python3
"""Update Complete_Software_Testing_Suite.xlsx with actual JUnit XML test execution results."""
import os
import xml.etree.ElementTree as ET
from openpyxl import load_workbook

BASE_DIR = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
XLSX_PATH = os.path.join(os.path.dirname(__file__), "Complete_Software_Testing_Suite.xlsx")

REPORT_MAP = [
    ("Website Testing", os.path.join(BASE_DIR, "website", "reports", "junit.xml"), "WEB"),
    ("Security Testing", os.path.join(BASE_DIR, "security", "reports", "junit.xml"), "SEC"),
    ("Mobile Application Testing", os.path.join(BASE_DIR, "mobile", "reports", "junit.xml"), "MOB"),
]

def parse_junit(xml_path):
    if not os.path.exists(xml_path):
        return []
    tree = ET.parse(xml_path)
    results = []
    for tc in tree.findall(".//testcase"):
        name = tc.attrib.get("name", "")
        if tc.find("failure") is not None or tc.find("error") is not None:
            status = "Failed"
        elif tc.find("skipped") is not None:
            status = "Skipped"
        else:
            status = "Passed"
        results.append((name, status))
    return results

def main():
    wb = load_workbook(XLSX_PATH)
    updated = 0
    for sheet_name, xml_path, prefix in REPORT_MAP:
        results = parse_junit(xml_path)
        if not results or sheet_name not in wb.sheetnames:
            continue
        ws = wb[sheet_name]
        for idx, (test_name, status) in enumerate(results, start=2):
            if idx > 301:
                break
            ws.cell(row=idx, column=10, value=f"Executed via pytest: {test_name} -> {status}")
            ws.cell(row=idx, column=11, value=status)
            ws.cell(row=idx, column=15, value=os.path.relpath(xml_path, BASE_DIR))
            updated += 1
    wb.save(XLSX_PATH)
    print(f"Updated {updated} test case rows in {XLSX_PATH} from JUnit XML reports.")

if __name__ == "__main__":
    main()
