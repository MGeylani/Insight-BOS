<?php
/**
 * Client account statement (mPDF). Amounts in USD at each document's exchange rate.
 *
 * @var array $d  prepared by App\Services\Finance\StatementPdf::render()
 */
$m = fn ($v) => number_format((float) $v, 2);
$s = $d['statement'];
?>
<html dir="rtl" lang="ar">
<head>
<style>
    body { font-family: madani; font-size: 9.5pt; color: #1e293b; direction: rtl; }
    .num { font-family: madani; direction: ltr; }
    .doc-title { font-size: 20pt; font-weight: bold; color: #00027C; }
    .band { height: 4pt; background: linear-gradient(to left, #00027C, #0082F6, #00BEF2); margin: 10pt 0 14pt; }
    .sum td { background: #f4f6fb; padding: 8pt 10pt; width: 25%; }
    .sum .k { color: #64748b; font-size: 8.5pt; }
    .sum .v { font-size: 13pt; font-weight: bold; color: #00027C; }
    .rows th { background: #00027C; color: #fff; padding: 5pt 4pt; font-size: 8.5pt; text-align: right; }
    .rows td { padding: 5pt 4pt; border-bottom: 0.6pt solid #e2e8f0; }
    .rows .r { text-align: left; }
    .muted { color: #64748b; }
</style>
</head>
<body>
<table width="100%">
    <tr>
        <td width="50%"><img src="<?= e($d['logo']) ?>" style="height: 44pt;" /></td>
        <td width="50%" style="text-align: left;">
            <div class="doc-title">كشف حساب</div>
            <div style="color: #0082F6; font-weight: bold;"><?= e($d['client']) ?></div>
            <div class="muted">من <span class="num"><?= e($d['from']) ?></span> إلى <span class="num"><?= e($d['to']) ?></span></div>
        </td>
    </tr>
</table>
<div class="band"></div>

<table class="sum" width="100%" style="border-collapse: separate; border-spacing: 4pt;">
    <tr>
        <td><div class="k">الرصيد الافتتاحي</div><div class="v num" style="text-align: right;"><?= $m($s['opening']) ?></div></td>
        <td><div class="k">مدين (فواتير)</div><div class="v num" style="text-align: right;"><?= $m($s['debit']) ?></div></td>
        <td><div class="k">دائن (دفعات)</div><div class="v num" style="text-align: right;"><?= $m($s['credit']) ?></div></td>
        <td><div class="k">الرصيد المستحق</div><div class="v num" style="text-align: right;"><?= $m($s['closing']) ?> USD</div></td>
    </tr>
</table>

<table class="rows" width="100%" style="margin-top: 10pt; border-collapse: collapse;">
    <thead><tr><th>التاريخ</th><th>المستند</th><th>البيان</th><th class="r">المبلغ الأصلي</th><th class="r">مدين</th><th class="r">دائن</th><th class="r">الرصيد</th></tr></thead>
    <tbody>
        <tr><td></td><td></td><td style="font-weight: bold;">الرصيد الافتتاحي</td><td></td><td></td><td></td><td class="r num" style="font-weight: bold;"><?= $m($s['opening']) ?></td></tr>
    <?php foreach ($s['rows'] as $r) { ?>
        <tr>
            <td class="num" style="text-align: right;"><?= e($r['date']) ?></td>
            <td class="num" style="text-align: right;"><?= e($r['number']) ?></td>
            <td><?= e($r['label']) ?></td>
            <td class="r num"><?= $m($r['amount']) ?> <?= e($r['currency']) ?></td>
            <td class="r num"><?= $r['debit_usd'] ? $m($r['debit_usd']) : '' ?></td>
            <td class="r num"><?= $r['credit_usd'] ? $m($r['credit_usd']) : '' ?></td>
            <td class="r num"><?= $m($r['balance_usd']) ?></td>
        </tr>
    <?php } ?>
    </tbody>
</table>
<p class="muted" style="font-size: 8pt; margin-top: 8pt;">المبالغ في أعمدة مدين ودائن والرصيد بالدولار الأمريكي بسعر صرف كل مستند. أُعدّ في <span class="num"><?= e($d['generated']) ?></span>.</p>
<?= $d['seal'] ?? '' ?>

</body>
</html>
