# Acceptance report — v1.0.0
Date: 26 December 2026
Environment: isolated local fixture, PHP 8.4.29 and Chromium headless 156.0.8078.159.
Result: **47 passed**, 0 failed on the final run. PHP syntax checks and JavaScript parser checks passed. Desktop 1420×900 and mobile 390×844 layout snapshots inspected. No horizontal page overflow at 390px.

Tested: unauthenticated access, CSRF, wrong password, filesystem boundaries, symlink and hardlink refusal, stale hash conflict, server-side code refusal, atomic save, invalid upload type/signature, valid image upload, revision creation, restore after removal, individual restore, session rollback and refusing a subsequent session's changes, logout. Browser: canonical upstream link, script-free visual preview, relative asset loading, leaf text edits, duplicating/moving/removing a block, attribute editing, drag/drop event swap and accessible click fallback, image file input replacement, external image and allowlisted video-link drop events, saving visual edits to disk, selected source highlighting, and no uncaught UI errors.

The drag/drop tests use browser-generated DataTransfer events; physical mouse drag and touch gestures require additional device QA. Uploaded image replacement is tested with the browser file input. Safari, Firefox, physical iOS/Android browser, real Apache/Nginx hosting, and independent penetration testing are not yet verified. The first snapshot after an external invalid URL test intentionally contained a broken image; final desktop screenshot uses local fixtures instead. No production server or third-party original package was executed or modified.

## Branding update (main)
26 December 2026: **50 CMS checks + 28 demo checks passed**. Local SVG logo, Font Awesome mask rendering, HTML/CSS/JS-specific file icons, and static demo layout at 320px checked. The demo still has no permanent save, cookie or browser storage, and normal tested operations make no outbound HTTP requests. The screenshots above have been refreshed to show the updated editor.

## 2.0 Beta release check (26 December 2026)

**55 CMS checks + 28 demo checks + 14 update-check unit checks = 97 passed** on PHP 8.4.29 and Chromium 156 headless. The authenticated endpoint rejects anonymous and invalid-CSRF requests; the browser displays a link to the fixed upstream release on a synthetic newer-version fixture, and hides it when current. Stable/beta filtering, tag validation, version ordering, private caching, offline failure/backoff and disabling all network checks tested. The real public GitHub API metadata was retrieved and parsed successfully; the isolated PHP runtime itself had restricted DNS, so live PHP-host HTTPS must be verified separately. No fake future release was published. The live static demo never contacts the release API.

## 2.1 Beta (26 December 2026)

**63 CMS + 32 demo + 14 release-check tests = 109 passed.** Direct preview text input, inspector synchronization without Apply, debounced disk writes, undo/redo persisted, literal markup escaping, manual structural draft isolation and concurrent-file conflict refusal checked. Mobile-width inline and inspector editing passed in Chromium; direct physical iOS/Android, Safari/Firefox and production hosting remain unverified. Static demo still has no writes or persistent browser storage.

Beta 2: versioned JavaScript/CSS URLs added after observing a stale browser cache on the live Pages demo. No editing behavior changes.

## 2.1 Beta 3 hosting package
**18 hosting installer checks + 63 CMS + 32 demo + 14 updater = 127 passed** on isolated PHP 8.4.29 and Chromium. The actual distributable ZIP was extracted into a fresh public_html fixture. The browser wizard required a private random setup key, rejected incorrect keys/password confirmation, never leaked the key, installed a hashed password, invalidated the key, preserved the original website, and allowed sign-in and real text editing. Removal of local configuration did not allow credential reset. ZIP has 16 allowlisted files, including Apache rules, EN/RU instructions, license and attribution; no local configuration or credentials. Real shared-hosting Apache/Nginx environments remain to be verified.
