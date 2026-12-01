<?php

namespace App\Services\Import;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Assets\Assets;
use App\Services\Finance\Invoices;
use App\Services\Hr\Employees;
use App\Support\Xlsx;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Import from Excel / CSV at launch: clients (with a first contact), contacts, employees, services, assets,
 * opening balances of accounts and opening receivables.
 *
 * Two steps: preview() reads the sheet, matches the header row to the known columns, validates every row and marks
 * the ones that already exist; run() creates the rows that are ready. Nothing is updated or deleted: a row that
 * already exists is skipped.
 */
class Importer
{
    public const TYPES = [
        'clients' => 'العملاء',
        'contacts' => 'جهات الاتصال',
        'employees' => 'الموظفون',
        'services' => 'الخدمات',
        'assets' => 'الأصول',
        'accounts' => 'الأرصدة الافتتاحية للحسابات',
        'receivables' => 'الذمم الافتتاحية (مستحقات على العملاء)',
    ];

    /**
     * Columns of each type: key => [label, required, example, aliases...].
     *
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function columns(string $type): array
    {
        return match ($type) {
            'clients' => [
                'name' => ['اسم العميل', true, 'منبر منظمات المجتمع المدني ULFED'],
                'legal_name' => ['الاسم القانوني', false, ''],
                'type' => ['النوع', false, 'منظمة / جمعية'],
                'industry' => ['القطاع', false, 'مجتمع مدني'],
                'email' => ['البريد', false, 'info@ulfed.org'],
                'phone' => ['الهاتف', false, '+90 500 000 00 00'],
                'website' => ['الموقع', false, 'ulfed.org'],
                'country' => ['الدولة', false, 'تركيا'],
                'city' => ['المدينة', false, 'إسطنبول'],
                'address' => ['العنوان', false, ''],
                'tax_number' => ['الرقم الضريبي', false, ''],
                'currency' => ['العملة', false, 'USD'],
                'notes' => ['ملاحظات', false, ''],
                'contact_name' => ['جهة الاتصال', false, 'سارة أحمد'],
                'contact_title' => ['صفة جهة الاتصال', false, 'مديرة التواصل'],
                'contact_email' => ['بريد جهة الاتصال', false, 'sara@ulfed.org'],
                'contact_phone' => ['هاتف جهة الاتصال', false, ''],
            ],
            'contacts' => [
                'client' => ['العميل', true, 'منبر منظمات المجتمع المدني ULFED'],
                'name' => ['الاسم', true, 'سارة أحمد'],
                'job_title' => ['الصفة', false, 'مديرة التواصل'],
                'email' => ['البريد', false, 'sara@ulfed.org'],
                'phone' => ['الهاتف', false, ''],
                'whatsapp' => ['واتساب', false, ''],
                'is_primary' => ['أساسي', false, 'نعم'],
                'notes' => ['ملاحظات', false, ''],
            ],
            'employees' => [
                'name' => ['الاسم', true, 'أحمد المصمم'],
                'email' => ['البريد', true, 'ahmad@insightpromedia.com'],
                'phone' => ['الهاتف', false, ''],
                'job_title' => ['المسمى الوظيفي', false, 'مصمم غرافيك'],
                'department' => ['القسم', false, 'التصميم'],
                'employment_type' => ['نوع التوظيف', false, 'دوام كامل'],
                'hire_date' => ['تاريخ المباشرة', false, '2025-03-01'],
                'pay_type' => ['نوع الأجر', false, 'راتب شهري'],
                'base_salary' => ['الراتب الأساسي', false, '800'],
                'allowances' => ['البدلات', false, '100'],
                'pay_currency' => ['عملة الراتب', false, 'USD'],
                'hourly_cost' => ['تكلفة الساعة', false, ''],
                'can_login' => ['يدخل النظام', false, 'نعم'],
            ],
            'services' => [
                'name' => ['الخدمة', true, 'إدارة منصات التواصل'],
                'category' => ['التصنيف', true, 'سوشال ميديا'],
                'price' => ['السعر', true, '500'],
                'currency' => ['العملة', false, 'USD'],
                'unit' => ['الوحدة', false, 'شهر'],
                'description' => ['الوصف', false, ''],
            ],
            'assets' => [
                'name' => ['الأصل', true, 'كاميرا Sony A7 IV'],
                'category' => ['الفئة', true, 'كاميرات وتصوير'],
                'brand' => ['الماركة', false, 'Sony'],
                'model' => ['الموديل', false, 'A7 IV'],
                'serial' => ['الرقم التسلسلي', false, 'SN123456'],
                'purchase_date' => ['تاريخ الشراء', false, '2025-01-15'],
                'cost' => ['التكلفة', false, '2400'],
                'currency' => ['العملة', false, 'USD'],
                'condition' => ['الحالة', false, 'جيد'],
                'location' => ['المكان', false, 'المكتب'],
                'notes' => ['ملاحظات', false, ''],
            ],
            'accounts' => [
                'name' => ['الحساب', true, 'صندوق المكتب'],
                'type' => ['النوع', false, 'صندوق نقدي'],
                'currency' => ['العملة', false, 'USD'],
                'opening_balance' => ['الرصيد الافتتاحي', true, '1500'],
                'opening_date' => ['تاريخ الرصيد', false, '2026-12-31'],
                'details' => ['تفاصيل', false, ''],
            ],
            'receivables' => [
                'client' => ['العميل', true, 'منبر منظمات المجتمع المدني ULFED'],
                'amount' => ['المبلغ المستحق', true, '750'],
                'currency' => ['العملة', false, 'USD'],
                'date' => ['تاريخ الاستحقاق الأصلي', false, '2026-11-15'],
                'due_date' => ['يُسدَّد قبل', false, '2026-12-31'],
                'description' => ['البيان', false, 'رصيد افتتاحي: تصاميم تشرين الأول'],
            ],
            default => throw ValidationException::withMessages(['type' => 'نوع استيراد غير معروف.']),
        };
    }

    /** A workbook with the header row and one example row. Returns the path of a temporary file. */
    public static function template(string $type): string
    {
        $cols = self::columns($type);
        $x = new Xlsx;
        $s = $x->sheet(self::TYPES[$type]);
        $s->row(array_map(fn ($c) => $c[0].($c[1] ? ' *' : ''), array_values($cols)), ['bold' => true, 'fill' => '00027C', 'color' => 'FFFFFF', 'border' => true, 'align' => 'center']);
        $s->row(array_map(fn ($c) => $c[2], array_values($cols)), ['color' => '64748B']);
        $path = tempnam(sys_get_temp_dir(), 'bos-import-').'.xlsx';
        $x->save($path);

        return $path;
    }

