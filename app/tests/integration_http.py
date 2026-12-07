"""Exercise the deployed application with fictitious accounts and candidate data.

Run only against the team's test VM. The script creates disposable applications,
then deletes them through the administrator interface.
"""

import csv
import getpass
import http.cookiejar
import io
import re
import sys
import uuid
import urllib.error
import urllib.parse
import urllib.request


BASE = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://127.0.0.1:8000"
RUN_ID = uuid.uuid4().hex[:12]
PDF = b"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n"


def browser():
    return urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )


def request(client, path, data=None, headers=None):
    req = urllib.request.Request(BASE + path, data=data, headers=headers or {})
    try:
        result = client.open(req, timeout=15)
    except urllib.error.HTTPError as error:
        result = error
    return result.status, result.read().decode("utf-8", errors="replace"), result.geturl()


def check(label, condition):
    print(("PASS" if condition else "FAIL") + ": " + label, flush=True)
    if not condition:
        raise AssertionError(label)


def token(page):
    match = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page)
    if not match:
        raise AssertionError("CSRF token is missing")
    return match.group(1)


def form(values):
    return urllib.parse.urlencode(values).encode("utf-8")


def upload(client, values, filename="resume.pdf", content=PDF):
    status, page, _ = request(client, "/")
    check("candidate form is available", status == 200)
    values = {**values, "csrf_token": token(page)}
    boundary = "MEDICONNECT_" + uuid.uuid4().hex
    parts = []
    for name, value in values.items():
        parts.append(
            f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
        )
    parts.append(
        f'--{boundary}\r\nContent-Disposition: form-data; name="cv"; filename="{filename}"\r\n'
        f'Content-Type: application/pdf\r\n\r\n'.encode() + content + b"\r\n"
    )
    parts.append(f"--{boundary}--\r\n".encode())
    return request(
        client, "/submit.php", b"".join(parts),
        {"Content-Type": f"multipart/form-data; boundary={boundary}"},
    )


def sign_in(client, username, password, destination):
    status, page, _ = request(client, "/login.php")
    check("login page is available", status == 200)
    status, page, url = request(client, "/login.php", form({
        "csrf_token": token(page), "username": username, "password": password,
    }))
    check("staff login reaches " + destination, status == 200 and url.endswith(destination))


def exported(client):
    status, document, _ = request(client, "/hr/export.php")
    check("HR CSV export succeeds", status == 200)
    return list(csv.DictReader(io.StringIO(document)))


