<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Plus, Pencil, Trash2, Building, UsersRound, Crown } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import Btn from '@/components/Btn.vue';
import Modal from '@/components/Modal.vue';
import Field from '@/components/Field.vue';
import Avatar from '@/components/Avatar.vue';
import EmptyState from '@/components/EmptyState.vue';
import HrTabs from '@/components/hr/HrTabs.vue';

const props = defineProps({ departments: Array, teams: Array, people: Array, can: Object });
const keep = { preserveScroll: true };

const depOpen = ref(false);
const dep = useForm({ id: null, name: '', head_id: '', sort: 0 });
function editDep(d = null) {
    dep.clearErrors();
    Object.assign(dep, d ? { id: d.id, name: d.name, head_id: d.head_id ?? '', sort: d.sort } : { id: null, name: '', head_id: '', sort: props.departments.length });
    depOpen.value = true;
}
function saveDep() {
    dep.transform((d) => ({ ...d, head_id: d.head_id || null }));
    const done = { ...keep, onSuccess: () => (depOpen.value = false) };
    dep.id ? dep.put(`/hr/departments/${dep.id}`, done) : dep.post('/hr/departments', done);
}
const removeDep = (d) => confirm(`حذف القسم «${d.name}»؟`) && router.delete(`/hr/departments/${d.id}`, keep);

const teamOpen = ref(false);
const team = useForm({ id: null, name: '', description: '', leader_id: '', members: [] });
function editTeam(t = null) {
    team.clearErrors();
    Object.assign(team, t
        ? { id: t.id, name: t.name, description: t.description ?? '', leader_id: t.leader_id ?? '', members: t.members.map((m) => m.id) }
        : { id: null, name: '', description: '', leader_id: '', members: [] });
    teamOpen.value = true;
}
function saveTeam() {
    team.transform((d) => ({ ...d, leader_id: d.leader_id || null }));
    const done = { ...keep, onSuccess: () => (teamOpen.value = false) };
    team.id ? team.put(`/hr/teams/${team.id}`, done) : team.post('/hr/teams', done);
}
const removeTeam = (t) => confirm(`حذف الفريق «${t.name}»؟`) && router.delete(`/hr/teams/${t.id}`, keep);
</script>

<template>
    <AppLayout title="الأقسام والفرق">
        <PageHeader title="الموارد البشرية" subtitle="الأقسام تنظّم الموظفين، والفرق تجمعهم عبر الأقسام حول عمل مشترك (فريق تصوير، فريق حساب عميل…)." />
        <HrTabs />

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="flex items-center gap-2 font-semibold text-navy"><Building class="size-4" /> الأقسام</h2>
                    <Btn v-if="can.manage" size="sm" @click="editDep()"><Plus class="size-3.5" /> قسم</Btn>
                </div>
                <ul v-if="departments.length" class="divide-y divide-slate-100">
                    <li v-for="d in departments" :key="d.id" class="group flex items-center gap-3 px-5 py-3">
                        <div class="flex-1"><p class="font-medium">{{ d.name }}</p><p class="text-xs text-slate-500">{{ d.head ? `رئيس القسم: ${d.head}` : 'بلا رئيس' }}</p></div>
                        <span class="num rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-600">{{ d.count }} موظف</span>
                        <template v-if="can.manage">
                            <button type="button" class="text-slate-400 hover:text-brand" @click="editDep(d)"><Pencil class="size-4" /></button>
                            <button type="button" class="text-slate-400 hover:text-red-600" @click="removeDep(d)"><Trash2 class="size-4" /></button>
                        </template>
                    </li>
                </ul>
                <EmptyState v-else title="لا توجد أقسام" text="مثلاً: الإنتاج، التصميم، التسويق الرقمي، الإدارة." />
            </div>

            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                    <h2 class="flex items-center gap-2 font-semibold text-navy"><UsersRound class="size-4" /> الفرق</h2>
                    <Btn v-if="can.manage" size="sm" @click="editTeam()"><Plus class="size-3.5" /> فريق</Btn>
                </div>
                <ul v-if="teams.length" class="divide-y divide-slate-100">
                    <li v-for="t in teams" :key="t.id" class="px-5 py-3">
                        <div class="flex items-center gap-3">
                            <div class="flex-1"><p class="font-medium">{{ t.name }}</p><p v-if="t.description" class="text-xs text-slate-500">{{ t.description }}</p></div>
                            <template v-if="can.manage">
                                <button type="button" class="text-slate-400 hover:text-brand" @click="editTeam(t)"><Pencil class="size-4" /></button>
                                <button type="button" class="text-slate-400 hover:text-red-600" @click="removeTeam(t)"><Trash2 class="size-4" /></button>
                            </template>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span v-if="t.leader" class="flex items-center gap-1 rounded-full bg-navy-50 px-2 py-0.5 text-xs text-navy"><Crown class="size-3" /> {{ t.leader }}</span>
                            <span v-for="m in t.members" :key="m.id" class="flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600"><Avatar :name="m.name" size="size-4 text-[8px]" /> {{ m.name }}</span>
                        </div>
                    </li>
                </ul>
                <EmptyState v-else title="لا توجد فرق" text="الفريق يُسند إلى المهام دفعة واحدة من منتقي المسؤولين." />
            </div>
        </div>

        <Modal v-model="depOpen" :title="dep.id ? 'تعديل القسم' : 'قسم جديد'">
            <div class="grid gap-4">
                <Field label="الاسم" id="dn" :error="dep.errors.name" required><input id="dn" v-model="dep.name" class="field-input" /></Field>
                <Field label="رئيس القسم" id="dh" hint="يرى ملفات موظفي قسمه إن كان نطاق صلاحيته «المسند إليه»">
                    <select id="dh" v-model="dep.head_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                </Field>
                <Field label="الترتيب" id="ds"><input id="ds" v-model="dep.sort" type="number" min="0" class="field-input" /></Field>
            </div>
            <template #footer><Btn variant="secondary" @click="depOpen = false">تراجع</Btn><Btn :loading="dep.processing" @click="saveDep">حفظ</Btn></template>
        </Modal>

        <Modal v-model="teamOpen" :title="team.id ? 'تعديل الفريق' : 'فريق جديد'">
            <div class="grid gap-4">
                <Field label="الاسم" id="tn" :error="team.errors.name" required><input id="tn" v-model="team.name" class="field-input" /></Field>
                <Field label="الوصف" id="td"><input id="td" v-model="team.description" class="field-input" /></Field>
                <Field label="قائد الفريق" id="tl">
                    <select id="tl" v-model="team.leader_id" class="field-input"><option value="">—</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                </Field>
                <div>
                    <p class="field-label">الأعضاء</p>
                    <div class="grid max-h-60 grid-cols-2 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2">
                        <label v-for="p in people.filter((p) => p.id !== team.leader_id)" :key="p.id" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50">
                            <input v-model="team.members" type="checkbox" :value="p.id" class="rounded border-slate-300 text-brand" /> {{ p.name }}
                        </label>
                    </div>
                </div>
            </div>
            <template #footer><Btn variant="secondary" @click="teamOpen = false">تراجع</Btn><Btn :loading="team.processing" @click="saveTeam">حفظ</Btn></template>
        </Modal>
    </AppLayout>
</template>