    /**
     * @param  list<list<string>>  $sheet  first row = headers
     * @return array{type: string, columns: list<array{key: string, label: string, required: bool}>, rows: list<array<string, mixed>>, counts: array<string, int>, unknown: list<string>, missing: list<string>}
     */
    public static function preview(string $type, array $sheet): array
    {
        $cols = self::columns($type);
        $headers = array_shift($sheet) ?? [];
        $norm = fn (string $s) => preg_replace('/[\s_\-*:()\/\\\\.]+/u', '', mb_strtolower(trim($s)));
        $lookup = [];
        foreach ($cols as $key => $c) {
            $lookup[$norm($key)] = $key;
            $lookup[$norm($c[0])] = $key;
        }
        $map = [];
        $unknown = [];
        foreach ($headers as $i => $h) {
            $k = $lookup[$norm((string) $h)] ?? null;
            if ($k && ! in_array($k, $map, true)) {
                $map[$i] = $k;
            } elseif (trim((string) $h) !== '') {
                $unknown[] = (string) $h;
            }
        }
        $missing = array_values(array_map(fn ($k) => $cols[$k][0], array_filter(array_keys($cols), fn ($k) => $cols[$k][1] && ! in_array($k, $map, true))));

        $ctx = self::context($type);
        $seen = [];
        $rows = [];
        foreach ($sheet as $n => $cells) {
            $raw = [];
            foreach ($map as $i => $key) {
                $raw[$key] = trim((string) ($cells[$i] ?? ''));
            }
            // The example row of the template, left in by mistake.
            if ($raw && $raw == array_intersect_key(array_map(fn ($c) => $c[2], $cols), $raw)) {
                continue;
            }
            [$data, $errors] = self::clean($type, $raw, $cols, $ctx);
            $dup = $errors ? null : self::duplicate($type, $data, $ctx);
            $sig = self::signature($type, $data);
            if (! $errors && ! $dup && $sig !== null) {
                if (isset($seen[$sig])) {
                    $dup = 'مكرر في الملف (الصف '.$seen[$sig].')';
                } else {
                    $seen[$sig] = $n + 2;
                }
            }
            $rows[] = ['n' => $n + 2, 'data' => $data, 'raw' => $raw, 'errors' => $errors, 'duplicate' => $dup, 'status' => $errors ? 'error' : ($dup ? 'duplicate' : 'ok')];
        }
        if ($missing) {
            foreach ($rows as &$r) {
                $r['status'] = 'error';
            }
            unset($r);
        }

        return [
            'type' => $type,
            'columns' => array_values(array_map(fn ($k) => ['key' => $k, 'label' => $cols[$k][0], 'required' => $cols[$k][1]], array_values(array_unique($map)))),
            'rows' => $rows,
            'counts' => ['ok' => count(array_filter($rows, fn ($r) => $r['status'] === 'ok')), 'duplicate' => count(array_filter($rows, fn ($r) => $r['status'] === 'duplicate')),
                'error' => count(array_filter($rows, fn ($r) => $r['status'] === 'error')), 'total' => count($rows)],
            'unknown' => $unknown,
            'missing' => $missing,
        ];
    }

