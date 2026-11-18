<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Coming soon | {{ config('app.name') }}</title>
<meta name="robots" content="noindex, nofollow">
<style>
    :root { color-scheme: light dark; --bg:#f6f8fb; --fg:#152030; --muted:#5b6b7f; --accent:#0e7c86; --card:#fff; --line:#dbe3ec; }
    @media (prefers-color-scheme: dark) { :root { --bg:#0b1118; --fg:#e8ebf1; --muted:#9aa8ba; --accent:#4fd1c5; --card:#141c26; --line:#243040; } }
    * { box-sizing: border-box; }
    body { margin:0; min-height:100vh; display:grid; place-items:center; padding:24px; background:var(--bg); color:var(--fg); font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
    main { width:min(100%,560px); text-align:center; background:var(--card); border:1px solid var(--line); border-radius:20px; padding:48px 28px; box-shadow:0 10px 30px rgba(0,0,0,.06); }
    .badge { display:inline-block; font-size:.8rem; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:var(--accent); border:1px solid var(--accent); border-radius:999px; padding:4px 14px; }
    h1 { margin:18px 0 8px; font-size:clamp(2rem,6vw,2.75rem); line-height:1.15; }
    p { margin:0 auto; max-width:40ch; color:var(--muted); }
    a { color:var(--accent); }
    .foot { margin-top:28px; font-size:.9rem; }
</style>
</head>
<body>
<main>
    <span class="badge">Coming soon</span>
    <h1>{{ config('app.name') }}</h1>
    <p>Our website is being built. Please check back shortly.</p>
    <p class="foot"><a href="{{ route('login') }}">Clinic staff sign in</a></p>
</main>
</body>
</html>
