export const statusTone = { onboarding: 'sky', active: 'green', offboarding: 'amber', left: 'slate' };
export const typeTone = { full_time: 'navy', part_time: 'sky', freelancer: 'plum', intern: 'amber' };

export function hoursLabel(min) {
    const h = Math.floor((min ?? 0) / 60);
    const m = (min ?? 0) % 60;
    return m ? `${h}س ${m}د` : `${h}س`;
}

export function money(v, cur = 'USD') {
    if (v === null || v === undefined || v === '') return '—';
    return `${Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 })} ${cur}`;
}

export const leaveTone = { pending: 'amber', approved: 'green', rejected: 'red', cancelled: 'slate' };
export const weekday = (d) => new Date(d + 'T00:00:00').toLocaleDateString('ar', { weekday: 'long' });
export function shiftMonth(m, delta) {
    const [y, mo] = m.split('-').map(Number);
    const d = new Date(y, mo - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}
export const thisMonth = () => new Date().toISOString().slice(0, 7);

export const reviewTone = { draft: 'amber', shared: 'sky', acknowledged: 'green' };
export const reviewLabels = { draft: 'قيد الإعداد', shared: 'شوركت مع الموظف', acknowledged: 'اطّلع عليها' };
export const ratingLabels = { 1: 'دون المتوقع', 2: 'يحتاج تحسيناً', 3: 'يلبّي التوقعات', 4: 'يفوق التوقعات', 5: 'استثنائي' };

export const assetTone = { available: 'green', assigned: 'navy', maintenance: 'amber', disposed: 'slate' };
export const conditionTone = { new: 'sky', good: 'green', fair: 'amber', damaged: 'red' };

export const payrollTone = { draft: 'slate', review: 'amber', approved: 'sky', paid: 'green' };
