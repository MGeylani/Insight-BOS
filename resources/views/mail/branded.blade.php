{{-- Insight Media branded email. Inline styles and tables only (email clients). The logo is embedded at send time (cid:logo). --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $m['subject'] ?? $m['title'] ?? $company }}</title>
</head>
<body style="margin:0;padding:0;background:#EEF2F8;font-family:Tahoma,'Segoe UI',Arial,sans-serif;color:#1E293B;direction:rtl;">
@if (! empty($m['preview']))
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $m['preview'] }}</div>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF2F8;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:14px;overflow:hidden;">
    <tr><td style="background:#00027C;background-image:linear-gradient(135deg,#00027C 0%,#0082F6 70%,#00BEF2 100%);padding:22px 28px;" align="right">
        <img src="cid:logo" alt="{{ $company }}" width="150" style="display:block;width:150px;max-width:150px;height:auto;border:0;">
    </td></tr>
    <tr><td style="padding:28px 28px 8px 28px;text-align:right;">
        @if (! empty($m['title']))
            <h1 style="margin:0 0 14px 0;font-size:20px;line-height:1.5;color:#00027C;font-weight:bold;">{{ $m['title'] }}</h1>
        @endif
        @if (! empty($m['greeting']))
            <p style="margin:0 0 12px 0;font-size:15px;line-height:1.8;">{{ $m['greeting'] }}</p>
        @endif
        @foreach ($m['lines'] ?? [] as $line)
            <p style="margin:0 0 12px 0;font-size:15px;line-height:1.8;white-space:pre-line;">{{ $line }}</p>
        @endforeach

        @if (! empty($m['items']))
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 16px 0;border:1px solid #E2E8F0;border-radius:10px;border-collapse:separate;">
                @foreach ($m['items'] as $i => $it)
                    <tr><td style="padding:11px 14px;{{ $i ? 'border-top:1px solid #E2E8F0;' : '' }}text-align:right;">
                        @if (! empty($it['url']))
                            <a href="{{ $it['url'] }}" style="color:#0082F6;text-decoration:none;font-size:14px;font-weight:bold;">{{ $it['title'] }}</a>
                        @else
                            <span style="font-size:14px;font-weight:bold;">{{ $it['title'] }}</span>
                        @endif
                        @if (! empty($it['meta']))
                            <div style="margin-top:3px;font-size:12px;color:#64748B;line-height:1.6;">{{ $it['meta'] }}</div>
                        @endif
                    </td></tr>
                @endforeach
            </table>
        @endif

        @if (! empty($m['button']['url']))
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 18px 0;"><tr>
                <td style="background:#0082F6;border-radius:9px;" align="center">
                    <a href="{{ $m['button']['url'] }}" style="display:inline-block;padding:12px 26px;font-size:15px;font-weight:bold;color:#FFFFFF;text-decoration:none;">{{ $m['button']['label'] }}</a>
                </td>
            </tr></table>
            <p style="margin:0 0 14px 0;font-size:12px;color:#64748B;line-height:1.7;">إن لم يعمل الزر فانسخ هذا الرابط إلى المتصفح:<br>
                <a href="{{ $m['button']['url'] }}" style="color:#0082F6;word-break:break-all;" dir="ltr">{{ $m['button']['url'] }}</a></p>
        @endif

        @foreach ($m['after'] ?? [] as $line)
            <p style="margin:0 0 12px 0;font-size:14px;line-height:1.8;color:#475569;white-space:pre-line;">{{ $line }}</p>
        @endforeach
        @if (! empty($m['signature']))
            <p style="margin:18px 0 6px 0;font-size:14px;line-height:1.8;white-space:pre-line;">{{ $m['signature'] }}</p>
        @endif
    </td></tr>
    <tr><td style="padding:16px 28px 22px 28px;border-top:1px solid #E2E8F0;text-align:right;font-size:12px;line-height:1.8;color:#64748B;">
        <strong style="color:#481C4E;">{{ $company }}</strong>
        @if ($contact)
            <br><span dir="ltr">{{ $contact }}</span>
        @endif
        @if (! empty($m['footer']))
            <br>{{ $m['footer'] }}
        @endif
        @if (! empty($m['unsubscribe']))
            <br>لا تريدون هذه الرسائل التلقائية؟ <a href="{{ $m['unsubscribe'] }}" style="color:#64748B;">أوقفوها من هنا</a>.
        @endif
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
