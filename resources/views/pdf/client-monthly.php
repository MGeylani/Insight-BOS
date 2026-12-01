<?php
/**
 * The client's monthly report (mPDF), in the company's identity. Only what the client may see.
 *
 * @var array $d  prepared by App\Services\Reports\ClientMonthlyReport::pdf()
 */
$t = $d['totals'];
$m = fn ($v) => number_format((float) $v, 2);
// Numbers and dates kept left-to-right inside Arabic text (LRE … PDF, as the footer's code).
$num = fn ($v) => "\u{202A}".e((string) $v)."\u{202C}";
// Inside a sentence mPDF reverses 2026-11-01; with slashes it keeps the order.
$inline = fn (string $date) => e(str_replace('-', '/', $date));
$cards = [
    ['المشاريع خلال الشهر', $t['projects']],
    ['مهام أُنجزت', $t['tasks_done']],
    ['مراحل أُنجزت', $t['milestones']],
    ['تسليمات أُرسلت', $t['sent']],
    ['تسليمات اعتُمدت', $t['approved']],
    ['طلباتكم الجديدة', $t['requests']],
];
?>
<html dir="rtl" lang="ar">
<head>
<style>
    body { font-family: madani; font-size: 9.5pt; color: #1e293b; direction: rtl; }
    .doc-title { font-size: 20pt; font-weight: bold; color: #00027C; }
    .band { height: 4pt; background: linear-gradient(to left, #00027C, #0082F6, #00BEF2); margin: 10pt 0 14pt; }
    .muted { color: #64748b; }
    .sum td { background: #f4f6fb; padding: 8pt 10pt; width: 33%; }
    .sum .k { color: #64748b; font-size: 8.5pt; }
    .sum .v { font-size: 15pt; font-weight: bold; color: #00027C; }
    h2 { font-size: 12pt; color: #00027C; margin: 16pt 0 6pt; }
    .rows th { background: #00027C; color: #fff; padding: 5pt 4pt; font-size: 8.5pt; text-align: right; }
    .rows td { padding: 5pt 4pt; border-bottom: 0.6pt solid #e2e8f0; vertical-align: top; }
    .note { color: #64748b; font-size: 8pt; margin-top: 10pt; }
</style>
</head>
<body>
<table width="100%">
    <tr>
        <td width="45%"><img src="<?= e($d['logo']) ?>" style="height: 44pt;" /></td>
        <td width="55%" style="text-align: left;">
            <div class="doc-title">التقرير الشهري</div>
            <div style="color: #0082F6; font-weight: bold;"><?= e($d['client']) ?></div>
            <div class="muted"><?= e($d['label']) ?></div>
        </td>
    </tr>
</table>
<div class="band"></div>

<table class="sum" width="100%" style="border-collapse: separate; border-spacing: 4pt;">
    <?php foreach (array_chunk($cards, 3) as $row) { ?>
    <tr><?php foreach ($row as [$k, $v]) { ?><td><div class="k"><?= e($k) ?></div><div class="v"><?= $num($v) ?></div></td><?php } ?></tr>
    <?php } ?>
</table>

<h2>المشاريع</h2>
<?php if (! $d['projects']) { ?>
    <div class="muted">لا مشاريع خلال هذا الشهر.</div>
<?php } else { ?>
<table class="rows" width="100%" style="border-collapse: collapse;">
    <thead><tr><th width="30%">المشروع</th><th width="12%">الحالة</th><th width="16%">التقدم</th><th width="12%">موعد التسليم</th><th width="10%">مهام أُنجزت</th><th width="20%">مراحل أُنجزت هذا الشهر</th></tr></thead>
    <tbody>
    <?php foreach ($d['projects'] as $p) { ?>
        <tr>
            <td style="font-weight: bold;"><?= e($p['name']) ?></td>
            <td><?= e($p['status']) ?></td>
            <td><?= $p['progress'] !== null ? $num($p['progress'].'%') : '—' ?></td>
            <td><?= $p['due'] ? $num($p['due']) : '—' ?></td>
            <td><?= $num($p['tasks_done']) ?></td>
            <td><?= $p['milestones_done'] ? e(implode('، ', $p['milestones_done'])) : '—' ?></td>
        </tr>
    <?php } ?>
    </tbody>
</table>
<?php } ?>

<?php if ($d['approved']) { ?>
<h2>تسليمات اعتمدتموها</h2>
<table class="rows" width="100%" style="border-collapse: collapse;">
    <thead><tr><th width="50%">التسليم</th><th width="32%">المشروع</th><th width="18%">تاريخ الاعتماد</th></tr></thead>
    <tbody><?php foreach ($d['approved'] as $a) { ?><tr><td><?= e($a['title']) ?></td><td><?= e($a['project'] ?? '—') ?></td><td><?= $num($a['date']) ?></td></tr><?php } ?></tbody>
</table>
<?php } ?>

<?php if ($d['waiting']) { ?>
<h2>بانتظار مراجعتكم الآن</h2>
<table class="rows" width="100%" style="border-collapse: collapse;">
    <thead><tr><th width="50%">التسليم</th><th width="32%">المشروع</th><th width="18%">أُرسل</th></tr></thead>
    <tbody><?php foreach ($d['waiting'] as $a) { ?><tr><td><?= e($a['title']) ?></td><td><?= e($a['project'] ?? '—') ?></td><td><?= $num($a['date']) ?></td></tr><?php } ?></tbody>
</table>
<div class="note">اعتمادكم أو ملاحظاتكم من بوابة العملاء تساعدنا على التسليم في الموعد.</div>
<?php } ?>

<?php if ($d['next']) { ?>
<h2>المراحل القادمة</h2>
<table class="rows" width="100%" style="border-collapse: collapse;">
    <thead><tr><th width="50%">المرحلة</th><th width="32%">المشروع</th><th width="18%">الموعد</th></tr></thead>
    <tbody><?php foreach ($d['next'] as $a) { ?><tr><td><?= e($a['title']) ?></td><td><?= e($a['project'] ?? '—') ?></td><td><?= $num($a['due']) ?></td></tr><?php } ?></tbody>
</table>
<?php } ?>

<?php if ($f = $d['finance']) { ?>
<h2>الفواتير والحساب</h2>
<?php if ($f['invoices']) { ?>
<table class="rows" width="100%" style="border-collapse: collapse;">
    <thead><tr><th width="18%">الفاتورة</th><th width="36%">البيان</th><th width="14%">التاريخ</th><th width="18%">المبلغ</th><th width="14%">الحالة</th></tr></thead>
    <tbody><?php foreach ($f['invoices'] as $i) { ?><tr><td><?= $num($i['number']) ?></td><td><?= e($i['title']) ?></td><td><?= $num($i['date']) ?></td><td><?= $num($m($i['total']).' '.$i['currency']) ?></td><td><?= e($i['status']) ?></td></tr><?php } ?></tbody>
</table>
<?php } else { ?><div class="muted">لا فواتير صدرت هذا الشهر.</div><?php } ?>
<table class="sum" width="100%" style="border-collapse: separate; border-spacing: 4pt; margin-top: 8pt;">
    <tr>
        <td><div class="k">فواتير الشهر</div><div class="v" style="font-size: 12pt;"><?= $num($m($f['invoiced_usd'])) ?> <span style="font-size: 8pt;">USD</span></div></td>
        <td><div class="k">دفعاتكم هذا الشهر</div><div class="v" style="font-size: 12pt;"><?= $num($m($f['paid_usd'])) ?> <span style="font-size: 8pt;">USD</span></div></td>
        <td><div class="k">الرصيد المستحق اليوم</div><div class="v" style="font-size: 12pt;"><?= $num($m($f['balance']['due'])) ?> <span style="font-size: 8pt;">USD</span></div></td>
    </tr>
</table>
<?php } ?>

<div class="note">من <?= $inline($d['from']) ?> إلى <?= $inline($d['to']) ?>. التقدم والرصيد والتسليمات المنتظرة كما هي يوم إعداد التقرير (<?= $inline($d['generated']) ?>). لأي استفسار ردّوا على رسالة التقرير أو اكتبوا لنا من بوابة العملاء.</div>
<div class="note" style="color: #481C4E; font-weight: bold;"><?= e($d['company']) ?></div>
</body>
</html>
