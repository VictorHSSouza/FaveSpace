"""Exercise real HTTP, database sessions and queued SMTP in an isolated Docker stack."""
import argparse
import html
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser()
parser.add_argument("--base-url", required=True)
parser.add_argument("--mailpit-url", required=True)
args = parser.parse_args()
base = args.base_url.rstrip("/")
mailpit = args.mailpit_url.rstrip("/")
jar = http.cookiejar.CookieJar()
client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
checks = 0


def request(path, method="GET", body=None, csrf=True):
    headers = {"Accept": "application/json", "Origin": base, "Referer": base + "/"}
    if body is not None:
        headers["Content-Type"] = "application/json"
    if csrf:
        token = next((cookie.value for cookie in jar if cookie.name == "XSRF-TOKEN"), None)
        if token:
            headers["X-XSRF-TOKEN"] = urllib.parse.unquote(token)
    req = urllib.request.Request(base + path, method=method, headers=headers,
                                 data=None if body is None else json.dumps(body).encode())
    try:
        response = client.open(req, timeout=15)
    except urllib.error.HTTPError as error:
        response = error
    data = response.read()
    return response.status, json.loads(data) if data else None


def check(condition, message):
    global checks
    assert condition, message
    checks += 1


check(request("/api/v1/user")[0] == 401, "Anonymous user must receive JSON 401")
check(request("/sanctum/csrf-cookie")[0] == 204, "CSRF endpoint must return 204")
check(any(cookie.name == "XSRF-TOKEN" for cookie in jar), "XSRF cookie missing")
check(request("/api/v1/login", "POST", {}, csrf=False)[0] == 419, "Missing CSRF must fail with 419")
email = "docker-" + secrets.token_hex(6) + "@example.test"
password = secrets.token_urlsafe(24)
code, registered = request("/api/v1/register", "POST", {
    "name": "Docker staging smoke", "email": email, "password": password,
    "password_confirmation": password,
})
check(code == 201, "Registration failed")
check("token" not in registered, "Stateful login must not expose a bearer token")
check(request("/api/v1/favorite-folders", "POST", {"name": "Before verification"})[0] == 403,
      "Unverified writes must remain forbidden")

verification_url = None
for attempt in range(30):
    with urllib.request.urlopen(mailpit + "/api/v1/messages", timeout=5) as response:
        messages = json.load(response)
    for message in messages.get("messages", []):
        if not any(recipient.get("Address") == email for recipient in message.get("To", [])):
            continue
        with urllib.request.urlopen(mailpit + "/api/v1/message/" + message["ID"], timeout=5) as response:
            full = json.load(response)
        text = html.unescape(full.get("Text", "") + " " + full.get("HTML", ""))
        candidates = re.findall(r'https?://[^\s<>"\']+', text)
        verification_url = next((url for url in candidates if "/api/v1/email/verify/" in url), None)
    if verification_url:
        break
    time.sleep(1)
check(verification_url is not None, "Worker did not deliver the queued verification email")
parsed = urllib.parse.urlsplit(verification_url)
check(parsed.netloc == urllib.parse.urlsplit(base).netloc, "Verification URL must preserve the browser origin and port")
check(request(parsed.path + "?" + parsed.query)[0] == 200, "Signed verification link failed")
check(request("/api/v1/user")[1]["email_verified_at"] is not None, "Verification was not persisted")
code, folder = request("/api/v1/favorite-folders", "POST", {"name": "Docker smoke"})
check(code == 201, "Verified write failed")
folder_id = folder["data"]["id"]
check(request("/api/v1/favorite-folders/" + str(folder_id), "PATCH", {"name": "Updated Docker smoke"})[0] == 200,
      "PATCH with cookies/CSRF failed through the proxy")
check(request("/api/v1/favorite-folders/" + str(folder_id))[1]["data"]["name"] == "Updated Docker smoke",
      "PATCH was not persisted")
check(request("/api/v1/logout", "POST", {})[0] == 200, "Logout failed")
check(request("/api/v1/user")[0] == 401, "Logout must revoke the session")
check(request("/sanctum/csrf-cookie")[0] == 204, "CSRF renewal failed")
code, login = request("/api/v1/login", "POST", {"email": email, "password": password})
check(code == 200 and "token" not in login, "Cookie login failed")
check(request("/api/v1/favorite-folders/" + str(folder_id))[0] == 200, "Login must restore database access")
if os.getenv("FAVESPACE_SMOKE_OUTPUT"):
    Path(os.environ["FAVESPACE_SMOKE_OUTPUT"]).write_text(json.dumps({"email": email, "password": password}), encoding="utf-8")
print(json.dumps({"checks": checks, "queued_smtp": "passed", "cookies_csrf_patch": "passed"}))