    /**
     * Create the rows that are ready. Each row stands alone: one that fails is reported and the rest go on.
     *
     * @param  array<string, mixed>  $preview  from preview()
     * @return array{created: int, skipped: int, failed: list<array{n: int, error: string}>}
     */
    public static function run(array $preview, User $by): array
    {
        $type = $preview['type'];
        $ctx = self::context($type);
        $created = 0;
        $failed = [];
        foreach ($preview['rows'] as $row) {
            if ($row['status'] !== 'ok') {
                continue;
            }
            try {
                // Something may have been created since the preview (or by an earlier row).
                if ($dup = self::duplicate($type, $row['data'], $ctx)) {
                    $failed[] = ['n' => $row['n'], 'error' => $dup];

                    continue;
                }
                DB::transaction(fn () => self::create($type, $row['data'], $by, $ctx));
                $created++;
            } catch (ValidationException $e) {
                $failed[] = ['n' => $row['n'], 'error' => collect($e->errors())->flatten()->first() ?? 'تعذّر الحفظ.'];
            } catch (\Throwable $e) {
                report($e);
                $failed[] = ['n' => $row['n'], 'error' => 'خطأ غير متوقع أثناء الحفظ.'];
            }
        }
        ActivityLogger::log('settings.import', null, 'استيراد «'.self::TYPES[$type]."»: أُنشئ {$created}، فشل ".count($failed), ['type' => $type, 'created' => $created, 'failed' => count($failed)]);

        return ['created' => $created, 'skipped' => count($preview['rows']) - $created - count($failed), 'failed' => $failed];
    }

    // ── Per type ───────────────────────────────────────────────────────

    /** Lookups loaded once per import. @return array<string, mixed> */
    private static function context(string $type): array
    {
        $lower = fn ($v) => mb_strtolower(trim((string) $v));

        return [
            'currencies' => Currency::where('is_active', true)->pluck('code')->map(fn ($c) => strtoupper($c))->all(),
            'clients' => in_array($type, ['clients', 'contacts', 'receivables'], true)
                ? Client::get(['id', 'name', 'email', 'currency'])->keyBy(fn ($c) => $lower($c->name)) : collect(),
        ];
    }

