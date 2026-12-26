# Coco Form Lite 1.6.0: tests on a throw-away WordPress

They DELETE all entries. Never run them on a real or shared site (lib.inc refuses a MySQL site).

1. Start WordPress as `wp-plugin` › references/run-it.md says (PHP 8.3, port 9527), with a COPY of the plugin mounted
   and this folder's `probe.php`, `fake-ai.php` (a made-up AI service, so nothing leaves) + `probes/` as mu-plugins. Mails are caught, none leaves.
2. `/?probe=activate&as=1`, then one after the other (same database): `/?probe=bugs&as=1`, `spam`, `digest`, `faults`,
   `lengths`, `look`, `language`, `block`, `html`, `upper`, `aiclient`, `ai`, `aiform`, `aireview`, `suggest`, `mails`. Long ones in parts on several sites:
   `ai&part=1` to `3`, `suggest&part=1` and `2`, `mails&part=1` and `2`. `aireview&const=sk-ant-x` is a request of its own. Before that: `php tools/build.php <plugin copy> <wikimedia/minify>`, visitors get those files.
3. `python -I -u walk.py [http://127.0.0.1:9527]`: visitor, editor and admin over HTTP (2 to 5 minutes). It calls `seed` itself.
   `python race.py walk.py`: two people press the same button at the same moment.
4. Update: old version on the site, `/?probe=upd&step=1&as=1`, copy the new files, open wp-admin once, `step=2`.
5. `/?probe=life&as=1` last: it deactivates and uninstalls.
6. In a browser on any page of the site: load `looks-same.js` as a script, then
   `await looksSame('/?probe=looks-same&as=1', '/wp-content/plugins/coco-form-lite/assets/js/look.js')`; `wrong` must be empty.
7. With a real key, for a cent or two: copy `ai-eval/messages.txt` to `mu-plugins/ai-messages.txt`, put the key into
   `mu-plugins/ai-key.txt`, open `/?probe=aieval&as=1&provider=anthropic`, delete the key file. A real message called spam is a
   mistake; run it again after every change of the question in AiCheck or of a standard model in AiClient.
