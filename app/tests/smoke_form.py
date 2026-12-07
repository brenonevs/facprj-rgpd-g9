"""Run basic HTTP checks against the local candidate form without MariaDB."""

import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request


base_url = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://127.0.0.1:8000"
browser = urllib.request.build_opener(
    urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
)


def check(label, passed):
    print(f"{'PASS' if passed else 'FAIL'}: {label}")
    if not passed:
        raise SystemExit(1)


home = browser.open(base_url + "/")
page = home.read().decode("utf-8")
check("candidate form responds", home.status == 200 and "Submit application" in page)
check("browser hardening headers are set",
      home.headers.get("X-Content-Type-Options") == "nosniff"
      and home.headers.get("X-Frame-Options") == "DENY")

login = browser.open(base_url + "/login.php")
login_page = login.read().decode("utf-8")
check("staff login form responds", login.status == 200 and "Staff sign in" in login_page)
check("staff login uses a CSRF token", 'name="csrf_token"' in login_page)

for path in ["/hr/", "/hr/export.php", "/hr/download.php?id=1"]:
    response = browser.open(base_url + path)
    check(f"anonymous access to {path} is refused", response.geturl().endswith("/login.php"))

for path in ["/admin/", "/admin/users.php", "/admin/applications.php", "/admin/logs.php"]:
    try:
        browser.open(base_url + path)
    except urllib.error.HTTPError as error:
        check(f"unlisted IP cannot access {path}", error.code == 403)
    else:
        check(f"unlisted IP cannot access {path}", False)

try:
    browser.open(urllib.request.Request(base_url + "/login.php", data=b"username=test&password=test"))
except urllib.error.HTTPError as error:
    check("login without CSRF is refused", error.code == 403)
else:
    check("login without CSRF is refused", False)

try:
    browser.open(urllib.request.Request(base_url + "/submit.php", data=b""))
except urllib.error.HTTPError as error:
    check("submission without CSRF is refused", error.code == 403)
else:
    check("submission without CSRF is refused", False)

token_match = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page)
check("form contains a CSRF token", token_match is not None)

invalid_form = urllib.parse.urlencode(
    {
        "csrf_token": token_match.group(1),
        "first_name": "<script>alert(1)</script>",
        "last_name": "Test",
        "birth_date": "2025-02-31",
        "email": "invalid-email",
    }
).encode("utf-8")
response = browser.open(
    urllib.request.Request(base_url + "/submit.php", data=invalid_form)
)
page = response.read().decode("utf-8")
check("invalid email is rejected", "Enter a valid email address." in page)
check("invalid date is rejected", "Enter a valid date of birth." in page)
check("missing PDF is rejected", "Select a PDF resume up to 5 MB." in page)
check(
    "candidate input is escaped on display",
    "&lt;script&gt;alert(1)&lt;/script&gt;" in page
    and "<script>alert(1)</script>" not in page,
)

boundary = "MEDICONNECT_SMOKE_BOUNDARY"
parts = []
for name, value in {
    "csrf_token": token_match.group(1),
    "first_name": "Test",
    "last_name": "Candidate",
    "email": "candidate@example.test",
}.items():
    parts.append(
        f"--{boundary}\r\nContent-Disposition: form-data; name=\"{name}\"\r\n\r\n{value}\r\n".encode()
    )
parts.append(
    f"--{boundary}\r\nContent-Disposition: form-data; name=\"cv\"; filename=\"resume.pdf\"\r\n"
    "Content-Type: application/pdf\r\n\r\nThis is not a PDF.\r\n".encode()
)
parts.append(f"--{boundary}--\r\n".encode())
response = browser.open(
    urllib.request.Request(
        base_url + "/submit.php",
        data=b"".join(parts),
        headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
    )
)
page = response.read().decode("utf-8")
check("fake PDF is rejected by the server", "The resume must be a valid PDF file." in page)

large_pdf = b"%PDF-1.4\n" + b"0" * (5 * 1024 * 1024)
oversized_parts = []
for name, value in {
    "csrf_token": token_match.group(1),
    "first_name": "Test",
    "last_name": "Candidate",
    "email": "candidate@example.test",
}.items():
    oversized_parts.append(
        f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
    )
oversized_parts.append(
    f'--{boundary}\r\nContent-Disposition: form-data; name="cv"; filename="resume.pdf"\r\n'
    'Content-Type: application/pdf\r\n\r\n'.encode() + large_pdf + b"\r\n"
)
oversized_parts.append(f"--{boundary}--\r\n".encode())
response = browser.open(
    urllib.request.Request(
        base_url + "/submit.php", data=b"".join(oversized_parts),
        headers={"Content-Type": f"multipart/form-data; boundary={boundary}"},
    )
)
page = response.read().decode("utf-8")
check("oversized PDF is rejected by the server", "up to 5 MB" in page)

print("Local form checks completed. Database insertion was not tested.")
