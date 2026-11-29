// Client portal / deliverables: status colours and small helpers.
export const deliverableTone = { draft: 'slate', sent: 'amber', changes: 'red', approved: 'green', cancelled: 'slate' };
export const invoiceTone = { issued: 'sky', partial: 'amber', paid: 'green', overdue: 'red', cancelled: 'slate', draft: 'slate' };
export const projectTone = { planning: 'slate', active: 'sky', on_hold: 'amber', completed: 'green', cancelled: 'slate' };

/** "جولة 2 من 3" — or just the count when there is no agreed limit. */
export function roundsLabel(d) {
    if (!d.revision_count && d.revisions_allowed === null) return null;
    return d.revisions_allowed === null ? `جولات التعديل: ${d.revision_count}` : `جولات التعديل: ${d.revision_count} من ${d.revisions_allowed}`;
}
