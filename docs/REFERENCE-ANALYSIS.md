# Reference analysis — 26 December 2026

The submitted Textolite 2.12 archive was checked as ZIP data, not executed. It contains eight entries, including one directory: the manual, PHP entry point, minified JavaScript and stylesheet, INI configuration and language file, Apache settings. The PHP and JavaScript are compact single-line files. The original application's public terms allow use, but forbid code modification and derivatives. No source, CSS, JS, images, translations or manual text from that package are included in Textolime. This is an independent functional alternative, not a fork.

Reference sources (functional requirements only):
- https://www.textolite.ru/en/
- https://web.archive.org/web/20260615175731/http://textolite.ru/extended/

| Publicly described capability | Independent implementation |
|---|---|
| Database-free file editing and discovery | PHP guarded filesystem storage, independent JS client |
| Existing text editing | Sandboxed script-free page preview and leaf text edits |
| Source editing and element mapping | Highlighted textarea and browser DOM selection |
| Move/remove/clone blocks | Draft sibling operations; suppress duplicate DOM IDs |
| File-dropped image replacement | Verified new image upload, randomized name, draft src update |
| In-page image swap | Drag and swap media attributes |
| External image replacement | HTTPS URL reference; no backend URL fetch |
| Video links | Allowlisted YouTube/Vimeo embeds |
| Backup and rollback | Byte-exact private per-file revisions and login-session restore |
| Edit attributes | Common attributes with URL scheme validation |

Not a claim of literal UI or code equivalence. New implementation deliberately blocks server-side PHP editing and arbitrary executable uploads. Historical review of the archive is not a complete security audit of Textolite.
