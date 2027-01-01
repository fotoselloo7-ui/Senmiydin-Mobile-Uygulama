<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="format-detection" content="telephone=no">
    <title>{{ __('reset.subject', locale: $locale) }}</title>
</head>
<body style="margin:0;padding:0;background:#f5eeff;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5eeff;"><tr><td align="center" style="padding:28px 16px;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:20px;font-family:'Nunito Sans','Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0b1f44;">
        <tr><td align="center" style="padding:28px 24px 8px;"><img src="{{ $logo }}" alt="SenMiydin?" width="156" style="display:block;border:0;width:156px;height:auto;font-size:22px;font-weight:800;color:#7c20d4;"></td></tr>
        <tr><td style="padding:16px 28px 0;font-size:16px;line-height:1.55;">
            <p style="margin:0 0 10px;font-weight:700;">{{ __('reset.hello', ['name' => $name], $locale) }}</p>
            <p style="margin:0;">{{ __('reset.intro', locale: $locale) }}</p>
        </td></tr>
        <tr><td align="center" style="padding:22px 28px 0;">
            <div style="background:#f5eeff;border-radius:14px;padding:18px 12px;font-size:40px;line-height:1.1;font-weight:800;letter-spacing:8px;color:#5413a5;-webkit-user-select:all;user-select:all;">{{ $code }}</div>
        </td></tr>
        <tr><td align="center" style="padding:16px 28px 0;">
            <a href="{{ $copyUrl }}" style="display:block;background:#7c20d4;color:#ffffff;text-decoration:none;font-size:16px;font-weight:800;line-height:1.2;border-radius:14px;padding:15px 18px;">{{ __('reset.copy', locale: $locale) }}</a>
        </td></tr>
        <tr><td style="padding:20px 28px 28px;font-size:14px;line-height:1.55;color:#475569;">
            <p style="margin:0 0 8px;">{{ __('reset.valid', ['minutes' => $minutes], $locale) }}</p>
            <p style="margin:0;">{{ __('reset.ignore', locale: $locale) }}</p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
