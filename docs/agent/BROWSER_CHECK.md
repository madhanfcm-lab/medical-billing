# Optional: look at your screens in a real browser (headless Chrome) without touching the dev database

Chrome is at `/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`. Use your worktree's own SQLite file.
```bash
php artisan migrate --seed --force            # your .env points at database/agent.sqlite; demo data + logins: admin@clinic.test / Admin@12345, rita@clinic.test, dr.rao@clinic.test (Demo@12345)
php artisan serve --host=127.0.0.1 --port=<a free port, e.g. 8100 + your phase number> &
```
Chrome headless cannot log in by itself: create a TEMPORARY `public/__shot.html` that fetches `/login` (parse `_token`), POSTs the credentials, then `location.href = '/your/page'` (or loads it in an iframe and runs a script), then
`"$CHROME" --headless=new --disable-gpu --hide-scrollbars --window-size=1500,1000 --virtual-time-budget=20000 --screenshot=/tmp/x.png http://127.0.0.1:<port>/__shot.html`
and open the PNG. **Delete `public/__shot*.html`, stop the server and remove the sqlite file when finished; never commit them.** Never point this at MySQL.