def main():
    print("Use fictitious HR and administrator test accounts on the test VM.")
    print("Run from an allowed administrator IP, or allow 127.0.0.1 for loopback-only VM tests.")
    hr_name = input("HR username: ").strip()
    hr_password = getpass.getpass("HR password: ")
    admin_name = input("Administrator username: ").strip()
    admin_password = getpass.getpass("Administrator password: ")
    candidate, hr, admin = browser(), browser(), browser()
    created = []

    sign_in(hr, hr_name, hr_password, "/hr/")
    sign_in(admin, admin_name, admin_password, "/admin/")
    try:
        status, _, _ = request(candidate, "/submit.php", form({"first_name": "Test"}))
        check("submission without CSRF is refused", status == 403)

        status, _, _ = request(admin, "/admin/applications.php", form({"id": "1"}))
        check("administrator deletion without CSRF is refused", status == 403)

        status, page, _ = upload(candidate, {
            "first_name": "Fictional", "last_name": "Test",
            "email": f"fake-{RUN_ID}@example.test",
        }, content=b"This is not a PDF")
        check("fake PDF is rejected by the server", status == 200 and "valid PDF file" in page)

        status, page, _ = upload(candidate, {
            "first_name": "Fictional", "last_name": "Test",
            "email": f"large-{RUN_ID}@example.test",
        }, content=PDF + b"0" * (5 * 1024 * 1024))
        check("PDF larger than 5 MB is rejected", status == 200 and "up to 5 MB" in page)

        for field in ["email", "birth_date"]:
            values = {"first_name": "Fictional", "last_name": "Test",
                      "email": f"invalid-{RUN_ID}@example.test"}
            values[field] = "' OR 1=1 --"
            status, page, _ = upload(candidate, values)
            expected = "valid email" if field == "email" else "valid date of birth"
            check(f"server rejects SQL injection in {field}", status == 200 and expected in page)

        fields = ["first_name", "last_name", "birth_place", "education_level",
                  "postal_address", "social_security_number", "phone_number"]
        for number, field in enumerate(fields):
            email = f"test-{RUN_ID}-{number}@example.test"
            values = {"first_name": "Fictional", "last_name": "Test", "email": email,
                      field: "' OR 1=1 --"}
            status, page, _ = upload(candidate, values)
            check(f"prepared insert accepts literal input in {field}",
                  status == 200 and "submitted successfully" in page)
            rows = [row for row in exported(hr) if row["email"] == email]
            check(f"SQL injection in {field} has no SQL effect",
                  len(rows) == 1 and rows[0][field] == "' OR 1=1 --")
            created.append(int(rows[0]["id"]))

        email = f"xss-{RUN_ID}@example.test"
        status, page, _ = upload(candidate, {
            "first_name": "<script>alert(1)</script>", "last_name": "Test", "email": email,
        })
        check("XSS test application is submitted", status == 200 and "submitted successfully" in page)
        rows = [row for row in exported(hr) if row["email"] == email]
        check("XSS test record is present", len(rows) == 1)
        created.append(int(rows[0]["id"]))
        status, page, _ = request(hr, "/hr/")
        check("XSS is escaped in the HR dashboard",
              status == 200 and "&lt;script&gt;alert(1)&lt;/script&gt;" in page
              and "<script>alert(1)</script>" not in page)

        email = f"csv-{RUN_ID}@example.test"
        status, page, _ = upload(candidate, {
            "first_name": "=1+1", "last_name": "Test", "email": email,
        }, filename="unsafe-name' OR 1=1.pdf")
        check("uploaded filename cannot alter the prepared insert",
              status == 200 and "submitted successfully" in page)
        rows = [row for row in exported(hr) if row["email"] == email]
        check("CSV formulas are neutralized", len(rows) == 1 and rows[0]["first_name"] == "'=1+1")
        created.append(int(rows[0]["id"]))

        status, _, _ = request(hr, "/admin/applications.php", form({"id": str(created[0])}))
        check("HR cannot delete an application", status == 403)
        status, _, _ = request(hr, "/admin/users.php")
        check("HR cannot manage accounts", status == 403)
        check("HR deletion refusal preserves the record",
              any(row["id"] == str(created[0]) for row in exported(hr)))
    finally:
        try:
            created = sorted(set(created) | {
                int(row["id"]) for row in exported(hr)
                if f"{RUN_ID}@example.test" in row["email"]
                or row["email"].startswith((f"test-{RUN_ID}-", f"xss-{RUN_ID}@", f"csv-{RUN_ID}@"))
            })
        except Exception as error:
            print("Could not discover all disposable records: " + str(error), file=sys.stderr)
        for application_id in created:
            _, page, _ = request(admin, "/admin/applications.php")
            status, page, _ = request(admin, "/admin/applications.php",
                                      form({"csrf_token": token(page), "id": str(application_id)}))
            check(f"administrator removes application and PDF {application_id}",
                  status == 200 and "Application and PDF deleted." in page)
        if created:
            remaining = {int(row["id"]) for row in exported(hr)}
            check("test applications were removed", not remaining.intersection(created))

    status, page, _ = request(admin, "/admin/logs.php")
    check("audit log viewer shows access denial, export and deletion",
          status == 200 and all(action in page for action in
                                ["access_denied", "export_applications", "delete_application"]))
    print("Integration checks completed. Confirm the MariaDB row and PDF during a manual submission.")


if __name__ == "__main__":
    try:
        main()
    except (AssertionError, urllib.error.URLError) as error:
        print("Integration checks stopped: " + str(error), file=sys.stderr)
        raise SystemExit(1)
