# wp-reviews — Agent Operating Guide

AGPL-3.0-or-later WordPress plugin: a business's Google reviews on its own site. README.md is the contract. PHP rules:
SOP *Stack Standards → PHP*.

## Layout

- `src/` outside `Wp/` — logic without WordPress, all unit-tested. `src/Google/` talks to Google through `Transport`.
- `src/Wp/` — the WordPress side. `Store` is the only place that reads or writes options.
- `tools/ci.sh` — the gate, on a build runner lane or GitHub Actions, never on the desktop. `tools/ratchet.py` and
  `tools/test_ratchet.py` are shared, byte-identical; change them in opnsense-alloy first.
- `tools/site-test.sh` — the plugin on a throwaway WordPress, on a runner lane. `tests/WordPress/site.php` answers for
  Google there; `checks.py` uses the plugin through the browser's requests.

## Rules

- Google's policies are requirements: no copy older than 30 days, no filter by rating, no changed text, no rating of our
  own.
- Field names come from Google's API description
  (`https://businessprofilereviews.googleapis.com/$discovery/rest?version=v1alpha`), never from memory.
- No real review, person or business in tests or pictures.
- Version stays 0.0.1 until a public release.
