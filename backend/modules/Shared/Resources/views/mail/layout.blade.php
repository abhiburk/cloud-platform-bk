{{-- Branded transactional email layout (ADR-0025/0029). Inline styles only; no remote assets except the configured logo. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#fafafa;font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#0a0a0a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fafafa;padding:32px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e5e5e5;border-radius:8px;">
            <tr><td style="padding:24px 32px;border-bottom:1px solid #e5e5e5;">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $brandName }}" height="28" style="height:28px;">
                @else
                    <strong style="font-size:18px;color:#171717;">{{ $brandName }}</strong>
                @endif
            </td></tr>
            <tr><td style="padding:32px;font-size:15px;line-height:1.6;">
                @include($contentView)
            </td></tr>
        </table>
        <p style="font-size:12px;color:#737373;margin:16px 0 0;">
            {{ $brandName }}@if ($poweredBy) · {{ $poweredBy }}@endif
        </p>
    </td></tr>
</table>
</body>
</html>
