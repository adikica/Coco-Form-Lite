# Coco Form Lite 1.5.0: tests on a throw-away WordPress

They DELETE all entries. Never run them on a real or shared site (lib.inc refuses a MySQL site).

1. Start WordPress as `wp-plugin` › references/run-it.md says (PHP 8.3, port 9527), with a COPY of the plugin mounted
   and this folder's `probe.php` + `probes/` as mu-plugins. Mails are caught, none leaves.
2. `/?probe=activate&as=1`, then one after the other (same database): `/?probe=bugs&as=1`, `spam`, `digest`, `faults`,
   `lengths`, `look`, `language`, `block`, `html`. Before that: `php tools/build.php <plugin copy> <wikimedia/minify>`, visitors get those files.
3. `python -I -u walk.py [http://127.0.0.1:9527]`: visitor, editor and admin over HTTP (2 to 5 minutes). It calls `seed` itself.
   `python race.py walk.py`: two people press the same button at the same moment.
4. `/?probe=life&as=1` last: it deactivates and uninstalls.
5. In a browser on any page of the site: load `looks-same.js` as a script, then
   `await looksSame('/?probe=looks-same&as=1', '/wp-content/plugins/coco-form-lite/assets/js/look.js')`; `wrong` must be empty.
