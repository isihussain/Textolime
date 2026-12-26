# Changelog

## 2.1.0-beta.3 — 2026-12-26

Ready-to-upload Hosting ZIP and one-time private-key browser setup wizard. Fresh installs require proof of private hosting file access; no default credentials or public setup key. Existing installations cannot be reset by the wizard. Deterministic package builder and release asset workflow added.

## 2.1.0-beta.2 — 2026-12-26

Versioned JavaScript and stylesheet URLs prevent older cached editor assets from being paired with the updated interface. No editing behavior changes.

## 2.1.0-beta.1 — 2026-12-26

Inline and inspector plain-text editing with live synchronization, 850 ms debounced text autosave, bounded Undo/Redo and keyboard shortcuts. The editor preserves SHA-256 conflict detection and private revision history; pending non-text drafts still require explicit Save. The static demo remains memory-only and resets on reload.

## 2.0.0-beta.1 — 2026-12-26

Original Textolime brand mark and wordmark, local Font Awesome Free 6.7.2 SVG icons (CC BY 4.0) throughout the editor and demo, and file-type-specific icons. No CDN or added runtime dependency.

Added authenticated, cached GitHub release checks with compatible beta/stable channels and a link to the official release. No code is downloaded or installed automatically.

## 1.0.0 — 2026-12-26

First public release of Textolime. Independent PHP filesystem CMS with visual and source editing, block operations, media replacement and swapping, file management, per-file revisions and login-session rollback. Includes English/Russian documentation and canonical Apache-2.0 NOTICE attribution. Local PHP and Chromium acceptance tests; hosting-specific QA and independent security assessment remain outstanding.
