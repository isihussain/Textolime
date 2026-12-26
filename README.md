# <img src="cms/assets/brand.svg" width="40" height="40" alt=""> Textolime v2.1 Beta 3

[English](README.md) · [Русский](README.ru.md)

[![License: Apache 2.0](https://img.shields.io/badge/License-Apache_2.0-blue.svg)](LICENSE)

**Canonical upstream:** [github.com/isihussain/Textolime](https://github.com/isihussain/Textolime)

**[Try the live demo](https://isihussain.github.io/Textolime/)** · **[Download ready-to-upload Hosting ZIP](https://github.com/isihussain/Textolime/releases/download/v2.1.0-beta.3/Textolime-v2.1.0-beta.3-Hosting.zip)** · [Release notes](https://github.com/isihussain/Textolime/releases/tag/v2.1.0-beta.3) — edit a fictional landing page with no account. Click and type directly in the landing page or use the text inspector. Text changes automatically apply only in the current tab; refresh to reset. No server or browser persistence. The demo is a static simulation of the PHP editor.

[![Textolime animated demo: direct text editing, autosave, undo, redo and reset](docs/qa/inline-editing.gif)](https://isihussain.github.io/Textolime/)

*11-second recording of the real browser demo; [static screenshot](docs/qa/desktop.png).* All features are free and open source; there is no premium edition or license-key requirement.

A self-hosted, database-free, visual editor for existing static websites. Install the CMS directory inside an existing site and keep your content as ordinary HTML files. No external application API needed for editing, cloud subscription, activation key or analytics. Optional release checks use the public GitHub API.

## Features
- Automatic file discovery; search; preview or edit static HTML, CSS, JavaScript, XML, TXT, JSON and Markdown source.
- Inline plain-text editing and synchronized text inspector; debounced text autosave, Undo and Redo. Selected element attributes and source selection with highlighting.
- Duplicate, move and remove content blocks; changes remain in a draft until Save.
- Image upload or drag onto an image; swap media between two page images by dragging; external HTTPS image URLs.
- YouTube/Vimeo embed replacement, including pasted or dragged URL; the preview intentionally does not play embeds.
- File upload and reversible removal; private byte-exact revisions; restore a prior file revision or all changes made in a login session. Bulk restore rejects intervening changes by a later session.
- A responsive administrator console, session timeout, CSRF protection, optimistic conflict checking, guarded paths and validated image uploads.
- Original implementation: no third-party Textolite source or assets in this project.

## Requirements

PHP 8.3+ with standard session, filter, hash, JSON and fileinfo capabilities; UTF-8 static files; a web server that supports PHP, HTTPS, and private writable storage **outside the entire document root**. PHP 8.4 is the locally tested version. Linux/Apache and Nginx deployment recipes below require local verification with each hosting provider. No database, Composer, npm, or Node runtime is required for the CMS itself.

## Easy installation — no terminal required

**Download the Hosting ZIP above, not the automatically generated Source code ZIP.** It contains the complete `textolime/` folder with PHP, local assets, license, and EN/RU installation guides. No database, dependency installation, default password or license key.

1. Back up your existing website. Upload and extract the ZIP into the website's directory using your hosting file manager. It creates `textolime/index.php` and does not replace your website's index file.
2. Open `https://your-domain.example/textolime/`. The first-run wizard generates a unique key in a dedicated hidden `.textolime-...` private directory one level **above the entire web document root**. It shows the folder name, but never the key.
3. In your hosting file manager, show hidden files, read `setup-key.txt` inside that private directory, and enter the key plus a new administrator password (14–72 bytes). If PHP cannot create the directory, create the named folder outside public_html with permissions 0700 and access for the PHP service account; then reload. Never place this directory in public_html or set permissions to 777.
4. Click **Install Textolime** and sign in. The key is invalidated and an existing installation cannot be reset by the wizard.

Requires an HTTPS PHP 8.3+ hosting environment with private writable storage and fileinfo. Configure the web server to prevent public access to `local.php` and `lib/`; only `textolime/index.php` should execute PHP in the editor. Apache rules are bundled; equivalent Nginx rules are below. If your host cannot provide private storage, use the CLI method or contact your hosting provider. Never expose private files. The public release also contains the normal source ZIP for developers; every future release automatically builds a separate Hosting ZIP and SHA-256 checksum.

## CLI installation (alternative, trusted administrator)

1. Back up your existing website first. Copy only `cms/` (rename it, for example, to `editor/`) into the website's document root. Keep this repository, example, test, and installation tools outside the document root.
2. Make a private parent directory outside the web root, readable/writable only by your site's web-server account. Do not use a shared global PHP user across tenants.
3. From a terminal under the web-server user, use the installer. Use a unique, long password. The password is read from stdin, not passed in an argument.

```bash
read -rs -p "New CMS password: " CMS_PASSWORD; echo
printf '%s\n' "$CMS_PASSWORD" | php bin/install.php /var/www/example/public/editor /var/www/example/private/editor-data
unset CMS_PASSWORD
```

The private parent directory must already exist, but `editor-data` must not. The installer creates private storage, a password hash, and local configuration. Ensure the files and directories are owned by the intended PHP service account. Do **not** set permissions to 777, expose private storage, or place a backup ZIP in the public root.

4. Configure the web server so **only `editor/index.php` executes PHP inside the editor directory**, access to `local.php` and `lib/` is denied, and directory listing is disabled. The static site is served separately. Do not enable PHP handlers for static assets or image uploads.

For Apache 2.4, ensure PHP receives the HTTPS indicator, `AllowOverride` permits the supplied access-control rules, and your PHP handler is configured only for the intended files. If you cannot rely on .htaccess, implement equivalent virtual-host rules.

Nginx example (adapt to your own host paths, PHP socket and existing configuration; avoid applying blindly to another app):

```nginx
location = /editor/local.php { deny all; }
location ^~ /editor/lib/ { deny all; }
location = /editor/index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/editor/index.php;
    fastcgi_param HTTPS $https if_not_empty;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
}
location /editor/ {
    index index.php;
    try_files $uri $uri/ =404;
    location ~ \.php$ { return 404; }
}
location ~ /\. { deny all; }
```

Do not allow the editor's private paths to be accessible from a different virtual host. The development server is for localhost only. HTTPS is required for non-loopback requests, and proxy deployments should correctly set the trusted server HTTPS indicator rather than trust a client-provided forwarded header.

5. Open `https://your-domain.example/editor/` and sign in. Store a separate offsite backup.

## Using the editor

Choose a file on the left. In Visual mode, click and type directly in a supported leaf text element of the preview, or change the Text field in the inspector. There is no Apply Text button. After about 850 ms without typing, the CMS saves the text change using the same guarded SHA-256 file-write and private revision history. Undo/Redo restore recent text edits and autosave them in turn. Ctrl/Cmd+Z and Ctrl/Cmd+Shift+Z work in both text editors; Ctrl/Cmd+Y also redoes. The direct editor accepts plain text, not pasted HTML. Nested markup is protected; edit its leaf text elements or use Source mode.

Text history is bounded to 25 snapshots or 8 MiB and belongs to the open page; navigating away or changing structure/source resets text history. If a source, block, image or attribute change is waiting for manual Save, text changes remain part of that manual draft rather than accidentally publishing the unrelated changes. Conflicts and network failures keep the unsaved draft visible and stop automatic writes. The manual Save button remains available. Existing private revisions can restore earlier saved states.

Choose attributes and apply them explicitly. Block movement and duplication operate on sibling blocks; duplicated IDs are removed to avoid duplicate document IDs. The Source mode offers a UTF-8 code editor with highlighted markup and selected element navigation. Click **Save changes** for other drafts. Concurrent edits are rejected by SHA-256 comparison.

Dropping an image file uploads a new randomized asset in the current folder, and changes the page's draft image. Saving the HTML commits the replacement. An uploaded asset is immediately on disk and has its own history entry; deleting it or restoring its session can remove it. Image swaps exchange src, srcset, sizes, alt and title. External images are links, not server-side downloads. Supported embed hosts are YouTube and Vimeo.

History is stored outside the public root. Each successful mutation stores a previous version and hash; a session's first mutation for each file acts as its restore point. Session rollback has a preflight conflict check and compensating recovery on ordinary write failures; a filesystem/power failure is not a fully transactional multi-file operation. Restore the external backup if necessary. Keep enough disk space. History retention isn't automatically pruned in this initial release.

## Release notifications and upgrading

Version 2.1 Beta checks the official public GitHub Releases list after administrator login; the result is cached privately for 12 hours (15 minutes after a network error). Stable builds consider stable releases only; beta builds also consider prereleases. The outgoing request contains no website URL, installed version, credentials, content or analytics; GitHub receives the ordinary server IP and generic request headers. Disable all release requests by adding `'update_checks' => false` to the returned array in your existing `cms/local.php` (or `editor/local.php`). Editing works offline or when GitHub is unavailable. Live checks require PHP HTTPS streams (allow_url_fopen and a trusted CA store) and outbound access to api.github.com. The static demo does not make release requests.

A new official, published release with a higher semantic version triggers a notification. Commits alone do not. Review the official release notes, download the chosen package, back up your editor, entire site and private storage, then replace the editor application files without replacing `local.php` or private storage. The system never downloads, executes or installs update code automatically. Install the beta on a test copy before production. Existing 1.0 users must install this beta or a later release manually once to receive notifications.

## Known limitations

- Static HTML only in Visual mode; active PHP/server scripts and hidden/executable files are not editable or uploadable. Use a separately secured developer workflow for PHP.
- Preview disables scripts, forms and navigation and doesn't execute dynamic layouts or embed video. HTML parsed for visual edits may be normalized by the browser. Raw source mode avoids normalization until a visual edit; back up unusual markup first.
- Text editing targets leaf elements (no silent replacement of nested markup). Attribute edits are restricted to common non-event attributes; arbitrary editing is available in Source mode for trusted administrators.
- Images: PNG, JPEG, GIF, WebP; SVG/executable uploads blocked; image limit 8 MiB, static text 2 MiB. File listing is bounded and protected directories/symlinks excluded.
- Single administrator, no multi-user roles, no arbitrary PHP code editor, no background image editor, no automatic self-update. No production installation or independent security certification yet. Treat this as a beta release and verify your own hosting environment before use.
- A trusted admin can edit site JavaScript and HTML, so the CMS must not be exposed to untrusted editors. Use least-privilege, HTTPS and trusted hosting. The preview does not guarantee identical output on a live site with scripts enabled.
- The canonical upstream repository is https://github.com/isihussain/Textolime.

## Tests

```bash
php -l cms/index.php
php -l cms/lib/Store.php
php tests/test_updates.php
php -l bin/install.php
node --check cms/assets/app.js
python3 tests/test_cms.py
python3 tests/test_hosting.py
```

The suite uses an isolated demo copy and starts a temporary local PHP server. For browser tests install Python Playwright and matching Chromium, then use `CHROMIUM_BIN` if needed. Set `BROWSER_TEST=0` for HTTP-only tests. Never run it against live sites.

## License and attribution

Apache-2.0. See LICENSE and NOTICE. Keep the required copyright, license and attribution notices with redistributed or modified versions, including the canonical upstream repository URL when it is set in NOTICE. A link in the admin About area is an additional project convention; Apache-2.0 does not require every public website made with the software to advertise the CMS. Do not add a separate advertising clause if your goal is broadly recognized open source.


Local Font Awesome Free 6.7.2 icons (CC BY 4.0), with no CDN or external icon requests. The original Textolime logo is included as an SVG.
