@php($text = array_combine(['copied', 'failed', 'missing'], array_map(fn ($key) => __('reset.'.$key, locale: $locale), ['copied', 'copy_failed', 'missing'])))
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="format-detection" content="telephone=no">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('reset.page_title', locale: $locale) }} | SenMiydin?</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/web/favicon-32x32.png">
    <style>
        @font-face{font-family:"Nunito Sans";src:url("/web/fonts/NunitoSans.ttf") format("truetype");font-weight:200 1000;font-display:swap}
        :root{color-scheme:light;--ink:#0b1f44;--muted:#475569;--purple:#7c20d4;--deep:#5413a5;--pale:#f5eeff}
        *{box-sizing:border-box}::selection{background:#e9d5ff}
        body{margin:0;min-height:100vh;background:var(--pale);color:var(--ink);font-family:"Nunito Sans",system-ui,sans-serif;font-size:17px;line-height:1.55}
        main{max-width:440px;margin:0 auto;padding:32px 20px 48px;text-align:center}
        img{display:block;margin:0 auto 28px;width:156px;height:auto}
        h1{margin:0 0 8px;font-size:28px;line-height:1.2;text-wrap:balance}p{margin:0}
        output{display:block;margin:28px 0 16px;padding:22px 12px;border-radius:16px;background:#fff;color:var(--deep);font-size:52px;font-weight:800;line-height:1.1;letter-spacing:.16em;text-indent:.16em;font-variant-numeric:tabular-nums;-webkit-user-select:all;user-select:all}
        button{width:100%;min-height:54px;border:0;border-radius:16px;background:var(--purple);color:#fff;font-family:inherit;font-size:18px;font-weight:800;line-height:1.2;cursor:pointer}
        button:hover{background:#6015aa}button:active{background:var(--deep)}button:focus-visible{outline:3px solid var(--deep);outline-offset:3px}
        #status{min-height:3.1em;margin-top:16px;color:var(--muted);font-weight:700}[hidden]{display:none}
    </style>
</head>
<body>
<main>
    <img src="/web/logo-primary-light.png" alt="SenMiydin?" width="156" height="52">
    <h1>{{ __('reset.page_title', locale: $locale) }}</h1>
    <p id="help">{{ __('reset.page_text', locale: $locale) }}</p>
    <output id="code" hidden></output>
    <button id="copy" type="button" hidden>{{ __('reset.copy', locale: $locale) }}</button>
    <p id="status" role="status">{{ __('reset.missing', locale: $locale) }}</p>
</main>
<script>
(function () {
    var text = {{ Illuminate\Support\Js::from($text) }};
    var box = document.getElementById('code'), button = document.getElementById('copy'), status = document.getElementById('status');
    function show() {
        var code = location.hash.slice(1), ok = /^\d{5}$/.test(code);
        box.hidden = button.hidden = !ok;
        box.textContent = ok ? code : '';
        status.textContent = ok ? '' : text.missing;
    }
    function select() {
        var range = document.createRange(); range.selectNodeContents(box);
        var picked = getSelection(); picked.removeAllRanges(); picked.addRange(range);
    }
    button.addEventListener('click', function () {
        var fallback = function () { select(); var done = false; try { done = document.execCommand('copy'); } catch (e) {} status.textContent = done ? text.copied : text.failed; };
        if (!navigator.clipboard) return fallback();
        navigator.clipboard.writeText(box.textContent).then(function () { status.textContent = text.copied; }, fallback);
    });
    addEventListener('hashchange', show);
    show();
})();
</script>
</body>
</html>
