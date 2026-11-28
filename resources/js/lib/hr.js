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
