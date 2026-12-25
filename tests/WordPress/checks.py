# SPDX-License-Identifier: AGPL-3.0-or-later
# Copyright (C) 2026 Jameson Grieve
"""The plugin on a real WordPress, used the way its owner uses it: through the browser's requests.

python3 checks.py <site url> <admin user>, with ADMIN_PASSWORD in the environment and WP set to the wp command.
"""

import html
import json
import os
import re
import shlex
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
from http.client import HTTPMessage
from typing import IO, override

SETTINGS = "/wp-admin/options-general.php?page=wp-reviews"
REVIEW = 'class="wp-reviews__review"'
HOOK = "wp_reviews_refresh"
CONTENT = '<!-- wp:wp-reviews/reviews {"count":3} /-->\n\n[wp_reviews count="2" photos="1"]'


class Stay(urllib.request.HTTPRedirectHandler):
    """A redirect is an answer to look at, not to follow."""

    @override
    def redirect_request(
        self, req: urllib.request.Request, fp: IO[bytes], code: int, msg: str, headers: HTTPMessage, newurl: str
    ) -> None:
        return None


class Answer:
    """What the site sent back."""

    def __init__(self, status: int, target: str, text: str) -> None:
        """Keep the status, the redirect's target and the page."""
        self.status = status
        self.target = target
        self.text = text


class Browser:
    """One person's browser, with its own cookies."""

    def __init__(self, site: str) -> None:
        """Start signed out."""
        self.site = site
        self.opener = urllib.request.build_opener(Stay, urllib.request.HTTPCookieProcessor())

    def ask(self, path: str, fields: dict[str, str] | None = None) -> Answer:
        """GET an address, or POST a form to it."""
        data = None if fields is None else urllib.parse.urlencode(fields).encode()
        url = path if path.startswith("http") else self.site + path
        try:
            with self.opener.open(url, data, timeout=60) as answer:
                return Answer(answer.status, "", answer.read().decode())
        except urllib.error.HTTPError as answer:
            return Answer(answer.code, answer.headers.get("Location") or "", answer.read().decode())

    def sign_in(self, user: str, password: str) -> None:
        """Sign in to WordPress."""
        self.ask("/wp-login.php")
        self.ask("/wp-login.php", {"log": user, "pwd": password, "testcookie": "1"})

    def form(self, action: str) -> dict[str, str] | None:
        """Read the fields of the settings page's form for one action; None when the page doesn't offer it."""
        for found in re.findall(r"<form.*?</form>", self.ask(SETTINGS).text, re.DOTALL):
            if f'value="{action}"' in found:
                tags = [dict(re.findall(r'(\w+)="([^"]*)"', tag)) for tag in re.findall(r"<input[^>]*>", found)]
                return {tag["name"]: html.unescape(tag.get("value", "")) for tag in tags if tag.get("name")}
        return None

    def press(self, action: str, fields: dict[str, str] | None = None) -> Answer:
        """Fill in and send that form."""
        form = self.form(action)
        if form is None:
            sys.exit(f"the settings page has no form for {action}")
        return self.ask("/wp-admin/admin-post.php", form | (fields or {}))


