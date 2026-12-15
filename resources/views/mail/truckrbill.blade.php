{{--
    The CSS of every email (config/mail.php, markdown.theme). It is a Blade view, not a .css file, so the colours are
    the ones of the theme saved in System Configuration -> Branding. An email has no CSS variables, so they are
    printed as values; Laravel then copies each rule onto the elements (mail clients drop most stylesheets).
    A gradient theme paints the top band with its gradient; the plain colour stays as the fallback.
--}}
@php
    $theme = \App\Support\Theme::all()[\App\Support\Theme::current()];
    $accent = $theme['accent'];
    $onAccent = $theme['accent_on'];
    $soft = $theme['scale'][50];
    $softBorder = $theme['scale'][200];
    $deep = $theme['scale'][800];
    $hero = $theme['hero'] ?? \App\Support\Theme::deepen($accent);
    $gradient = is_array($theme['gradient'] ?? null) ? $theme['gradient'] : null;
    $heroImage = $gradient
        ? 'linear-gradient(135deg,' . ($gradient['hero_from'] ?? \App\Support\Theme::deepen($gradient['from'])) . ',' . ($gradient['hero_to'] ?? \App\Support\Theme::deepen($gradient['to'])) . ')'
        : null;
@endphp
body,
body *:not(html):not(style):not(br):not(tr):not(code) {
    box-sizing: border-box;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    position: relative;
}

body {
    -webkit-text-size-adjust: none;
    background-color: #f7f6f2;
    color: #55544e;
    height: 100%;
    line-height: 1.4;
    margin: 0;
    padding: 0;
    width: 100% !important;
}

a { color: {{ $accent }}; }

a img { border: none; }

img { max-width: 100%; }

h1 {
    color: #141413;
    font-size: 24px;
    font-weight: bold;
    line-height: 1.25;
    margin-top: 0;
    margin-bottom: 14px;
    text-align: left;
}

h2, h3 {
    color: #141413;
    font-size: 16px;
    font-weight: bold;
    margin-top: 0;
    text-align: left;
}

p, ul, ol, blockquote {
    font-size: 15px;
    line-height: 1.6;
    margin-top: 0;
    text-align: left;
}

.eyebrow {
    color: {{ $accent }};
    font-size: 12px;
    font-weight: bold;
    letter-spacing: 1.5px;
    line-height: 1.2;
    margin-bottom: 10px;
    text-transform: uppercase;
}

.wrapper, .content {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: #f7f6f2;
    margin: 0;
    padding: 0;
    width: 100%;
}

.body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: #f7f6f2;
    margin: 0;
    padding: 32px 16px 8px;
    width: 100%;
}

/* The band at the top: the deep shade of the theme (its gradient when it has one), the logo on a white tile. */
.header {
    background-color: {{ $hero }};
@if ($heroImage)
    background-image: {{ $heroImage }};
@endif
    padding: 36px 16px 64px;
    text-align: center;
}

.header a {
    color: #ffffff;
    display: inline-block;
    font-size: 22px;
    font-weight: bold;
    letter-spacing: 0.3px;
    text-decoration: none;
}

.logo {
    background-color: #ffffff;
    border-radius: 14px;
    display: block;
    height: 64px;
    margin: 0 auto 14px;
    padding: 10px;
    width: 64px;
}

.inner-body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 570px;
    background-color: #ffffff;
    border: 1px solid #e4e1d8;
    border-radius: 16px;
    margin: -40px auto 0;
    padding: 0;
    width: 570px;
}

.content-cell {
    max-width: 100vw;
    padding: 36px 36px 32px;
}

.details {
    background-color: {{ $soft }};
    border: 1px solid {{ $softBorder }};
    border-radius: 12px;
    margin: 4px 0 0;
    width: 100%;
}

.details td {
    font-size: 14px;
    line-height: 1.4;
    padding: 12px 18px;
    text-align: left;
}

.details .details-label {
    color: #6b6a64;
    width: 35%;
}

.details .details-value {
    color: {{ $deep }};
    font-weight: bold;
}

.panel {
    border-left: 4px solid {{ $accent }};
    margin: 20px 0;
}

.panel-content {
    background-color: {{ $soft }};
    border-radius: 0 12px 12px 0;
    padding: 16px 20px;
}

.panel-content p {
    color: #3a3933;
    font-size: 16px;
    margin: 0;
}

.panel-item { padding: 0; }

.action {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    margin: 28px auto;
    padding: 0;
    text-align: center;
    width: 100%;
}

.button {
    -webkit-text-size-adjust: none;
    border-radius: 10px;
    display: inline-block;
    font-size: 16px;
    font-weight: bold;
    overflow: hidden;
    text-decoration: none;
}

.button-blue, .button-primary, .button-green, .button-success {
    background-color: {{ $accent }};
    border-bottom: 14px solid {{ $accent }};
    border-left: 34px solid {{ $accent }};
    border-right: 34px solid {{ $accent }};
    border-top: 14px solid {{ $accent }};
    color: {{ $onAccent }};
}

.button-red, .button-error {
    background-color: #dc2626;
    border-bottom: 14px solid #dc2626;
    border-left: 34px solid #dc2626;
    border-right: 34px solid #dc2626;
    border-top: 14px solid #dc2626;
    color: #ffffff;
}

.subcopy {
    border-top: 1px solid #e4e1d8;
    margin-top: 24px;
    padding-top: 20px;
}

.subcopy p {
    color: #6b6a64;
    font-size: 13px;
    margin-bottom: 8px;
}

.footer {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 570px;
    margin: 0 auto;
    padding: 12px 0 40px;
    text-align: center;
    width: 570px;
}

.footer p {
    color: #9a9793;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 4px;
    text-align: center;
}

.footer a {
    color: #6b6a64;
    text-decoration: underline;
}

.break-all { word-break: break-all; }