    /**
     * @param  array<string, string>  $raw
     * @param  array<string, array{0: string, 1: bool, 2: string}>  $cols
     * @param  array<string, mixed>  $ctx
     * @return array{0: array<string, mixed>, 1: list<string>} [clean data, errors]
     */
    private static function clean(string $type, array $raw, array $cols, array $ctx): array
    {
        $errors = [];
        $d = [];
        foreach ($cols as $key => [$label, $required]) {
            $v = $raw[$key] ?? '';
            if ($required && $v === '') {
                $errors[] = "«{$label}» مطلوب";
            }
            $d[$key] = $v === '' ? null : $v;
        }
        $num = function (string $key) use (&$d, &$errors, $cols) {
            if ($d[$key] === null) {
                return;
            }
            $v = str_replace([',', '٬', ' ', '$'], '', strtr($d[$key], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']));
            if (! is_numeric($v) || (float) $v < 0) {
                $errors[] = "«{$cols[$key][0]}» ليس رقماً صحيحاً";

                return;
            }
            $d[$key] = round((float) $v, 2);
        };
        $date = function (string $key) use (&$d, &$errors, $cols) {
            if ($d[$key] === null) {
                return;
            }
            $v = $d[$key];
            try {
                $c = preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $v, $m) ? Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1]) : Carbon::parse($v);
                $d[$key] = $c->toDateString();
            } catch (\Throwable) {
                $errors[] = "«{$cols[$key][0]}» ليس تاريخاً (اكتبه 2026-12-31)";
            }
        };
        $enum = function (string $key, array $options, ?string $default) use (&$d, &$errors, $cols) {
            if ($d[$key] === null) {
                $d[$key] = $default;

                return;
            }
            $v = mb_strtolower($d[$key]);
            foreach ($options as $k => $label) {
                if ($v === mb_strtolower((string) $k) || $v === mb_strtolower((string) $label)) {
                    $d[$key] = $k;

                    return;
                }
            }
            $errors[] = "«{$cols[$key][0]}»: القيمة «{$d[$key]}» غير معروفة (".implode('، ', $options).')';
        };
        $currency = function (string $key, string $default = 'USD') use (&$d, &$errors, $ctx, $cols) {
            $d[$key] = strtoupper($d[$key] ?? $default);
            if (! in_array($d[$key], $ctx['currencies'], true)) {
                $errors[] = "«{$cols[$key][0]}»: العملة {$d[$key]} غير مفعّلة";
            }
        };
        $email = function (string $key) use (&$d, &$errors, $cols) {
            if ($d[$key] !== null && ! filter_var($d[$key], FILTER_VALIDATE_EMAIL)) {
                $errors[] = "«{$cols[$key][0]}» ليس بريداً صحيحاً";
            }
        };
        $bool = fn (?string $v, bool $default) => $v === null ? $default : in_array(mb_strtolower($v), ['1', 'yes', 'true', 'y', 'نعم', 'اي', 'أي', 'صح'], true);
        $client = function () use (&$d, &$errors, $ctx) {
            if ($d['client'] !== null && ! $ctx['clients']->has(mb_strtolower($d['client']))) {
                $errors[] = "العميل «{$d['client']}» غير موجود (استورد العملاء أولاً، والاسم مطابق تماماً)";
            }
        };

        switch ($type) {
            case 'clients':
                $enum('type', config('crm.client_types'), 'company');
                $currency('currency');
                $email('email');
                $email('contact_email');
                break;
            case 'contacts':
                $client();
                $email('email');
                $d['is_primary'] = $bool($d['is_primary'], false);
                break;
            case 'employees':
                $email('email');
                $enum('employment_type', config('hr.employment_types'), 'full_time');
                $enum('pay_type', config('hr.pay_types'), 'monthly');
                // Paid by the hour or by the task = a contractor, never staff on payroll.
                if ($d['pay_type'] && $d['pay_type'] !== 'monthly') {
                    $d['employment_type'] = 'freelancer';
                }
                $date('hire_date');
                foreach (['base_salary', 'allowances', 'hourly_cost'] as $k) {
                    $num($k);
                }
                $currency('pay_currency');
                $d['can_login'] = $bool($d['can_login'], true);
                break;
            case 'services':
                $num('price');
                $currency('currency');
                break;
            case 'assets':
                $date('purchase_date');
                $num('cost');
                $currency('currency');
                $enum('condition', config('assets.conditions'), 'good');
                break;
            case 'accounts':
                $enum('type', config('finance.account_types'), 'bank');
                $currency('currency');
                $num('opening_balance');
                $date('opening_date');
                break;
            case 'receivables':
                $client();
                $num('amount');
                if (! $errors && (float) $d['amount'] <= 0) {
                    $errors[] = 'المبلغ المستحق أكبر من صفر';
                }
                $currency('currency', $ctx['clients']->get(mb_strtolower((string) $d['client']))?->currency ?? 'USD');
                $date('date');
                $date('due_date');
                $d['description'] ??= 'رصيد افتتاحي';
                break;
        }

