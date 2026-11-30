<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>إيقاف الرسائل التلقائية — {{ $company }}</title>
<style>
    @font-face { font-family: madani; src: url('/fonts/madani-500.woff2') format('woff2'); font-weight: 500; }
    @font-face { font-family: madani; src: url('/fonts/madani-700.woff2') format('woff2'); font-weight: 700; }
    body { margin: 0; background: #EEF2F8; font-family: madani, Tahoma, Arial, sans-serif; color: #1E293B; }
    .card { max-width: 480px; margin: 48px auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 8px 30px rgba(0,2,124,.08); }
    .head { background: linear-gradient(135deg,#00027C 0%,#0082F6 70%,#00BEF2 100%); padding: 22px 28px; }
    .head img { height: 36px; display: block; }
    .body { padding: 28px; line-height: 1.9; }
    h1 { color: #00027C; font-size: 20px; margin: 0 0 10px; }
    button { background: #0082F6; color: #fff; border: 0; border-radius: 10px; padding: 12px 24px; font: inherit; font-weight: 700; cursor: pointer; }
    .muted { color: #64748B; font-size: 14px; }
</style>
</head>
<body>
<div class="card">
    <div class="head"><img src="/images/logo-white.svg" alt="{{ $company }}"></div>
    <div class="body">
        @if ($state === 'done')
            <h1>أُوقفت الرسائل التلقائية</h1>
            <p>لن تصل إلى {{ $client }} بعد الآن رسائل التذكير التلقائية من {{ $company }}.</p>
            <p class="muted">ما نرسله إليكم بأنفسنا (فاتورة، عرض سعر، عقد) يبقى كما هو. لإعادة التذكيرات تواصلوا مع فريقنا.</p>
        @else
            <h1>إيقاف الرسائل التلقائية</h1>
            <p>هل تريدون إيقاف رسائل التذكير التلقائية التي تصل إلى {{ $client }} من {{ $company }} (التسليمات بانتظار المراجعة، والفواتير المستحقة)؟</p>
            <form method="post" action="{{ $url }}"><button type="submit">نعم، أوقفوها</button></form>
            <p class="muted">ما نرسله إليكم بأنفسنا (فاتورة، عرض سعر، عقد) لا يتأثر.</p>
        @endif
    </div>
</div>
</body>
</html>
