<?php
/**
 * Payment voucher (سند صرف): vendor/contractor payment, advance or reimbursement (mPDF).
 *
 * @var array $d  prepared by App\Services\Finance\PayoutPdf::data()
 */
$m = fn ($v) => number_format((float) $v, 2);
?>
<html dir="rtl" lang="ar">
<head>
<style>
    body { font-family: madani; font-size: 10.5pt; color: #1e293b; direction: rtl; }
    .num { font-family: madani; direction: ltr; }
    .doc-title { font-size: 22pt; font-weight: bold; color: #00027C; }
    .band { height: 4pt; background: linear-gradient(to left, #00027C, #0082F6, #00BEF2); margin: 10pt 0 16pt; }
    .box { background: #f4f6fb; border-radius: 6pt; padding: 12pt 14pt; }
    .row td { padding: 6pt 4pt; border-bottom: 0.6pt solid #e2e8f0; vertical-align: top; }
    .k { color: #64748b; width: 28%; }
    .amount { font-size: 20pt; font-weight: bold; color: #00027C; }
    .alloc th { background: #00027C; color: #fff; padding: 5pt; font-size: 9pt; text-align: right; }
    .alloc td { padding: 5pt; border-bottom: 0.6pt solid #e2e8f0; }
    .sign td.s { border-top: 0.8pt solid #64748b; padding-top: 4pt; color: #64748b; font-size: 9pt; }
</style>
</head>
<body>
<table width="100%">
    <tr>
        <td width="50%"><img src="<?= e($d['logo']) ?>" style="height: 44pt;" /></td>
        <td width="50%" style="text-align: left;">
            <div class="doc-title"><?= e($d['title']) ?></div>
            <div style="color: #64748b; font-size: 9.5pt;"><?= e($d['subtitle']) ?></div>
            <div class="num" style="color: #0082F6; font-weight: bold;"><?= e($d['number']) ?></div>
            <div class="num" style="color: #64748b;"><?= e($d['date']) ?></div>
        </td>
    </tr>
</table>
<div class="band"></div>

<div class="box">
    <div style="color: #64748b; font-size: 9pt;">المبلغ</div>
    <div class="amount num" style="text-align: right;"><?= $m($d['amount']) ?> <?= e($d['currency']) ?></div>
</div>

<table width="100%" style="margin-top: 12pt; border-collapse: collapse;">
    <tr class="row"><td class="k">صرفنا إلى</td><td style="font-weight: bold; color: #00027C;"><?= e($d['payee']) ?></td></tr>
    <?php foreach ($d['rows'] as [$k, $v]) { ?>
        <tr class="row"><td class="k"><?= e($k) ?></td><td><?= nl2br(e($v)) ?></td></tr>
    <?php } ?>
</table>

<?php if ($d['lines']) { ?>
<table class="alloc" width="100%" style="margin-top: 14pt; border-collapse: collapse;">
    <thead><tr><th><?= e($d['lines_title']) ?></th><th>البيان</th><th style="text-align: left;">المبلغ</th></tr></thead>
    <tbody>
    <?php foreach ($d['lines'] as $l) { ?>
        <tr>
            <td class="num" style="text-align: right;"><?= e($l['label']) ?></td>
            <td><?= e($l['detail'] ?? '') ?></td>
            <td class="num" style="text-align: left;"><?= $m($l['amount']) ?> <?= e($l['currency'] ?? $d['currency']) ?></td>
        </tr>
    <?php } ?>
    </tbody>
</table>
<?php } ?>

<table class="sign" width="100%" style="margin-top: 44pt; border-collapse: separate; border-spacing: 14pt 0;">
    <tr>
        <td class="s" width="33%">المستلم (الاسم والتوقيع)</td>
        <td class="s" width="33%">المحاسب<?= $d['by'] ? ': '.e($d['by']) : '' ?></td>
        <td class="s" width="33%">الاعتماد والختم</td>
    </tr>
</table>

<?= $d['seal'] ?? '' ?>
</body>
</html>
