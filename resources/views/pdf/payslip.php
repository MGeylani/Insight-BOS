<?php
/**
 * Payslips (mPDF), one page each. Amounts in USD. Printed by finance and signed by the employee on receipt.
 *
 * @var list<array> $slips  each prepared by App\Services\Hr\PayslipPdf::data()
 */
$m = fn ($v) => number_format((float) $v, 2);
// Dates and numbers kept left-to-right inside Arabic text (mPDF honours LRE … PDF, not CSS direction on spans).
$ltr = fn ($v) => "\u{202A}".e($v)."\u{202C}";
?>
<html dir="rtl" lang="ar">
<head>
<style>
    body { font-family: madani; font-size: 10pt; color: #1e293b; direction: rtl; }
    .num { font-family: madani; direction: ltr; }
    .doc-title { font-size: 20pt; font-weight: bold; color: #00027C; }
    .band { height: 4pt; background: linear-gradient(to left, #00027C, #0082F6, #00BEF2); margin: 10pt 0 14pt; }
    .who td { padding: 4pt 6pt; }
    .k { color: #64748b; font-size: 8.5pt; }
    .v { font-weight: bold; color: #00027C; }
    .items th { padding: 6pt; font-size: 9pt; text-align: right; color: #fff; }
    .items td { padding: 5pt 6pt; border-bottom: 0.6pt solid #e2e8f0; vertical-align: top; }
    .items .r { text-align: left; white-space: nowrap; }
    .detail { color: #64748b; font-size: 8pt; }
    .tot td { background: #f4f6fb; font-weight: bold; padding: 6pt; }
    .net { background: #00027C; color: #fff; padding: 12pt 14pt; border-radius: 6pt; }
    .muted { color: #64748b; font-size: 8.5pt; }
    .sign td.s { border-top: 0.8pt solid #64748b; padding-top: 4pt; color: #64748b; font-size: 9pt; }
</style>
</head>
<body>
<?php foreach ($slips as $n => $d) {
    $rows = max(count($d['earnings']), count($d['deductions'])); ?>
<?php if ($n > 0) { ?><pagebreak /><?php } ?>
<table width="100%">
    <tr>
        <td width="50%"><img src="<?= e($d['logo']) ?>" style="height: 44pt;" /></td>
        <td width="50%" style="text-align: left;">
            <div class="doc-title">قسيمة راتب</div>
            <div style="color: #0082F6; font-weight: bold; font-size: 12pt;"><?= e($d['month']) ?></div>
            <div class="muted"><?= $d['delivered'] ? 'سُلِّم في '.$ltr($d['delivered_on']) : 'الصرف المقرر '.$ltr($d['pay_date']) ?></div>
        </td>
    </tr>
</table>
<div class="band"></div>

<table class="who" width="100%" style="background: #f4f6fb; border-radius: 6pt;">
    <tr>
        <td width="34%"><div class="k">الموظف</div><div class="v" style="font-size: 12pt;"><?= e($d['name']) ?></div></td>
        <td width="22%"><div class="k">الرقم الوظيفي</div><div class="v num" style="text-align: right;"><?= e($d['number'] ?: '—') ?></div></td>
        <td width="22%"><div class="k">المسمى</div><div class="v"><?= e($d['job'] ?: '—') ?></div></td>
        <td width="22%"><div class="k">القسم</div><div class="v"><?= e($d['department'] ?: '—') ?></div></td>
    </tr>
    <tr>
        <td><div class="k">طريقة الصرف</div><div><?= e($d['method'] ?: '—') ?><?= $d['payout'] ? '<div class="muted">'.e($d['payout']).'</div>' : '' ?></div></td>
        <td><div class="k">أيام العمل في الشهر</div><div class="num" style="text-align: right;"><?= $d['work_days'] ?></div></td>
        <td><div class="k">الأيام المستحقة</div><div class="num" style="text-align: right;"><?= $d['employed_days'] ?> / 30</div></td>
        <td><div class="k">أجر اليوم</div><div class="num" style="text-align: right;"><?= $m($d['day_rate']) ?> USD</div></td>
    </tr>
</table>

<table class="items" width="100%" style="margin-top: 14pt; border-collapse: collapse;">
    <thead>
        <tr>
            <th style="background: #0082F6;" width="34%">المستحقات</th><th style="background: #0082F6;" class="r" width="15%">USD</th>
            <th style="background: #481C4E;" width="36%">الخصومات</th><th style="background: #481C4E;" class="r" width="15%">USD</th>
        </tr>
    </thead>
    <tbody>
    <?php for ($i = 0; $i < $rows; $i++) {
        $e = $d['earnings'][$i] ?? null;
        $x = $d['deductions'][$i] ?? null; ?>
        <tr>
            <td><?= $e ? e($e['label']).($e['detail'] ? '<div class="detail">'.e($e['detail']).'</div>' : '') : '' ?></td>
            <td class="r num"><?= $e ? $m($e['amount']) : '' ?></td>
            <td><?= $x ? e($x['label']).($x['detail'] ? '<div class="detail">'.e($x['detail']).'</div>' : '') : '' ?></td>
            <td class="r num"><?= $x ? $m($x['amount']) : '' ?></td>
        </tr>
    <?php } ?>
        <tr class="tot">
            <td>مجموع المستحقات</td><td class="r num"><?= $m($d['total_earnings']) ?></td>
            <td>مجموع الخصومات</td><td class="r num"><?= $d['total_deductions'] ? $m($d['total_deductions']) : '—' ?></td>
        </tr>
    </tbody>
</table>

<table width="100%" style="margin-top: 14pt;">
    <tr>
        <td class="net">
            <table width="100%"><tr>
                <td style="color: #fff; font-size: 12pt;">صافي الراتب</td>
                <td class="num" style="color: #fff; font-size: 20pt; font-weight: bold; text-align: left;"><?= $m($d['net']) ?> <?= e($d['currency']) ?></td>
            </tr></table>
        </td>
    </tr>
</table>

<p class="muted" style="margin-top: 12pt;">
    المبالغ بالدولار الأمريكي، وأجر اليوم هو الراتب الشهري مع البدلات مقسوماً على 30.
    <?php if ($d['salary_currency'] && $d['salary_currency'] !== $d['currency']) { ?>
        الراتب في الملف <?= $ltr($m($d['salary']).' '.$d['salary_currency']) ?> حُوِّل بسعر <?= $ltr(rtrim(rtrim(number_format($d['fx'], 4), '0'), '.')) ?> للدولار.
    <?php } ?>
    تاريخ الطباعة: <?= $ltr($d['generated']) ?>
</p>

<div style="margin-top: 18pt; border: 0.8pt solid #cbd5e1; border-radius: 6pt; padding: 10pt 12pt;">
    <div style="font-weight: bold; color: #00027C;">إقرار بالاستلام</div>
    <div style="margin-top: 4pt;">
        أقرّ أنا <b><?= e($d['name']) ?></b> باستلام صافي راتبي عن شهر <?= e($d['month']) ?> وقدره <?= $ltr($m($d['net']).' '.$d['currency']) ?>
        <?= $d['method'] ? '('.e($d['method']).')' : '' ?>، وأن البنود أعلاه صحيحة.
    </div>
    <table class="sign" width="100%" style="margin-top: 36pt; border-collapse: separate; border-spacing: 14pt 0;">
        <tr>
            <td class="s" width="33%">توقيع الموظف</td>
            <td class="s" width="33%">تاريخ الاستلام</td>
            <td class="s" width="33%">المحاسب<?= $d['delivered_by'] ? ': '.e($d['delivered_by']) : '' ?></td>
        </tr>
    </table>
</div>
<?= $d['seal'] ?? '' ?>
<?php } ?>
</body>
</html>
