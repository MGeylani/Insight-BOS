# Insight BOS — ملف التسليم بين الجلسات

اقرأ هذا الملف أولاً في أي جلسة عمل جديدة. المواصفات الكاملة (مع القرارات والتعليقات) في المستند:
https://claude.ai/artifact/2VxciFCPhhQuCPQFdS8hZT

## الحالة الحالية (2026-11-30)

- **المرحلة 1 منتهية ومنشورة** على https://test.insightpromedia.com (Plesk، PHP 8.3، Laravel Toolkit يسحب فرع `deploy`).
- **المرحلة 2 منتهية ومدموجة في `main`** (CRM، عروض الأسعار، العقود، المشاريع، التخزين).
- **المرحلة 3أ (المهام) منتهية ومدموجة في `main`** وجرّبها المستخدم يدوياً.
- **المرحلة 3ب مبنية بالكامل وتنتظر الدمج بالترتيب، فرع لكل خطوة، كل فرع مبني على الذي قبله (الأول على `main`)، ولا تبدأ خطوة قبل أن يصبح CI للسابقة أخضر:**
  1. `phase-3b-fields` ← الحقول المخصصة وأنواع المهام ✅
  2. `phase-3b-deps` ← الاعتماديات والروابط، عرض Gantt، المهام المتكررة ✅
  3. `phase-3b-workload` ← ضغط العمل (سعة الموظف)، الخط الزمني للفريق، جداول الساعات الأسبوعية واعتمادها ✅
  4. `phase-3b-automation` ← القوالب (مهمة، قائمة، مشروع) والأتمتة (مُشغِّل ← شرط ← إجراء) + الأتمتة الجاهزة للوكالة ✅
  5. `phase-3b-intake` ← نماذج الاستقبال (Form View) والتدقيق على الصور والفيديو (Proofing) ✅
  6. `phase-3b-guests` ← صلاحيات على مستوى العميل/المشروع والضيوف ✅
  إن انقطع العمل: ابدأ من آخر فرع موجود على GitHub واقرأ قسمه أدناه. المستخدم يدمج بالترتيب عبر PR ثم يشغّل `migrate --force` و`db:seed --force` و`config:cache`.
- **ملاحظات المستخدم بعد تجربة 3ب** في الفرع `phase-3b-notes` (على `main`) ✅ — انظر قسمها أدناه.
- **المرحلة 4 (المالية)**، فرع لكل خطوة مبني على الذي قبله (الأول على `phase-3b-notes`)، بنفس القواعد:
  1. `phase-4-invoices` ← الفواتير (من دفعات العقود، العروض المقبولة، الساعات المعتمدة)، PDF، مسودات تلقائية للعقود الشهرية ✅
  2. `phase-4-payments` ← الحسابات النقدية والبنكية والتحويلات، سندات القبض وتسويتها على الفواتير، الاسترداد والعكس، كشف حساب العميل وأعمار الذمم، تذكير المتأخرة ✅
  3. `phase-4-expenses` ← المصروفات واعتمادها، الموردون وفواتيرهم والمستحقات لهم، السلف والنثريات ✅
  4. `phase-4-budgets` ← مراكز التكلفة والميزانيات وبنودها وتنبيه الانحراف، ربحية المشروع ✅
  5. `phase-4-reports` ← التدفق النقدي، الأرباح والخسائر، الربحية (مشروع/عميل/خدمة/موظف)، لوحة المالية، تصدير Excel ✅
  **المرحلة 4 منتهية ومدموجة في `main`.**
