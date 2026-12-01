<?php
/**
 * Any report of the reports module (mPDF): title, filters, summary cards and one table per section.
 *
 * @var array $d  prepared by App\Services\Reports\Reports::pdf()
 */
use App\Services\Reports\Reports;

$res = $d['result'];
$t = fn ($v, $f) => e(Reports::text($v, $f ?? 'text'));
$numeric = fn ($f) => in_array($f, ['int', 'money', 'hours', 'days', 'percent'], true);
$tones = ['good' => '#047857', 'bad' => '#b91c1c', 'warn' => '#b45309'];
$cards = array_chunk($res['summary'], 3);
?>
<html dir="rtl" lang="ar">
<head>
<style>
    body { font-family: madani; font-size: 9pt; color: #1e293b; direction: rtl; }
    .num { font-family: madani; direction: ltr; }
    .doc-title { font-size: 19pt; font-weight: bold; color: #00027C; }
    .band { height: 4pt; background: linear-gradient(to left, #00027C, #0082F6, #00BEF2); margin: 10pt 0 12pt; }
    .muted { color: #64748b; }
    .sum td { background: #f4f6fb; padding: 7pt 9pt; width: 33%; vertical-align: top; }
    .sum .k { color: #64748b; font-size: 8pt; }
    .sum .v { font-size: 13pt; font-weight: bold; color: #00027C; }
    .sum .h { color: #94a3b8; font-size: 7.5pt; }
    h2 { font-size: 11.5pt; color: #00027C; margin: 16pt 0 5pt; }
    .rows th { background: #00027C; color: #fff; padding: 4pt 3pt; font-size: 7.8pt; text-align: right; font-weight: bold; }
    .rows td { padding: 3.5pt 3pt; border-bottom: 0.6pt solid #e2e8f0; font-size: 8.2pt; }
    .rows .r { text-align: left; }
    .rows .tot td { background: #f1f5f9; font-weight: bold; }
    .note { color: #64748b; font-size: 7.8pt; margin-top: 3pt; }
</style>
</head>
<body>
<table width="100%">
    <tr>
        <td width="45%"><img src="<?= e($d['logo']) ?>" style="height: 40pt;" /></td>
        <td width="55%" style="text-align: left;">
            <div class="doc-title"><?= e($d['title']) ?></div>
            <?php if ($d['subtitle']) { ?><div style="color: #0082F6; font-weight: bold;"><?= e($d['subtitle']) ?></div><?php } ?>
            <?php foreach ($d['describe'] as $line) { ?><div class="muted"><?= e(preg_replace('/(?<=\d)-(?=\d)/', '/', $line)) ?></div><?php } ?>
        </td>
    </tr>
</table>
<div class="band"></div>

<?php if ($cards) { ?>
<table class="sum" width="100%" style="border-collapse: separate; border-spacing: 4pt;">
    <?php foreach ($cards as $chunk) { ?>
    <tr>
        <?php foreach ($chunk as $s) { ?>
        <td>
            <div class="k"><?= e($s['label']) ?></div>
            <div class="v" style="text-align: right;<?= isset($s['tone'], $tones[$s['tone']]) ? ' color: '.$tones[$s['tone']].';' : '' ?>"><bdo dir="ltr"><?= $t($s['value'], $s['format'] ?? 'int') ?></bdo><?= ($s['format'] ?? '') === 'money' && $s['value'] !== null ? ' <span style="font-size: 8pt;">USD</span>' : '' ?></div>
            <?php if (! empty($s['hint'])) { ?><div class="h"><?= e($s['hint']) ?></div><?php } ?>
        </td>
        <?php } ?>
        <?php for ($i = count($chunk); $i < 3; $i++) { ?><td style="background: none;"></td><?php } ?>
    </tr>
    <?php } ?>
</table>
<?php } ?>

<?php foreach ($res['sections'] as $sec) { ?>
    <h2><?= e($sec['title']) ?></h2>
    <?php if (! $sec['rows']) { ?>
        <div class="muted">لا بيانات.</div>
    <?php } else { ?>
    <table class="rows" width="100%" style="border-collapse: collapse;" repeat_header="1">
        <?php
        // Even widths: text columns twice a number column, the first (the row's name) three times.
        $weights = array_map(fn ($c, $i) => $i === 0 ? 3 : ($numeric($c['format'] ?? 'text') ? 1 : 2), $sec['columns'], array_keys($sec['columns']));
        $unit = 100 / max(1, array_sum($weights));
        ?>
        <thead><tr><?php foreach ($sec['columns'] as $i => $c) { ?><th width="<?= round($weights[$i] * $unit, 1) ?>%"<?= $numeric($c['format'] ?? 'text') ? ' class="r"' : '' ?>><?= e($c['label']) ?></th><?php } ?></tr></thead>
        <tbody>
        <?php foreach ($sec['rows'] as $row) { ?>
            <tr>
            <?php foreach ($sec['columns'] as $c) { $f = $c['format'] ?? 'text'; $v = $row[$c['key']] ?? null; ?>
                <?php if ($numeric($f)) { ?>
                    <td class="r num"><bdo dir="ltr"><?= $t($v, $f) ?></bdo></td>
                <?php } elseif ($f === 'badge') { ?>
                    <td style="<?= isset($row['tone'], $tones[$row['tone']]) ? 'color: '.$tones[$row['tone']].'; font-weight: bold;' : '' ?>"><?= $t($v, 'text') ?></td>
                <?php } elseif ($f === 'date') { ?>
                    <td class="num" style="text-align: right;"><?= $t($v, 'text') ?></td>
                <?php } else { ?>
                    <td><?= $t($v, 'text') ?></td>
                <?php } ?>
            <?php } ?>
            </tr>
        <?php } ?>
        <?php if (! empty($sec['totals'])) { ?>
            <tr class="tot">
            <?php foreach ($sec['columns'] as $c) { $f = $c['format'] ?? 'text'; $v = $sec['totals'][$c['key']] ?? null; ?>
                <td<?= $numeric($f) ? ' class="r num"' : '' ?>><?= $v === null ? '' : $t($v, $numeric($f) ? $f : 'text') ?></td>
            <?php } ?>
            </tr>
        <?php } ?>
        </tbody>
    </table>
    <?php } ?>
    <?php if (! empty($sec['note'])) { ?><div class="note"><?= e($sec['note']) ?></div><?php } ?>
<?php } ?>

<?php foreach ($res['notes'] as $n) { ?><div class="note" style="margin-top: 8pt;"><?= e($n) ?></div><?php } ?>
<div class="note" style="margin-top: 10pt;">المبالغ بالدولار الأمريكي · أُعدّ في <span class="num"><?= e($d['generated']) ?></span></div>
</body>
</html>
