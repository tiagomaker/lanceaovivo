{{--
    The site's own error pages. Plain HTML and inline CSS on purpose: they
    must show even when the app itself is broken (no Vite, no database).
--}}
@php
    $code = trim($__env->yieldContent('code'));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#082419">
    <title>@yield('title') · {{ config('app.name', 'Lance ao Vivo') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        @font-face { font-family: 'Big Shoulders Display'; font-weight: 900; font-display: swap; src: url('/fonts/BigShouldersDisplay-Black.ttf') format('truetype'); }
        @font-face { font-family: 'Archivo'; font-weight: 500; font-display: swap; src: url('/fonts/Archivo-Medium.ttf') format('truetype'); }
        @font-face { font-family: 'Archivo'; font-weight: 700; font-display: swap; src: url('/fonts/Archivo-Bold.ttf') format('truetype'); }
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            min-height: 100vh; display: flex; flex-direction: column;
            background: #082419; color: #eef3ec;
            font: 500 16px/1.6 'Archivo', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        /* A pitch drawn in chalk: halfway line and centre circle. */
        .pitch { position: fixed; inset: 0; pointer-events: none; overflow: hidden;
            background: repeating-linear-gradient(90deg, rgba(255,255,255,.018) 0 80px, transparent 80px 160px); }
        .pitch::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; border-left: 2px solid rgba(238,243,236,.07); }
        .pitch::after { content: ''; position: absolute; left: 50%; top: 50%; width: min(70vw, 520px); aspect-ratio: 1;
            transform: translate(-50%, -50%); border: 2px solid rgba(238,243,236,.07); border-radius: 50%; }
        header, main, footer { position: relative; width: 100%; max-width: 960px; margin: 0 auto; padding: 0 24px; }
        header { padding-top: 24px; }
        .brand { display: inline-flex; align-items: center; gap: 10px; color: inherit; text-decoration: none; font-weight: 700; letter-spacing: .01em; }
        .brand-mark { position: relative; display: grid; place-items: center; width: 34px; height: 34px; border-radius: 9px; background: #f2b33d; color: #082419; }
        .brand-mark::after { content: ''; position: absolute; top: -3px; right: -3px; width: 10px; height: 10px; border-radius: 50%; background: #e5322d; box-shadow: 0 0 0 3px #082419; }
        main { flex: 1; display: flex; flex-direction: column; justify-content: center; padding-top: 48px; padding-bottom: 48px; }
        .code { font: 900 clamp(96px, 24vw, 220px)/.8 'Big Shoulders Display', 'Arial Narrow', Impact, sans-serif;
            color: transparent; -webkit-text-stroke: 2px rgba(242,179,61,.55); letter-spacing: .01em; margin: 0 0 18px; user-select: none; }
        .kicker { margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: .22em; text-transform: uppercase; color: #f2b33d; }
        h1 { margin: 0 0 14px; font: 900 clamp(40px, 8vw, 72px)/.95 'Big Shoulders Display', 'Arial Narrow', Impact, sans-serif; text-transform: uppercase; }
        .message { margin: 0; max-width: 34rem; font-size: 18px; color: rgba(238,243,236,.78); }
        .detail { margin: 14px 0 0; max-width: 34rem; padding: 12px 14px; border-left: 3px solid #f2b33d; background: rgba(242,179,61,.08); border-radius: 0 8px 8px 0; color: #eef3ec; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 32px; }
        .button { display: inline-flex; align-items: center; gap: 8px; min-height: 46px; padding: 0 20px; border-radius: 10px;
            font: 700 15px/1 'Archivo', ui-sans-serif, system-ui, sans-serif; text-decoration: none; cursor: pointer; border: 0; transition: transform .15s, background-color .15s; }
        .button:hover { transform: translateY(-1px); }
        .button:focus-visible { outline: 3px solid #eef3ec; outline-offset: 3px; }
        .primary { background: #f2b33d; color: #082419; }
        .primary:hover { background: #f6c35f; }
        .secondary { background: rgba(238,243,236,.08); color: #eef3ec; box-shadow: inset 0 0 0 1px rgba(238,243,236,.18); }
        .secondary:hover { background: rgba(238,243,236,.14); }
        footer { padding-bottom: 24px; font-size: 13px; color: rgba(238,243,236,.5); }
        @media (prefers-reduced-motion: reduce) { .button { transition: none; } .button:hover { transform: none; } }
    </style>
</head>
<body>
    <div class="pitch" aria-hidden="true"></div>
    <header>
        <a class="brand" href="/">
            <span class="brand-mark" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round"><circle cx="20" cy="20" r="17.5" stroke-width="3"/><path stroke-width="2.4" d="M20 13.2v-10M26.5 17.9l9.5-3.1M24 25.5l5.9 8.1M16 25.5l-5.9 8.1M13.5 17.9 4 14.8"/><path fill="currentColor" stroke="none" d="m20 12.4 7.6 5.5-2.9 8.9h-9.4l-2.9-8.9Z"/></svg>
            </span>
            {{ config('app.name', 'Lance ao Vivo') }}
        </a>
    </header>
    <main>
        <p class="code" aria-hidden="true">{{ $code }}</p>
        <p class="kicker">@yield('kicker')</p>
        <h1>@yield('title')</h1>
        <p class="message">@yield('message')</p>
        @hasSection('detail')
            <p class="detail">@yield('detail')</p>
        @endif
        <div class="actions">
            @hasSection('actions')
                @yield('actions')
            @else
                <a class="button primary" href="/">Ir para os jogos</a>
                <button class="button secondary" type="button" onclick="history.length > 1 ? history.back() : (location.href = '/')">Voltar</button>
            @endif
        </div>
    </main>
    <footer>Erro {{ $code }} · {{ config('app.name', 'Lance ao Vivo') }}</footer>
</body>
</html>