        return [$d, $errors];
    }

    /** What makes two rows of the file the same record. */
    private static function signature(string $type, array $d): ?string
    {
        $l = fn ($v) => mb_strtolower(trim((string) $v));

        return match ($type) {
            'clients', 'accounts' => $l($d['name']),
            'contacts' => $l($d['client']).'|'.($d['email'] ? $l($d['email']) : $l($d['name'])),
            'employees' => $l($d['email']),
            'services' => $l($d['category']).'|'.$l($d['name']),
            'assets' => $d['serial'] ? $l($d['serial']) : null,
            default => null,
        };
    }

    /** The existing record this row repeats, described for the preview (null = new). @param array<string, mixed> $ctx */
    private static function duplicate(string $type, array $d, array $ctx): ?string
    {
        $l = fn ($v) => mb_strtolower(trim((string) $v));
        switch ($type) {
            case 'clients':
                $c = Client::withTrashed()->whereRaw('LOWER(name) = ?', [$l($d['name'])])
                    ->when($d['email'], fn ($q) => $q->orWhereRaw('LOWER(email) = ?', [$l($d['email'])]))->first();

                return $c ? "العميل موجود: {$c->name}" : null;
            case 'contacts':
                $client = $ctx['clients']->get($l($d['client']));
                $c = $client ? Contact::where('client_id', $client->id)->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [$l($d['name'])])
                    ->when($d['email'], fn ($w) => $w->orWhereRaw('LOWER(email) = ?', [$l($d['email'])])))->first() : null;

                return $c ? "جهة الاتصال موجودة: {$c->name}" : null;
            case 'employees':
                $u = User::withTrashed()->whereRaw('LOWER(email) = ?', [$l($d['email'])])->first();

                return $u ? "البريد مستخدم: {$u->name}" : null;
            case 'services':
                $s = Service::withTrashed()->whereRaw('LOWER(name) = ?', [$l($d['name'])])
                    ->whereIn('service_category_id', ServiceCategory::whereRaw('LOWER(name) = ?', [$l($d['category'])])->select('id'))->first();

                return $s ? 'الخدمة موجودة في هذا التصنيف' : null;
            case 'assets':
                $a = $d['serial'] ? Asset::withTrashed()->whereRaw('LOWER(serial) = ?', [$l($d['serial'])])->first() : null;

                return $a ? "الرقم التسلسلي مسجَّل: {$a->tag} {$a->name}" : null;
            case 'accounts':
                $a = Account::withTrashed()->whereRaw('LOWER(name) = ?', [$l($d['name'])])->first();

                return $a ? 'الحساب موجود (عدّل رصيده الافتتاحي من صفحة الحسابات)' : null;
            case 'receivables':
                $client = $ctx['clients']->get($l($d['client']));
                $i = $client ? Invoice::where('client_id', $client->id)->where('status', 'issued')->where('title', $d['description'])
                    ->where('total', $d['amount'])->where('currency', $d['currency'])->first() : null;

                return $i ? "مستحق مطابق موجود: {$i->number}" : null;
        }

        return null;
    }

    /** @param array<string, mixed> $d @param array<string, mixed> $ctx */
    private static function create(string $type, array $d, User $by, array &$ctx): void
    {
        $l = fn ($v) => mb_strtolower(trim((string) $v));
        switch ($type) {
            case 'clients':
                $c = Client::create(array_intersect_key($d, array_flip(['name', 'legal_name', 'type', 'industry', 'email', 'phone', 'website', 'country', 'city', 'address', 'tax_number', 'currency', 'notes']))
                    + ['owner_id' => $by->id, 'created_by' => $by->id]);
                ActivityLogger::log('crm.client_created', $c, "إضافة عميل {$c->name} (استيراد)");
                if ($d['contact_name']) {
                    Contact::create(['client_id' => $c->id, 'name' => $d['contact_name'], 'job_title' => $d['contact_title'], 'email' => $d['contact_email'],
                        'phone' => $d['contact_phone'], 'is_primary' => true, 'created_by' => $by->id]);
                }
                break;
            case 'contacts':
                $client = $ctx['clients']->get($l($d['client']));
                if ($d['is_primary']) {
                    Contact::where('client_id', $client->id)->update(['is_primary' => false]);
                }
                Contact::create(array_intersect_key($d, array_flip(['name', 'job_title', 'email', 'phone', 'whatsapp', 'is_primary', 'notes'])) + ['client_id' => $client->id, 'created_by' => $by->id]);
                break;
            case 'employees':
                $dept = $d['department'] ? (Department::whereRaw('LOWER(name) = ?', [$l($d['department'])])->first() ?? Department::create(['name' => $d['department']])) : null;
                Employees::create(
                    ['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'phone' => $d['phone']],
                    array_filter([
                        'job_title' => $d['job_title'], 'department_id' => $dept?->id, 'employment_type' => $d['employment_type'], 'hire_date' => $d['hire_date'],
                        'pay_type' => $d['pay_type'], 'base_salary' => $d['base_salary'], 'allowances' => $d['allowances'], 'pay_currency' => $d['pay_currency'], 'hourly_cost' => $d['hourly_cost'],
                    ], fn ($v) => $v !== null),
                    (bool) $d['can_login'], false, $by, $by->hasPermission('hr.view_salaries'));
                break;
            case 'services':
                $cat = ServiceCategory::whereRaw('LOWER(name) = ?', [$l($d['category'])])->first()
                    ?? ServiceCategory::create(['name' => $d['category'], 'tax_rate' => 0, 'is_active' => true, 'sort' => (int) ServiceCategory::max('sort') + 1]);
                Service::create(['service_category_id' => $cat->id, 'name' => $d['name'], 'description' => $d['description'], 'unit' => $d['unit'],
                    'price' => $d['price'], 'currency' => $d['currency'], 'is_active' => true, 'created_by' => $by->id]);
                break;
            case 'assets':
                $cat = AssetCategory::whereRaw('LOWER(name) = ?', [$l($d['category'])])->first()
                    ?? AssetCategory::create(['name' => $d['category'], 'useful_life_months' => 36, 'salvage_percent' => 0, 'sort' => (int) AssetCategory::max('sort') + 1]);
                Assets::create(array_filter([
                    'name' => $d['name'], 'asset_category_id' => $cat->id, 'brand' => $d['brand'], 'model' => $d['model'], 'serial' => $d['serial'],
                    'purchase_date' => $d['purchase_date'], 'cost' => $d['cost'] ?? 0, 'currency' => $d['currency'], 'condition' => $d['condition'],
                    'location' => $d['location'], 'notes' => $d['notes'], 'useful_life_months' => $cat->useful_life_months,
                ], fn ($v) => $v !== null), $by);
                break;
            case 'accounts':
                $a = Account::create(['name' => $d['name'], 'type' => $d['type'], 'currency' => $d['currency'], 'opening_balance' => $d['opening_balance'] ?? 0,
                    'opening_date' => $d['opening_date'] ?? today()->toDateString(), 'details' => $d['details'], 'is_active' => true, 'created_by' => $by->id]);
                ActivityLogger::log('finance.account_created', $a, "حساب {$a->name} برصيد افتتاحي {$a->opening_balance} {$a->currency} (استيراد)");
                break;
            case 'receivables':
                // An opening receivable is an issued invoice with one untaxed line, dated when it fell due.
                $client = $ctx['clients']->get($l($d['client']));
                $invoice = Invoices::saveDraft(new Invoice(['created_by' => $by->id]), [
                    'client_id' => $client->id, 'title' => $d['description'], 'currency' => $d['currency'], 'issue_date' => $d['date'] ?? today()->toDateString(),
                    'due_date' => $d['due_date'], 'owner_id' => $by->id, 'notes' => 'رصيد افتتاحي مستورد عند الإطلاق.',
                ], [['name' => $d['description'], 'quantity' => 1, 'unit_price' => $d['amount'], 'discount_percent' => 0]]);
                Invoices::issue($invoice, $by);
                break;
        }
    }
}