- **المرحلة 5 (الموارد البشرية والأصول)**، فرع لكل خطوة مبني على الذي قبله (الأول على `main`)، وكل PR موجّه إلى `main` ويُدمج بالترتيب بعد نجاح CI:
  1. `phase-5-employees` ← الأقسام والفرق، ملف الموظف (1:1 مع المستخدم)، المستقلون، الوثائق، قوائم التهيئة والمغادرة ✅
  2. `phase-5-attendance` ← الحضور والانصراف، الإجازات بأرصدة واعتماد وتقويم غياب، سجل العمل اليومي بتقييم، الحضور الفعلي (متصل) ✅
  3. `phase-5-performance` ← تقييم الأداء الدوري والأهداف (KPIs) ✅
  4. `phase-5-assets` ← سجل الأصول برمز وQR، العهد، الإهلاك والقيمة الدفترية، الضمان والتخلص ✅
  5. `phase-5-asset-ops` ← حجز المعدات بلا تعارض، الصيانة، الاشتراكات والتراخيص وتنبيهات التجديد ✅
  6. `phase-5-hr-settings` ← (بطلب المستخدم بعد مراجعة الخطوات) جدول دوام مؤرَّخ وعطل رسمية، تعويض التأخير وخصمه (اختياريان)، الخروج المبكر، أرصدة شهرية وبالساعات، الموقع الجغرافي مقابل أماكن العمل، صفحة سياسة الخصوصية ✅
  **المرحلة 5 مبنية بالكامل** وتنتظر الدمج بالترتيب (PR #24 ثم #25 ثم #26 ثم #27 ثم #28 ثم #29). بعد الدمج: `migrate --force` ثم `db:seed --force` (أنواع الإجازات وفئات الأصول وتسلسلا EMP وAST) ثم `config:cache`. امنح «الموارد البشرية» و«مسؤول أصول» من قوالب الصلاحيات حسب الحاجة.
- **المرحلة 6 (التواصل واللوحات وبوابة العميل)**، فرع لكل خطوة مبني على الذي قبله (الأول على `main`)، وكل PR موجّه إلى `main` ويُدمج بالترتيب بعد نجاح CI:
  1. `phase-6-chat` ← الدردشة: قناة عامة للجميع، قنوات عامة وخاصة، قناة لكل قسم ولكل مشروع تُنشأ تلقائياً، رسائل خاصة، نقاشات (ردود)، مرفقات وإشارات @ وتفاعلات، غير المقروء والكتم، البحث، تحويل رسالة إلى مهمة ✅
  2. `phase-6-announcements` ← الإعلانات والتعاميم: جمهور (الجميع، أقسام، فرق، أشخاص)، تثبيت، تأكيد اطلاع بموعد، تتبّع من قرأ ومن أكّد وتذكيرهم، مرفقات ✅
  3. `phase-6-dashboards` ← لوحة القيادة ببطاقات حسب الصلاحية (لي: مهامي، يومي، بانتظار اعتمادي، الإعلانات، الرسائل؛ للإدارة: المالية، الإيراد 12 شهراً، المبيعات، صحة المشاريع، استغلال الفريق، حضور اليوم، الأصول، أسعار الصرف) يرتّبها ويخفيها كل شخص ✅
  4. `phase-6-portal` ← بوابة العميل بهوية Insight Media: حسابات بوابة لجهات اتصال العميل، تقدّم المشاريع ومراحلها، **التسليمات واعتمادها** بنسخ وتعليقات على الملف وجولات تعديل من العقد وتنبيه التجاوز، رابط مراجعة مؤقت بلا حساب، الفواتير والرصيد وكشف الحساب، طلب جديد يصبح العميل صاحبه، مكتبة الملفات؛ ووصفات الأتمتة («بانتظار العميل ← إرسال للمراجعة»، «قرار العميل ← الحالة»)، واعتماد تسليم مرتبط بدفعة ← مسودة فاتورة ✅
  الدمج بالترتيب: #30 ← #31 ← #32 (مدموجة)، ثم PR فرع `phase-6-portal`، ثم `migrate --force` و`config:cache`. افتح البوابة لجهة اتصال من صفحة العميل ← «جهات الاتصال» ← «بوابة العميل».
  **المرحلة 6 مبنية بالكامل.**
  **المرحلة 6 مدموجة في `main` (PR #33).**
- **المرحلة 7 (التثبيت والإطلاق)** — نطاقها في قسم «المرحلة 7: القرارات النهائية بعد المراجعة» أدناه، والخطة الكاملة في المستند https://claude.ai/artifact/FYG2ecRgZBVsdpm2CWkNoZ. فرع لكل خطوة مبني على الذي قبله (الأول على `main`) بنفس القواعد:
  1. `phase-7-fixes` ← إصلاحات وتعديلات صغيرة ✅
  2. `phase-7-portal` ← مسار التسليم والبوابة والإعلانات ✅
  3. `phase-7-hr` ← الموارد البشرية والمتعاقدون والأصول ✅
  4. `phase-7-finance` ← الخصم والتحميل والربحية ✅
  5. `phase-7-import` ← الاستيراد من Excel ✅
  6. `phase-7-launch` ← بيئة الإنتاج والنسخ الاحتياطي والدليل ✅
  **المرحلة 7 مبنية بالكامل** وتنتظر الدمج بالترتيب: #35 ← #36 ← #37 ← #38 ← #39 ← PR فرع `phase-7-launch`. بعد الدمج: `migrate --force` ثم `db:seed --force` ثم `config:cache` و`route:cache`. ثم على موقع الاختبار: «الإعدادات ← حالة النظام» (نسخة احتياطية تجريبية وتجربة استرجاع)، ومنح «عرض التكاليف الداخلية والربحية» لمن يلزم، ثم تجهيز الإنتاج من `docs/DEPLOY.md` («بيئة الإنتاج» و«قائمة الإطلاق»).
  **المتبقي قبل الإطلاق (يدوي):** تجربة يدوية للمراحل 4–7 على موقع الاختبار، تجهيز `bos.insightpromedia.com` على فرع `release`، تجربة استرجاع موثّقة. **التالي بعد الإطلاق:** المرحلة 8 (البريد والتقارير).
- **اختبارات محلية:** Packagist محجوب في الجلسة، لكن `vendor` موجود في فرع `deploy`. انسخه (`git clone --depth 1 -b deploy …`) مع `composer.lock` ثم `composer install --prefer-source` لتثبيت حزم التطوير من GitHub، و`bash scripts/restore-skeleton.sh`، ثم `DB_CONNECTION=sqlite DB_DATABASE=':memory:' php artisan test`. لا تضف `composer.lock` إلى المستودع.

## المرحلة 7: القرارات النهائية بعد المراجعة (2026-11-30)

راجع المستخدم قرارات «قرارات تحتاج مراجعة» كلها وملاحظاته العامة (ملف Excel خارج المستودع). هذا ما اعتُمد. ما لم يعلّق عليه يبقى كما هو.

**1. `phase-7-fixes`**
- حساب البوابة (`is_portal`) يرى في القائمة الجانبية «بوابة العميل» فقط (خلل: كان يرى «عملي» و«الوارد» و«المهام» لأنه ضيف).
- **القائمة الجانبية الجديدة (معتمدة):** الرئيسية (لوحة القيادة، عملي، الوارد) · العمل (المهام وبداخلها تبويبات ضغط العمل وجداول الساعات ونماذج الاستقبال؛ المشاريع؛ العملاء والمبيعات) · المالية (أو «مصروفاتي») · الفريق (الموارد البشرية، حضوري وإجازاتي، الأصول) · التواصل (الدردشة، الإعلانات) · التقارير · الإعدادات (عنصر واحد يفتح صفحة بقائمة داخلية: المستخدمون، قوالب الصلاحيات، سجل التدقيق، بيانات الشركة، العملات، الضرائب، الترقيم، التخزين، المهام). حالة الطيّ تُحفظ في حساب المستخدم لا في المتصفح.
- **بداية الأسبوع إعداد** في إعدادات الدوام (الوكالة: الأحد). يحل محل `startOfWeek(Carbon::SATURDAY)` في جداول الساعات و«وقتي» ولوحة القيادة و`TaskQuery`.
- **جداول الساعات:** أسبوع مدير النظام يُعتمد تلقائياً عند الإرسال؛ المرسِل يرى «بانتظار اعتماد …» وتنبيهاً إن لم يوجد معتمِد؛ تذكير بإرسال الأسبوع في آخر يوم عمل من الأسبوع الساعة 16:00.
- **التكاليف الداخلية:** صلاحية جديدة «عرض التكاليف الداخلية والربحية» (مدير النظام فقط افتراضياً). بدونها تُخفى تكلفة الساعة والتكلفة والربحية في «وقتي» وصفحة المشروع واللوحات؛ مدير المشروع يرى القيمة المتفق عليها والساعات فقط. `hourly_cost` ينتقل إلى ملف الموظف.
- **الاعتماديات:** عند تغيير موعد مهمة لها توابع يُسأل «تحريك المهام التابعة؟» (الافتراضي نعم)، مع خيار إيقاف التحريك التلقائي لكل قائمة.
- المؤقت يتوقف تلقائياً عند تسجيل الانصراف أو عند نهاية الدوام الرسمي، مع إشعار.
- النموذج العام: 3 إرسالات بالدقيقة لكل IP. حد جولات التعديل الافتراضي 3 حين لا يحدد العقد عدداً.

**2. `phase-7-portal`**
- **التسليم التلقائي:** نقل مهمة مشروع إلى «بانتظار العميل» يُنشئ تسليماً من ملفات **آخر تعليق في المهمة** (وإن لم يحمل ملفات: آخر مرفق للمهمة) ويرسله للبوابة. الوصفة مفعّلة افتراضياً. لا تُعرض مهام المشروع نفسها في البوابة.
- **إعادة فتح التسليم المعتمد** ما دامت الجولات لم تُستنفد، لمدير المشروع، ويُسجَّل في سجل القرارات.
- **لا مسودات فواتير تلقائية عند الاعتماد** (`portal.invoice_on_approval` = false ويُزال من الواجهة). مدير الحساب يصدر الفاتورة، والصادرة تظهر في البوابة «مستحقة للدفع».
- بث الفيديو بدعم Range (القفز داخل الفيديو) من المزودين الثلاثة.
- **الإعلانات:** مسودة + جدولة نشر بتاريخ ووقت (الإشعارات عند النشر الفعلي).
- إجراء أتمتة «النشر في قناة».
- **الضيوف:** مشاركة قوائم المهام تصبح للمتعاقدين فقط؛ لا تُشارَك مع حسابات العملاء (العميل يستخدم البوابة).

**3. `phase-7-hr`**
- **المتعاقد** (`employment_type = freelancer`): يدخل ويرى المهام المسندة إليه، ويُستثنى من الحضور والإجازات والتأخير وبطاقات الحضور وتقييم الدوام، ويُربط بمورد في المالية.
- **نصف اليوم** له موضع: بداية الدوام (يلغي التأخير) / نهايته (يلغي الخروج المبكر) / وقت محدد (لا يلغي شيئاً).
- **أيام الموظف الخاصة مؤرَّخة** مثل جدول الشركة.
- **انتهاء الخدمة:** يتوقف الدخول تلقائياً صباح اليوم التالي لآخر يوم (أمر يومي)، لا فوراً.
- **نماذج تقييم** قابلة لإعادة الاستخدام (عناصر وأوزان)، تُختار عند فتح الدورة لكل قسم أو شخص وتُنسخ قابلة للتعديل.
- **سجل تجديدات للاشتراك** (الفترة، التكلفة، العملة، ربط اختياري بمصروف) بدل نقل الموعد فقط، مع **إمكانية حذف التجديد** (يعيد الموعد السابق).

**4. `phase-7-finance`**
- **خصم على مستوى الفاتورة** يُوزَّع على البنود بنسبة قيمتها (إضافة إلى خصم البند).
- **الوكالة لا تفوتر ساعات**: يُخفى مصدر «الساعات المعتمدة» من إنشاء الفاتورة (الكود يبقى).
- **تحميل المصروف** عند الاعتماد: الشركة (إداري)، أو عميل/مشروع، أو توزيع بنسب. جدول توزيع، والمصروفات الحالية = 100% على جهتها. الميزانيات والربحية والتقارير تقرأ المحمَّل.
- **تكلفة الساعة في ربحية المشاريع والعملاء** = (الأساسي + البدلات للشهر) ÷ ساعات الموظف المسجّلة في الشهر، فيُحمَّل وقت الفراغ على المشاريع. ربحية الشهر الجاري تقديرية حتى نهايته. الأرباح والخسائر لا تتغير (الرواتب مصروف).

**مؤجل بقرار المستخدم:** طلبات العمل الإضافي (بعد اختبار نظام الدوام)، سحب وإفلات وتغيير أحجام بطاقات اللوحة، صفحة قوالب المشاريع وقوائم التهيئة (المرحلة 9). **مرفوض:** قسم «أخبار» في البوابة، إظهار مهام المشروع للعميل، ربط WD My Cloud حالياً.
**بلا تعليق (يبقى كما هو):** «بانتظار العميل يومين» من آخر تعديل، رؤية المهام الداخلية بالنطاق، منشئ المهمة مسؤولها الافتراضي.
**مفتوح:** إظهار الملفات المضافة يدوياً إلى مجلدات BOS على Drive يحتاج نطاق Google أوسع من `drive.file`؛ ينتظر قرار المستخدم.

## ما بُني في إصلاحات المرحلة 7 (الخطوة 1: `phase-7-fixes`)

- **القائمة الجانبية** (`resources/js/lib/navigation.js`): المجموعات المعتمدة. العنصر الذي له `children` يعرض صفحاته الداخلية: تبويبات أعلى الصفحة (المهام: المهام، ضغط العمل، جداول الساعات، نماذج الاستقبال) أو قائمة جانبية داخلية مع `side: true` (الإعدادات). `/settings` يحوّل لأول صفحة إعدادات مسموحة. حساب البوابة يرى `portal: true` فقط، والضيف غير البوابة يرى `guest: true`، و`staff: true` يخفي العنصر عن المتعاقد.
- حالة الطي في `users.sidebar_collapsed` (`POST /profile/sidebar`)، وتصل في `auth.user.sidebar_collapsed`.
- **بداية الأسبوع:** `Setting hr.week_start` (0 = الأحد افتراضياً)، من «إعدادات الدوام ← سياسات الحضور». استخدم دائماً `Schedule::weekStart()` و`weekEnd()` و`lastWorkDayOfWeek()`؛ لا `startOfWeek(Carbon::SATURDAY)`.
- **جداول الساعات:** `Timesheets::submit` يعتمد أسبوع مدير النظام فوراً؛ `Timesheets::approvers($user)` يغذي «بانتظار اعتماد …» والتحذير حين لا معتمِد؛ `tasks:timesheet-reminder` يومياً 16:00 ويعمل فقط في آخر يوم عمل من الأسبوع (مرة واحدة لمن سجّل وقتاً ولم يرسل).
- **التكاليف الداخلية:** صلاحية `finance.view_costs` و`User::seesCosts()`. بدونها: لا تكلفة في «وقتي»، لا تكلفة ساعات ولا ربحية في صفحة المشروع (`can.see_costs`)، بند «ساعات العمل» في الميزانية بلا فعلي (`Budgets::report($b, $withLabor)`)، لا تقرير ربحية ولا سطر تكلفة الساعات في الأرباح والخسائر. ليست في أي قالب صلاحيات.
- **`hourly_cost` على `employees`** (حُذف من `users`): `User::hourlyCost()`، ويُعدَّل من ملف الموظف فقط بصلاحية `hr.view_salaries`. نموذج المستخدم لم يعد يحمله.
- **الاعتماديات:** `PATCH /tasks/{id}` مع تغيير الموعد ووجود توابع يعيد خطأ `shift`؛ `patchTask` يسأل ويعيد الإرسال بـ `shift_dependents` (true/false). `task_lists.auto_shift` يوقف التحريك للقائمة (من «تعديل القائمة»). الأتمتة والتعديل الجماعي يحرّكان بلا سؤال.
- **المؤقت:** `TimeTracking::stopForCheckout` عند الانصراف، و`tasks:timers-stop` كل ربع ساعة يوقف مؤقت من ليس مسجّلاً حضوره عند نهاية الدوام (ينتهي القيد عند وقت النهاية)، مع إشعار `timer.auto_stopped`.
- النموذج العام `throttle:3,1`؛ `config('portal.default_revision_rounds')` = 3 حين لا يحدد العقد.

## ما بُني في مسار التسليم والبوابة والإعلانات (المرحلة 7، الخطوة 2: `phase-7-portal`)

- الجدول (`2026_12_06_000200_phase7_portal.php`): `attachments.comment_id` (ملف أُرفق بتعليق مهمة؛ الملف نفسه مرفق المهمة) و`attachments.source_id` (سجل ثانٍ لملف مخزَّن واحد)، `announcements.published_at` و`publish_at`، وحذف الإعداد المخزَّن `portal.invoice_on_approval`.
- **إرفاق ملفات بالتعليق:** زر «إرفاق» في `TaskComments.vue` يرفع الملف للمهمة ثم يرسل `attachment_ids` مع التعليق (`Comments::add(..., $attachmentIds)`)؛ التعليق يصح بلا نص إن حمل ملفات. `comments[].files` في صفحة المهمة.
- **التسليم التلقائي** `Deliverables::autoFromTask($task, $by)`، يُستدعى من `Tasks::update` حين تنتقل مهمة مشروع إلى الحالة `config('portal.auto_deliver_status')` («بانتظار العميل») والإعداد `portal.auto_deliver` مفعّل (مفتاح في بيانات الشركة ← بوابة العميل). الملفات = مرفقات آخر تعليق في المهمة (المرفوعة معه أو الصور الملصقة فيه)، وإن لم يحمل شيئاً فآخر مرفق للمهمة، وإن لم يوجد فالتسليمات المرتبطة بالمهمة الجاهزة للإرسال (`sendReady`)، وإلا إشعار `portal.nothing_to_send`. كل ملف يصبح نسخة جديدة في تسليم المهمة المفتوح بترتيبه (الجولة التالية) أو تسليماً جديداً، ويُرسل. لا رفع ثانٍ: `Attachments::alias` ينشئ سجلاً يشير لنفس الملف، و`Attachments::delete` لا يحذف من المزود ما دام سجل آخر يشير إليه.
- **إعادة فتح المعتمد** `Deliverables::reopen` (`POST /projects/{p}/deliverables/{d}/reopen`): لمدير المشروع (أو مدير النظام) ما دام `revision_count < revisions_allowed`؛ تُحسب جولة، وتُسجَّل في `deliverable_reviews` بقرار `reopened` و`via = team`، والحالة تعود `changes`. `can.reopen` في صفحة التسليم.
- **لا مسودة فاتورة عند الاعتماد:** `config('portal.invoice_on_approval')` = false وأزيل المفتاح من الواجهة (الدالة `invoiceOnApproval` باقية). الفاتورة الصادرة غير المدفوعة تظهر في البوابة «مستحقة للدفع».
- **بث الفيديو بـ Range:** `StorageProvider::read($id, ?string $range)` في المزودات الأربعة، و`Attachments::stream` يمرر `Range` ويرد 206 مع `Content-Range` و`Accept-Ranges` (416 للمدى الخاطئ).
- **الإعلانات:** `mode` = publish | draft | schedule (+ `publish_at`) عند الإنشاء وتعديل غير المنشور؛ `Announcements::publish` (و`POST /announcements/{a}/publish`)، والأمر `comms:publish` كل 5 دقائق ينشر المستحق. غير المنشور يراه من يديره فقط، ولا إشعارات ولا عدّاد قبل النشر الفعلي. `state` و`publish_at` في الصفوف.
- **إجراء أتمتة `post_channel`:** `channel_id` = `project` (قناة مشروع المهمة) أو رقم قناة عامة/قسم؛ الرسالة باسم منفّذ الأتمتة مع رابط المهمة.
- **الضيوف للمتعاقدين فقط:** `Access::invite` يرفض بريد جهة اتصال عميل أو حساب بوابة، و`Access::grant` يرفض حساب البوابة، وقائمة الأشخاص في نافذة المشاركة لا تعرض حسابات البوابة.
- الاختبارات: `tests/Feature/Phase7PortalTest.php`.

## ما بُني في الموارد البشرية والمتعاقدين والأصول (المرحلة 7، الخطوة 3: `phase-7-hr`)

- الجدول (`2026_12_06_000300_phase7_hr.php`): `employees.vendor_id`، `leave_requests.half_part`، `user_schedules` (أيام الشخص الخاصة مؤرَّخة)، `review_templates`، `subscription_renewals`.
- **المتعاقد** = `employment_type = freelancer` (`User::isContractor()`، و`User::keepsHours()` = موظف له دوام). يدخل ويرى المهام المسندة إليه بصلاحياته؛ لا زر حضور (`attendance` = null)، `/self/attendance` و`/self/leave` يحوّلان إلى «عملي»، تسجيل الحضور وطلب الإجازة يُرفضان، ولا يظهر في لوحة الحضور ولا قوائم الإجازات ولا بطاقة «حضور اليوم» (`Employees::visibleUsers(..., hoursOnly: true)`)، ولا تأخير/غياب في أرقام تقييمه. يُربط بمورد من ملفه (`vendor_id`، يظهر الحقل حين النوع «مستقل» ويُفرَّغ عند تغيير النوع). «حضوري وإجازاتي» تختفي من قائمته (`staff: true`).
- **موضع نصف اليوم** `half_part` = start | end | time (مع `start_time`/`end_time`): البداية تلغي التأخير، النهاية تلغي الخروج المبكر، الوقت المحدد لا يلغي شيئاً (`Attendance::days`). الطلبات القديمة = start.
- **أيام الموظف الخاصة مؤرَّخة:** `Schedule::workDays($user, $date)` يقرأ الصف الساري من `user_schedules` (صف بأيام فارغة = العودة لجدول الشركة من تاريخه)؛ `Schedule::setUserDays($user, $days, $from)`؛ نموذج الموظف فيه «يسري تغيير الأيام من». `users.work_days` مرآة لما يسري اليوم فقط.
- **انتهاء الخدمة:** `Employees::terminate` بتاريخ اليوم أو قادم يضع الحالة «قيد المغادرة» ويُبقي الدخول؛ الأمر `hr:offboard` (يومياً 00:20) يحوّلها «غادر» ويوقف الحساب ويحذف جلساته صباح اليوم التالي لآخر يوم. تاريخ ماضٍ يوقف فوراً.
- **نماذج التقييم:** `ReviewTemplate` (عناصر `{title, target, weight}`)، إدارتها في صفحة تقييم الأداء (`POST|PUT|DELETE /hr/review-templates`، hr.edit بنطاق all). فتح الدورة يقبل `template_id` للجميع و`department_templates` و`user_templates`؛ الأولوية شخص ← قسم ← عام ← أهداف المراجعة السابقة. العناصر تُنسخ أهدافاً قابلة للتعديل. المراجعة الفردية تقبل `template_id`.
- **سجل تجديدات الاشتراك:** `AssetOperations::renew($s, $data, $by)` يسجّل `SubscriptionRenewal` (من/إلى، التكلفة، العملة، مصروف اختياري، ملاحظة) وينقل الموعد؛ `deleteRenewal` يحذف الأحدث فقط ويعيد الموعد السابق (`DELETE /assets/subscription-renewals/{id}`). نافذة التجديد وسجلّه في صفحة الاشتراكات.
- الاختبارات: `tests/Feature/Phase7HrTest.php`.

## ما بُني في الخصم والتحميل والربحية (المرحلة 7، الخطوة 4: `phase-7-finance`)

- الجدول (`2026_12_06_000400_phase7_finance.php`): `invoices.discount_type` (percent | amount) و`discount_value`، `invoice_items.doc_discount` (نصيب البند من خصم الفاتورة)، `expense_allocations` (المصروف، عميل، مشروع، النسبة).
- **خصم الفاتورة:** `Invoices::distributeDiscount` يُستدعى في `saveDraft`: يوزّع الخصم على البنود بنسبة قيمتها بعد خصم البند، والبند الأخير يأخذ فرق التقريب. `HasLineAmounts::net()` يطرح `doc_discount` (فالضريبة وإيراد الخدمة يتبعانه)، و`netBeforeDocDiscount()` للعرض. `Invoice::totals()` يضيف `invoice_discount` (و`discount` = خصم البنود + خصم الفاتورة). `sumLines(items, taxRateOf, doc)` في `lib/finance.js` يطابق الحساب. الحقل في ملخص نموذج الفاتورة، وسطر «خصم على الفاتورة» في صفحتها وPDF.
- **فوترة الساعات مخفية:** `billHours = false` في `invoices/Edit.vue` يخفي زر «الساعات المعتمدة»؛ الكود والمسار باقيان.
- **تحميل المصروف:** `Expenses::approve(..., ?array $allocation)` و`Expenses::allocate` (`PUT /finance/expenses/{e}/allocation`، لمن يملك `finance.approve` بنطاق all) و`cleanAllocation` (المجموع 100%، المشروع يحدد عميله). صف بلا عميل ولا مشروع = الشركة. مصروف بلا صفوف = 100% على مشروعه/عميله كما أُدخل. العلاقة `Expense::costAllocations` (الاسم `allocations` محجوز لتسديدات الموردين)، و`scopeCarriedBy`، `shareOf`، `carriers()`. يقرأ المحمَّل: `Profitability::project`، `FinanceReports::profitability` (مشروع/عميل/خدمة)، و`Budgets::expensesQuery`/`byCategory` لميزانيات المشاريع. نافذة «اعتماد وتحميل» وزر «التحميل» في صفحة المصروف.
- **تكلفة الساعة في الربحية** `App\Services\Finance\LaborCost`: للموظف براتب شهري (`pay_type = monthly` و`base_salary`) تكلفة القيد = دقائقه × (الأساسي + البدلات بالدولار ÷ كل دقائقه المسجّلة في ذلك الشهر)؛ غيره يبقى على `cost_rate` المحفوظ في القيد. تستخدمه ربحية المشروع وتقرير الربحية بكل تجميعاته، ويعيدان `estimated` حين تدخل الفترة الشهر الجاري. الأرباح والخسائر وميزانيات المشاريع (بند ساعات العمل) باقية على `cost_rate`.
- الاختبارات: `tests/Feature/Phase7FinanceTest.php`.

## ما بُني في الاستيراد من Excel (المرحلة 7، الخطوة 5: `phase-7-import`)

- **`App\Support\SheetReader::read($path, $ext)`**: يقرأ الورقة الأولى من `.xlsx` (ZipArchive + SimpleXML: نصوص مشتركة ومضمّنة، أرقام، منطقي، وتواريخ بحسب تنسيق الخلية ← `Y-m-d`) أو `.csv` (BOM، فاصلة أو فاصلة منقوطة أو Tab، وWindows-1256). حتى 2000 صف. لا مكتبة خارجية.
- **`App\Services\Import\Importer`**: الأنواع `TYPES` (clients، contacts، employees، services، assets، accounts، receivables)، `columns($type)` (العنوان العربي، مطلوب، مثال)، `template($type)` (قالب xlsx بصف عناوين وصف مثال)، `preview($type, $sheet)` (يطابق العناوين بالاسم العربي أو المفتاح بأي ترتيب، ينظّف ويتحقق من كل صف، ويعلّم الموجود أصلاً والمكرر داخل الملف: `status` = ok | duplicate | error)، و`run($preview, $by)` (ينشئ الجاهز فقط، كل صف في معاملة مستقلة، ويعيد المنشأ والفاشل). لا تعديل ولا حذف لسجل موجود.
  - العملاء: مع جهة اتصال أولى اختيارية؛ المكرر بالاسم أو البريد. جهات الاتصال: العميل بالاسم المطابق. الموظفون: عبر `Employees::create` (رقم وظيفي، بلا صلاحيات، قسم يُنشأ إن لم يوجد)؛ المكرر بالبريد. الخدمات والأصول: التصنيف/الفئة تُنشأ إن لم توجد؛ الأصل عبر `Assets::create` (وسم AST)، والمكرر بالرقم التسلسلي. الحسابات: حساب جديد برصيده الافتتاحي. الذمم: فاتورة صادرة ببند واحد بلا ضريبة بتاريخ المستحق (`Invoices::saveDraft` ثم `issue`)، تُسدَّد بسند قبض عادي.
- **الواجهة** `/settings/import` (`can:settings.manage`، في قائمة الإعدادات): اختيار النوع، تحميل القالب (`GET /settings/import/template/{type}`)، رفع الملف (`POST /settings/import`، حتى 5MB) ← معاينة بفلاتر (جاهز/موجود/أخطاء) ← `POST /settings/import/run`. المعاينة تُحفظ ساعة في `storage/app/imports/<uuid>.json` لصاحبها فقط وتُحذف بعد التنفيذ. كل استيراد في سجل التدقيق (`settings.import`).
- الاختبارات: `tests/Feature/ImportTest.php`.

## ما بُني في بيئة الإنتاج والنسخ الاحتياطي والدليل (المرحلة 7، الخطوة 6: `phase-7-launch`)

- الجدول (`2026_12_06_000500_phase7_launch.php`): `backups` (الاسم، الحجم، `status` ok | local | failed، المزود و`external_id` و`url`، `local_path`، عدد الجداول والصفوف، `encrypted`، الخطأ). الإعدادات في `config/ops.php` (`BACKUP_PASSWORD`، `BACKUP_KEEP_DAYS`).
- **`App\Services\Ops\Backup`**: `dump($path)` يكتب SQL بـ PHP بلا `mysqldump` (MySQL/MariaDB عبر `SHOW CREATE TABLE`، وSQLite للاختبارات؛ كل عبارة يليها سطر `-- ;;`؛ جداول `cache`/`sessions`/`jobs` بنيتها فقط)، `run($by)` يحزم `database.sql` و`env.txt` في zip (AES-256 إن وُجدت كلمة المرور) ويرفعه إلى `Insight BOS/النسخ الاحتياطية` عبر `StorageManager::systemFolder`، وبلا مزود أو عند فشل الرفع تبقى النسخة على الخادم بحالة `local`؛ `prune()` يحذف الأقدم من مدة الحفظ (من المزود أيضاً) ويُبقي أحدث نسخة سليمة دائماً؛ `restore($path, $password, $connection)` يعيد التنفيذ عبارة عبارة.
- الأوامر: `backup:run` (يومياً 02:30)، `backup:restore {path} --password= --force` (يستبدل البيانات)، ونبضة `ops:heartbeat` كل دقيقة.
- **حالة النظام** `/settings/system` (`can:settings.manage`): `SystemStatus::report()` = فحوص بمستوى ok | warn | bad (الـ Scheduler من النبضة، آخر نسخة احتياطية، التخزين، المرفقات المعلّقة والفاشلة، أخطاء آخر 24 ساعة من ذيل ملف السجل، `APP_DEBUG` في الإنتاج، `MAIL_MAILER=log`، `ADMIN_PASSWORD` الباقي في `.env`، أسعار الصرف، مساحة الخادم) + البيئة ورقم الإصدار (`.version` يكتبه CI) + آخر تشغيل لكل أمر مجدول (من أحداث `ScheduledTaskFinished/Failed` في `AppServiceProvider`) + قائمة النسخ مع «نسخة احتياطية الآن» وتنزيل النسخ المحلية.
- **الدليل:** `App\Support\Guide` (ستة أقسام: للجميع، مدير الحساب/المشروع، المصمم/المنتج، المالية، الموارد البشرية، مدير النظام). `/help` (من قائمة الحساب ← «دليل الاستخدام») يعرض لكل شخص أقسام صلاحياته مع زر طباعة، و`docs/GUIDE.md` مولَّد من النص نفسه (`Guide::markdown()`؛ الاختبار يتحقق من التطابق، فأعد توليده عند تعديل الدليل).
- **الإنتاج:** `.github/workflows/release.yml` («Promote to production»، يدوي) ينسخ بناء `deploy` إلى فرع `release` الذي يسحبه `bos.insightpromedia.com`. `docs/DEPLOY.md`: إعداد الإنتاج، نقل النسخ، النسخ الاحتياطي، تجربة الاسترجاع، الاسترجاع بعد عطل، وقائمة الإطلاق.
- الاختبارات: `tests/Feature/LaunchTest.php`.

## التسليم بعدة ملفات (بعد مراجعة المرحلة 7: `phase-7-deliverable-files`)

- **التسليم = المهمة لا الملف.** النسخة (`attachments.version`) مجموعة ملفات تتشارك الرقم نفسه (كاروسيل = تسليم واحد بنسخة فيها عدة ملفات). `deliverables.sent_version` هو ما عند العميل، و`sent_attachment_id` بقي = أول ملف في النسخة المرسلة.
- `Deliverables::addFiles($del, $files, $by, $newVersion)`: الملفات تنضم إلى أحدث نسخة ما دامت لم تُرسل، وتبدأ النسخة التالية معاً بعد إرسالها (أو مع `$newVersion`). تقبل رفعاً أو مرفق مهمة (`alias`). `previous_id` = الملف في الموضع نفسه من النسخة السابقة. `removeFile` يحذف ملفاً من نسخة لم تُرسل (`DELETE /projects/{p}/deliverables/{d}/files/{attachment}`). `latestVersion`، `filesOf($del, $v)`.
- `autoFromTask`: تسليم واحد للمهمة؛ ملفات آخر تعليق كلها نسخته التالية. إعادة النقل بالملفات نفسها لا ترسل شيئاً.
- `board.versions` عنصر لكل نسخة (`id` = أول ملف، `count`، `open` مجموع التعليقات المفتوحة)، و`board.files` ملفات النسخة المعروضة (شريط مصغّرات في `ReviewBoard.vue`). التعليقات تبقى مثبتة على كل ملف، والقرار (اعتماد/تعديل) على النسخة كلها: `canDecide` لأي ملف من النسخة المرسلة. `row().files_count`.
- الرفع من صفحة التسليم ونموذج الإنشاء يقبل عدة ملفات (`files[]`، حتى 30).

## التقنية والأعراف

- Laravel 13 (PHP ^8.3، Composer platform مثبت على 8.3.0) + Inertia v3 + Vue 3 (JavaScript، `<script setup>`) + Tailwind 4. لا TypeScript ولا Wayfinder ولا Ziggy: الروابط نصوص ثابتة (`/admin/users`).
- عربي RTL. الهوية: `navy #00027C`، `brand #0082F6`، `sky #00BEF2`، `plum #481C4E`، `orchid #864690`، `sand #F1D87F`؛ خط Madani Arabic (`public/fonts`). الشعارات في `public/images` (`logo-white.svg` و`favicon.svg` تُولَّد بـ `scripts/brand-assets.mjs`).
- مكونات الواجهة في `resources/js/components`: Btn, Field, Toggle, Modal, PageHeader, Badge, Pagination, EmptyState, PermissionMatrix. فئات CSS: `.card`, `.field-input`, `.field-label`, `.field-error`, `.tbl`, `.brand-gradient`, `.num`.
- الصفحات: `resources/js/pages/<module>/<Page>.vue`، كل صفحة تلف نفسها بـ `AppLayout`. القائمة الجانبية في `resources/js/lib/navigation.js` (أزل `soon: true` وأضف `href` عند تفعيل موديول).
- **الصلاحيات:** `config/permissions.php` يعرّف `module.action`. كل شخص له منح مباشرة (`user_permissions`) بنطاق `own | assigned | all`. استخدم `can:module.action` على المسارات، و`$user->permissionScope('crm.view')` لتصفية السجلات حسب النطاق. المسمى الوظيفي لا يمنح صلاحية. `is_super_admin` يتجاوز الكل.
- سجل التدقيق: `App\Services\ActivityLogger::log($action, $subject, $description, $changes)` لكل إنشاء/تعديل/حذف.
- الأرقام: `App\Services\NumberSequencer::next('quote'|'invoice'|'receipt'|'expense'|'contract')` ← مثل `QT-2026-0001`. الرقم يُمنح عند الإصدار، والمستند يُلغى ولا يُحذف.
- العملات: USD أساسية، SYP وTRY بسعر يومي يدوي. `App\Services\ExchangeRates::rateFor($code, $date)` (احفظ `currency` و`fx_rate` مع كل مستند مالي).
- الضريبة: `service_categories.tax_rate` (0% حالياً) تُنسخ إلى البند لحظة الإصدار.
- التخزين: مزود واحد نشط في `storage_connections` (google_drive | onedrive | dropbox | wd_mycloud)، الواجهة `App\Services\Storage\StorageProvider`. الملفات لا تُخزَّن على الخادم. المرفقات عبر `App\Services\Storage\Attachments` (انظر الخطوة 6).
- المبالغ `DECIMAL(14,2)`، علاقات بالمعرّف لا بالاسم، Soft deletes، القيم المحسوبة لا تُخزَّن.
- كل ميزة جديدة: اختبارات Feature في `tests/Feature`، وseeders idempotent.

## ما بُني في CRM (المرحلة 2، الخطوتان 1–2)

- المفردات في `config/crm.php`: مصادر، مراحل المحتمل، تقييم (hot/warm/cold)، مراحل الفرص مع احتمالية افتراضية، أسباب الخسارة، أنواع الأنشطة، أنواع العملاء.
- الجداول (`2026_11_28_000100_create_crm_tables.php`): `clients`، `contacts`، `leads`، `opportunities`، `opportunity_stage_changes`، `crm_activities` (morph: lead|client|opportunity)، `notifications`.
- morph map في `AppServiceProvider`: `lead`، `client`، `opportunity`، `quote`، `service`، `contract`، `project`.
- `App\Models\Concerns\VisibleByScope`: `Model::visibleTo($user, 'crm.view')` و`$model->isVisibleTo($user, 'crm.edit')`؛ own/assigned = `owner_id` أو `created_by` (الأنشطة: `user_id` أو `created_by`). استخدمه لموديولات المشاريع أيضاً مع `scopeOwnerColumns()`.
- `NormalizesPhone`: يحفظ آخر 9 أرقام في `phone_normalized` لكشف التكرار.
- الخدمات في `app/Services/Crm`: `OpportunityStages::move()` (المصدر الوحيد لتغيير المرحلة؛ يسجل التاريخ ويُلزم سبب الخسارة)، `DuplicateFinder::find()`، `LeadMerger::merge()`، `LeadConverter::convert()`.
- التذكيرات: الأمر `crm:reminders` مجدول كل 5 دقائق ← إشعار database ← جرس التنبيهات في الترويسة (`/notifications`).
- الواجهات: `resources/js/pages/crm/*` ومكونات `resources/js/components/crm/*` (CrmTabs، ActivityFeed قابل لإعادة الاستخدام لأي سجل، StageModal، نماذج الإدخال). `lib/crm.js` فيه `money()` و`usd()` والألوان.
- الحذف = أرشفة (soft delete). سجل التدقيق لكل إنشاء/تعديل/نقل مرحلة/دمج/تحويل.

## ما بُني في الخدمات وعروض الأسعار (المرحلة 2، الخطوة 3)

- الجداول (`2026_11_28_000200_create_quotes_tables.php`): `services` (تحت `service_categories`، سعر ووحدة وعملة افتراضية)، `quotes`، `quote_items`. morph map: `quote`، `service`.
- الكتالوج `/crm/services`: العرض بـ `crm.view`، الإضافة/التعديل/الأرشفة بـ `settings.manage`. الوحدات المقترحة في `config/crm.php` (`service_units`)، والحالات في `quote_statuses`.
- `App\Services\Sales\Quotes` هو المصدر الوحيد لتغيير البنود والحالة: `saveDraft` (ضريبة البند = نسبة تصنيفه الحالية)، `issue` (رقم `QT-…` + تثبيت `fx_rate` ونسب الضريبة + تحديث قيمة الفرصة ونقلها من discovery/proposal إلى `sent`)، `accept` (الفرصة ← `won`)، `reject` (سبب إلزامي، لا يغيّر الفرصة)، `cancel` (للمُرسل/المرفوض)، `duplicate` (نسخة مسودة بـ `source_quote_id`). الصادر لا يُعدّل ولا يُحذف؛ المسودة فقط تُحذف (soft).
- `expired` حالة محسوبة (مُرسل وتجاوز `valid_until`)، لا تُخزَّن. المجاميع محسوبة في `QuoteItem`/`Quote::totals()` بتقريب لكل بند، ونفس المنطق في `quotes/Edit.vue`.
- الإعدادات الافتراضية (مدة الصلاحية، الشروط) في صفحة بيانات الشركة ← `PUT /settings/quote-defaults` (مفاتيح `quotes.validity_days`، `quotes.default_terms`).
- PDF: `App\Services\Pdf\PdfRenderer` (mPDF ^8.2، يدعم تشكيل العربية وRTL) قابل لإعادة الاستخدام للعقود والفواتير. الخط `resources/fonts/madani-400|700.ttf` (محوّل من woff2)، الشعار `resources/pdf/logo.png` (مولّد من `public/images/logo.svg` بـ `rsvg-convert -w 800`). القالب `resources/views/pdf/quote.php` (PHP عادي لا Blade). المسودة بعلامة مائية «مسودة» والملغى «ملغى». الرابط `/crm/quotes/{id}/pdf` (`?download=1` للتنزيل).
- قبول العرض ← مشروع: زر «تحويل إلى مشروع» في `quotes/Show.vue` (العرض المقبول فقط)، و`quotes.project_id` يشير إلى المشروع (بلا مفتاح أجنبي).
- ملاحظة بيئة: تشغيل كود مستنسخ من GitHub محلياً (مثل mPDF) محجوب في الجلسة، فاختبار PDF يتم في CI فقط.

## ما بُني في العقود (المرحلة 2، الخطوة 4)

- الجداول (`2026_11_28_000300_create_contracts_tables.php`): `contracts` و`contract_schedules`. morph map: `contract`. المفردات في `config/crm.php` (`contract_types`، `contract_statuses`، `contract_schedule_statuses`، `billing_timings`). الصلاحيات: `crm.*` مثل العروض.
- نوعان: **مشروع** (`value` + جدول يدوي من دفعات `payment` ومراحل `milestone`؛ عند الإصدار يجب أن يساوي مجموع الدفعات القيمة) و**شهري retainer** (`monthly_fee` × `term_months`، دفعاته تُولَّد تلقائياً شهراً بشهر بـ `period_start/end`، تستحق أول الفترة `advance` أو آخرها `arrears`؛ `end_date` محسوب؛ الأشهر بلا تجاوز: 31 يناير + شهر = آخر فبراير). المراحل اليدوية مسموحة للنوعين.
- `App\Services\Sales\Contracts` المصدر الوحيد: `saveDraft`، `issue` (رقم `CTR-…` + تثبيت `fx_rate`)، `sign` (تاريخ + اسم الموقّع ← `active`، والفرصة ← `won`)، `complete`، `terminate` (تاريخ وسبب إلزامي؛ تُلغى البنود المعلّقة التي تستحق بعد تاريخ الفسخ)، `cancel` (للمُرسل غير الموقّع)، `renew` (retainer: مدة إضافية بنفس الطول)، `duplicate`، `setMilestone` (المراحل فقط تُنجز يدوياً؛ الدفعات تُسوّى بالفواتير)، `fromQuote` (تعبئة من عرض: العميل، القيمة، نطاق العمل من البنود).
- حالات محسوبة لا تُخزَّن: العقد `expired` (ساري وتجاوز `end_date`)، والبند `overdue` (معلّق وتجاوز `due_date`). قيمة العقد: `value` للمشروع، ومجموع الدفعات غير الملغاة للشهري (تشمل التجديدات).
- المبالغ هي المبالغ المتفق عليها؛ الضريبة تُطبَّق عند الفوترة (المرحلة 4). **للمرحلة 4:** `contract_schedules.invoice_id` جاهز بلا مفتاح أجنبي؛ الفوترة تُنشئ فاتورة من بند دفعة معلّق ثم تضع `invoice_id` وتجعل الحالة `done` عند السداد. ملخص «دفعات مستحقة خلال 30 يوماً» في صفحة العقود يستثني البنود ذات `invoice_id`.
- «إنشاء مشروع» من العقد الصادر أو الساري (`contracts/Show.vue`)، و`contracts.project_id` يشير إلى المشروع (بلا مفتاح أجنبي).
- PDF: `ContractPdf` + `resources/views/pdf/contract.php` (طرفان، نطاق العمل، المدة والمقابل، جدول الدفعات، المراحل، الشروط، خانتا توقيع). علامة مائية: مسودة / ملغى / مفسوخ. الرابط `/crm/contracts/{id}/pdf`.
- الشروط الافتراضية لكل نوع في صفحة بيانات الشركة ← `PUT /settings/contract-defaults` (`contracts.terms_project`، `contracts.terms_retainer`).
- الواجهات: `pages/crm/contracts/{Index,Edit,Show}.vue`، `components/crm/ContractList.vue` (في صفحات العميل والفرصة والعرض)، زر «إنشاء عقد» في صفحة العرض المُرسل/المقبول، تبويب «العقود» في `CrmTabs`.
- النسخة الموقّعة من العقد تُرفع من بطاقة «النسخة الموقّعة والمرفقات» في صفحة العقد.

## ما بُني في المشاريع (المرحلة 2، الخطوة 5)

- الجداول (`2026_11_28_000400_create_projects_tables.php`): `projects`، `project_members` (pivot بدور نصي)، `project_milestones`، `project_risks`، `project_issues`، `change_requests`. الـ migration يضيف تسلسل الترقيم `project` (`PRJ-2026-0001`) إن لم يوجد، والـ seeder أيضاً.
- المفردات والقوالب في `config/projects.php`: الأنواع (هوية، حملة، فيديو، موقع، معرض، سوشال ميديا، أخرى)، الحالات (`planning | active | on_hold | completed | cancelled`)، أدوار الفريق المقترحة، تصنيفات وحالات المخاطر، خطورة وحالات المشكلات، مصادر وحالات طلبات التغيير، و**قوالب لكل نوع**: مراحل بـ `offset_days` من تاريخ البدء + مخاطر معتادة.
- الصلاحيات `projects.*` الموجودة في الكتالوج. النطاق في `Project::scopeVisibleTo()/isVisibleTo()` (لا يستخدم `VisibleByScope`): `own` = المدير أو المنشئ، `assigned` = ذلك + أعضاء الفريق، `all` = الكل. الميزانية تُعدَّل بـ `projects.manage_budget` فقط (بدونها تُنسخ من العرض/العقد ولا تُعدَّل)، وتُعرض لمن لديه `manage_budget` أو `approve_changes` أو `finance.view`. اعتماد/رفض طلبات التغيير بـ `projects.approve_changes`.
- `App\Services\Projects\Projects` المصدر الوحيد: `create` (رقم + قالب + فريق + ربط العرض/العقد)، `update` (يضبط `completed_at` عند تغيّر الحالة)، `syncMembers` (المدير لا يُضاف عضواً)، `applyTemplate`، `setMilestone`، `requestChange` (تسلسل `CR-n` داخل المشروع)، `approveChange` (الميزانية += أثر التكلفة، موعد التسليم += أثر الأيام، ولقطة `budget_before/due_before`)، `rejectChange` (سبب إلزامي)، `fromQuote`/`fromContract` (تعبئة النموذج).
- قواعد الربط: العرض يجب أن يكون **مقبولاً**، والعقد **صادراً أو سارياً**، وكلاهما للعميل نفسه وغير مرتبط بمشروع آخر. المشروع لا ينتقل لعميل آخر.
- قيم محسوبة لا تُخزَّن: المشروع `overdue` (مفتوح وتجاوز `due_date`)، المرحلة `overdue`، التقدم = المراحل المنجزة ÷ الكل، درجة الخطر = الاحتمالية × الأثر (1–9؛ 6+ مرتفع، 3–4 متوسط).
- المسارات `/projects` (`ProjectController` + `ProjectItemController` للمراحل والمخاطر والمشكلات وطلبات التغيير؛ العنصر الفرعي يُتحقق أنه يتبع المشروع وإلا 404).
- الواجهات: `pages/projects/{Index,Form,Show}.vue`؛ مساحة المشروع بتبويبات (الملخص، المراحل، المخاطر والمشكلات، طلبات التغيير، الملفات) والتبويب يُحفظ في `#hash`. المكونات في `components/projects/*` (`MilestonesPanel`، `RisksIssuesPanel`، `ChangesPanel`، `ProjectList` لصفحة العميل). الألوان في `lib/projects.js`. عناصر المساحة تُرسل بـ `preserveState` كي لا يضيع التبويب.
- `authorizeRecord()` انتقل إلى `App\Http\Controllers\Controller` ليستخدمه أي موديول.
- **للمرحلة 3أ (المهام):** المهام تتبع `project_id` و`project_milestone_id`؛ عندها يُحسب تقدم المرحلة من مهامها بدل الإنجاز اليدوي.

## ما بُني في التخزين والمرفقات (المرحلة 2، الخطوة 6)

- الجداول (`2026_11_28_000500_create_attachments_tables.php`): `attachments` (morph `attachable`، المزود، `external_id`، الرابط، الحالة `pending | uploaded | failed`، الخطأ، عدد المحاولات، `temp_path`) و`storage_folders` (معرّفات مجلدات المزود لكل اتصال ومفتاح: `root`، `client:5`، `client:5:contracts`، `client:5:quotes`، `project:3`).
- المشغّلات في `app/Services/Storage/Drivers`: `Driver` (أساس: مهلة، تحويل الأخطاء إلى `StorageException` مع `status`، `cleanName`) ← `OAuthDriver` (رابط الموافقة، تبادل الرمز، تجديد الرمز تلقائياً وحفظه مشفّراً) ← `GoogleDrive` (نطاق `drive.file`، رفع resumable، الحذف = سلة المحذوفات، يدعم Shared Drives)، `OneDrive` (Graph، جلسة رفع بأجزاء 10MiB، `conflictBehavior=rename`)، `Dropbox` (مسارات، رفع مباشر حتى 140MiB ثم upload session، ترويسة `Dropbox-API-Arg` بـ ASCII). و`WebDav` (Basic auth، MKCOL/PUT/DELETE، يتجنب الكتابة فوق ملف بنفس الاسم بإضافة «(2)»، والفتح بالبث عبر BOS لأن الجهاز بلا عارض ويب).
- الواجهة `StorageProvider`: `test()` (يعيد اسم الحساب)، `rootFolder()`، `ensureChild($parentId, $name)`، `upload($localPath, $name, $mime, $folderId)`، `delete($externalId)`. `Providers::driver($connection)` يبني المشغّل؛ `Providers::forUi()` لصفحة الإعدادات (هل المفاتيح موجودة، رابط إعادة التوجيه).
- `StorageManager::folderFor($connection, $record)` يبني الهيكل ويتذكره: `Insight BOS/العملاء/<اسم العميل #id>/{العقود، عروض الأسعار، المشاريع/<PRJ-… · الاسم>}`. المجلد يُتذكر لكل سجل، فتغيير الاسم لا ينشئ مجلداً جديداً. إن ردّ المزود بـ 404 تُنسى المجلدات وتُنشأ في المحاولة التالية.
- `Attachments` المصدر الوحيد: `store` (يتحقق من الربط والنوع والحجم، نسخة مؤقتة على القرص `local` في `attachment-uploads/`، صف `pending`، محاولة فورية)، `attempt` (نجاح ← تُحذف النسخة المؤقتة؛ فشل ← `failed` + الخطأ + عداد المحاولات)، `delete` (من المزود ثم soft delete)، `retryFailed` (الأمر `storage:retry` كل 10 دقائق، حتى `Attachment::MAX_AUTO_ATTEMPTS` = 5، وزر «إعادة المحاولة» بلا حد)، `payload($record, $user)` لكل صفحة.
- الأنواع التي تقبل مرفقات في `Attachments::TYPES`: `client`، `project`، `contract`، `quote` (أضف غيرها هنا + فرعاً في `StorageManager::folderFor`). الصلاحيات تتبع السجل نفسه: العرض/الفتح بـ `<module>.view`، الرفع والحذف وإعادة المحاولة بـ `<module>.edit` مع نطاق السجل.
- المسارات: `POST /attachments` (`type`، `id`، `files[]`)، `GET /attachments/{id}/open` (تحويل إلى رابط المزود، أو بث لـ WebDAV)، `POST /attachments/{id}/retry`، `DELETE /attachments/{id}`. الإعدادات: `/settings/storage/{connect,callback}/{provider}` (state في الجلسة)، `POST /settings/storage/{webdav,test,disconnect,retry}`. الفصل يمسح الرموز ومجلدات الذاكرة (الملفات تبقى في الخدمة، وإعادة الربط تجد المجلدات بالاسم).
- المفاتيح في `config/services.php` (`google_drive`، `onedrive` + `tenant`، `dropbox`) من `.env` (انظر `.env.example` و`docs/DEPLOY.md`).
- الواجهة: `components/AttachmentsPanel.vue` (سحب وإفلات، عدة ملفات، شريط تقدم، فتح، إعادة محاولة، حذف) في: تبويب «الملفات» بالمشروع، صفحة العميل، صفحة العقد («النسخة الموقّعة والمرفقات»)، صفحة العرض. `settings/Storage.vue` فيه الربط والاختبار والفصل ونموذج WebDAV وعدد الملفات المعلّقة.
- الاختبارات: `StorageDriversTest` (كل مشغّل مقابل API محاكاة بـ `Http::fake`) و`AttachmentTest` (المسار الكامل مقابل خادم WebDAV محاكى + ربط OAuth).

## ما بُني في المهام (المرحلة 3أ، الخطوة 1: `phase-3a-tasks`)

- الجداول (`2026_11_29_000100_create_tasks_tables.php`): أعمدة في `clients` (`task_prefix` فريد، `task_seq`، `is_internal`)، `status_schemes` + `task_statuses` (مجموعة: `not_started | active | done | closed`)، `task_lists` (عميل، مشروع اختياري، مرحلة اختيارية، مخطط حالات خاص بها)، `tasks` (القائمة الأساسية `task_list_id`، ومنسوخ منها `client_id`/`project_id`، `parent_id` + `depth` 0–2، `seq` لكل عميل، `description` JSON + `description_text`، `start_at`/`due_at` مع `*_has_time`، `time_estimate_min`، `position` كسري، `completed_at`)، `task_list_links` (المهمة في قوائم إضافية)، `task_assignees`، `task_watchers`، `tags` + `task_tag`، `checklists` + `checklist_items` (متداخلة بـ `parent_id`). morph map: `task`، `task_list`.
- المفردات في `config/tasks.php` (الأولويات، مجموعات الحالات، قالبا الحالات «قالب الوكالة» و«بسيط»، العميل الداخلي). `TaskSeeder` (ضمن `DatabaseSeeder`) يُنشئ قالبي الحالات والعميل الداخلي «Insight Media» ببادئة `INS`.
- الخدمات في `app/Services/Tasks`:
  - `TaskLists`: `internalClient()`، `prefixFor()` (تُولَّد من الحروف اللاتينية في الاسم أو من أوائل الكلمات العربية، وتُضمن فرادتها)، `nextSeq()` (قفل صف العميل)، `copyScheme()`، `create()`، `createForProject()` (قائمة لكل مرحلة من القالب، أو «المهام» بلا قالب؛ يُستدعى من `Projects::create`)، `defaultFor()` («مهام عامة» عند الإضافة على مستوى العميل)، `update()`، `delete()` (القائمة الفارغة فقط)، `saveStatuses()` (يستبدل الحالات وينقل مهام المحذوفة: `move_to[oldId] = id | "new:<index>"`).
  - `Tasks` المصدر الوحيد لتغيير المهام: `create`، `update` (حقول جزئية، يكتب سجل النشاط بوصف عربي)، `syncPeople` (المسؤول الجديد يصبح متابعاً)، `syncTags`، `moveToList` (العميل نفسه فقط، ومعها فرعياتها، والحالة تُطابق بالاسم ثم بالمجموعة)، `addToList`/`removeFromList`، `setParent`، `reorder`، `archive`/`restore` (مع الفرعيات)، `progress()` (فرعيات + بنود التحقق)، `syncMilestone()`.
  - `Checklists`، `TaskQuery` (الموقع + الفلاتر، يستخدمه كل عرض)، `TaskPresenter` (أشكال البيانات للواجهة + شجرة المواقع).
- **سجل النشاط** = `activity_log` حيث `subject_type = 'task'` (لا جدول منفصل).
- **الإنجاز**: المهمة مكتملة ما دامت حالتها في مجموعة done/closed (`completed_at`). المرحلة التي لها مهام تصبح `done` تلقائياً حين تكتمل كل مهامها الرئيسية وتعود `pending` إن أعيد فتح إحداها. `ProjectMilestone::progress()` من المهام (أو يدوي بلا مهام)، و`Project::progress()` = متوسط المراحل (أو نسبة المهام إن لم توجد مراحل).
- **الصلاحيات** (`Task::scopeVisibleTo/isVisibleTo`): `own` = أنشأها أو مسندة إليه؛ `assigned` = ذلك + يتابعها + مهام المشاريع التي يديرها أو عضو فيها؛ `all`. تغيير المسؤولين يحتاج `tasks.assign`. القوائم (`TaskList`): المرئية = قوائم العميل الداخلي للجميع + ما أنشأه + ما فيه مهمة يراها (+ قوائم مشاريعه في `assigned`). إدارة القائمة (`canManage`): `tasks.edit` بنطاق `all`، أو منشئها، أو مدير مشروعها.
- المسارات تحت `/tasks` (انظر `routes/web.php`): `GET /tasks?list=|project=|client=` + الفلاتر، `GET /tasks/{id}`، `POST /tasks` (`task_list_id` أو `client_id` أو `parent_id`، وبدونها ← قائمة Insight Media العامة)، `PATCH /tasks/{id}` (أي حقل: `status_id`، `priority`، `start_date/start_time`، `due_date/due_time`، `time_estimate_min`، `assignees[]`، `watchers[]`، `tags[]`، `project_milestone_id`، `description`)، `move`، `lists` (ربط/فك)، `parent`، `reorder`، `watch`، `restore`، قوائم التحقق، `/tasks/lists/*` و`/tasks/lists/{id}/statuses`، `POST /tasks/tags`. الإعدادات: `/settings/tasks` (الوسوم، قوالب الحالات، بادئة العمل الداخلي).
- الواجهة: `pages/tasks/{Index,Show}.vue`، `pages/settings/Tasks.vue`، المكونات في `components/tasks/*` (`TaskTree`، `TaskListView`، `TaskRow` متداخل، `QuickAdd`، `StatusPill`، `PeoplePicker`، `TagPicker`، `DueInput`، `PriorityPicker`، `StatusEditor`، `ListFormModal`، `NewTaskModal`، `TaskFilters`، `ChecklistPanel`)، و`components/Dropdown.vue` (قائمة منبثقة في `<body>`) و`components/Avatar.vue`. `lib/tasks.js` (تواريخ محلية `YYYY-MM-DD[THH:mm]`، `parseMinutes`، `buildTree`، `patchTask`).
- بادئة معرّف المهام قابلة للتعديل في نموذج العميل (CRM). مساحة المشروع تعرض قوائم المهام وتقدّم المراحل من المهام.
- الاختبارات: `tests/Feature/TaskTest.php`.

## ما بُني في التعاون على المهام (المرحلة 3أ، الخطوة 2: `phase-3a-collab`)

- **المحرر الغني**: Tiptap v3 (`@tiptap/vue-3`، `starter-kit`، `extension-mention`، `extension-image`، `extension-list` لقوائم المهام، `extensions` للـ Placeholder). المكوّن `components/RichEditor.vue` (شريط أدوات، إشارات @ بقائمة منبثقة خاصة بلا tippy، لصق/سحب صور، Ctrl+Enter = إرسال) و`components/RichView.vue` (عرض للقراءة فقط بـ `generateHTML`، بلا محرر). التنسيق في `resources/css/app.css` (`.rich-content`).
- الوثيقة تُحفظ JSON. `App\Support\RichText` ينظّفها على الخادم (عُقد وعلامات معروفة فقط، الروابط http/https/mailto، الصور فقط من `/attachments/{id}/inline`)، ويستخرج النص (`toPlain`) والإشارات (`mentions`) والصور (`images`).
- **الصور الملصقة** = مرفقات للمهمة تُرفع بـ `fetch` (`lib/upload.js` ← `POST /attachments` مع `Accept: application/json` يعيد `{attachments:[{id, src}]}`)، وتُعرض من `GET /attachments/{id}/inline` الذي يبث الملف من المزود (أضيفت `read()` لكل مشغّل في `StorageProvider`)، أو من النسخة المؤقتة إن لم يكتمل الرفع.
- **المرفقات**: `Attachments::TYPES['task']` (صلاحيات `tasks.view/edit`). المجلد: مجلد المشروع لمهام المشاريع، و`<العميل>/المهام` لغيرها (مفتاح `client:{id}:tasks`). `AttachmentsPanel` في صفحة المهمة.
- **التعليقات** (`2026_11_29_000200_create_comments_table.php`): جدول `comments` متعدد الأشكال (`commentable_type = 'task'`)، الرد على مستوى واحد (الرد على رد يُلحق بأول تعليق في السلسلة)، `assigned_to` + `resolved_at/by` للتعليق المُسند، `edited_at`، حذف ناعم (حذف التعليق يحذف ردوده). الخدمة `App\Services\Tasks\Comments` (`add`، `edit`، `delete`، `assign`، `resolve`، `payload`). المسارات: `POST /tasks/{task}/comments`، `PATCH|DELETE /tasks/comments/{id}`، `POST /tasks/comments/{id}/resolve|assign`. الواجهة `components/tasks/TaskComments.vue` (روابط `#comment-{id}`).
- **الإشعارات**: `App\Notifications\TaskNotification` (قناة database، بلا queue) بحقول `kind`، `title`، `body`، `url`، `task_id`، `task_code`، `actor`، `comment_id`. `App\Services\Tasks\TaskNotifier` يقرر من يُبلَّغ: الإسناد (`task.assigned`)، الإشارة في الوصف أو التعليق (`task.mentioned`، للمُشار إليهم الجدد فقط)، تعليق جديد للمتابعين والمسؤولين وأطراف السلسلة (`task.comment`)، التعليق المسند (`task.comment_assigned`)، تغيير الحالة (`task.status`) والموعد (`task.due`) للمتابعين والمسؤولين. لا يُبلَّغ صاحب التغيير ولا من لا يرى المهمة، وإشعار واحد لكل شخص في كل حدث.
- المتابعون: المنشئ والمسؤولون يصبحون متابعين تلقائياً، وكذلك كل من يعلّق.
- الاختبارات: `tests/Feature/TaskCollabTest.php`.

## ما بُني في عروض المهام (المرحلة 3أ، الخطوة 3: `phase-3a-views`)

- صفحة `/tasks` تعرض نفس المهام بأربعة عروض حسب `?view=`: `list` (تجميع بأي حقل، تعديل مباشر، توسيع الفرعية، تحديد)، `board` (Kanban بالسحب: `vue-draggable-plus`)، `calendar` (FullCalendar v6: `@fullcalendar/core|vue3|daygrid|timegrid|interaction`، عربي RTL، السبت أول الأسبوع)، `table` (أعمدة مختارة، تعديل الخلايا، فرز بالعناوين، تحديد).
- إعدادات العرض في الرابط ويُنظّفها `App\Services\Tasks\ViewConfig`: `group` (status | assignee | priority | due | list | none)، `sort` (manual | due | priority | created | updated | title) + `dir`، `columns[]`، `date` (due | start للتقويم)، `subtasks=0` لإخفاء الفرعية. الترتيب في `TaskQuery::sort()`.
- اللوحة: السحب إلى عمود آخر يرسل `PATCH /tasks/{id}` بقيمة العمود (`groupTasks()` في `lib/tasks.js` يعيد لكل مجموعة دالة `drop`)؛ أعمدة «التسليم» القابلة للإفلات: اليوم، غداً، بلا تاريخ. السحب داخل العمود في الترتيب اليدوي يرسل `POST /tasks/{id}/reorder` بموضعي الجارين. التقويم: السحب يغيّر التسليم (أو البدء والتسليم معاً للمهمة الممتدة)، والنقر على يوم داخل قائمة ينشئ مهمة بذلك التاريخ.
- **العروض المحفوظة** (`2026_11_29_000300_create_saved_views_table.php`، `SavedView`): `type`، `config` (الإعدادات + `filters`)، `location_type/id` (null = كل المهام)، `is_shared`. تظهر لصاحبها، والمشتركة للجميع. التعديل والحذف لصاحبها أو لمن يملك `tasks.edit` بنطاق `all` (للمشتركة). `SavedViewController`: `POST /tasks/views`، `PUT /tasks/views/{id}` (`name`، `is_shared`، `replace_config` + `config`)، `DELETE`. فتح العرض: `/tasks?…&saved={id}`، وأي إعداد في الرابط يتجاوز المحفوظ مؤقتاً.
- **الإجراءات الجماعية**: `POST /tasks/bulk` (`ids[]`، `action`، `value`) عبر `App\Services\Tasks\BulkActions`: `status`، `priority`، `due`/`start` (`{date, time}`)، `assignees_add`، `assignees_set`، `tags_add`، `tags_remove`، `move`، `link`، `archive`. كل مهمة لا يملك المستخدم صلاحيتها (أو لا ينطبق عليها الإجراء) تُتخطّى وتُذكر في الرسالة. الواجهة `components/tasks/BulkBar.vue` (شريط عائم عند التحديد).
- **التصدير**: `GET /tasks/export` بنفس الموقع والفلاتر والترتيب ← CSV بترميز UTF-8 مع BOM (يفتح في Excel بالعربية)، حتى 5000 مهمة.
- المكونات الجديدة: `TaskBoardView`، `TaskCalendarView`، `TaskTableView`، `BulkBar`، `SaveViewModal`؛ `TaskListView` أصبح يجمّع بأي حقل.
- الاختبارات: `tests/Feature/TaskViewsTest.php`.

## ما بُني في «عملي» والوقت (المرحلة 3أ، الخطوة 4: `phase-3a-mywork`)

- الجداول (`2026_11_29_000400_create_time_and_reminders_tables.php`): `users.hourly_cost` (USD، مخفي من التسلسل، يُعدَّل في نموذج المستخدم فقط لمن يملك `hr.view_salaries`)، `time_entries` (مؤقت وقيود يدوية في جدول واحد: `started_at`، `ended_at` = null للمؤقت الجاري، `minutes`، `billable`، `cost_rate` لقطة من تكلفة ساعة الشخص، `source` = timer | manual، و`project_id`/`client_id` منسوخان من المهمة)، `reminders` (`remind_at`، `note`، `sent_at`، `done_at`، مهمة اختيارية).
- **تتبع الوقت** `App\Services\Tasks\TimeTracking`: `start` (يوقف الجاري أولاً؛ مؤقت واحد لكل شخص على الخادم)، `stop` (أقل من دقيقة لا يُسجَّل)، `add` (تاريخ + مدة أو من/إلى؛ لا مستقبل؛ 1 دقيقة–24 ساعة)، `update`، `billableDefault` (عمل العملاء قابل للفوترة، والداخلي لا)، `totals` (دقائق، قابلة للفوترة، التكلفة = Σ دقائق × cost_rate ÷ 60، والدقائق بلا تكلفة)، `forProject`. المسارات (`can:tasks.track_time`): `POST /timer/start|stop`، `POST|PATCH|DELETE /time-entries`، `GET /my-work/time?week=&user=`. نطاق `all` يدير قيود الآخرين ويرى وقتهم.
- المؤقت الجاري مشترك في كل صفحة (`timer` في `HandleInertiaRequests`) ويظهر في الترويسة (`components/TimerPill.vue`). صفحة المهمة: `TaskTimePanel` (بدء/إيقاف، إدخال يدوي `TimeEntryForm`، المسجّل مقابل التقدير). صفحة المشروع: الساعات المسجلة والقابلة للفوترة، وتكلفتها (لمن يرى الميزانية) ونسبتها من الميزانية.
- **«عملي»** `GET /my-work` (`MyWorkController@index`): مهامي المسندة المفتوحة مقسّمة متأخرة / اليوم / 7 أيام / لاحقاً / بلا تاريخ، والتعليقات المسندة إليّ غير المحلولة، وتذكيراتي، ومواعيد CRM اليوم، وساعات الأسبوع. `GET /my-work/calendar`: تقويم مهامي (سحب لتغيير الموعد) + أنشطة CRM الخاصة بي كمواعيد. التبويبات `components/tasks/MyWorkTabs.vue`.
- **الوارد** `GET /inbox` (`InboxController`): كل الإشعارات بصفحات، فلتر غير المقروء والنوع، `POST /notifications/unread`، `DELETE /notifications` (`read_only` أو `ids[]`). الجرس فيه رابط «صندوق الوارد»، والقائمة الجانبية فيها «عملي» و«الوارد» بعدّاد.
- **التذكيرات**: `POST /reminders` (`ReminderButton.vue` في صفحة المهمة و«عملي»)، `PATCH /reminders/{id}` (`done` أو `remind_at`)، `DELETE`. الأمر `tasks:reminders` **كل دقيقة** يحوّل المستحق إلى إشعار `task.reminder`. الأمر `tasks:digest` **يومياً 08:30** يرسل لكل شخص ملخص «مهام اليوم والمتأخرة والتعليقات المسندة» مرة واحدة في اليوم وفقط إن وُجد شيء.
- **Cron مطلوب على الخادم** (موجود منذ المرحلة 2): `* * * * * php artisan schedule:run`. بدونه لا تعمل: التذكيرات، الملخص الصباحي، المهام المتكررة، الأتمتة، إعادة رفع المرفقات، فواتير العقود الشهرية، تذكير المتأخرات، تنبيهات الميزانيات، إغلاق الحضور المنسي، تذكيرات الأصول والاشتراكات.
- **احتياط للتذكيرات**: جرس التنبيهات يستعلم `GET /notifications/poll` كل دقيقة والتبويب ظاهر؛ يرسل التذكيرات المستحقة (`App\Services\DueReminders::sweepIfIdle`، مرة في الدقيقة لكل الخادم) ويعيد العدد والجديد ليظهر منبثقاً في الزاوية وكإشعار متصفح إن سمح المستخدم. كل تذكير يُحجز قبل إرساله فلا يتكرر بين الـ cron والاستعلام.
- الاختبارات: `tests/Feature/MyWorkTest.php`.

## ما بُني في بوابة العميل (المرحلة 6، الخطوة 4: `phase-6-portal`)

- الجداول (`2026_12_05_000100_create_client_portal_tables.php`): `users.client_id` + `users.contact_id` (حساب البوابة)، `contracts.revision_rounds` (جولات التعديل المتفق عليها لكل تسليم)، `attachments.client_visible`، `deliverables` (مشروع، عميل، مهمة اختيارية، `contract_schedule_id` اختيارية، العنوان والوصف والموعد، `status` draft | sent | changes | approved | cancelled، `revisions_allowed`، `revision_count`، `sent_attachment_id`، `sent_at/by`، `approved_at`، `approved_by_name`، `invoice_id`، `link_hash` + `link_expires_at`، حذف ناعم)، `deliverable_reviews` (قرار العميل: approved | changes، الملاحظة، `user_id` أو `author_name`، `via` portal | link)، و`proof_comments.deliverable_id` (و`task_id` صار اختيارياً). morph map: `deliverable`. المفردات في `config/portal.php`.
- **الدخول (القرار 1 أدناه):** حساب البوابة = مستخدم ضيف (`is_guest`) مربوط بعميل وجهة اتصال (`User::isPortal()`). يُفتح من صفحة العميل ← «جهات الاتصال» ← بطاقة «بوابة العميل» (`PortalAccessController`: `POST /crm/clients/{client}/portal` {contact_id, email}، `…/portal/{user}/active`، `…/portal/{user}/link`) ويعيد رابط تعيين كلمة المرور في `flash.link` (مكوّن `LinkBox.vue` للنسخ). `App\Services\Portal\PortalAccounts` (`invite`، `setActive`، `forClient`): البريد لا يكون لعضو فريق ولا لبوابة عميل آخر. **صلاحية روابط كلمة المرور صارت 3 أيام** (`config/auth.php`، `AUTH_PASSWORD_RESET_EXPIRE`) لأنها تُرسل يدوياً.
- `RestrictGuests`: حساب البوابة يصل إلى `portal.*`، ولوحة القيادة تحوّله إلى `/portal`؛ وروابط المراجعة `review.*` مفتوحة للجميع. القائمة الجانبية (في صفحة الملف الشخصي مثلاً) فيها «بوابة العميل» لحسابات البوابة فقط (`portal: true` في `navigation.js`). `auth.user.is_portal` مشترك.
- **التسليمات** `App\Services\Portal\Deliverables` المصدر الوحيد: `create` (`revisions_allowed` من آخر عقد للمشروع فيه `revision_rounds` إن لم يُحدَّد؛ المهمة من مهام المشروع؛ الدفعة من عقود المشروع `contractIds`)، `update`، `remove` (المسودة التي لم تُرسل تُحذف، والمرسلة تُلغى وتبقى؛ المعتمد لا يُلغى)، `addFile` (الملف الأول أو نسخة جديدة فوق الأخيرة: `previous_id` + `version`؛ ممنوع بعد الاعتماد)، `send` (آخر نسخة ← `sent_attachment_id`)، `makeLink`/`revokeLink`/`byToken` (توكن 40 حرفاً يُخزَّن sha256، صلاحية `portal.link_days`، يتوقف عند الاعتماد أو الإلغاء)، `decide` (على النسخة المرسلة فقط؛ طلب التعديل يحتاج ملاحظة و+1 جولة، وتجاوز `revisions_allowed` ← إشعار `portal.revisions` لمدير المشروع؛ الاعتماد ← `invoiceOnApproval` ثم أتمتة `client_decision` على المهمة)، `comment` (مثل تدقيق المهام: نقطة x/y أو لحظة أو عام، من الفريق أو حساب البوابة أو الرابط باسم؛ تعليق العميل ← `portal.comment` للفريق)، `board` (لوحة المراجعة لنسخة)، `row`، `versions` (العميل يرى النسخ حتى آخر نسخة أُرسلت فقط).
- `invoiceOnApproval`: إن كان `portal.invoice_on_approval` مفعّلاً والتسليم مرتبطاً بدفعة عقد معلّقة غير مفوترة ← مسودة فاتورة لها (`Invoices::fromSchedules` + `saveDraft`) و`deliverables.invoice_id` وإشعار `finance.invoice_draft` لصاحب العقد ومدير المشروع.
- **فريق العمل:** تبويب «التسليمات» في مساحة المشروع (`components/projects/DeliverablesPanel.vue` + `DeliverableForm.vue`)، وصفحة التسليم `GET /projects/{project}/deliverables/{deliverable}?file=` (`pages/projects/Deliverable.vue`: لوحة المراجعة، رفع نسخة، الإرسال مع/بدون رابط، الرابط وإلغاؤه، الجولات ورابط «فوترة الجولات الإضافية»، المهمة والدفعة والفاتورة، سجل القرارات). `DeliverableController` (العرض والتعليق بـ `projects.view`، والباقي بـ `projects.edit`، والتسليم يجب أن يتبع المشروع في الرابط وإلا 404). الإشعارات `portal.decision`، `portal.comment`، `portal.revisions`، `portal.request` (لمدير المشروع ومنشئ التسليم ومرسله ومسؤولي المهمة).
- **لوحة المراجعة المشتركة** `components/portal/ReviewBoard.vue` (صورة بدبابيس، فيديو بلحظات، PDF في إطار، وأي ملف آخر للتنزيل؛ تعليقات وردود؛ الحل والحذف للفريق فقط) و`DecisionPanel.vue` (اعتماد / طلب تعديل + السجل). المسارات بنمط واحد: `{base}/files/{id}/comments` و`{base}?file=`، حيث `base` = `/projects/{p}/deliverables/{d}` أو `/portal/deliverables/{d}` أو `/review/{token}`.
- **البوابة** `PortalController` + `App\Services\Portal\Portal` تحت `/portal` بتخطيط مستقل `layouts/PortalLayout.vue` (هوية الشركة، اسم العميل، أقسام بشارة «بانتظار اعتمادك»): الرئيسية، المشاريع (التقدّم من `Project::progress()` والمراحل)، التسليمات وصفحة التسليم، الفواتير والحساب (الفواتير الصادرة فقط بالمدفوع والمتبقي وPDF `/portal/invoices/{id}/pdf`، الرصيد والمتأخر والدائن، كشف الحساب بلا روابط داخلية)، طلب جديد، الملفات. كل شيء لعميل الحساب فقط (غيره 404)، والموظف لا يدخل البوابة (403).
- **الطلب الجديد** `Portal::submitRequest`: مهمة `created_by` = حساب العميل في أول قائمة للمشروع المختار أو «مهام عامة» للعميل، والوصف يذكر أنه من البوابة، والملفات مرفقات للمهمة؛ إشعار `portal.request` لمسؤول الحساب ومدير المشروع. صفحة الطلبات تعرض حالة كل طلب.
- **الملفات** `Portal::files`: ما أظهره الفريق (زر العين «للعميل» في لوحة مرفقات العميل والمشروع: `PATCH /attachments/{id}/client-visible`، الأنواع في `Attachments::CLIENT_SHAREABLE`) + النسخ المرسلة من التسليمات + ما رفعه العميل مع طلباته. الملفات تُبث عبر BOS (`Attachments::stream`) لا برابط المزود، لأن العميل لا يملك صلاحية على حساب التخزين.
- **رابط المراجعة** `ReviewLinkController` (خارج auth): `GET /review/{token}` (`pages/portal/Review.vue`؛ الاسم يُحفظ في المتصفح)، الملف، التعليق (حد 30/دقيقة)، القرار (حد 10/دقيقة؛ الاعتماد ← `/review/done`).
- **الأتمتة:** مُشغِّل `client_decision` (approved | changes) وإجراء `send_for_review` (يرسل تسليمات المهمة الجاهزة، واختيارياً برابط)، ووصفات: «بانتظار العميل ← إرسال التسليم للمراجعة»، «العميل طلب تعديلاً ← الحالة تعديلات وإشعار المسؤول»، «العميل اعتمد ← الحالة معتمد».
- **الإعدادات** في «بيانات الشركة» ← بوابة العميل (`PUT /settings/portal`): `portal.show_finance`، `portal.invoice_on_approval`، `portal.link_days`. حقل «جولات التعديل المتفق عليها» في نموذج العقد.
- الاختبارات: `tests/Feature/ClientPortalTest.php`.

## ما بُني في لوحة القيادة (المرحلة 6، الخطوة 3: `phase-6-dashboards`)

- `users.dashboard_layout` JSON (`2026_12_04_000300_add_dashboard_layout_to_users.php`): `{order, hidden}`؛ فارغ = الافتراضي.
- `App\Services\Dashboard\Widgets`: سجل البطاقات `CARDS` (المفتاح ← الاسم، المجموعة personal | management، العرض 1 أو 2 عمود، ظاهرة افتراضياً)، `allowed` (شرط الصلاحية لكل بطاقة)، `layout` (ترتيب الشخص + البطاقات الجديدة في آخرها، فقط المسموح بها)، `save`، و`data($user, $key)` = دالة `card<Key>` لكل بطاقة. **إضافة بطاقة** = سطر في `CARDS` + شرط في `allowed` + دالة `card…` + قالب في `components/dashboard/WidgetBody.vue`.
- البطاقات وشروطها: مهامي (`tasks.view`: متأخرة، اليوم، الأسبوع، المفتوحة + العاجل خلال يومين)، يومي (للجميع: الدوام وتسجيل الحضور وساعات اليوم والأسبوع ونسبة المفوتر وأرصدة الإجازات والتعاميم المنتظرة)، بانتظار اعتمادي (إجازات بـ `Leaves::canDecide`، مصروفات بـ `Expenses::canDecide`، جداول ساعات، طلبات تغيير)، الإعلانات، رسائل غير مقروءة (`comms.view`)، المالية والإيراد (`finance.view` بنطاق all، من `FinanceReports::dashboard`)، المبيعات (`crm.view` بنطاقه: الفرص المفتوحة والموزون والمراحل والمكسوب هذا الشهر والمحتملون الجدد وما يُغلق خلال 14 يوماً)، صحة المشاريع (`projects.view` بنطاقه: المتأخرة والتسليم خلال أسبوع والمشاريع ذات المهام المتأخرة)، استغلال الفريق (`tasks.approve_time` أو `reports.view` بنطاق all: الساعات المسجلة مقابل السعة منذ السبت ونسبة المفوتر لكل شخص)، حضور اليوم (`hr.view` بنطاقه)، الأصول (`assets.edit`؛ مخفية افتراضياً)، أسعار الصرف (`settings.exchange_rates` أو `finance.view`؛ مخفية افتراضياً).
- `DashboardController`: الصفحة تصل بالتخطيط فوراً، وبيانات كل بطاقة ظاهرة **prop مؤجَّل** (`Inertia::defer`، مجموعة لكل بطاقة = طلب مستقل بالتوازي، و`rescue` فالبطاقة التي تفشل تعرض «تعذّر التحميل» ولا تُسقط الصفحة). `PUT /dashboard/layout` (`order`، `hidden`، أو `reset`).
- الواجهة `pages/Dashboard.vue` (`<Deferred>` مع هيكل تحميل، «تخصيص اللوحة»: ترتيب بالأسهم وإظهار/إخفاء والافتراضي) و`components/dashboard/WidgetBody.vue`.
- الاختبارات: `tests/Feature/DashboardTest.php`.

## ما بُني في الإعلانات والتعاميم (المرحلة 6، الخطوة 2: `phase-6-announcements`)

- الجداول (`2026_12_04_000200_create_announcements_tables.php`): `announcements` (العنوان، المستند JSON + `body_text`، `kind` news | circular | policy | event، `audience` all | departments | teams | users + `audience_ids`، `pinned` و`pinned_until`، `requires_ack` و`ack_due`، `edited_at`، حذف ناعم)، `announcement_reads` (لكل شخص: `read_at`، `acknowledged_at`، `reminded_at`). morph map: `announcement`.
- `App\Services\Comms\Announcements` المصدر الوحيد. **الجمهور يُحسب عند القراءة** (`inAudience`): الجميع = كل الموظفين النشطين غير الضيوف؛ القسم = موظفوه غير المغادرين ورئيسه؛ الفريق = قائده وأعضاؤه؛ أو أشخاص بأسمائهم. فمن ينضم لقسم لاحقاً يرى إعلاناته القائمة. **القراءة لا تحتاج صلاحية** (كل موظف يرى ما وُجّه إليه)؛ **النشر** بـ `comms.announce` (أي نطاق، لأي جمهور)؛ **الإدارة** (تعديل، حذف، التتبع، التذكير) للكاتب أو لمن يملك `comms.announce` بنطاق all.
- النشر يُبلغ الجمهور (`announcement.new`) عدا الكاتب، والكاتب يُحسب قارئاً ومؤكِّداً. التعديل يُبلغ من أُضيفوا للجمهور، و**تغيير نص تعميم يحتاج تأكيداً يُلغي التأكيدات** ويطلبها من جديد (`announcement.updated`). `remind` يُبلغ من لم يؤكد (أو لم يفتح إن لم يحتج تأكيداً) **مرة في اليوم على الأكثر لكل شخص** (`announcement.reminder`). فتح الإعلان يعلّمه مقروءاً ويقرأ إشعاراته.
- `unreadCount` (شارة «الإعلانات» في القائمة، `announcements_unread`): غير المفتوحة من آخر 30 يوماً + المثبّتة + التي تحتاج تأكيداً. `pendingAck` ← `pending_ack` المشترك = **شريط أعلى كل صفحة** بالتعاميم التي تنتظر تأكيد الشخص (يختفي داخل صفحة الإعلان).
- المرفقات: `Attachments::TYPES['announcement']` (يراها من يرى الإعلان، ويضيفها/يحذفها من يديره)، المجلد `Insight BOS/الإعلانات/<YYYY-MM>`.
- المسارات `/announcements` (القائمة بفلاتر `?filter=unread|ack|mine`، المثبّت أولاً)، `POST /announcements`، `/announcements/{id}` (show يسجّل القراءة؛ PUT، DELETE)، `acknowledge`، `remind`. الواجهات `pages/comms/{Announcements,AnnouncementShow}.vue` و`components/comms/AnnouncementForm.vue` (نافذة واحدة للإنشاء والتعديل). «الإعلانات» في القائمة الجانبية لكل الموظفين.
- الاختبارات: `tests/Feature/AnnouncementTest.php`.

## ما بُني في الدردشة (المرحلة 6، الخطوة 1: `phase-6-chat`)

- الجداول (`2026_12_04_000100_create_chat_tables.php`): `channels` (`type` general | public | private | department | project | dm، الاسم، الوصف، `department_id`، `project_id`، `dm_key` فريد `<أصغر id>:<أكبر id>`، `archived_at`، `last_message_at`)، `channel_members` (`is_admin`، `muted`، `last_read_message_id`)، `messages` (المستند JSON + `body_text`، `parent_id` للنقاش بمستوى واحد، `attachment_ids`، `task_id`، `edited_at`، `last_reply_at`، حذف ناعم)، `message_reactions`. morph map: `channel`.
- `App\Services\Comms\Chat` المصدر الوحيد. **من يستخدم الدردشة**: نشط، غير ضيف، لديه `comms.view` (أي نطاق) — `Chat::users()`/`canUse`. القناة العامة (`general`) والعامة (`public`) يقرأها كل مستخدم للدردشة؛ غيرها **للأعضاء فقط، ولا استثناء للمدير العام** (لا يقرأ الخاصة ولا الرسائل الخاصة لغيره).
- `syncAuto` (عند فتح الدردشة، مرة في الدقيقة على الأكثر بـ Cache): قناة «عام» وأعضاؤها كل مستخدمي الدردشة؛ قناة لكل قسم (موظفوه غير المغادرين + رئيسه، وتتبع اسمه)؛ قناة لكل مشروع (المدير + أعضاء الفريق). المشروع المكتمل/الملغى/المؤرشف ← القناة **مؤرشفة للقراءة**؛ ولا تُنشأ قنوات لمشاريع انتهت قبل الدردشة. الأعضاء الجدد يبدؤون بالقناة مقروءة.
- القنوات العامة/الخاصة: ينشئها أي مستخدم للدردشة (الاسم فريد بين القنوات المفتوحة)، ويديرها منشئها أو مشرفوها (`is_admin`) أو المدير العام: الاسم والوصف، إضافة/إزالة أعضاء، المشرفون، الأرشفة. مغادرة الخاصة لا تتركها بلا مشرف. الكتابة في قناة عامة تضم الكاتب إليها؛ `browse` يعرض العامة غير المنضم إليها.
- **الرسائل**: `post` (نص غني بالمحرر نفسه مع @ وصور ملصقة، و/أو ملفات)، الرد على رد يُلحق بأول رسالة في النقاش، `edit` (صاحبها فقط؛ الإشارات الجديدة تُبلَّغ)، `delete` (صاحبها أو مدير القناة؛ تبقى «حُذفت هذه الرسالة»)، `react` (8 رموز ثابتة، تبديل). **الملفات** مرفقات للقناة (`Attachments::TYPES['channel']`، يراها قارئ القناة ويرفعها من يكتب فيها؛ يحذفها رافعها أو مدير القناة)، المجلد: مجلد المشروع لقنوات المشاريع وإلا `Insight BOS/التواصل/<القناة #id>`. الرسالة تقبل فقط ملفات رفعها كاتبها في القناة نفسها.
- **غير المقروء**: مؤشر `last_read_message_id`؛ يُحسب على الرسائل الرئيسية من الآخرين (الردود تصل بالإشعار). `unreadTotal` (بلا المكتومة) = شارة «التواصل» في القائمة (`chat_unread` مشترك، ويتحدث كل دقيقة مع جرس الإشعارات عبر `lib/live.js`).
- **الإشعارات** (`App\Services\Comms\ChatNotifier`، `TaskNotification` بحقول `channel_id`، `message_id`، `root_id`): `chat.mention` للمُشار إليه (حتى لو كتم)، `chat.dm` للطرف الآخر مرة لكل دفعة غير مقروءة، `chat.reply` لصاحب النقاش ومن ردّ فيه مرة لكل نقاش غير مقروء. فتح القناة يقرأ إشعاراتها، وفتح النقاش يقرأ إشعار ردوده.
- **التحديث بالجلب**: الصفحة تجلب كل 4 ثوانٍ (والتبويب ظاهر) `GET /chat/{id}/poll?after=&since=&read=` = الجديد والمعدَّل (مع الردود) وعدادات القنوات، وتعلّم القراءة إن كان المستخدم أسفل المحادثة. الإرسال والتعديل والتفاعل بـ `fetch` JSON بلا إعادة تحميل الصفحة.
- **تحويل رسالة إلى مهمة**: `POST /chat/messages/{id}/task` (عنوان + قائمة يراها بـ `tasks.create`؛ قوائم مشروع القناة أولاً من `GET /chat/task-lists`)؛ نص الرسالة (بلا الصور) يصبح الوصف مع رابط يعود للرسالة، وتظهر المهمة تحت الرسالة.
- البحث `GET /chat/search?q=` في كل ما يقرأه المستخدم. فتح `/chat/{id}?m=&thread=` (من إشعار أو بحث) يقفز إلى الرسالة ويفتح النقاش.
- المسارات تحت `/chat` (بـ `comms.view`، والتحقق لكل قناة في `ChatController`). الواجهة `pages/comms/Chat.vue` (القنوات والرسائل الخاصة، المحادثة، لوحة النقاش، نوافذ: قناة جديدة، رسالة خاصة، تصفح، الأعضاء، إلى مهمة؛ على الجوال زر يفتح قائمة المحادثات)، `components/comms/{ChatMessage,ChatComposer}.vue`. `RichEditor` صار يقبل `enter-sends`.
- الاختبارات: `tests/Feature/ChatTest.php`.

## ما بُني في إعدادات الدوام وسياسات الحضور والإجازات (المرحلة 5، الخطوة 6: `phase-5-hr-settings`)

- الجداول (`2026_12_03_000300_create_work_schedules_holidays_and_locations.php`): `work_schedules` (**مؤرَّخ** `effective_from` فريد: أيام الدوام، البداية والنهاية، دقائق السماح؛ الـ migration ينشئ الأول: الأحد–الخميس 09:00–17:00 ويأخذ البداية والسماح من الإعدادات القديمة `hr.work_start`/`hr.late_grace` التي لم تعد مستخدمة)، `holidays` (اسم، من/إلى)، `work_locations` (اسم، `user_id` فارغ = للجميع كالمكتب أو لشخص كمنزله، الإحداثيات، نصف القطر)، أعمدة الموقع في `attendance_sessions` (`in_|out_`: `lat`، `lng`، `accuracy`، `place` أقرب مكان، `distance_m`، `place_ok` داخل نصف القطر — لقطة لحظة التسجيل)، `leave_types.period` yearly | monthly و`unit` day | hour و`counts_lateness`، `leave_requests.start_time|end_time|minutes`، `users.privacy_ack_at`.
- `App\Services\Hr\Schedule` (مخزَّن مؤقتاً في حاوية التطبيق ويُفرَّغ عند حفظ جدول أو عطلة): `forDate` (الجدول الساري يومها)، `holiday`، `workDays($user, $date)` (**أيام الشخص إن حُدّدت وإلا جدول الشركة** — صار هذا مصدر `User::workDays()` بدل `config('tasks.work_days')` الذي كان الإثنين–الجمعة)، `isWorkDay` (يستثني العطل)، `policy()` (المفاتيح: `hr.late_compensation`، `hr.deduct_lateness`، `hr.require_location`، `hr.office_ips` — كلها مطفأة افتراضياً).
- **الحضور** (`Attendance::days`): كل يوم بجدوله؛ `late_minutes` من بداية الدوام (بعد تجاوز السماح)، `early_minutes` قبل نهايته، **تعويض التأخير** (اختياري): يوم متأخر اكتملت فيه ساعات الجدول لا يُحسب تأخيراً (`compensated`)، `holiday`، `permission` (إذن بالساعات معتمد). `totals` يضيف دقائق التأخير والخروج المبكر والمعوَّض و`off_place` (تسجيلات خارج أماكن العمل).
- **الموقع**: المتصفح يرسل الإحداثيات لحظة الضغط فقط (`lib/geo.js`)، و`Attendance::locate/nearest` يقارنها بأماكن الشخص (المشتركة + الخاصة). **لا تقييد بالمكتب**؛ الإلزام (اختياري) يرفض التسجيل بلا موقع فقط. عنوان IP يُسجَّل ويُعرض (مع VPN يظهر عنوان الـ VPN). صفحة الحضور تعرض أيقونة الموقع (أخضر داخل المكان، أحمر خارجه مع المسافة، رابط خرائط Google) والـ IP، وزر «حفظ كمكان» يحوّل موقع تسجيل إلى مكان عمل للشخص (`POST /hr/attendance/{session}/place`).
- **الإجازات**: `Leaves::window` (الشهر للأنواع الشهرية، السنة للسنوية) — **الشهرية لا تُرحَّل**؛ الطلب الشهري لا يعبر الشهر. `balances($user, $date)` يعيد `unit`/`period`/`window`؛ أنواع الساعات تُحسب بالساعات. `requestHours` (يوم عمل واحد، من/إلى، لا تداخل، لا يتجاوز المتبقي؛ لا يُنشئ `time_off`). **خصم التأخير** (اختياري): دقائق التأخير غير المعوَّضة في الشهر تُحسب «مستخدمة» من الأنواع الشهرية المعلَّمة `counts_lateness`. `LeaveTypeSeeder` يضيف «إذن / تأخير» (شهري، 4 ساعات، يُخصم منه التأخير).
- العطل تُستثنى من أيام الإجازة ومن الغياب ومن سعة ضغط العمل (`Workload` يستخدم `Schedule::isWorkDay`).
- ملف الموظف: «أيام دوام خاصة» (فارغ = جدول الشركة) وساعات العمل اليومية، و«أماكن العمل الخاصة».
- **سياسة الخصوصية**: `/privacy` لكل الموظفين (`self/Privacy.vue`) مع «اطّلعت» (`privacy_ack_at`)؛ النص الافتراضي في `config/hr.php` (`privacy_policy`) ويُعدَّل من الإعدادات (`hr.privacy_policy`؛ فارغ = الافتراضي) مع خيار طلب اطلاع جديد من الجميع. رابطها في صفحة الحضور و`SelfTabs`.
- `HrSettingsController` (`/hr/settings`، `hr.edit` بنطاق all): `schedules` (POST يحفظ أو يستبدل جدول التاريخ نفسه؛ DELETE إلا الأخير)، `holidays`، `PUT policy`، `locations`، `PUT privacy`. حُذف `PUT /hr/attendance-settings`. الواجهة `pages/hr/Settings.vue` (تبويب «الإعدادات» في `HrTabs`).
- الاختبارات: `tests/Feature/HrPolicyTest.php`؛ `WorkloadTest` يضبط أسبوع الشركة على الإثنين–الجمعة صراحة.

## ما بُني في الحجوزات والصيانة والاشتراكات (المرحلة 5، الخطوة 5: `phase-5-asset-ops`)

- الجداول (`2026_12_03_000200_create_asset_operations_tables.php`): `asset_bookings` (الأصل، من/إلى بالوقت، مشروع اختياري، الغرض، المستخدم، من حجز، `cancelled_at`)، `asset_maintenances` (`type` preventive | repair | inspection، العنوان، المورد، الموعد، تاريخ الإنجاز، التكلفة والعملة، `status` scheduled | done | cancelled، `interval_months` للتكرار، `reminded_on`)، `subscriptions` (الاسم، `category` software | hosting | domain | other، المورد، التكلفة والعملة، `cycle` monthly | yearly، `renews_on`، تجديد تلقائي، المقاعد، الحساب المسجّل عليه، المسؤول، `status` active | cancelled، `reminded_for`؛ حذف ناعم)، و`assets.warranty_reminded_for`. المفردات في `config/assets.php` (`renewal_warning_days`=7، `maintenance_warning_days`=3).
- `App\Services\Assets\AssetOperations`: `book` (**يرفض التداخل** مع حجز قائم للأصل نفسه بقفل صف الأصل؛ التلامس مسموح؛ لا للمستبعد)، `canCancelBooking` (من حجز، المستخدم، أو `assets.edit` all)، `schedule`، `complete` (تكلفة وملاحظات؛ **المتكررة تُجدول التالية** بعد `interval_months` من تاريخ الإنجاز؛ الأصل في الصيانة يعود «متاحاً»)، `renew` (دورة للأمام بلا تجاوز نهاية الشهر)، `costs` (الشهري والسنوي للفعّالة بالدولار بسعر اليوم)، `team` (من يملك `assets.edit` all، وإلا المدير العام)، `reminders` (الأمر `assets:reminders` **يومياً 08:05**: تجديد خلال 7 أيام أو متأخر ← الفريق والمسؤول؛ صيانة خلال 3 أيام ← الفريق؛ ضمان ينتهي خلال 30 يوماً ← الفريق؛ **مرة واحدة لكل موعد**؛ إشعارات `assets.renewal|maintenance|warranty`).
- **حجز طقم**: `POST /assets/bookings` يقبل `asset_ids[]` ويحجزها في معاملة واحدة (كلها أو لا شيء).
- المسارات تحت `/assets` (بـ `assets.view`): `bookings` (تقويم بشهر `?month=` وفلتر `?asset=`)، `POST bookings`، `bookings/{id}/cancel`، `maintenance` (`?status=`)، `subscriptions`. بـ `assets.edit`: `POST maintenance`، `maintenance/{id}/complete|cancel`، `POST|PUT subscriptions`، `subscriptions/{id}/renew`.
- الواجهات: `pages/assets/{Bookings,Maintenance,Subscriptions}.vue` (التقويم بـ FullCalendar الموجود)، `components/assets/AssetTabs.vue`. صفحة الأصل تعرض الحجوزات القادمة والصيانة مع زري «حجز» و«جدولة» (يفتحان النموذج مسبق التعبئة عبر `?asset=`).
- الاختبارات: `tests/Feature/AssetOpsTest.php`.

## ما بُني في الأصول والعهد (المرحلة 5، الخطوة 4: `phase-5-assets`)

- الجداول (`2026_12_03_000100_create_assets_tables.php`): `asset_categories` (`useful_life_months` للإهلاك الخطي أو فارغ = بلا إهلاك، `salvage_percent`)، `assets` (`tag` = `AST-0001` من تسلسل `asset` بلا تصفير سنوي، الاسم، الفئة، العلامة، الطراز، الرقم التسلسلي، الشراء: التاريخ والتكلفة والعملة و**`fx_rate` مثبّت بتاريخ الشراء**، عمر خاص يتجاوز الفئة، المورد من `vendors`، `status` available | assigned | maintenance | disposed، `condition` new | good | fair | damaged، مكان الحفظ، `holder_id`، الضمان: المزود والانتهاء، الاستبعاد: التاريخ والطريقة sold | scrapped | donated | lost والمبلغ والملاحظة؛ حذف ناعم)، `asset_assignments` (سجل العهدة: لمن، متى، من سلّم، الحالة والملاحظة عند التسليم، ومتى أُعيد ومن استلم والحالة عندها). `AssetCategorySeeder` (فئات الوكالة بأعمار نموذجية) ضمن `DatabaseSeeder`. المفردات في `config/assets.php`. morph map: `asset`.
- `Asset::bookValue($on)` **محسوبة**: خطي شهرياً من تاريخ الشراء حتى قيمة الخردة؛ بعد الاستبعاد تتجمد عند تاريخه. `toUsd()` بسعر الشراء. `warrantyState()` = active | soon (خلال `assets.warranty_warning_days`=30) | expired.
- **الرؤية** (`assets.view`): `own` = ما يحمله أو أنشأه؛ `assigned`/`all` = الكل. **حامل الأصل يفتح صفحته** (من مسح الـ QR) دون `assets.view`، للقراءة فقط.
- `App\Services\Assets\Assets` المصدر الوحيد: `create`/`update` (يثبّت سعر الصرف عند تغيّر العملة أو التاريخ؛ يرفض بلا سعر)، `assign` (من متاح، أو **نقل مباشر** من حامل لآخر يغلق العهدة السابقة؛ لا للضيوف ولا للحسابات الموقوفة؛ إشعار `assets.assigned`)، `receive` (+ إرسال للصيانة مباشرة)، `setMaintenance`، `dispose` (يغلق العهدة المفتوحة؛ يبقى في السجل)، `undispose`، `heldBy` (لملف الموظف).
- **QR**: مكتبة `qrcode` (npm) في `components/assets/QrCode.vue` تشفّر الرابط الكامل `/assets/tag/AST-0001` فيفتحه أي جوال بكاميرته. صفحة الأصل: تنزيل PNG، طباعة، نسخ الرمز. `/assets/labels?ids[]=` شبكة ملصقات A4 تفتح نافذة الطباعة (تحديد عدة أصول من السجل). `/assets/scan` ماسح داخلي بـ `BarcodeDetector` حيث يدعمه المتصفح، وإلا إدخال الرمز يدوياً.
- المرفقات: `Attachments::TYPES['asset']` (صلاحيات `assets.view/edit`)، المجلد `Insight BOS/الأصول/<الرمز الاسم>`.
- ملف الموظف يعرض «العهد»، ونافذة إنهاء الخدمة تنبّه إن كانت في عهدته أصول.
- المسارات `/assets`: index (فلاتر البحث والفئة والحالة والحامل؛ ملخص التكلفة والقيمة الدفترية والضمان القريب)، `tag/{tag}`، `labels`، `scan` (بـ `assets.view`)، create/store (`assets.create`)، edit/update/`maintenance`/`categories` (`assets.edit`؛ الفئات بنطاق all)، `assign`/`receive` (`assets.assign`)، `dispose`/`undispose` (`assets.delete`).
- الواجهات: `pages/assets/{Index,Form,Show,Labels,Scan}.vue`. «الأصول» في القائمة الجانبية.
- الاختبارات: `tests/Feature/AssetTest.php`.

## ما بُني في تقييم الأداء (المرحلة 5، الخطوة 3: `phase-5-performance`)

- الجداول (`2026_12_02_000300_create_performance_tables.php`): `review_cycles` (اسم، فترة، موعد إنجاز، `status` open | closed)، `performance_reviews` (دورة اختيارية = مراجعة فردية مثل نهاية فترة التجربة؛ الموظف، المقيّم، الفترة، `status` draft | shared | acknowledged، التقييم الذاتي ووقت إرساله، نقاط القوة، مجالات التحسين، الخلاصة، `overall_rating` 1–5، تعليق الموظف؛ فريد لكل دورة وشخص)، `review_goals` (العنوان، المستهدف القابل للقياس، الوزن، `self_score` و`manager_score` 1–5، تعليق).
- `App\Services\Hr\Reviews`: `openCycle` (مراجعة لكل موظف حالي نشط، والمستقلون اختيارياً؛ **المقيّم = المدير المباشر** وإلا منشئ الدورة، ولا أحد يقيّم نفسه)، `create` (**الأهداف المستمرة تُنسخ من المراجعة السابقة** بلا درجات؛ إشعار `hr.review` للموظف والمقيّم)، `canView` (الموظف، المقيّم، و`hr.view` بنطاقه)، `canManage` (المقيّم أو `hr.edit` all؛ ليس الموظف؛ لا بعد الاطلاع ولا في دورة مغلقة)، `saveFeedback` (تغيير المقيّم لـ HR فقط)، `saveGoal`، `selfAssess` (الموظف أثناء المسودة فقط؛ الإرسال يُبلغ المقيّم)، `share` (يتطلب التقييم العام)، `acknowledge` (الموظف + تعليق)، `metrics` (أرقام الفترة من النظام: الساعات، نسبة القابل للفوترة، المهام المنجزة ونسبة ما أُنجز في موعده، أيام التأخير والغياب، متوسط تقييم سجل العمل).
- `PerformanceReview::goalScore($field)` = المتوسط الموزون للدرجات (محسوب لا يُخزَّن).
- **الموظف لا يرى درجات المقيّم وملاحظاته قبل المشاركة** (تُحذف من البيانات المرسلة للواجهة).
- المسارات `/hr/reviews` (للجميع: مراجعاتي + مراجعات فريقي أو التي أقيّمها؛ فلتر `?cycle=`)، `POST /hr/reviews` (مراجعة فردية: HR بنطاق all أو المدير)، `POST /hr/review-cycles` و`/hr/review-cycles/{id}/toggle` (HR all)، `/hr/reviews/{id}` (show/update)، `goals`، `review-goals/{id}`، `self`، `share`، `acknowledge`.
- الواجهات: `pages/hr/{Reviews,ReviewShow}.vue`، `components/hr/StarInput.vue`. «تقييم الأداء» في `HrTabs` و«تقييماتي» في `SelfTabs`.
- الاختبارات: `tests/Feature/HrReviewTest.php`.

## ما بُني في الحضور والإجازات وسجل العمل (المرحلة 5، الخطوة 2: `phase-5-attendance`)

- الجداول (`2026_12_02_000200_create_attendance_leave_and_work_log_tables.php`): `users.last_seen_at`، `attendance_sessions` (عدة جلسات في اليوم؛ `in_ip`/`out_ip`، `auto_closed`، `edited_by`)، `leave_types` (`kind` vacation | sick | other يُنسخ إلى `time_off.type`، لون، `days_per_year` أو بلا حد، مدفوعة)، `leave_allowances` (رصيد شخص لنوع وسنة يحل محل الافتراضي)، `leave_requests` (`days` لقطة أيام العمل عند الطلب، `half_day`، الحالة pending | approved | rejected | cancelled، القرار وملاحظته)، `time_off.leave_request_id`، `work_logs` (فريد لكل شخص ويوم: الإنجاز، العوائق، التقييم 1–5 وملاحظته). `LeaveTypeSeeder` (سنوية 14، مرضية 10، طارئة 3، بدون أجر بلا حد) ضمن `DatabaseSeeder`.
- **الحضور** `App\Services\Hr\Attendance`: `checkIn`/`checkOut` بساعة الخادم (جلسة مفتوحة واحدة)، تقييد اختياري بعناوين IP لشبكة المكتب (`hr.office_ips`)، `closeStale` (الأمر `hr:attendance-close` **يومياً 00:05** وقبل أي تسجيل حضور: الجلسة المفتوحة من يوم سابق تُغلق عند الحضور + ساعات يوم الشخص `capacity_hours` ولا تتجاوز منتصف الليل، وتُعلَّم `auto_closed`)، `days($people, $from, $to)` (لكل يوم: أول حضور، آخر انصراف، الدقائق، **التأخير** = أول حضور بعد `hr.work_start` + `hr.late_grace` في يوم عمل، الإجازة المعتمدة، **الغياب** = يوم عمل مضى بلا حضور ولا إجازة)، `totals`، `save` (تصحيح يدوي؛ لا مستقبل ولا انصراف قبل الحضور). الإعدادات `hr.work_start` (09:00) و`hr.late_grace` (15) و`hr.office_ips`.
- **زر الحضور في الترويسة** (`components/AttendancePill.vue`، prop مشترك `attendance` = الجلسة المفتوحة ومجموع اليوم) لكل الموظفين غير الضيوف.
- **الإجازات** `App\Services\Hr\Leaves`: `workingDays` (أيام دوام الشخص؛ العطل الرسمية غير مُمثَّلة)، `balances` (الرصيد، المستخدم، المعلّق، المتبقي)، `request` (لا تداخل مع طلب قائم، نصف يوم ليوم واحد، لا يعبر السنة، لا يتجاوز المتبقي؛ إشعار `hr.leave_requested` للمعتمِدين)، `canDecide` (**لا أحد يعتمد إجازته**؛ `hr.approve_leave` all للكل، و assigned لمن يديرهم: مدير مباشر/قائد فريق/رئيس قسم)، `approve` (يُنشئ `time_off` فيتبعه ضغط العمل)، `reject` (سبب إلزامي)، `cancel` (صاحب الطلب: المعلّق، أو المعتمد قبل بدايته؛ المعتمِد: أي معتمد؛ يحذف `time_off`). إشعار `hr.leave_decided` لصاحب الطلب. المدير العام يُبلَّغ فقط إن لم يوجد أحد بصلاحية الاعتماد.
- **سجل العمل** `App\Services\Hr\WorkLogs`: `entries`/`draft` (قيود وقت اليوم لكل مهمة، والمسودة سطر لكل مهمة)، `save` (لا لليوم القادم؛ لا يُعدَّل بعد التقييم)، `canRate` (لا لنفسه؛ `hr.edit` all أو مديره)، `rate`.
- **الحضور الفعلي**: `TouchLastSeen` (في مجموعة web) يحدّث `last_seen_at` مرة في الدقيقة على الأكثر؛ `User::isOnline()` = آخر 5 دقائق. نقطة خضراء في الدليل ولوحة الحضور.
- `Employees::visibleUsers($user, $perms)`: الموظفون الحاليون الذين يراهم عبر أي من الصلاحيات (للوحات HR).
- المسارات: الخدمة الذاتية `/self/attendance|leave|work-log` (+ `POST /self/leave`، `/self/leave/{id}/cancel`، `POST /self/work-log`) و`POST /attendance/check-in|check-out` لكل الموظفين (الضيوف محجوبون). HR: `/hr` (يحوّل إلى الموظفين أو الإجازات)، `/hr/attendance` (لوحة اليوم، تقرير الشهر، أيام شخص `?user=` وتصحيحها؛ `POST|PUT|DELETE /hr/attendance/{id}` بـ `hr.edit`، `PUT /hr/attendance-settings` بنطاق all)، `/hr/leaves` (`hr.view` أو `hr.approve_leave`: الطلبات وفلترها، تقويم غياب الفريق، أرصدة شخص؛ `approve|reject|cancel`، `leave-types`، `leave-allowances/{user}` بـ `hr.edit` all)، `/hr/work-logs` (+ `rate`).
- الواجهات: `pages/self/{Attendance,Leave,WorkLog}.vue` + `components/hr/SelfTabs.vue` (فيه «ملفي الوظيفي»)، `pages/hr/{Attendance,Leaves,WorkLogs}.vue`؛ `HrTabs` فيه الحضور والإجازات وسجل العمل. القائمة: «حضوري وإجازاتي» للجميع، و«الموارد البشرية» لمن لديه `hr.view` أو `hr.approve_leave` (عناصر القائمة تقبل `perm` مصفوفة).
- الاختبارات: `tests/Feature/HrAttendanceTest.php`.

## ما بُني في الموظفين والهيكل (المرحلة 5، الخطوة 1: `phase-5-employees`)

- الجداول (`2026_12_02_000100_create_hr_tables.php`): `departments` (رئيس القسم `head_id`)، `teams` (قائد `leader_id`) + `team_members`، `employees` (1:1 مع `users`: `employee_no` = `EMP-0001` من تسلسل `employee` بلا تصفير سنوي، المسمى، القسم، المدير المباشر `manager_id`، `employment_type` full_time | part_time | freelancer | intern، `status` onboarding | active | offboarding | left، المباشرة والانتهاء وسببه، التواصل والطوارئ، `skills` JSON، **الأجر**: `pay_type` monthly | hourly | per_task، `base_salary`، `allowances`، `pay_currency`؛ حذف ناعم)، `hr_checklists` + `hr_checklist_items` (المسؤول عن البند: hr | manager | employee | it | finance، استحقاق، من أنجزه). morph map: `employee`. المفردات وقوالب القوائم في `config/hr.php` (`offset` بالأيام من المباشرة للتهيئة، ومن آخر يوم للمغادرة).
- **كل موظف = مستخدم.** إضافة موظف من HR تنشئ حساباً **بلا صلاحيات** بكلمة مرور عشوائية؛ «يدخل إلى النظام» = `is_active`. الصلاحيات تُمنح من «المستخدمون» كما كانت. `Employees::syncMissing()` ينشئ سجلاً برقم لكل مستخدم غير ضيف عند فتح الدليل. `Employee::for($user)` ينشئه عند الحاجة.
- **الرؤية** (`Employee::scopeVisibleTo/isVisibleTo`، `hr.view`): `own` = نفسه، `assigned` = + من يديرهم مباشرة + أعضاء الفرق التي يقودها + موظفو القسم الذي يرأسه (`Employee::managedUserIds`)، `all`. **كل شخص يفتح ملفه** (`/hr/me` ← `/hr/employees/{id}`) دون `hr.view`، لكن بلا الوثائق.
- **الأجر وتكلفة الساعة** لمن يملك `hr.view_salaries` فقط (عرضاً وحفظاً؛ من لا يملكها لا يغيّرها بحفظ النموذج). `users.hourly_cost` بقي مصدر تكلفة الساعة ويُعدَّل من ملف الموظف أيضاً. سجل التدقيق يخفي قيم الأجر (`•••`).
- `App\Services\Hr\Employees` المصدر الوحيد: `create` (حساب + ملف + قائمة تهيئة اختيارية ← الحالة `onboarding`)، `update` (يرفض أن يكون الموظف مدير نفسه)، `startChecklist` (قائمة مفتوحة واحدة لكل نوع؛ تغيّر الحالة إلى onboarding/offboarding)، `addItem`، `toggle` (اكتمال كل البنود ← القائمة مكتملة، وانتهاء التهيئة ← `active`)، `terminate` (آخر يوم + سبب ← `left` ويُوقف الدخول؛ لا لنفسه ولا للمدير العام)، `reinstate`.
- البنود يؤشّرها: من يعدّل الملف، والموظف نفسه لبنود `employee`، والمدير لبنود `manager`.
- الوثائق: `Attachments::TYPES['employee']` بصلاحيات `hr.view/edit`، والمجلد `Insight BOS/الموارد البشرية/<الاسم #id>`.
- **الفرق في منتقي المسؤولين**: `teams` مشترك في كل صفحة (`HandleInertiaRequests`)، و`PeoplePicker` يعرض الفرق التي يمكن اختيار كل أعضائها؛ اختيار الفريق يضيف أعضاءه (لا يُخزَّن الفريق على المهمة).
- المسارات `/hr`: `me`، `employees` (index بفلاتر القسم/النوع/الحالة؛ show؛ create/store بـ `hr.create`؛ edit/update/`terminate`/`reinstate` بـ `hr.edit`، والإنهاء بنطاق all)، `employees/{id}/checklists`، `checklists/{id}/items`، `checklist-items/{id}/toggle|DELETE`، `structure` + `departments` و`teams` (التعديل بـ `hr.edit` نطاق all). حذف القسم مرفوض إن كان فيه موظفون حاليون.
- الواجهات: `pages/hr/employees/{Index,Form,Show}.vue`، `pages/hr/Structure.vue`، `components/hr/HrTabs.vue`، `lib/hr.js`. «الموارد البشرية» في القائمة لمن لديه `hr.view`، و«ملفي الوظيفي» لغيره.
- الاختبارات: `tests/Feature/HrEmployeeTest.php`.

## ما بُني في التقارير ولوحة المالية (المرحلة 4، الخطوة 5: `phase-4-reports`)

- `App\Services\Finance\FinanceReports` (كل المبالغ بالدولار بسعر كل مستند):
  - `pnl($from, $to)` الأرباح والخسائر شهرياً: الإيرادات (الفواتير الصادرة في الفترة بتاريخ إصدارها، صافية من الضريبة، موزعة على تصنيفات الخدمات من بنودها)، التكاليف المباشرة (المصروفات المعتمدة بتصنيف `direct`)، مجمل الربح، المصاريف العامة (`overhead`)، صافي الربح، و«للعلم» تكلفة الساعات المسجلة.
  - `cashflow($from, $to, $account)` التدفق النقدي شهرياً من `Accounts::movements` حسب النوع (تحصيل، مرتجع عهد، ردّ، مصروفات، موردون، تعويض، عهد)؛ التحويلات بين حسابات الشركة تُستبعد إلا لحساب واحد؛ رصيد أول وآخر الفترة (مجموع الحسابات بسعر صرف ذلك اليوم).
  - `profitability($group, …)`: `project` و`client` (الإيراد، المصروفات المعتمدة، تكلفة الساعات، الربح، الهامش)، `service` (إيراد تصنيف الخدمة من بنود الفواتير؛ تكاليف كل مشروع تُوزَّع على خدماته بنسبة إيرادها)، `employee` (الساعات ونسبة الفوترة وتكلفتها؛ الإيراد المنسوب = إيراد المشروع × حصة ساعاته).
  - `dashboard($user)`: النقد في الحسابات، الذمم والمتأخر، المستحق للموردين وللموظفين، العهد المفتوحة، المصروفات المعلّقة، هذا الشهر مقابل الماضي، اتجاه 12 شهراً، أعلى المتأخرات، الميزانيات فوق حد التنبيه.
- `FinanceReportController`: `GET /finance` (اللوحة؛ من نطاقه own يُحوَّل إلى الفواتير)، `GET /finance/reports?type=pnl|cashflow|profit&group=&from=&to=&account=`، `GET /finance/reports/xlsx` (بنفس المعاملات، بصلاحية `finance.export`، عبر `App\Support\Xlsx`). كلها بـ `finance.view` نطاق «الكل».
- الواجهات: `pages/finance/Dashboard.vue` (أعمدة CSS بلا مكتبة رسوم)، `pages/finance/reports/Index.vue` (تبديل التقرير، فترات جاهزة، جدول أشهر بعمود أول ثابت). «المالية» في القائمة الجانبية تفتح اللوحة؛ تبويبا «اللوحة» و«التقارير».
- الاختبارات: `tests/Feature/FinanceReportTest.php`.

## ما بُني في الميزانيات والربحية (المرحلة 4، الخطوة 4: `phase-4-budgets`)

- الجداول (`2026_12_01_000400_create_budgets_tables.php`): `cost_centers`، `expenses.cost_center_id`، `budgets` (اسم، مشروع **أو** مركز تكلفة **أو** لا شيء = الشركة، فترة، `alert_percent` افتراضي 90، `owner_id`، حذف ناعم؛ للمشروع أكثر من ميزانية)، `budget_lines` (`kind` category | labor، التصنيف، `planned` بالدولار، `alert_level` آخر تنبيه أُرسل).
- `App\Services\Finance\Budgets`: `save` (بند واحد لكل تصنيف، وبند «ساعات العمل» اختياري؛ يحفظ حالة التنبيه إلا إن زاد المخطط)، `expensesQuery` (المعتمدة في النطاق والفترة)، `report` (لكل بند: المخطط، الفعلي بالدولار بسعر كل مصروف، المتبقي، النسبة؛ والمصروف على تصنيفات بلا بند «خارج الميزانية»؛ ونسبة ما مضى من الفترة)، `checkExpense` (يُستدعى بعد اعتماد أي مصروف)، `checkAll` (الأمر `finance:budgets` **يومياً 07:40**، يلتقط بنود الساعات)، `alert` (إشعار `finance.budget_alert` عند بلوغ `alert_percent` ثم عند تجاوز 100%، مرة لكل مستوى، للمسؤول والمنشئ ومدير المشروع)، `canManage` (المالية «تعديل» بنطاق الكل، أو من يدير ميزانية المشروع `projects.manage_budget`)، `canView`.
- **الفعلي لا يُخزَّن**: بند التصنيف = المصروفات المعتمدة من ذلك التصنيف داخل النطاق والفترة؛ بند الساعات = تكلفة الساعات المسجلة (المشروع، أو كل الشركة؛ مراكز التكلفة بلا ساعات).
- `App\Services\Finance\Profitability`: `project` (الإيراد = الفواتير الصادرة صافية من الضريبة، المفوتر، المحصّل، المتبقي، المصروفات المعتمدة، تكلفة الساعات، الربح والهامش، وتوزيع المصروفات على التصنيفات، وقيمة المشروع المتفق عليها)، `summarize` و`netUsd` لتقارير الخطوة 5.
- المسارات `/finance/budgets` (index بفلتر `scope` و`current`، create `?project_id`، store، show، edit/update، destroy) و`/finance/cost-centers` (store/update/destroy لمن يملك المالية «تعديل» الكل أو `settings.manage`).
- الواجهات: `pages/finance/budgets/{Index,Form,Show}.vue` (مدير مراكز التكلفة في Index)، `components/finance/BudgetBar.vue` (شريط أخضر/أصفر/أحمر + علامة ما مضى من الفترة)، `components/finance/ProjectProfit.vue` في صفحة المشروع (لمن يرى ميزانيته) مع ميزانيات المشروع. حقل «مركز التكلفة» في نموذج المصروف. تبويب «الميزانيات».
- الاختبارات: `tests/Feature/BudgetTest.php`.

## ما بُني في المصروفات والموردين والسلف (المرحلة 4، الخطوة 3: `phase-4-expenses`)

- الجداول (`2026_12_01_000300_create_expenses_tables.php`): `expense_categories` (`kind` = direct «تكلفة مباشرة» | overhead «مصاريف عامة»؛ `ExpenseCategorySeeder` يضيف تصنيفات الوكالة)، `vendors`، `advances` (رقم `ADV-…`، `petty_cash` | `salary_advance`، من حساب)، `advance_returns` (إلى حساب أو خصم بلا حساب)، `reimbursements`، `expenses` (رقم `EXP-…` عند التقديم، `paid_by` = account | employee | advance | credit، `fx_rate` بتاريخه، `status` pending | approved | rejected | cancelled، `decided_by/at`، `decision_note`، `reimbursement_id`، `vendor_ref`، `due_date` للآجل، مشروع ← العميل منسوخ)، `vendor_payments` (رقم `VP-…`) و`vendor_payment_allocations`. الـ migration يضيف تسلسلي `advance` و`vendor_payment`. morph map: `expense`، `vendor`، `advance`، `vendor_payment`، `reimbursement`.
- **صلاحية جديدة `finance.expense`** («تقديم المصروفات»): يقدّم الموظف مصروفاته ويرى مصروفاته وعهده فقط، دون بقية المالية (عنصر «مصروفاتي» في القائمة الجانبية لمن لا يملك `finance.view`). أضيفت لقوالب «موظف» و«مدير مشاريع» (+ `finance.approve` assigned) و«مالية» (+ `finance.delete`). القوالب الموجودة في القاعدة لا تتغير: امنحها يدوياً.
- `App\Services\Finance\Expenses` المصدر الوحيد: `save` (الحساب/العهدة يحددان العملة؛ الآجل يحتاج مورداً واستحقاقاً افتراضياً بعد `vendor_payment_days`=30؛ إدخال لموظف آخر لمن يملك المالية «الكل»؛ إشعار `finance.expense_submitted` للمعتمِدين)، `approve` (**إيصال مرفق إلزامي** `expense_receipt_required`، والعهدة يكفي متبقيها)، `reject` (سبب)، `cancel` (المعلّق يسحبه صاحبه؛ المعتمد تلغيه المالية بسبب ما لم يُعوَّض أو يُسدَّد)، `canDecide` (`finance.approve` all، أو assigned لمدير مشروع المصروف؛ **لا أحد يعتمد مصروفه**)، `canEdit`، `canAttach`، `canCancel`، `approvers`. إشعار `finance.expense_decided` لصاحبه.
- `App\Services\Finance\Payables`: دفعات الموردين `payVendor`/`allocateBill`/`reverseVendorPayment` (مثل سندات القبض: دفعة لعدة فواتير، والزائد دفعة مقدّمة)، `openBills`، `owedByVendor` (بالدولار)؛ التعويض `reimburse` (مصروفات «دفعها الموظف» المعتمدة، بعملة الحساب) و`reverseReimbursement` و`toReimburse`؛ العهد `giveAdvance`، `returnAdvance`، `reverseAdvance` (فقط بلا مصروفات ولا مرتجعات)، `openAdvances`.
- `Expense::settlement()` محسوبة: للآجل unpaid | partial | paid | overdue، ولما دفعه الموظف to_reimburse | reimbursed. `Advance::balance()` = المبلغ − المصروفات المعتمدة − المرتجع.
- **حركات الحسابات** (`Accounts::movements`) صارت تشمل: المصروف المعتمد المدفوع من حساب (بتاريخه)، دفعات الموردين، التعويضات، تسليم العهد، ومرتجعاتها النقدية.
- المرفقات: `Attachments::TYPES['expense']` بصلاحيات خاصة (`Expenses::canAttach`)، والمجلد: مجلد المشروع، أو `Insight BOS/المصروفات/<YYYY-MM>`.
- المسارات تحت `/finance`: `expenses` (index بفلاتر الحالة و`to_reimburse` و`unpaid_bills` و`decide=1` «بانتظار اعتمادي»، create `?project_id|vendor_id`، store، show، edit/update، `approve`، `reject`، `cancel`)، `expense-categories` (settings.manage أو finance.edit all)، `vendors` (index/show بـ finance.view؛ store لمن يقدّم المصروفات أيضاً ويعيد JSON للنموذج؛ update/destroy بـ finance.edit؛ `pay` بـ finance.create all)، `vendor-payments/{id}/allocate|reverse`، `advances` (+ `return`، `reverse`)، `reimbursements` (+ `reverse`).
- الواجهات: `pages/finance/expenses/{Index,Form,Show}.vue` (مدير التصنيفات في Index)، `vendors/{Index,Show}.vue` (دفعة بتوزيع على الفواتير)، `advances/{Index,Show}.vue`، `reimbursements/Index.vue`. تبويبات المالية تظهر حسب الصلاحية.
- الاختبارات: `tests/Feature/ExpenseTest.php`.

## ما بُني في المقبوضات والحسابات (المرحلة 4، الخطوة 2: `phase-4-payments`)

- الجداول (`2026_12_01_000200_create_accounts_and_payments_tables.php`): `accounts` (صندوق/بنك/محفظة، عملة، رصيد افتتاحي بتاريخ، `is_active`، حذف ناعم = أرشفة)، `account_transfers` (`amount` بعملة المصدر و`to_amount` بعملة الوجهة، `reversed_at`)، `payments` (`kind` receipt | refund، رقم `RCPT-…` عند الإنشاء، العميل، الحساب، `refund_of_id`، المبلغ بعملة الحساب، `fx_rate` يوم الدفع، الطريقة، `status` posted | reversed + السبب)، `payment_allocations` (سند ← فاتورة: `amount` بعملة الفاتورة و`payment_amount` بعملة السند)، و`invoices.reminded_on`. morph map: `payment`، `account`. المفردات في `config/finance.php` (`account_types`، `payment_methods`، `overdue_reminder_days`، `aging_buckets`).
- **الأرصدة لا تُخزَّن**: `Accounts::balance/movements/statement` = الافتتاحي + المقبوضات − المردودات ± التحويلات غير المعكوسة (الخطوات التالية تضيف المصروفات ودفعات الموردين في `movements()`).
- `App\Services\Finance\Payments` المصدر الوحيد: `receive` (لا تاريخ مستقبلي، تسويات فورية اختيارية، كله في معاملة واحدة)، `allocate` (فاتورة صادرة لنفس العميل، لا يتجاوز المتبقي منها ولا غير المسوّى من السند؛ بين عملتين يُحسب `payment_amount` بسعر يوم السند أو يُدخل يدوياً)، `deallocate`، `refund` (من غير المسوّى فقط وبنفس العملة)، `reverse` (سبب إلزامي؛ المردودات تُعكس أولاً؛ تُحذف التسويات فتعود الفواتير مفتوحة)، `syncInvoice` (دفعة العقد المفوترة ← `done` عند السداد الكامل، وتعود `pending` إن انفكّ)، `credits` (رصيد العميل)، `openInvoices`، `convert`.
- `Invoice`: `paidAmount()` من التسويات، `withPaid()` (`paid_sum`)، `unpaid()`/`paid()` بشرط SQL. فلاتر الفواتير: `paid`، `partial`، `overdue`، وأي قيمة أخرى = غير مدفوعة. إلغاء فاتورة عليها دفعات مرفوض.
- `Receivables`: `statement` (كشف العميل: الفواتير مدين، المقبوضات دائن، المردود مدين، رصيد جارٍ بالدولار بسعر كل مستند)، `aging` (لكل عميل حسب أيام التأخر)، `remindOverdue` (الأمر `finance:overdue` **يومياً 09:10**: إشعار `finance.invoice_overdue` لمسؤول الفاتورة ومنشئها في الأيام 1، 7، 14، 30، 60 من التأخر، مرة في اليوم).
- PDF سند القبض/الرد: `ReceiptPdf` + `resources/views/pdf/receipt.php` (علامة «معكوس»).
- المسارات تحت `/finance`: `payments` (index، create `?client_id|invoice_id`، store، show، `pdf`، `allocate`، `refund`، `reverse`)، `DELETE allocations/{id}`، JSON `client-open/{client}` و`convert`؛ `receivables`، `statements/{client}` (+ `/xlsx` بصلاحية `finance.export`)؛ `accounts` (index، show = كشف الحساب بفترة، store/update/destroy/restore)، `transfers` (+ `reverse`). **الحسابات وكشف العميل بنطاق `all` فقط**؛ السندات بنطاق own (منشئها) أو all.
- الواجهات: `pages/finance/payments/{Index,Create,Show}.vue`، `pages/finance/accounts/{Index,Show}.vue`، `pages/finance/receivables/{Index,Statement}.vue`. صفحة الفاتورة فيها بطاقة «الدفعات» (تسجيل دفعة، والتسوية من رصيد العميل). قائمة الفواتير في صفحة العميل فيها رابط «كشف الحساب». تبويبات المالية: الفواتير، المقبوضات، الذمم المدينة، الصناديق والحسابات.
- الاختبارات: `tests/Feature/PaymentTest.php`.

## ما بُني في الفواتير (المرحلة 4، الخطوة 1: `phase-4-invoices`)

- الجداول (`2026_12_01_000100_create_invoices_tables.php`): `invoices` (عميل، جهة اتصال، مشروع/عقد/عرض اختيارية بنفس العميل، `status` draft | issued | cancelled، `issue_date`، `due_date`، `currency`، `fx_rate`، **`total` مثبّت عند الإصدار**، `payment_details`، `cancel_reason`، `source_invoice_id`)، `invoice_items` (مثل بنود العرض + `contract_schedule_id`)، و`time_entries.invoice_item_id`. morph map: `invoice`. المفردات في `config/finance.php`.
- الحالات المعروضة: `paid` و`partial` و`overdue` **محسوبة** من المدفوع (`Invoice::paidAmount()` = 0 حتى الخطوة 2) وتاريخ الاستحقاق.
- `App\Models\Concerns\HasLineAmounts`: حساب البند (gross/discount/net/tax) لبنود الفاتورة.
- `App\Services\Finance\Invoices` المصدر الوحيد: `saveDraft` (يستبدل البنود، يحجز دفعات العقود `contract_schedules.invoice_id` وقيود الوقت `time_entries.invoice_item_id`، ويرفض ما هو محجوز لفاتورة أخرى أو لعميل آخر)، `issue` (رقم `INV-…`، تثبيت الضريبة وسعر الصرف والإجمالي، تاريخ الإصدار لا يتجاوز اليوم، الاستحقاق = الإصدار + `paymentDays()` إن لم يُحدَّد)، `cancel` (سبب إلزامي، مرفوض إن وُجدت دفعات، يحرّر الدفعات والوقت)، `deleteDraft`، `duplicate`، `blank`/`fromQuote` (المقبول فقط)/`fromSchedules`، `billableTime($project)` (وقت قابل للفوترة غير مفوتر **في أسابيع معتمدة** من جداول الساعات، مجمّعاً لكل مهمة)، `draftRetainers()` (الأمر `finance:retainer-invoices` **يومياً 07:00**: مسودة لكل دفعة عقد شهري ساري تستحق خلال `invoices.retainer_lead_days` يوماً، وإشعار `finance.invoice_draft` لصاحب العقد).
- PDF: `InvoicePdf` + `resources/views/pdf/invoice.php` (نفس تصميم العرض: فاتورة إلى، الاستحقاق، المرجع، المدفوع والمتبقي، طريقة الدفع). علامة مائية: مسودة / ملغاة / مدفوعة. `QuotePdf::company()` صار مشتركاً.
- الإعدادات في «بيانات الشركة» ← `PUT /settings/invoice-defaults` (`invoices.payment_days`، `invoices.default_terms`، `invoices.payment_details`، `invoices.retainer_lead_days`).
- المسارات `/finance/invoices` (`InvoiceController`): index (ملخص المستحق والمتأخر)، create (`?client_id|project_id|quote_id|contract_id&schedule[]=`)، store، show، edit/update (المسودة فقط)، `issue`، `cancel`، `duplicate`، destroy (المسودة)، `pdf`. JSON للمحرر: `GET /finance/pending-schedules/{client}` و`GET /finance/billable-time/{project}` (`?invoice=` لإظهار ما تحجزه المسودة نفسها). الصلاحيات `finance.view|create|edit|delete` بنطاق own (المسؤول/المنشئ) أو all.
- المرفقات: `Attachments::TYPES['invoice']` (صلاحيات finance)، مجلد `<العميل>/الفواتير`.
- الواجهات: `pages/finance/invoices/{Index,Edit,Show}.vue`، `components/finance/{FinanceTabs,InvoiceList}.vue`، `lib/finance.js` (ألوان الحالات، حساب البنود). «المالية» في القائمة الجانبية. قوائم الفواتير في صفحات العميل والمشروع والعقد (`App\Services\Finance\InvoiceLists`)، عمود «الفاتورة» وزر «فوترة» لكل دفعة في صفحة العقد، وزر «فاتورة» في العرض المقبول.
- الاختبارات: `tests/Feature/InvoiceTest.php`.

## ملاحظات المستخدم بعد تجربة 3ب (`phase-3b-notes`)

- **القائمة الجانبية تُطوى** (سطح المكتب فقط): زر في الترويسة يحوّلها إلى شريط أيقونات بعرض `4.5rem`، واسم العنصر يظهر في تلميح عند مرور الفأرة (عنصر `fixed` كي لا يقصّه تمرير القائمة)، والعدّادات تصبح نقطة على الأيقونة. الاختيار في `localStorage` (`bos.sidebar`). الجوال كما هو (درج).
- `AppLayout` يقبل `wide` لإلغاء `max-w-7xl` (تستخدمه صفحة المهام).
- **صفحة المهام**: شجرة العملاء/المشاريع/القوائم صارت قائمة منسدلة من العنوان («كل المهام ▾» أو اسم المكان)، بحث يأخذ التركيز وتُغلق عند الاختيار، وزر «تثبيت» يعيدها لوحة جانبية (`localStorage` `bos.tasks.tree`). `TaskTree` فيه `bare` و`autofocus` ويُطلق `pick`. `Dropdown` يقبل `panelClass`.
- **الفلاتر في سطر واحد**: البحث + زر «فلاتر (n)» يفتح المسؤول والتاريخ والأولوية والوسم والنوع والحقول + «إظهار المكتملة» + عدد المهام.
- **إصلاح**: كانت صفحة المهام تمرّر أزرار العروض (قائمة/لوحة…) بدل أنواع المهام إلى الفلاتر والعروض وGantt (متغير `types` محلي يحجب الـ prop)، فكان فلتر «كل الأنواع» وأيقونات الأنواع وتلوين المعالم لا تعمل. صار اسمه `viewTypes`.
- **تصدير Gantt إلى Excel**: `GET /tasks/export/gantt?scale=day|week|month` + الموقع والفلاتر والترتيب و`subtasks` (زر «Excel» في عرض Gantt بالمقياس المعروض). `App\Services\Tasks\GanttExport`: ورقة «المهام» (الرمز، العنوان، القائمة، المشروع، المسؤولون، البدء، التسليم، المدة، الحالة، بانتظار) وورقة «Gantt» (شهر/سنة، ثم أيام أو أسابيع تبدأ السبت أو أشهر؛ خلايا ملوّنة على امتداد كل مهمة: أزرق، برتقالي للمسار الحرج، بنفسجي للمعلم، أحمر للمتأخرة، أخضر للمكتملة؛ أيام العطلة رمادية فاتحة؛ عمود اليوم مظلّل؛ مفتاح ألوان أسفلها). أكثر من 370 عموداً ← ينتقل تلقائياً لمقياس أكبر. حتى 5000 مهمة. الضيوف لا يصدّرون.
- **`App\Support\Xlsx`** (+ `XlsxSheet`): كاتب xlsx صغير على `ZipArchive` بلا مكتبة (نصوص، أرقام، تواريخ حقيقية، تعبئة، خط عريض/لون، محاذاة، حدود، عرض الأعمدة، تجميد، دمج، RTL). يُعاد استخدامه لتقارير المالية.
- الاختبارات: `tests/Feature/GanttExportTest.php`.

## ما بُني في المشاركة والضيوف (المرحلة 3ب، الخطوة 6: `phase-3b-guests`)

- الجداول (`2026_11_30_000600_create_access_grants_and_guests.php`): `users.is_guest`، `access_grants` (`user_id`، `scope_type` client | project | list، `scope_id`، `level` view | edit، `granted_by`؛ فريد لكل شخص ومكان)، `tasks.is_internal`، `comments.is_internal`.
- **`App\Services\Tasks\Access`**: `levels($permission)` (`tasks.view` ← view أو edit؛ `tasks.edit` و`tasks.create` ← edit؛ غيرها لا شيء)، `orTasks`/`orLists` (شروط SQL تُضاف إلى نطاق الرؤية)، `coversTask`، `hasGuests` (هل يرى المهمة ضيف)، `canShare` (`users.manage` أو من يدير المكان `CustomFields::canManage`)، `grant`/`revoke`/`invite` (ضيف جديد أو موجود بالبريد؛ صلاحياته العامة `GUEST_PERMISSIONS` = tasks.view/create/edit بنطاق own)، `passwordLink` (رابط «تعيين كلمة المرور» من نظام استعادة كلمة المرور).
- **الرؤية** في `Task::scopeVisibleTo/isVisibleTo` و`TaskList::scopeVisibleTo/isVisibleTo`: الموظف = نطاق صلاحيته **أو** ما شورك معه (view للعرض والتعليق، edit للتعديل والإنشاء). الضيف = ما أنشأه أو أُسند إليه + ما شورك معه فقط، **دون المهام الداخلية**، ولا يرى قوائم Insight Media الداخلية. `canManage` و`canCreateFor` ترفض الضيوف دائماً.
- **المهمة الداخلية** (`is_internal`، زر القفل في صفحة المهمة لمن يعدّلها؛ تنتقل لفرعياتها) لا يراها الضيوف. **التعليق الداخلي**: إن كان الضيوف يرون المهمة فالتعليق الجديد من الفريق داخلي افتراضياً إلا بتأشير «مرئي للضيوف» (`for_guests`)؛ الردود تتبع سلسلتها؛ تعليقات الضيف مرئية دائماً. الضيوف لا يُبلَّغون بالتعليقات الداخلية (`TaskNotifier::comment`).
- صفحة المهمة للضيف: بلا الوقت والسجل والقوالب والنقل بين القوائم، والفرعيات الداخلية والاعتماديات غير المرئية مخفية. التدقيق والمرفقات متاحة له حسب مستواه.
- **`RestrictGuests`** (middleware في مجموعة web): الضيف يصل فقط إلى صفحات المهام المسموحة (القائمة في `ALLOWED`)، «عملي»، الوارد، المرفقات، التدقيق، ملفه الشخصي، والنماذج العامة؛ لوحة القيادة تحوّله إلى «عملي»، وغيرها 403 أياً كانت صلاحياته. القائمة الجانبية للضيف: العناصر `guest: true` فقط.
- المسارات (JSON لنافذة المشاركة `ShareModal.vue`، زر «مشاركة» في صفحة المهام لعميل/مشروع/قائمة): `GET /tasks/access?type=&id=`، `POST /tasks/access` (`user_id`، `level`)، `POST /tasks/access/invite` (`name`، `email`، `level` ← يعيد `link`)، `POST /tasks/access/link/{user}` (رابط جديد)، `PUT/DELETE /tasks/access/{grant}`. في «المستخدمون» شارة «ضيف».
- الاختبارات: `tests/Feature/TaskGuestsTest.php`.

## ما بُني في نماذج الاستقبال والتدقيق (المرحلة 3ب، الخطوة 5: `phase-3b-intake`)

- الجداول (`2026_11_30_000500_create_intake_forms_and_proofing_tables.php`): `intake_forms` (`task_list_id`، `token` عشوائي 32 حرفاً للرابط، `is_public`، `is_active`، `fields` JSON، `defaults` JSON، `confirmation`، `submissions_count`)، و`attachments.previous_id` + `attachments.version` (نسخ الملف)، و`proof_comments` (`attachment_id`، `task_id`، `parent_id` للردود، `user_id` أو `author_name` لتعليقات العميل لاحقاً، `x`/`y` بالنسبة المئوية، `at_seconds`، `resolved_at/by`).
- **نماذج الاستقبال** `App\Services\Tasks\IntakeForms`: الأسئلة مفاتيح ثابتة `title` (دائماً) `description` `due` `priority` `files` `name` `email`، و`cf_<id>` لحقول القائمة المخصصة (الأنواع في `FIELD_TYPES`، بلا people وformula). `clean` يحذف المفاتيح غير الصالحة والمكررة. القيم التلقائية: المسؤولون، الوسوم، النوع، الأولوية، `due_in_days`. `submit` يتحقق من المطلوب، ينشئ المهمة (المنشئ = المستخدم، أو صاحب النموذج في الرابط العام) ويكتب «مقدّم الطلب» في الوصف، ثم يرفع الملفات بعد إنشاء المهمة. بلا مسؤول تلقائي يصل لصاحب النموذج إشعار `task.form` لتوزيعها. المهمة تُطلق أتمتة `task_created` كالعادة.
- المسارات: إدارة `GET /tasks/forms` (`tasks/Forms.vue` + `FormModal.vue`)، `GET /tasks/forms/fields?list=`، `POST/PUT/DELETE /tasks/forms` (لمن يدير القائمة: `CustomFields::canManage('list')`). التعبئة خارج مجموعة auth: `GET /forms/{token}` (الداخلي يحوّل الزائر لتسجيل الدخول)، `POST /forms/{token}` (حد 10 بالدقيقة، وحقل `website` مخفي كفخ للبوتات). الصفحة `pages/forms/Fill.vue` بهوية الشركة دون قائمة جانبية. في القائمة الجانبية «نماذج الاستقبال».
- **التدقيق** `App\Services\Tasks\Proofing`: لمرفقات المهمة من الصور والفيديو (`Attachment::isProofable`). `addComment` (نقطة x/y، أو لحظة، أو عام؛ الردود بلا موضع؛ يُبلغ المتابعين وصاحب التعليق الأصلي `task.proof` ويُطلق أتمتة `comment_added`)، `resolve`، `newVersion` (على آخر نسخة فقط؛ يرفع عبر `Attachments::store` ويربط `previous_id`)، `versions`، `payload`. الصفحة `GET /tasks/{task}/proof/{attachment}` (`tasks/Proof.vue`: نقر على الصورة لتثبيت دبوس مرقّم، شريط زمني بعلامات للفيديو و«تعليق عند اللحظة الحالية»، تبديل النسخ مع عدد المفتوح، إخفاء/إظهار المحلولة، الردود). المسارات: `POST /tasks/proof/{attachment}/comments`، `PATCH /tasks/proof-comments/{id}` (`resolved` لأي من يرى المهمة، `body` لصاحبه)، `DELETE` (صاحبه أو من يعدّل المهمة)، `POST /tasks/proof/{attachment}/version` (من يعدّل المهمة). الملف يُعرض من `/attachments/{id}/inline` (بث عبر BOS). في لوحة المرفقات زر «تدقيق» وشارة النسخة.
- الاختبارات: `tests/Feature/TaskIntakeTest.php`.

## ما بُني في القوالب والأتمتة (المرحلة 3ب، الخطوة 4: `phase-3b-automation`)

- الجداول (`2026_11_30_000400_create_templates_and_automations_tables.php`): `task_templates` (`type` task | list | project، `payload` JSON)، `automations` (`scope_type` all | client | project | list + `scope_id`، `trigger`، `trigger_config`، `conditions`، `actions`، `is_active`، `runs_count`، `last_run_at`)، `automation_runs` (سجل التنفيذ: ok | error، الرسالة، `dedupe_key` لمنع التكرار في المُشغِّلات الزمنية).
- **القوالب** `App\Services\Tasks\Templates`: `fromTask/fromList/fromProject` تحفظ الهيكل (الفرعيات، قوائم التحقق بتداخلها، الحقول، الوسوم، المسؤولين، النوع، الأولوية، التقدير، اسم الحالة، وحالات القائمة)، والتواريخ **أياماً نسبية** من يوم إنشاء المهمة/القائمة (`start_in_days`، `due_in_days`). `applyTask` (في قائمة أو كفرعية)، `applyList` (قائمة جديدة تحت عميل/مشروع)، `applyProject` (كل قوائم القالب داخل مشروع). المسارات: `POST /tasks/templates` (`from`، `id`، `name`)، `POST /tasks/templates/{id}/apply` (`list_id` | `parent_id` | `client_id` | `project_id`، `name`)، `DELETE /tasks/templates/{id}` (صاحبه أو `settings.manage`). الواجهة `TemplatesModal.vue`: في صفحة المهمة (حفظ كقالب / فرعية من قالب)، وفي صفحة المهام زر القوالب (إنشاء من قالب، حفظ القائمة أو قوائم المشروع كقالب، رابط الأتمتة).
- **الأتمتة** `App\Services\Tasks\Automations`: المُشغِّلات `task_created`، `status_changed` (to / from / to_group)، `assignee_added`، `field_changed`، `comment_added` تُطلق من `Tasks` و`CustomFields` و`Comments`؛ والزمنية `due_soon` (ساعات)، `overdue`، `status_stale` (حالة + أيام)، `monthly` (اليوم الأول، بلا مهمة) من الأمر `tasks:automations` **كل 15 دقيقة**. الشروط: الحالة، مجموعة الحالة، الأولوية، النوع، الوسم، المسؤول، `field:<id>` بعمليات is / is_not / empty / not_empty / gt / lt. الإجراءات: assign، set_status، set_priority، set_field، increment_field، add_tag، set_due، create_subtask، create_task، apply_template، move_to_list، notify. الأشخاص: معرّفات أو `assignees` / `watchers` / `creator` / `project_manager`؛ النصوص تقبل `{code} {title} {status} {list}` و`{month}` في اسم القائمة.
- تُنفَّذ **متزامنة** داخل الطلب، والإجراء الفاشل يُسجَّل في `automation_runs` ولا يوقف حفظ المستخدم. الأتمتة التي تُطلق أتمتة أخرى تتوقف عند **3 مستويات**.
- من يدير: من يدير الحقول المخصصة لذلك المكان (`CustomFields::canManage`). الصفحة `GET /tasks/automations?list|project|client=` (`tasks/Automations.vue`: القائمة مع آخر 5 تنفيذات، تفعيل/إيقاف، محرر «عندما ← إذا ← إذن» في `AutomationModal.vue`، ووصفات جاهزة للوكالة: مراجعة داخلية ← مهمة مراجعة للمدير الإبداعي، بانتظار العميل يومين ← تذكير، تعديلات ← عدّاد الجولات، تجاوز الجولات ← تنبيه، تجاوز الموعد ← إشعار، بداية الشهر ← قائمة محتوى من قالب).
- الاختبارات: `tests/Feature/TaskAutomationTest.php`.

## ما بُني في ضغط العمل وجداول الساعات (المرحلة 3ب، الخطوة 3: `phase-3b-workload`)

- الجداول (`2026_11_30_000300_create_workload_and_timesheets_tables.php`): `users.capacity_hours` (افتراضي 8) و`users.work_days` (JSON، 0=الأحد…6=السبت؛ null ← `config('tasks.work_days')` = الاثنين–الجمعة)، `time_off` (إجازات بسيطة إلى أن يأتي موديول HR)، `timesheets` (`user_id`، `week_start` = السبت، `status` draft | submitted | approved | rejected، `decided_by/at`، `note`).
- صلاحية جديدة: `tasks.approve_time` («اعتماد جداول الساعات»): `all` يعتمد للجميع، `assigned` لأعضاء المشاريع التي يديرها (أو من سجّل وقتاً عليها)، ولا أحد يعتمد أسبوعه. أضيفت لقالب «مدير مشاريع» في `RoleTemplateSeeder` (القوالب الموجودة لا تتغير؛ تُمنح يدوياً للمستخدمين الحاليين).
- **ضغط العمل** `App\Services\Tasks\Workload::build`: لكل شخص ويوم: الساعات المقدّرة (تقدير المهمة ÷ عدد المسؤولين ÷ أيام عمل الشخص بين البدء والتسليم، أو يوم التسليم وحده) مقابل السعة (0 في العطلة والإجازة)، مع قائمة المهام في كل خلية، والمجموع، وعلامة `over` لمن تجاوز سعته في الفترة.
- `WorkloadController`: `GET /tasks/workload?mode=workload|timeline&week=&weeks=1|2&project=` (صفحة `tasks/Workload.vue`: شبكة ساعات ملوّنة أخضر/أصفر ≥80%/أحمر >100%، و«الخط الزمني» أشرطة المهام لكل شخص)، `PUT /tasks/workload/capacity/{user}`، `POST /tasks/time-off`، `DELETE /tasks/time-off/{id}`. من يرى: `tasks.assign` بنطاق `all` (أو `tasks.approve_time` all) = الجميع؛ `assigned` = فرق مشاريعه؛ غيرهم = نفسه. تعديل السعة وإجازات الآخرين: `users.manage` أو `tasks.assign` all؛ كل شخص يسجّل إجازته.
- **جداول الساعات** `App\Services\Tasks\Timesheets`: `weekStart`، `for`، `assertOpen` (يرفض إضافة/تعديل/حذف قيود أسبوع مُرسل أو معتمد، ويُستدعى من `TimeTracking` و`TimeController`)، `submit` (يرفض إن كان المؤقت يعمل؛ يُبلغ المعتمِدين)، `decide` (approve | reject | reopen؛ يُبلغ صاحب الأسبوع)، `canApprove`. المسارات: `POST /timesheets/submit` (`week`، `note`)، `GET /tasks/timesheets?status=` (`tasks/Timesheets.vue`)، `POST /timesheets/{id}/decide`. صفحة «وقتي» فيها شريط حالة الأسبوع وزر الإرسال (وأزرار القرار للمعتمِد).
- القائمة الجانبية: «ضغط العمل» و«جداول الساعات».
- الاختبارات: `tests/Feature/WorkloadTest.php`.

## ما بُني في الاعتماديات وGantt والتكرار (المرحلة 3ب، الخطوة 2: `phase-3b-deps`)

- الجداول (`2026_11_30_000200_create_task_dependencies_and_recurrence.php`): `task_dependencies` (`task_id` ينتظر `depends_on_id` بنوع `waiting`، أو `link` لربط عادي يُقرأ من الطرفين)، و`tasks.recurrence` (JSON) و`tasks.recurred_from_id`.
- `App\Services\Tasks\Dependencies`: `add` (waiting | blocking | link، يمنع الربط بالنفس والحلقات)، `remove`، `openBlockers`، `shiftDependents` (تحريك تسليم مهمة يحرّك بدء وتسليم كل ما ينتظرها وما بعده بالمقدار نفسه، والمكتملة لا تتحرك)، `forTasks` (للصفوف: `waiting_on` و`blocked`)، `payload` (صفحة المهمة: بانتظار / تعطّل / مرتبطة).
- **إغلاق مهمة بانتظار مهام مفتوحة** يرفضه `Tasks::update` بخطأ `blocked` ما لم يُرسل `force: true`؛ `patchTask` في `lib/tasks.js` يعرض تأكيداً ويعيد الإرسال. الإجراء الجماعي يتخطى المهام المعطّلة.
- المسارات: `POST /tasks/{task}/dependencies` (`other_id`، `type`)، `DELETE /tasks/dependencies/{id}`، `GET /tasks/lookup?q=&exclude=` (JSON لمنتقي المهام `TaskPicker`).
- **Gantt**: عرض `view=gantt` (`TaskGanttView.vue` بمكتبة `frappe-gantt` v1، الحاوية `dir=ltr`): شريط من البدء إلى التسليم (أو يوم التسليم وحده)، أسهم الاعتماديات، تقدّم من الفرعيات، ألوان للمكتمل والمتأخر والمعلم، **المسار الحرج** (من المهمة المفتوحة التي تنتهي آخراً رجوعاً عبر أحدث مُعطِّل)، سحب للتحريك والتمديد (يحفظ الوقت إن كان للتاريخ وقت)، ونقرتان لفتح المهمة. `SavedView::TYPES` فيه `gantt`.
- **التكرار** `App\Services\Tasks\Recurrence`: `clean` (freq daily|weekly|monthly|yearly، interval، weekdays 0=الأحد، on complete|schedule، until)، `next`، `label`، `spawn` (نسخة جديدة: القائمة، الأشخاص، الوسوم، النوع، الحقول، قوائم التحقق غير مؤشَّرة، الفرعيات؛ تواريخها مزاحة إلى الموعد التالي؛ القاعدة تنتقل إليها)، `runScheduled`. عند الإغلاق: من `Tasks::update`. بالجدول: الأمر `tasks:recurring` **يومياً 00:10**. الواجهة `RecurrencePicker.vue` في صفحة المهمة، وأيقونتا ⏳ (معطّلة) و🔁 (متكررة) في الصفوف.
- الاختبارات: `tests/Feature/TaskDepsTest.php`.

## ما بُني في الحقول المخصصة وأنواع المهام (المرحلة 3ب، الخطوة 1: `phase-3b-fields`)

- الجداول (`2026_11_30_000100_create_custom_fields_and_task_types.php`): `task_types` (اسم، أيقونة lucide، لون، `is_milestone`، `is_default`)، `custom_fields` (`type`، `options` JSON، `scope_type` = all | client | project | list + `scope_id`، حذف ناعم)، `task_type_fields` (حقول النوع)، `custom_field_values` (`value` JSON + `sort_value` نصي للفلترة والفرز)، و`tasks.task_type_id`.
- أنواع الحقول: نص، رقم، مبلغ (بعملة)، قائمة منسدلة، تسميات (متعددة)، تاريخ، مربع اختيار، أشخاص، رابط، تقييم، نسبة، ملف (من مرفقات المهمة)، صيغة (`App\Support\Formula`: أرقام و`+ - * /` وأقواس و`{id}` لحقل رقمي و`{estimate}` للتقدير بالساعات؛ بلا eval، تُحسب وقت العرض ولا تُخزن).
- **متى يظهر الحقل على المهمة** (`CustomFields::forTask`): نطاقه يغطي موقعها (الكل، أو عميلها، أو مشروعها، أو قائمتها)، وإن كان مربوطاً بأنواع فالمهمة من أحدها.
- الخدمة `App\Services\Tasks\CustomFields`: `forTask`، `forLocation`، `save` (تعريف + خيارات + أنواع)، `setValue` (تحقق حسب النوع، سجل نشاط)، `valuesFor` (قيم صفوف كثيرة + حساب الصيغ)، `display` (نص للسجل وCSV)، `canManage` (`settings.manage` أو `tasks.edit` بنطاق `all` لأي نطاق؛ مدير المشروع لحقول مشروعه؛ من يدير القائمة لحقولها).
- المسارات: `POST /tasks/fields`، `PUT|DELETE /tasks/fields/{id}`، `PUT /tasks/{task}/fields/{field}` (`value`)؛ الأنواع في الإعدادات: `POST|PUT|DELETE /settings/task-types` (حذف نوع ينقل مهامه للافتراضي).
- في العروض: صفوف المهام تحمل `type_id` و`fields` (`{fieldId: value}`). الجدول يقبل أعمدة `cf:<id>` وعمود `type`، والترتيب `sort=cf:<id>`، والتجميع `group=type` أو `group=cf:<id>` (قائمة منسدلة؛ السحب في اللوحة يغيّر القيمة)، والفلاتر `types[]` و`fields[<id>]=<قيمة>` (منسدلة ومربع اختيار في الواجهة). التصدير يضيف أعمدة الحقول المختارة.
- الواجهة: `FieldValue` (عرض وتعديل حسب النوع)، `FieldDefModal`، `FieldsManager` (من قائمة إعدادات القائمة أو زر الحقول في المشروع/العميل)، `TaskTypeModal`، `TypeIcon`؛ صفحة المهمة فيها منتقي النوع وبطاقة «الحقول»؛ إعدادات المهام فيها الأنواع وكل الحقول. `lib/tasks.js`: `typeIcons`، `fieldText`، `groupTasksExtra`.
- `TaskSeeder` يضيف الأنواع: مهمة (الافتراضي)، معلم، مخرَج للعميل، جلسة تصوير، منشور، اجتماع.
- الاختبارات: `tests/Feature/TaskFieldsTest.php`.

## نطاق المرحلة 2 (العملاء والمشاريع والعقود + ربط التخزين)

**CRM**
- العملاء المحتملون (leads): مصدر، مرحلة، تقييم، قيمة متوقعة، مسؤول؛ لوحة Kanban بالمراحل؛ كشف التكرار ودمج السجلات.
- العملاء (clients) وجهات الاتصال (contacts)، ملف العميل 360°.
- الفرص (opportunities): مراحل، احتمالية، تاريخ إغلاق متوقع، سجل تنقّل المراحل، **سبب خسارة إلزامي**، عرض توقعات موزون.
- الأنشطة (crm_activities) مع تذكيرات.
- معالج تحويل المحتمل ← عميل + جهة اتصال + فرصة.
- كتالوج الخدمات (`services` تحت `service_categories`).
- عروض الأسعار (quotes + quote_items) ببنود وضريبة حسب التصنيف، PDF بهوية الشركة، قبول العرض ← مشروع.
- العقود (contracts + contract_schedules): مشروع أو شهري (retainer)، جدول دفعات/مراحل (الفوترة نفسها في المرحلة 4).

**المشاريع**
- projects (عميل، عرض/عقد، مدير، نوع، ميزانية، تواريخ، حالة)، project_members، milestones، project_risks، project_issues، change_requests (أثر تكلفة/وقت + اعتماد).
- قوالب مشاريع حسب النوع (هوية، حملة، إنتاج فيديو، موقع، معرض).
- مساحة المشروع بتبويبات (الملخص، المراحل، المخاطر والمشكلات، طلبات التغيير، الملفات). المهام نفسها في المرحلة 3أ (تسلسل: عميل ← مشروع ← قائمة مهام ← مهمة).

**التخزين**
- ربط فعلي للمزودين الأربعة (OAuth لـ Google Drive/OneDrive/Dropbox، WebDAV لـ WD My Cloud)، اختبار الاتصال، مجلدات تلقائية لكل عميل ومشروع، جدول `attachments` متعدد الأشكال، فتح الملف في الخدمة نفسها، إعادة المحاولة عند الفشل.
- يحتاج من المستخدم: إنشاء تطبيقات OAuth (Google Cloud / Microsoft Entra / Dropbox) ووضع المفاتيح في `.env` على الخادم.

**مؤجل (لا تبنِه الآن):** بوابة العميل (المرحلة 6)، الرواتب، المخزن والإهلاك المتعدد، الهيكل التنظيمي، SLA، ربط البريد/VoIP.

## اقتراح ترتيب العمل في المرحلة 2

1. ~~الجداول والنماذج والاختبارات لـ CRM.~~ ✅
2. ~~واجهات CRM (Kanban، العملاء، الفرص، الأنشطة، التحويل).~~ ✅
3. ~~الخدمات وعروض الأسعار + PDF.~~ ✅
4. ~~العقود.~~ ✅
5. ~~المشاريع ومساحة المشروع.~~ ✅
6. ~~ربط التخزين والمرفقات.~~ ✅

## قرارات تحتاج مراجعة

قرارات اتُّخذت أثناء العمل دون الرجوع للمستخدم (الأبسط والأنفع للوكالة). راجعها وغيّر ما لا يناسب.

**المرحلة 7 — الخطوة 6 (الإنتاج والنسخ الاحتياطي والدليل):**
1. **مكان النسخ الاحتياطي = مزود التخزين السحابي المربوط** (الخيار المقترح أولاً في الخطة؛ لم يُحسم صراحة). بديل إضافي مجاني: فعّل نسخ Plesk المجدولة أيضاً.
2. النسخة تُكتب بـ PHP لا بـ `mysqldump` لأن الاستضافة المشتركة قد تمنع أوامر النظام. لقاعدة كبيرة جداً لاحقاً يُستبدل بنسخ Plesk.
3. `.env` داخل الأرشيف (فيه `APP_KEY` اللازم لفك توكنات التخزين)، لذلك التشفير بـ `BACKUP_PASSWORD` مهم. بلا كلمة مرور تُرفع النسخة غير مشفّرة وتقول حالة النظام ذلك.
4. مدة الحفظ 14 يوماً، وأحدث نسخة سليمة لا تُحذف أبداً.
5. صفحة حالة النظام والاستيراد بصلاحية `settings.manage` لا لمدير النظام وحده.
6. الدليل نص ثابت في الكود (`App\Support\Guide`)، يُعدَّل بدمج لا من الواجهة.
7. **لم يُنفَّذ من بند «التثبيت» في الخطة الأصلية** (لم يكن ضمن الخطوات الست المعتمدة): التحقق بخطوتين للمدراء، قياس الأداء ببيانات بحجم سنة وإضافة فهارس، اختبار آلي للدورة الكاملة من المحتمل حتى الدفعة، ومراجعة شاملة لصلاحيات كل المسارات.

**المرحلة 7 — الخطوة 5 (الاستيراد):**
1. الاستيراد للإضافة فقط: الصف الموجود أصلاً يُتخطى ولا يحدّث السجل. لتصحيح سجل عدّله من صفحته.
2. الذمم الافتتاحية فواتير صادرة حقيقية (تأخذ رقماً من تسلسل الفواتير وتظهر في كشف العميل وأعمار الذمم). تاريخها يدخل إيراد شهرها في الأرباح والخسائر؛ اجعل تاريخها قبل بداية التشغيل كي لا تختلط بإيراد الفترة الجديدة. غير الدولار يأخذ سعر صرف اليوم.
3. رصيد الحساب الافتتاحي لحساب جديد فقط؛ الحساب الموجود يُعدَّل رصيده من صفحة الحسابات. لا أرصدة سالبة.
4. الموظفون المستوردون يدخلون مباشرة (بلا قائمة تهيئة) وبلا صلاحيات وبكلمة مرور عشوائية: أرسل لكل منهم رابط تعيين كلمة المرور من «المستخدمون». الرواتب تُستورد إن كان المستورِد يملك «عرض الرواتب».
5. صف المثال في القالب يُتجاهل إن تُرك كما هو.
6. لم تُضف أرصدة افتتاحية للموردين (المستحقات لهم): تُدخل فواتير مورد عادية إن وُجدت.

**المرحلة 7 — الخطوة 4 (الخصم والتحميل والربحية):**
1. خصم الفاتورة نسبة أو مبلغ ثابت (بعملة الفاتورة)، يُحسب على مجموع البنود بعد خصوماتها وقبل الضريبة. عروض الأسعار لم تتغير (خصم البند فقط).
2. تحميل المصروف اختياري عند الاعتماد: الافتراضي «كما أُدخل». يمكن تغييره بعد الاعتماد من زر «التحميل».
3. نصيب «الشركة» من مصروف موزَّع لا يظهر على أي مشروع أو عميل في الربحية؛ يبقى في الأرباح والخسائر كاملاً (الأرباح والخسائر لا تتأثر بالتحميل).
4. ميزانيات مراكز التكلفة وميزانية الشركة تحسب المصروف كاملاً بلا نظر للتحميل؛ ميزانية المشروع تحسب ما حُمِّل عليه.
5. الراتب بغير الدولار يُحوَّل بسعر آخر يوم في الشهر (أو اليوم للشهر الجاري). من لا راتب شهرياً له (بالساعة، بالمهمة، متعاقد) تبقى تكلفته = تكلفة الساعة المخزنة.
6. موظف براتب شهري لم يسجّل أي وقت في شهر: راتب ذلك الشهر لا يُحمَّل على أي مشروع (يظهر في الأرباح والخسائر فقط إن سُجّل مصروفاً).
7. بند «ساعات العمل» في ميزانيات المشاريع بقي على تكلفة الساعة المخزنة كي لا تتحرك أرقام الميزانية مع ساعات الشهر.

**المرحلة 7 — الخطوة 3 (الموارد البشرية والمتعاقدون والأصول):**
1. المتعاقد لا يأخذ صلاحيات تلقائياً: امنحه «المهام: عرض — المُسند إليه» (وتسجيل الوقت إن أردتم) كأي حساب. ربطه بالمورد للمرجع والدفع من المالية؛ لا تُنشأ مستحقات تلقائياً.
2. المتعاقدون يبقون في ضغط العمل وجداول الساعات إن سجّلوا وقتاً (المستثنى: الحضور والإجازات والتأخير).
3. نصف اليوم بوقت محدد يحتاج وقتي البداية والنهاية ويُحسب نصف يوم من الرصيد أياً كانت مدته.
4. إنهاء الخدمة بتاريخ اليوم: يبقى الدخول حتى منتصف الليل ويتوقف 00:20. زر «إعادة للعمل» يعمل في الحالتين.
5. حذف نموذج تقييم أو تعديله لا يغيّر المراجعات التي نُسخت منه. الأوزان 1–10.
6. يُحذف من سجل التجديدات الأحدث فقط (لأن كل تجديد يحمل الموعد الذي قبله). ربط المصروف اختياري ومن آخر 60 مصروفاً.
7. تغيير أيام الشخص لا يعدّل أرصدة أو طلبات إجازة سابقة؛ يؤثر على حساب التأخير والغياب وأيام العمل من تاريخه.

**المرحلة 7 — الخطوة 2 (التسليم والبوابة والإعلانات):**
1. التعليقات لم تكن تحمل ملفات (صور ملصقة فقط)، فأضيف زر «إرفاق» للتعليق. «ملفات آخر تعليق» = ما أُرفق به + الصور الملصقة فيه.
2. ~~تعليق بعدة ملفات = تسليم لكل ملف~~ **عُدّل بطلب الإدارة (2026-11-30):** المهمة تسليم واحد، وملفات التعليق كلها نسخة واحدة فيه يعتمدها العميل مرة واحدة. التسليمات المتعددة التي أُنشئت للمهمة نفسها قبل التعديل (بيانات اختبار) تبقى كما هي.
3. التسليم التلقائي سلوك مدمج بمفتاح تشغيل (مفعّل)، لا وصفة أتمتة تُنسخ لكل مشروع. وصفة «بانتظار العميل ← إرسال للمراجعة» القديمة تبقى تعمل ولا تُخطئ إن سبقها الإرسال التلقائي.
4. الملف المرسل للعميل يشير لنفس ملف المهمة في التخزين (لا نسخة ثانية)؛ حذفه من المهمة لا يحذفه من التسليم.
5. إعادة فتح المعتمد تحسب جولة تعديل، ولا تتاح حين يكون الحد 0 أو مستنفداً (يُرفع الحد من صفحة التسليم أو يُنشأ تسليم جديد).
6. الإعلان المجدول يُنشر خلال 5 دقائق من موعده (دورة الـ Scheduler).
7. إجراء «النشر في قناة» ينشر باسم من نفّذ الأتمتة (أو مدير النظام للأتمتة الزمنية) حتى لو لم يكن عضواً في القناة.
8. منع المشاركة يشمل أي بريد مسجّل كجهة اتصال عميل، لا حسابات البوابة فقط. الضيوف الحاليون من العملاء (إن وُجدوا في بيانات الاختبار) لا يُحذفون تلقائياً.

**المرحلة 7 — الخطوة 1 (الإصلاحات):**
1. صلاحية التكاليف وُضعت تحت «المالية» باسم `finance.view_costs`، وأي نطاق لها يكفي. من يملك `projects.manage_budget` دونها يرى الميزانيات (المخطط والمصروف الفعلي) دون تكلفة الساعات.
2. المصروفات نفسها (ومنها الرواتب إن سُجّلت مصروفاً) تبقى ظاهرة لمن يملك صلاحية المالية؛ المخفي هو تكلفة الساعة وتكلفة الوقت والربحية.
3. جداول الساعات القديمة التي بدأ أسبوعها السبت تبقى في القاعدة لكنها لا تطابق الأسابيع الجديدة (بيانات تجريبية).
4. سؤال «تحريك المهام التابعة؟» نافذة تأكيد المتصفح: موافق = نعم، إلغاء = تغيير موعد هذه المهمة فقط.
5. المؤقت الذي بدأ بعد نهاية الدوام يُترك حتى منتصف الليل ثم يُغلق عنده؛ ومن هو مسجّل حضوره لا يُوقف مؤقته حتى ينصرف.
6. تذكير إرسال الأسبوع يصل لمن سجّل وقتاً في الأسبوع فقط.
7. «التقارير» و«الإعدادات» تحت مجموعة «الإدارة» في القائمة؛ إعدادات الدوام تبقى داخل الموارد البشرية.

**المرحلة 6 — الخطوة 4 (بوابة العميل):**
1. **الدخول بحساب لا برابط عام:** حساب البوابة ضيف مربوط بجهة اتصال، بكلمة مرور يعيّنها العميل من رابط ترسلونه أنتم (لا بريد صادر). السبب: البوابة تعرض الفواتير والرصيد، والرابط العام إن أُعيد توجيهه يكشفها. **رابط المراجعة المؤقت** (المخطط) موجود لكن لتسليم واحد فقط، بلا فواتير ولا ملفات أخرى.
2. **روابط تعيين كلمة المرور صالحة 3 أيام** بدل 60 دقيقة (تشمل الضيوف ونسيان كلمة المرور)، لأنها تُنسخ وتُرسل يدوياً.
3. **لا إشعارات للعميل** داخل البوابة ولا بالبريد (البريد مؤجل)؛ الصفحة الرئيسية تعرض ما ينتظر قراره. الفريق يُبلَّغ بكل تعليق وقرار وطلب.
4. **تعليقات التسليم كلها مرئية للعميل**؛ النقاش الداخلي يكون في المهمة المرتبطة.
5. **الجولة = كل «طلب تعديل»** من العميل. التجاوز ينبّه مدير المشروع ويعرض رابط «فوترة الجولات الإضافية» (فاتورة يدوية للمشروع)؛ لا يُمنع العميل من طلب جولة إضافية.
6. حدّ الجولات يُنسخ من العقد عند إنشاء التسليم ويمكن تغييره لكل تسليم؛ فارغ = بلا حد.
7. **الاعتماد نهائي:** لا نسخ بعده؛ أي عمل إضافي تسليم جديد. والقرار يكون على آخر نسخة أُرسلت فقط.
8. **مسودة الفاتورة عند الاعتماد** فقط إن كان التسليم مرتبطاً بدفعة عقد معلّقة غير مفوترة (مفتاح تشغيل في الإعدادات)، وتبقى مسودة تُصدرها المالية.
9. البوابة تعرض **الفواتير الصادرة فقط** (لا المسودات ولا الملغاة) وكشف الحساب بالدولار كما في المالية، ويمكن إخفاء القسم كله من الإعدادات.
10. **مكتبة الملفات لا تعرض شيئاً تلقائياً** من ملفات العميل والمشروع: الفريق يظهر الملف بزر العين. النسخ المرسلة من التسليمات وملفات العميل نفسه تظهر دائماً.
11. **الطلب الجديد** يدخل أول قائمة في المشروع المختار (أو «مهام عامة» للعميل) دون مسؤول؛ يصل إشعار لمسؤول الحساب ومدير المشروع لتوزيعه. نماذج الاستقبال العامة باقية كما هي.
12. **إعلانات العملاء** (المذكورة في قرار الإعلانات 3) لم تُبنَ؛ يمكن إضافة قسم «أخبار» للبوابة لاحقاً إن احتجتموه.

**المرحلة 6 — الخطوة 3 (لوحة القيادة):**
1. **لوحة واحدة لكل شخص** تتكوّن حسب صلاحياته (لا لوحة «مدير» منفصلة)؛ بطاقات الإدارة تظهر لمن يملك الصلاحية بنطاق all حيث تمس أرقام الشركة كلها (المالية، الاستغلال).
2. التخصيص ترتيب وإظهار/إخفاء فقط (لا سحب وإفلات ولا تغيير أحجام).
3. الأسبوع يبدأ السبت (كجداول الساعات)؛ الاستغلال = الساعات المسجلة ÷ (ساعات اليوم × أيام الدوام حتى اليوم)، ويُستثنى من سعته صفر.
4. **التقارير المجدولة بالبريد مؤجلة** مع البريد الصادر؛ عنصر «التقارير» في القائمة ما زال «قريباً» (تقارير المالية في موديولها).

**المرحلة 6 — الخطوة 2 (الإعلانات):**
1. **من يملك `comms.announce` ينشر لأي جمهور** (لا تقييد لنطاق own/assigned بقسمه أو فريقه)؛ النطاق all يضيف إدارة إعلانات الآخرين. القالب «موارد بشرية» فيه الصلاحية بنطاق all.
2. **لا جدولة نشر ولا مسودات**: الإعلان يُنشر فور حفظه.
3. الإعلانات **لا تظهر للضيوف** (العملاء) أبداً؛ إعلانات العملاء تأتي مع بوابة العميل.
4. الحذف ناعم (يختفي من الجميع ويبقى في قاعدة البيانات وسجل التدقيق).
5. تغيير **عنوان أو نص** تعميم يحتاج تأكيداً يطلب التأكيد من الجميع من جديد؛ تغيير الجمهور أو التثبيت لا يفعل.

**المرحلة 6 — الخطوة 1 (الدردشة):**
1. **لا أحد يقرأ قناة خاصة أو رسالة خاصة ليس طرفاً فيها، ولا المدير العام.** إن أردتم رقابة إدارية على المحادثات الخاصة فهذا قرار سياسة يُضاف لاحقاً ويُذكر في سياسة الخصوصية.
2. **التحديث كل 4 ثوانٍ** والصفحة مفتوحة وظاهرة، وشارة القائمة كل دقيقة؛ لا WebSockets على الاستضافة.
3. **قنوات المشاريع**: المدير وأعضاء الفريق فقط (لا المسندون للمهام من خارج الفريق ولا الضيوف). تُؤرشف عند اكتمال المشروع أو إلغائه وتعود إن أعيد تفعيله.
4. **الردود في النقاش لا تُحسب في غير المقروء للقناة**؛ يصل بها إشعار لصاحب النقاش ومن شارك فيه.
5. الإشعارات مجمّعة: إشعار واحد للرسائل الخاصة غير المقروءة من الشخص نفسه، وواحد لكل نقاش؛ الإشارة @ تُبلَّغ دائماً.
6. التفاعلات من 8 رموز ثابتة (👍 ❤️ 😂 🎉 👀 ✅ 🙏 🔥) لا لوحة رموز كاملة.
7. تعديل الرسالة مسموح لصاحبها في أي وقت (تظهر «معدّلة»)، والحذف يترك أثراً «حُذفت هذه الرسالة».
8. تحويل الرسالة إلى مهمة يسند المهمة لمن حوّلها ويُسقط الصور الملصقة من الوصف (لأن قارئ المهمة قد لا يرى القناة)؛ الملفات المرفقة تبقى في الدردشة.
9. لا إشعار بالبريد ولا ملخص يومي للرسائل غير المقروءة (البريد الصادر مؤجل).

**الخطوة 5 (المشاريع):**
1. **الميزانية = قيمة المشروع المتفق عليها مع العميل** (ما يدفعه العميل)، لا ميزانية التكلفة الداخلية. تُنسخ من العرض (الصافي قبل الضريبة) أو من العقد (قيمته، أو مجموع دفعات الشهري). التكلفة الفعلية تأتي لاحقاً من الساعات والمصروفات.
2. **قوالب المشاريع في `config/projects.php`** لا في جدول قابل للتعديل من الواجهة. تعديلها يحتاج تعديل الملف؛ واجهة لإدارتها يمكن إضافتها لاحقاً (مع مهام القالب في المرحلة 3أ).
3. أُضيف نوع **«إدارة منصات التواصل»** إلى الأنواع الخمسة في المواصفات، لأنه أشيع نوع مع العقود الشهرية. المشروع المنشأ من عقد شهري يأخذ هذا النوع افتراضياً.
4. **رقم للمشروع** `PRJ-YYYY-NNNN` يُمنح عند الإنشاء (يُستخدم في أسماء مجلدات التخزين).
5. المراحل تُنجز **يدوياً** الآن؛ حساب نسبتها من المهام ينتظر المرحلة 3أ.
6. **عدّاد جولات التعديل** المذكور مع طلبات التغيير مؤجل إلى التسليمات وبوابة المراجعة (المرحلة 6)؛ طلب التغيير الآن يحمل أثر التكلفة والوقت فقط.
7. عرض الميزانية مقصور على من لديه `projects.manage_budget` أو `projects.approve_changes` أو `finance.view`؛ أعضاء الفريق العاديون لا يرونها.
8. أرشفة المشروع (soft delete) لا تفك ربطه بالعرض/العقد، فلا يمكن إنشاء مشروع جديد من نفس العرض بعد أرشفة مشروعه.

**المرحلة 5 — الخطوة 6 (إعدادات الدوام):**
1. **أيام الموظف الخاصة غير مؤرَّخة** (تغييرها يسري على الحسابات كلها)، بخلاف جدول الشركة المؤرَّخ.
2. دقائق التأخير تُحسب **من بداية الدوام** متى تجاوزت السماح (تأخير 20 دقيقة مع سماح 15 = 20 دقيقة).
3. التعويض يشترط إكمال **ساعات الجدول كاملة** في اليوم (مجموع الجلسات)، والخروج المبكر في اليوم المعوَّض لا يُحسب.
4. الموقع يُطابَق مع **أقرب** مكان للشخص؛ «خارج المكان» علامة للمراجعة لا تمنع التسجيل. دقة الجهاز تُعرض ولا تدخل في الحكم.
5. خصم التأخير يُطبَّق على الأنواع **الشهرية** المعلَّمة فقط، ويظهر كجزء من «المستخدم»؛ لا يرفض النظام التأخير إذا نفد الرصيد (يظهر الرصيد سالباً للإجراء).
6. نصف اليوم في الإجازة اليومية يُلغي حساب التأخير والخروج المبكر ذلك اليوم.

**المرحلة 5 — الخطوة 5 (الحجوزات والصيانة والاشتراكات):**
1. **الحجز لا يغيّر العهدة**؛ استلام المعدات يومها يتم بـ «تسليم عهدة» كالعادة. الحجز يمنع التعارض فقط.
2. أي شخص لديه `assets.view` (حتى بنطاق own) يحجز أي أصل غير مستبعد؛ الحجز على أصل في الصيانة مسموح (للتخطيط).
3. **تكلفة الصيانة والاشتراكات معلومة فقط** ولا تُنشئ مصروفاً؛ الدفع يُسجَّل في المالية.
4. «سُجّل التجديد» ينقل الموعد دورة واحدة يدوياً؛ لا تجديد تلقائي للتاريخ حتى لو كان الاشتراك يتجدد تلقائياً عند المزود.

**المرحلة 5 — الخطوة 4 (الأصول):**
1. **الإهلاك خطي شهري فقط** (بلا طرق متعددة، كما في المواصفات «المخزن والإهلاك المتعدد مؤجل»)، والقيمة الدفترية للعرض فقط ولا تُقيَّد في المالية.
2. **شراء الأصل لا يُنشئ مصروفاً تلقائياً**؛ يُسجَّل المصروف في المالية كالعادة (تصنيف معدات) ويُرفق الإيصال بالأصل إن أردت. الربط بينهما يمكن إضافته لاحقاً.
3. **مبلغ البيع عند الاستبعاد معلومة فقط**؛ قبضه يُسجَّل في المالية.
4. نطاق `assigned` في الأصول يعامَل مثل `all` (لا يوجد «مسند إليه» للأصل غير حامله).
5. الماسح الداخلي يعتمد على `BarcodeDetector` (Chrome/Android)؛ على iPhone تُستخدم كاميرا الجوال مباشرة لأن الملصق يحمل رابطاً كاملاً.

**المرحلة 5 — الخطوة 3 (تقييم الأداء):**
1. **مقياس واحد من 1 إلى 5** للأهداف والتقييم العام؛ التقييم العام يحدده المقيّم ولا يُشتق آلياً من الأهداف (المتوسط الموزون يُعرض بجانبه للاسترشاد).
2. **لا تقييم 360°** (زملاء/مرؤوسون)؛ فقط ذاتي + المدير. يمكن إضافته لاحقاً.
3. الأرقام التلقائية للفترة **للاسترشاد فقط** ولا تدخل في الدرجة.
4. إغلاق الدورة يجعل كل مراجعاتها للقراءة فقط (حتى غير المكتملة)، ويمكن إعادة فتحها.

**المرحلة 5 — الخطوة 2 (الحضور والإجازات):**
1. **الحضور اختياري التقييد**: بلا عناوين IP يُقبل التسجيل من أي مكان (العمل عن بعد شائع). تقييد الموقع الجغرافي (GPS) لم يُبنَ.
2. **العطل الرسمية غير مُمثَّلة**؛ أيام الإجازة = أيام دوام الشخص في الفترة. يمكن إضافة جدول عطل لاحقاً.
3. **الرصيد سنوي بلا ترحيل تلقائي**؛ الترحيل يُدخل يدوياً كرصيد خاص للسنة الجديدة. الطلب الذي يعبر السنة يُقسم طلبين.
4. **الطلب لا يتجاوز الرصيد** (المعلّق يُحسب من الرصيد). الإجازة بدون أجر بلا حد.
5. **التأخير** يُحسب من وقت بداية دوام واحد للشركة؛ لا ورديات لكل موظف.
6. **الجلسة المنسية** تُغلق تلقائياً بعد ساعات يوم الشخص وتظهر بعلامة «إغلاق تلقائي» ليصححها HR.
7. جدول `time_off` اليدوي في «ضغط العمل» باقٍ لمن يريد تسجيل غياب سريع؛ الإجازات المعتمدة تضيف صفوفها تلقائياً.

**المرحلة 5 — الخطوة 1 (الموظفون):**
1. **نطاق المرحلة 5 = الموارد البشرية + الأصول** (الفرق والضمان موسومان «المرحلة 5» في المواصفات). التواصل الداخلي واللوحات لم تُحدَّد لها مرحلة، فاقترحتها للمرحلة التالية. الرواتب مؤجلة كما اتُّفق، والأعمدة (`pay_type`، `base_salary`، `allowances`، `pay_currency`) جاهزة لها.
2. **كل موظف ومستقل حساب مستخدم** (قد لا يدخل النظام)، لا جدول موظفين منفصل عن المستخدمين، كي تعمل المهام والوقت والمصروفات معه مباشرة.
3. **قوائم التهيئة والمغادرة قوائم تحقق داخل ملف الموظف** (من قالب في `config/hr.php`) لا مهاماً في موديول المهام، لأنها تخص HR وتُغلق بإغلاق بنودها. تعديل القالب يحتاج تعديل الملف.
4. **الفريق لا يُسند كجهة على المهمة**؛ اختياره في المنتقي يضيف أعضاءه. هذا يُبقي الإشعارات وضغط العمل والصلاحيات كما هي.
5. **رئيس القسم وقائد الفريق يُعاملان كمدير** لنطاق `assigned` (يرون ملفات فريقهم ويؤشرون بنود المدير).
6. «انتهاء الخدمة» يوقف الدخول فوراً ولو كان آخر يوم في المستقبل؛ سجّل الإنهاء في آخر يوم.

**المرحلة 4 — الخطوة 5 (التقارير):**
1. **الأرباح والخسائر على أساس الاستحقاق**: الإيراد عند إصدار الفاتورة (لا عند التحصيل)، والمصروف عند تاريخه إذا اعتُمد (لا عند الدفع). التحصيل والدفع يظهران في التدفق النقدي.
2. **تكلفة الساعات لا تدخل صافي الربح** في الأرباح والخسائر لأن الرواتب ستُسجَّل مصروفاً (تصنيف «رواتب وأجور») فتُحسب مرتين؛ تظهر سطراً «للعلم». أما ربحية المشاريع والعملاء فتطرح تكلفة الساعات لأنها لا تحمل الرواتب.
3. الربحية حسب الخدمة والموظف **تقديرية بالتوزيع النسبي** (الموضح أسفل الجدول)، لأن المصروف والساعة لا يرتبطان بخدمة بعينها.
4. التقارير بالدولار فقط وبسعر كل مستند؛ لا إعادة تقييم بأسعار اليوم (عدا أرصدة الحسابات في اللوحة وبداية/نهاية التدفق).
5. التقارير للمالية بنطاق «الكل» فقط؛ موديول «التقارير» العام (`reports.*`) يبقى لمرحلة لاحقة. تصدير Excel فقط (PDF والإرسال الأسبوعي بالبريد مؤجلان مع ضبط البريد).

**المرحلة 4 — الخطوة 4 (الميزانيات والربحية):**
1. **الميزانيات بالدولار فقط**، والفعلي يُحوَّل بسعر صرف كل مصروف يوم تاريخه.
2. **ميزانية الشركة** (بلا مشروع ولا مركز) تشمل كل المصروفات المعتمدة في الفترة، بما فيها مصروفات المشاريع والمراكز.
3. الفعلي = **المصروفات المعتمدة فقط** (المعلّقة لا تُحسب، ولا الآجلة غير المسددة؛ الاعتماد هو لحظة الالتزام).
4. **الإيراد في الربحية صافٍ من الضريبة** ومن الفواتير الصادرة فقط (لا المسودات ولا قيمة العقد). قيمة المشروع المتفق عليها تُعرض للمقارنة.
5. الربحية في صفحة المشروع لمن يرى ميزانيته (`manage_budget` أو `approve_changes` أو `finance.view`).
6. التنبيه داخل النظام مرتين لكل بند كحد أقصى (عند النسبة ثم عند التجاوز)، ويعود ممكناً إن رُفع المخطط.
7. مدير المشروع يُنشئ ميزانيات مشاريعه فقط؛ ميزانيات الشركة ومراكز التكلفة للمالية.

**المرحلة 4 — الخطوة 3 (المصروفات والموردون والسلف):**
1. **فاتورة المورد = مصروف «آجل»** في جدول المصروفات نفسه (لا جدول منفصل)، بمبلغ إجمالي واحد لا بنود. تُعتمد كأي مصروف ثم تُسدَّد بدفعات المورد.
2. **كل مصروف يمر بالاعتماد**، حتى ما تدخله المالية؛ ولا يعتمد أحد مصروفه بنفسه (عدا مدير النظام). المدفوع من حساب لا يُنقص الرصيد إلا بعد الاعتماد.
3. **الإيصال إلزامي قبل الاعتماد** (أي مرفق غير فاشل). يمكن إيقافه من `config/finance.php` (`expense_receipt_required`).
4. مدير المشروع الذي يملك `finance.approve` بنطاق «المعيّن» يعتمد مصروفات مشاريعه فقط؛ غير المرتبطة بمشروع تعتمدها المالية.
5. **العهدة النثرية والسلفة في جدول واحد** بنوعين؛ السلفة على الراتب تُسوّى بـ«إرجاع/خصم» بلا حساب حتى يأتي موديول الرواتب. المصروف من عهدة لا يمس رصيد الحساب (المال خرج يوم التسليم).
6. التعويض بعملة واحدة لكل صرفة (عملة الحساب). مصروفات بعملات مختلفة تُعوَّض كلٌّ من حساب بعملتها.
7. الموظف يضيف مورداً جديداً من نموذج المصروف (اسم ونوع وهاتف)؛ تعديله وأرشفته للمالية.
8. لا ضريبة مدخلات منفصلة على المصروفات الآن (المبلغ إجمالي كما في الإيصال).

**المرحلة 4 — الخطوة 2 (المقبوضات والحسابات):**
1. **السند بعملة الحساب الذي دخله المال**، والتسوية على فاتورة بعملة أخرى تُحسب بسعر صرف يوم السند (أو يُكتب المخصوم يدوياً). فرق سعر الصرف لا يُسجَّل كربح/خسارة منفصلة الآن.
2. **السند لا يُحذف ولا يُعدَّل**: الخطأ يُعكس (سبب إلزامي) ويُسجَّل سند جديد. الرد يُعكس أولاً ثم السند الأصلي.
3. **الدفعة الزائدة أو المقدّمة تبقى رصيداً للعميل** على السند نفسه، ويُسوّى لاحقاً من صفحة الفاتورة أو السند، أو يُرد. لا تسوية تلقائية لأقدم فاتورة (التوزيع يقترحه نموذج السند ويُعدَّل).
4. **الحسابات وكشوف العملاء لمن يملك المالية بنطاق «الكل»** فقط، لأنها تكشف كل الأرصدة.
5. كشف العميل وأعمار الذمم **بالدولار بسعر كل مستند** مع المبلغ الأصلي في كل سطر.
6. التذكير بالمتأخرة **لمسؤول الفاتورة داخل النظام** (لا بريد للعميل، فالبريد الصادر غير مضبوط).
7. الرصيد الافتتاحي للحساب رقم يُدخل يدوياً بتاريخ؛ لا قيود محاسبية مزدوجة (النظام إداري لا دفتر أستاذ).

**المرحلة 4 — الخطوة 1 (الفواتير):**
1. **إجمالي الفاتورة يُخزَّن عند الإصدار** (استثناء من «القيم المحسوبة لا تُخزَّن») لأن الصادرة مقفلة كالرقم وسعر الصرف، وتقارير الذمم تجمعها كثيراً. المسودة تُحسب من بنودها.
2. **لا تعديل على الصادرة**: الخطأ يُصحَّح بالإلغاء (سبب إلزامي) ثم «نسخة جديدة». لا إشعارات دائنة (credit notes) الآن.
3. الخصم لكل بند بالنسبة (كالعروض)، لا خصم على مستوى الفاتورة.
4. **الساعات تُفوتر من الأسابيع المعتمدة فقط**، بسعر ساعة يُدخَل عند الإضافة (لا سعر بيع للساعة محفوظ لكل موظف أو خدمة).
5. **مسودات العقود الشهرية تلقائية** قبل الاستحقاق بـ 7 أيام (قابلة للتعديل)، وتبقى مسودة حتى يراجعها صاحب العقد ويصدرها. الإرسال بالبريد غير مفعّل (البريد الصادر غير مضبوط)؛ يُنزَّل PDF ويُرسل يدوياً.
6. الفاتورة الصادرة ملغاة تحرّر دفعات العقد وساعاتها فتُفوتر من جديد.

**ملاحظات ما بعد 3ب:**
1. **Excel بلا مكتبة** (كاتب xlsx داخلي) بدل PhpSpreadsheet، لأن الحاجة جداول ملوّنة فقط؛ أخف على الاستضافة. إن احتجنا رسوماً بيانية أو صيغاً في Excel لاحقاً نضيف المكتبة.
2. ورقة Gantt في Excel **من اليمين لليسار** (الزمن يتقدم نحو اليسار) لأنها ورقة عربية، بخلاف المخطط في الصفحة (frappe-gantt من اليسار لليمين). يمكن قلبها بخيار «ورقة من اليمين لليسار» في Excel.
3. الملف يحوي ما يظهر في العرض فقط (نفس الفلاتر، وحتى 5000 مهمة)، والمهام بلا تواريخ في ورقة «المهام» فقط.
4. لوحة الشجرة المثبتة واختيار طيّ القائمة الجانبية يُحفظان في المتصفح (لا في حساب المستخدم)، فيختلفان بين الأجهزة.

**المرحلة 3ب — الخطوة 6 (المشاركة والضيوف):**
1. **مستويان فقط** للمشاركة: «عرض وتعليق» و«تعديل وإنشاء مهام». إدارة القائمة (الحالات، الحقول، الأتمتة) والإسناد والأرشفة تبقى بالصلاحيات العادية لا بالمشاركة.
2. **الضيف يُدعى برابط تعيين كلمة المرور** يُنسخ ويُرسل يدوياً (واتساب أو بريد)، لا ببريد تلقائي، لأن البريد الصادر غير مضبوط على الخادم بعد. الرابط بصلاحية رابط «نسيت كلمة المرور» (60 دقيقة افتراضياً)، ويمكن توليد رابط جديد من نافذة المشاركة.
3. **التعليقات داخلية افتراضياً** في المهام التي يراها ضيف، حتى لا يصل نقاش الفريق للعميل بالخطأ؛ تُكتب للعميل بتأشير «مرئي للضيوف».
4. الضيف المُسند إلى مهمة يراها ولو لم تُشارَك قائمتها، إلا إن كانت داخلية.
5. الضيوف يظهرون في قوائم اختيار الأشخاص (للإسناد أو الإشارة)، ولا يظهرون في ضغط العمل.
6. بوابة العميل الكاملة (الفواتير، العقود، اعتماد المخرجات) تبقى للمرحلة 6؛ هذا الضيف يرى المهام فقط.

**المرحلة 3ب — الخطوة 5 (نماذج الاستقبال والتدقيق):**
1. **النموذج العام يُنشئ المهمة باسم صاحب النموذج** (لا حساب للعميل بعد)، ويُكتب اسم مقدّم الطلب وبريده في الوصف. مع بوابة العميل (المرحلة 6) يصبح العميل صاحب الطلب.
2. الحماية من الإزعاج في النموذج العام: حد 10 إرسالات بالدقيقة لكل IP وحقل مخفي للبوتات، بلا CAPTCHA (تُضاف إن ظهر سبام).
3. النموذج الداخلي يملؤه **أي موظف مسجّل** حتى لو لم يكن يرى القائمة (طلب تصميم من المبيعات مثلاً)؛ لا يرى المهمة بعد الإرسال إلا إن كانت صلاحياته تسمح.
4. بلا مسؤول تلقائي في النموذج: تبقى المهمة دون مسؤول ويصل إشعار لصاحب النموذج لتوزيعها.
5. **التدقيق على مرفقات المهام** (صور وفيديو)، وجدول التسليمات (deliverables) المذكور في المخطط مؤجل إلى بوابة العميل؛ `proof_comments.author_name` جاهز لتعليقات العميل.
6. الفيديو يُبث عبر خادم BOS من خدمة التخزين دون دعم Range، فالقفز إلى لحظة قد يحتاج تحميل الملف أولاً في بعض المتصفحات. الأفضل أن تكون فيديوهات المراجعة بحجم معقول (نسخة معاينة مضغوطة).
7. النسخة الجديدة تُرفع على آخر نسخة فقط، وكل نسخة لها تعليقاتها؛ النسخ القديمة تبقى في المرفقات بشارة «ن1، ن2…».

**المرحلة 3ب — الخطوة 4 (القوالب والأتمتة):**
1. **الأتمتة متزامنة** (لا Queue): تُنفَّذ أثناء الحفظ، والزمنية كل 15 دقيقة عبر Scheduler. إن صارت ثقيلة لاحقاً ننقلها لطابور.
2. حد التسلسل 3 مستويات لمنع الحلقات (أتمتة تغيّر حالة تُطلق أتمتة تعيدها).
3. إجراء «النشر في قناة» غير موجود لأن موديول التواصل لم يُبنَ؛ يُضاف معه.
4. وصفتا «اعتماد العميل لمخرج ← مسودة فاتورة» و«إرسال رابط المراجعة للعميل» مؤجلتان إلى المالية (المرحلة 4) وبوابة العميل.
5. القوالب عامة للشركة (يراها كل من ينشئ مهام)، ويحذفها صاحبها أو مدير الإعدادات. المسؤولون في القالب يُحفظون كما هم؛ إن لم يُحدَّد أحد يُسند لمن طبّق القالب.
6. حالات «بانتظار العميل يومين» تُحسب من آخر تعديل على المهمة (`updated_at`)، لا من لحظة دخول الحالة تحديداً.
7. وصفة «بداية الشهر» تحتاج أن يكون نطاق الأتمتة مشروعاً (أو أن يُحدَّد المشروع في الإجراء)، وتعمل في أول تشغيل بعد منتصف ليل اليوم الأول.

**المرحلة 3ب — الخطوة 3 (ضغط العمل وجداول الساعات):**
1. **أيام العمل الافتراضية الاثنين–الجمعة** (مكتب إسطنبول) و8 ساعات يومياً، وتُعدّل لكل شخص. أما «الأسبوع» في جداول الساعات و«وقتي» فيبدأ السبت كما في 3أ. راجع إن كان الأسبوع عندكم غير ذلك.
2. **الإجازات جدول بسيط مؤقت** (`time_off`) يسجّلها الشخص لنفسه أو المدير؛ حين يُبنى موديول HR (المرحلة 5) تصبح طلبات الإجازة المعتمدة مصدرها.
3. توزيع التقدير بالتساوي على أيام العمل وعلى المسؤولين (لا تقدير لكل مسؤول على حدة الآن). المهام المتأخرة غير المغلقة لا تظهر في الأسابيع اللاحقة (تُحسب في أيام تواريخها فقط).
4. **الأسبوع المرفوض يُفتح للتعديل تلقائياً**، والمعتمد يُقفل حتى «إعادة فتح» من المعتمِد. الفوترة (المرحلة 4) ستعتمد على الأسابيع المعتمدة.
5. لا تذكير تلقائياً بإرسال جدول الأسبوع الآن (يمكن إضافته كأتمتة في الخطوة التالية).

**المرحلة 3ب — الخطوة 2 (الاعتماديات وGantt والتكرار):**
1. **الاعتمادية الوحيدة «إنهاء ← بدء»** (لا تنتظر المهمة إلا إنهاء ما قبلها). إغلاقها قبل ذلك مسموح بعد تأكيد، لا ممنوع.
2. **تحريك التوابع تلقائي ودائم**: أي تغيير في تسليم مهمة (للأمام أو للخلف) يحرّك كل ما ينتظرها بالمقدار نفسه ويحفظ الفجوات. لا خيار لإيقافه الآن.
3. **Gantt بمكتبة frappe-gantt** (مجانية، بلا دعم RTL، فالمخطط من اليسار لليمين كالمعتاد). المسار الحرج تقريبي (سلسلة أحدث المُعطِّلات) لا حساب CPM كامل بالمرونة (float).
4. **التكرار ينشئ مهمة جديدة** (بمعرّف جديد) بدل إعادة فتح المهمة نفسها، فيبقى سجل كل نسخة منفصلاً. القاعدة تنتقل إلى النسخة الجديدة.
5. المهمة المتكررة المغلقة متأخرة تقفز نسختها التالية إلى أول موعد بعد اليوم (لا تُنشأ نسخ في الماضي). التكرار يحتاج تاريخ تسليم ليُحسب.
6. «بالجدول» تُنشأ النسخة التالية يوم تسليم الحالية ولو لم تُغلق (مناسب للمنشورات والتقارير الدورية).

**المرحلة 3ب — الخطوة 1 (الحقول والأنواع):**
1. **ربط الحقل بأنواع يقصره عليها**: حقل «المنصة» المربوط بنوع «منشور» لا يظهر إلا على المنشورات (ضمن نطاقه). بلا ربط يظهر على كل الأنواع.
2. **الحقول تُدار بنطاقات** (الكل/عميل/مشروع/قائمة) بدل «مجلد» ClickUp؛ لا وراثة أعمق من ذلك.
3. **الصيغة تحسب على الحقول الرقمية فقط** (رقم، مبلغ، نسبة، تقييم، مربع اختيار = 1/0) والتقدير بالساعات، والقيمة الناقصة = 0. لا دوال (مثل IF/SUM) الآن. الصيغة لا تُفرز ولا تُفلتر لأنها لا تُخزن.
4. حقل «ملف» يختار من مرفقات المهمة نفسها (لا رفع مستقل).
5. حذف الحقل ناعم: قيمه تبقى في القاعدة ولا تظهر. حذف النوع ينقل مهامه إلى النوع الافتراضي.
6. فلترة الواجهة متاحة للحقول المنسدلة ومربعات الاختيار؛ بقية الأنواع تُفرز ولا تُفلتر من الواجهة.
7. «معلم» نوع مهمة (علامة `is_milestone`) وليس جدولاً جديداً؛ مراحل المشروع (`project_milestones`) تبقى كما هي.

**المرحلة 3أ — الخطوة 1 (محرك المهام):**
1. **كل قائمة تملك نسخة من حالاتها** (تُنسخ من القالب عند الإنشاء). تعديل حالات قائمة لا يمس غيرها، وتعديل القالب يؤثر على القوائم الجديدة فقط. في العروض التي تجمع عدة قوائم تُوحَّد الحالات بالاسم، ونقل مهمة إلى حالة من قائمة أخرى يختار الحالة بنفس الاسم في قائمتها (أو أول حالة من نفس المجموعة).
2. **المهمة تُنقل بين قوائم العميل نفسه فقط** لأن معرّفها (ULF-142) مرتبط بالعميل. لإظهارها في قائمة عميل آخر (مثل «تصوير الأسبوع» الداخلية) تُضاف إليها كقائمة إضافية.
3. **قوائم المشروع من القالب = قائمة لكل مرحلة** ومرتبطة بها، فتقدّم المرحلة يُحسب من مهام قائمتها. المشروع بلا قالب يأخذ قائمة واحدة «المهام». لا مهام جاهزة في القوالب الآن (قوالب المهام في 3ب).
4. **المرحلة تُنجز تلقائياً** حين تكتمل كل مهامها الرئيسية، ويبقى الإنجاز اليدوي للمراحل التي بلا مهام.
5. **المجموعتان «مكتملة» و«مغلقة» كلتاهما تعني منتهية** وتُحسبان في التقدم.
6. **قوائم العميل الداخلي مرئية لكل من لديه صلاحية المهام** ويستطيع الإضافة إليها، لكن المهام نفسها تتبع قواعد النطاق (لا يرى الموظف مهام زملائه الداخلية إلا بنطاق `all` أو بالإسناد/المتابعة).
7. منشئ المهمة هو مسؤولها الافتراضي ومتابعها؛ من لا يملك `tasks.assign` لا يغيّر المسؤولين.
8. **البادئة تُولَّد تلقائياً** من الحروف اللاتينية في اسم العميل (ULFED ← ULF) أو من أوائل الكلمات العربية بالحروف اللاتينية (شركة النور ← SHN)، وتُعدَّل من نموذج العميل. تغييرها يغيّر عرض كل المعرّفات القديمة (الرقم ثابت والبادئة تُقرأ وقت العرض).
9. حذف القائمة مسموح فقط إن كانت فارغة؛ المهام تُؤرشف (soft delete) مع فرعياتها وتُستعاد معها.
10. «Insight Media» عميل عادي في جدول `clients` بعلامة `is_internal`، ويظهر في قائمة عملاء CRM أيضاً.

**المرحلة 3أ — الخطوة 2 (التعاون):**
1. **كل من يرى المهمة يستطيع التعليق عليها** (صلاحية `tasks.view` تكفي)، لأن التعليق جزء من التعاون. تعديل التعليق لصاحبه فقط، والحذف لصاحبه أو لمن يملك `tasks.delete`. حلّ التعليق المسند: المُسند إليه أو كاتبه أو من يعدّل المهمة.
2. **لصق الصور يحتاج خدمة تخزين مربوطة وصلاحية تعديل المهمة** (لأنها مرفقات). بدون تخزين مربوط تظهر رسالة ولا تُحفظ الصورة.
3. الصور داخل الوصف والتعليقات تُعرض عبر خادم BOS (بث من المزود مع تخزين مؤقت في المتصفح ليوم)، لأن روابط المزودين ليست روابط صور مباشرة.
4. **من يُشار إليه ولا يملك رؤية المهمة لا يُبلَّغ** (لا تُمنح رؤية تلقائية بالإشارة). أضِفه متابعاً أو مسؤولاً أولاً.
5. الردود على مستوى واحد (مثل ClickUp)؛ الرد على رد يذهب إلى السلسلة نفسها.
6. الإشعارات داخل النظام فقط (الجرس). البريد الإلكتروني للإشعارات غير مفعّل.

**المرحلة 3أ — الخطوة 3 (العروض):**
1. **التصدير CSV لا XLSX**: يفتح في Excel بالعربية بلا مكتبة إضافية على الخادم. تصدير Excel أصلي يمكن إضافته مع موديول التقارير.
2. **الجدول مبني يدوياً** (بلا TanStack/AG Grid) لأن الحاجة الحالية أعمدة وتعديل وتحديد وفرز؛ أخف وأسهل صيانة.
3. **في اللوحة المجمّعة بالمسؤول** تظهر المهمة متعددة المسؤولين في عمود كل منهم، وسحبها من عمود إلى آخر يستبدل ذلك المسؤول بالجديد ويُبقي الآخرين.
4. أعمدة «التسليم» في اللوحة: الإفلات مسموح في «اليوم» و«غداً» و«بلا تاريخ» فقط (البقية نطاقات لا تاريخ محدد لها). التجميع بالقائمة غير متاح في اللوحة لأن النقل بين القوائم له قواعد (العميل نفسه).
5. العروض تعرض حتى 1000 مهمة؛ أكثر من ذلك يحتاج تضييق الفلاتر (لا ترقيم صفحات في العروض).
6. **العرض المحفوظ يتبع موقعه** (قائمة أو مشروع أو عميل) أو يكون لكل المهام؛ «مشترك» يعني لكل الفريق (لا مشاركة مع أشخاص محددين).
7. التحديث اللحظي للوحات (حين يحرّك زميل مهمة) غير مبني: يحتاج WebSockets (مؤجل حسب المخطط). الصفحة تتحدث عند أي تعديل منك أو بإعادة التحميل.

**المرحلة 3أ — الخطوة 4 (عملي والوقت):**
1. **تكلفة الساعة على المستخدم** (`users.hourly_cost` بالدولار) لأن موديول الموارد البشرية لم يُبنَ بعد؛ تنتقل إلى ملف الموظف في المرحلة 5 مع بقاء العمود. تُعدَّل من «المستخدمون» لمن يملك `hr.view_salaries` فقط.
2. **كل قيد وقت يحفظ تكلفة الساعة لحظة تسجيله** (`cost_rate`) مثل حفظ سعر الصرف مع المستندات المالية، فتغيير تكلفة الشخص لاحقاً لا يغيّر تكاليف المشاريع السابقة. القيد بلا تكلفة (الشخص بلا تكلفة ساعة) يُعرض كـ«دقائق بلا تكلفة».
3. **تكلفة المشروع الفعلية = تكلفة الساعات فقط الآن** (بالدولار)؛ المصروفات تُضاف مع المالية (المرحلة 4). تظهر لمن يرى الميزانية.
4. الوقت القابل للفوترة افتراضياً: مهام العملاء نعم، ومهام Insight Media الداخلية والوقت بلا مهمة لا؛ ويُغيَّر لكل قيد.
5. المؤقت المنسي لا يتوقف تلقائياً؛ يظهر في الترويسة دائماً ويمكن تعديل مدته بعد إيقافه.
6. القيد اليدوي بالمدة فقط يُسجَّل بدءاً من 09:00 في ذلك اليوم (للترتيب)؛ لتسجيل الوقت الفعلي استخدم «من/إلى».
7. **ملخص الصباح** (08:30 بتوقيت إسطنبول) داخل النظام فقط، ولا يُرسل إن لم يكن هناك ما يُذكر.
8. «مواعيد» تقويمي = أنشطة CRM المسندة إليّ (اجتماعات ومكالمات ومتابعات). لا تُسحب من التقويم (تُعدَّل من CRM).
9. «عملي» يعرض المهام **المسندة إليّ** فقط (لا المتابَعة)؛ المتابَعة تصل عبر الإشعارات.

**الخطوة 6 (التخزين والمرفقات):**
1. **Google Drive بنطاق `drive.file`** (لا يرى إلا ما أنشأه النظام) بدل الوصول لكل الـ Drive. أأمن، لكن الملفات التي تُضاف يدوياً إلى مجلدات BOS من Drive لا تظهر في النظام (النظام لا يقرأ المجلدات أصلاً حالياً).
2. **الرفع متزامن داخل الطلب** (لا Queue worker على Plesk)، مع نسخة مؤقتة على الخادم حتى ينجح الرفع، وإعادة محاولة تلقائية كل 10 دقائق (5 مرات) ثم يدوياً. الملفات الكبيرة جداً تحتاج رفع حدود PHP (انظر DEPLOY).
3. **الحذف من BOS يحذف من الخدمة** (Google: سلة المحذوفات، OneDrive: سلة المحذوفات، Dropbox: قابل للاسترجاع، WebDAV: حذف نهائي). إن كان الاتصال مفصولاً يُحذف من BOS فقط.
4. **WD My Cloud عبر WebDAV**: الملف يُفتح ببثه عبر خادم BOS (لا رابط مباشر). أجهزة My Cloud الحديثة (OS 5) قد لا تدعم WebDAV أصلاً؛ إن كان جهازكم منها فالخيار العملي أحد المزودين السحابيين.
5. أسماء المجلدات عربية (`العملاء`، `المشاريع`، `العقود`، `عروض الأسعار`) ومجلد العميل `<الاسم> #<id>` لتفادي تكرار الأسماء.
6. المرفقات مفعّلة الآن على العملاء والمشاريع والعقود وعروض الأسعار فقط (الفرص والمحتملون بلا مجلد عميل ثابت).
7. تغيير المزود لا ينقل الملفات القديمة: تبقى مرتبطة بخدمتها وتُفتح منها، والجديدة تذهب للمزود الجديد.
8. عرض الملفات يتبع صلاحية «عرض» السجل، والرفع والحذف يتبعان «تعديل» السجل (لا صلاحية منفصلة للملفات).

