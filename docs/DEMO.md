# Textolime live demo
https://isihussain.github.io/Textolime/

The GitHub Pages demo uses a separately packaged browser-only variant of the editor. The fictional Casa Verde landing page contains original illustrations. No login, PHP, database, cookies, storage API or server write endpoint is involved. All edits and uploaded images are held in the current page's JavaScript memory; text edits synchronize and autosave into memory only, Undo/Redo work, and manual Save is simulated, and refresh/reset restores the original fixture. Separate tabs do not share edits. External media URLs entered by the visitor may be requested by that visitor's browser; the application does not upload user files.

The demo demonstrates visual and source editing, element attributes, blocks, image replacement/swapping, video URLs and temporary history. It does not validate live deployment security or persistence. The real PHP CMS has its own server-side authentication, guarded writes and private history.

Local Chromium acceptance: 32 checks passed, including desktop/mobile interaction, simulated save, refresh/reset, separate-tab isolation, fixture byte equality, no non-GET/HEAD HTTP traffic on the tested path, no browser persistent storage, and no uncaught runtime errors.

Run `python3 tests/test_demo.py` with Playwright and Chromium installed, optionally setting CHROMIUM_BIN.
