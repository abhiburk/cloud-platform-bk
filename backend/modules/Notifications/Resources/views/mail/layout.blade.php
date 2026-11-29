{{-- Tenant email layout (Phase 17). Ours, not the tenant's: tenant content arrives sanitised in $body. Inline styles only. --}}
@php($accent = preg_match('/^#[0-9a-f]{6}$/', (string) $brand->primaryColor) === 1 ? $brand->primaryColor : '#171717')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
    <style>a { color: {{ $accent }}; } blockquote { margin: 0; padding: 8px 16px; border-left: 3px solid #e5e5e5; color: #404040; }</style>
</head>
<body style="margin:0;padding:0;background:#fafafa;font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#0a0a0a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fafafa;padding:32px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e5e5e5;border-radius:8px;">
            <tr><td style="padding:24px 32px;border-bottom:3px solid {{ $accent }};">
                @if ($brand->logoUrl)
                    <img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" height="28" style="height:28px;">
                @else
                    <strong style="font-size:18px;color:#171717;">{{ $brand->name }}</strong>
                @endif
            </td></tr>
            <tr><td style="padding:32px;font-size:15px;line-height:1.6;">{!! $body !!}</td></tr>
        </table>
        <p style="font-size:12px;color:#737373;margin:16px 0 0;line-height:1.5;">
            {{ $brand->legalName ?? $brand->name }}@if ($brand->legalAddress) · {{ $brand->legalAddress }}@endif
            @if ($brand->supportEmail)<br>Questions? <a href="mailto:{{ $brand->supportEmail }}">{{ $brand->supportEmail }}</a>@endif
            @if ($brand->poweredBy)<br>{{ $brand->poweredBy }}@endif
        </p>
    </td></tr>
</table>
</body>
</html>