class Checks:
    """The site, its owner, a visitor, and what went wrong so far."""

    def __init__(self, site: str, user: str) -> None:
        """Sign the owner in."""
        self.failed = 0
        self.owner = Browser(site)
        self.visitor = Browser(site)
        self.owner.sign_in(user, os.environ["ADMIN_PASSWORD"])

    def check(self, what: str, *, passed: bool, found: object = "") -> None:
        """Report one check."""
        self.failed += not passed
        print(f"ok    {what}" if passed else f"FAIL  {what}\n      found: {str(found)[:300]}")

    def wp(self, *args: str) -> str:
        """Run a wp command."""
        done = subprocess.run([*shlex.split(os.environ["WP"]), *args], capture_output=True, text=True, check=False)
        if done.returncode:
            sys.exit(f"wp {' '.join(args)}: {done.stderr}")
        return done.stdout.strip()

    def options(self) -> set[str]:
        """List the options the plugin has stored."""
        stored = self.wp("option", "list", "--search=wp_reviews_*", "--field=option_name").split()
        return {name for name in stored if not name.startswith("wp_reviews_test_")}

    def scheduled(self) -> bool:
        """Tell whether the daily job is planned."""
        return HOOK in self.wp("cron", "event", "list", "--field=hook").split()

    def google(self, mood: str) -> None:
        """Set how the stand-in for Google behaves."""
        self.wp("option", "update", "wp_reviews_test_google", mood)

    def before_connecting(self) -> str:
        """Check the plugin is quiet until it is set up; returns the test page's address."""
        create = ("post", "create", "--post_type=page", "--post_status=publish", "--post_title=Reviews", "--porcelain")
        path = f"/?page_id={self.wp(*create, f'--post_content={CONTENT}')}"
        path = self.visitor.ask(path).target or path
        settings = self.owner.ask(SETTINGS)
        self.check("the settings page opens", passed="Google reviews" in settings.text, found=settings.status)
        self.check("it can't connect before it is filled in", passed=self.owner.form("wp_reviews_connect") is None)
        page = self.visitor.ask(path)
        quiet = page.status == 200 and "wp-reviews__" not in page.text
        self.check("a visitor sees nothing before there are reviews", passed=quiet, found=page.status)
        owned = self.owner.ask(path).text
        self.check("an administrator sees where to go", passed="Settings → Google reviews" in owned)
        self.check("nothing is scheduled before it is connected", passed=not self.scheduled())
        return path

    def settings(self) -> None:
        """Check what the settings page stores, and what it shows of it."""
        self.owner.press(
            "wp_reviews_save",
            {
                "wp_reviews_client_id": "demo-id",
                "wp_reviews_client_secret": "demo-secret",
                "wp_reviews_location": "123",
                "wp_reviews_link": "https://maps.example.com/roastery",
            },
        )
        location = self.wp("option", "get", "wp_reviews_location")
        self.check("a bare number becomes a location", passed=location == "locations/123", found=location)
        stored = self.wp("option", "get", "wp_reviews_client_secret")
        self.check("the secret is not readable in the database", passed=bool(stored) and "demo-secret" not in stored)
        page = self.owner.ask(SETTINGS).text
        self.check("the page doesn't show the secret", passed="demo-secret" not in page)
        self.owner.press("wp_reviews_save", {"wp_reviews_client_secret": ""})
        kept = self.wp("option", "get", "wp_reviews_client_secret")
        self.check("saving with an empty secret keeps it", passed=kept == stored)

    def sign_in(self) -> None:
        """Check the way to Google and back."""
        target = self.owner.press("wp_reviews_connect").target
        query = dict(urllib.parse.parse_qsl(urllib.parse.urlsplit(target).query))
        to_google = target.startswith("https://accounts.google.com/") and query.get("client_id") == "demo-id"
        self.check("Connect goes to Google", passed=to_google, found=target)
        back = f"{query['redirect_uri']}&code=x&state="
        status = self.owner.ask(f"{back}wrong").status
        self.check("a wrong state is refused", passed=status == 403, found=status)
        self.visitor.ask(back + query["state"])
        self.check("a visitor can't finish the sign-in", passed="wp_reviews_refresh_token" not in self.options())
        target = self.owner.ask(back + query["state"]).target
        self.check("coming back from Google fetches the reviews", passed="result=fetched" in target, found=target)
        stored = self.wp("option", "get", "wp_reviews_refresh_token")
        self.check("the token is not readable in the database", passed=bool(stored) and "demo-refresh" not in stored)
        count = len(self.copy()["reviews"])
        self.check("all pages were fetched", passed=count == 60, found=count)
        self.visitor.ask("/")
        self.check("the daily job is scheduled", passed=self.scheduled())

    def copy(self) -> dict[str, list[object] | str]:
        """Read the stored copy."""
        return json.loads(self.wp("option", "get", "wp_reviews_copy"))

    def page(self, path: str) -> None:
        """Check what a visitor sees."""
        page = self.visitor.ask(path).text
        count = page.count(REVIEW)
        self.check("the block shows 3 reviews and the shortcode 2", passed=count == 5, found=count)
        self.check("Google's own rating is shown", passed="4.3 out of 5 from 60 reviews on Google" in page)
        self.check("the rating links to Google Maps", passed='href="https://maps.example.com/roastery"' in page)
        escaped = "<script>alert(1)" not in page and "&lt;script&gt;alert(1)" in page
        self.check("a review can't put code in the page", passed=escaped)
        self.check("a one-star review is shown", passed="1 out of 5 stars" in page)
        self.check("the owner's reply is shown", passed="Sorry to hear that." in page)
        count = page.count("https://photos.invalid/")
        self.check("photos only where they were switched on", passed=count == 2, found=count)
        self.check("the style sheet is loaded", passed="assets/reviews.css" in page)
        editor = self.owner.ask("/wp-admin/post-new.php?post_type=page").text.replace("\\/", "/")
        self.check("the editor knows the block", passed="wp-reviews/reviews" in editor)

    def trouble(self, path: str) -> None:
        """Check a refusal by Google, and a copy that grew too old."""
        self.google("unapproved")
        target = self.owner.press("wp_reviews_fetch").target
        self.check("a refusal is noticed", passed="result=failed" in target, found=target)
        self.check("the settings page says why", passed="not approved yet" in self.owner.ask(SETTINGS).text)
        self.check("the last copy is still shown", passed=REVIEW in self.visitor.ask(path).text)
        old = self.copy() | {"fetchedAt": "2026-01-01T00:00:00.000000+00:00"}
        self.wp("option", "update", "wp_reviews_copy", json.dumps(old))
        self.check("a copy that is too old is not shown", passed=REVIEW not in self.visitor.ask(path).text)
        self.wp("cron", "event", "run", HOOK)
        self.check("the daily job deletes it", passed="wp_reviews_copy" not in self.options())

    def goodbye(self) -> None:
        """Check that disconnecting, deactivating and uninstalling clean up."""
        self.google("fine")
        self.owner.press("wp_reviews_fetch")
        self.check("it recovers when Google does", passed="wp_reviews_copy" in self.options())
        target = self.owner.press("wp_reviews_disconnect").target
        asked = "oauth2.googleapis.com/revoke" in self.wp("option", "get", "wp_reviews_test_log")
        self.check("Disconnect withdraws the access", passed=asked and "result=disconnected" in target, found=target)
        left = self.options() & {"wp_reviews_copy", "wp_reviews_refresh_token"}
        self.check("Disconnect deletes the token and the reviews", passed=not left, found=left)
        self.wp("plugin", "deactivate", "wp-reviews")
        self.check("deactivating stops the daily job", passed=not self.scheduled())
        # The plugin's folder is the repo itself, read-only: never let WordPress delete it.
        self.wp("plugin", "uninstall", "wp-reviews", "--skip-delete")
        self.check("uninstalling leaves nothing behind", passed=not self.options(), found=self.options())


def main() -> None:
    """Run every check in the order an owner would meet them."""
    checks = Checks(sys.argv[1], sys.argv[2])
    path = checks.before_connecting()
    checks.settings()
    checks.sign_in()
    checks.page(path)
    checks.trouble(path)
    checks.goodbye()
    print(f"{checks.failed} failed" if checks.failed else "all passed")
    sys.exit(1 if checks.failed else 0)


if __name__ == "__main__":
    main()
