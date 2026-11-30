<script setup>
import Field from '@/components/Field.vue';

const props = defineProps({ form: Object, taskOptions: Array, scheduleOptions: Array, withFiles: Boolean });
const pick = (e) => (props.form.files = Array.from(e.target.files ?? []));
</script>

<template>
    <Field label="العنوان" id="d-title" required :error="form.errors.title"><input id="d-title" v-model="form.title" class="field-input" maxlength="200" placeholder="مثال: تصميم الجناح — الواجهة" /></Field>
    <Field label="وصف للعميل" id="d-desc" :error="form.errors.description"><textarea id="d-desc" v-model="form.description" rows="3" class="field-input" placeholder="ما الذي يراجعه العميل في هذا التسليم؟" /></Field>
    <div class="grid gap-4 sm:grid-cols-2">
        <Field label="الموعد" id="d-due" :error="form.errors.due_date"><input id="d-due" v-model="form.due_date" type="date" dir="ltr" class="field-input" /></Field>
        <Field label="جولات التعديل المسموحة" id="d-rounds" :error="form.errors.revisions_allowed" hint="فارغ = من العقد (أو بلا حد).">
            <input id="d-rounds" v-model="form.revisions_allowed" type="number" min="0" max="99" dir="ltr" class="field-input text-start" />
        </Field>
    </div>
    <Field label="المهمة المرتبطة" id="d-task" :error="form.errors.task_id" hint="قرار العميل يُطلق أتمتة «قرار العميل» على هذه المهمة.">
        <select id="d-task" v-model="form.task_id" class="field-input"><option value="">—</option><option v-for="t in taskOptions" :key="t.id" :value="t.id">{{ t.label }}</option></select>
    </Field>
    <Field v-if="scheduleOptions.length" label="دفعة العقد المرتبطة" id="d-schedule" :error="form.errors.contract_schedule_id" hint="اعتماد العميل يُنشئ مسودة فاتورة لهذه الدفعة.">
        <select id="d-schedule" v-model="form.contract_schedule_id" class="field-input"><option value="">—</option>
            <option v-for="s in scheduleOptions" :key="s.id" :value="s.id" :disabled="!s.pending && s.id !== form.contract_schedule_id">{{ s.label }}{{ s.pending ? '' : ' (مفوترة)' }}</option></select>
    </Field>
    <Field v-if="withFiles" label="الملفات (النسخة الأولى)" id="d-file" :error="form.errors.file || form.errors.files || form.errors['files.0']" hint="يمكن اختيار عدة ملفات: كلها تسليم واحد يعتمده العميل مرة واحدة.">
        <input id="d-file" type="file" multiple class="block w-full text-sm" @change="pick" />
    </Field>
</template>
