// Finance vocabularies shared by the finance pages.
export const invoiceStatusTone = {
    draft: 'slate',
    issued: 'navy',
    partial: 'amber',
    paid: 'green',
    overdue: 'red',
    cancelled: 'slate',
};

/** Same rounding as App\Models\Concerns\HasLineAmounts. */
export const r2 = (v) => Math.round((Number(v) + Number.EPSILON) * 100) / 100;

export function lineAmounts(it, taxRate = 0) {
    const gross = r2(Number(it.quantity || 0) * Number(it.unit_price || 0));
    const discount = r2(gross * Number(it.discount_percent || 0) / 100);
    const net = r2(gross - discount);
    return { gross, discount, net, tax: r2(net * Number(taxRate || 0) / 100) };
}

/**
 * Totals of the lines. `doc` = { type: 'percent' | 'amount', value } is a discount on the whole document, shared
 * between the lines by their value (same as App\Services\Finance\Invoices::distributeDiscount), so tax follows it.
 */
export function sumLines(items, taxRateOf, doc = null) {
    const lines = items.map((it) => ({ ...lineAmounts(it, taxRateOf(it)), rate: Number(taxRateOf(it) || 0) }));
    const base = r2(lines.reduce((s, l) => s + l.net, 0));
    const value = Number(doc?.value || 0);
    const docTotal = !doc || value <= 0 || base <= 0 ? 0 : doc.type === 'amount' ? Math.min(value, base) : r2(base * Math.min(value, 100) / 100);
    let left = docTotal;
    const lastIdx = lines.map((l) => l.net > 0).lastIndexOf(true);
    const t = { subtotal: 0, discount: 0, invoice_discount: docTotal, net: 0, tax: 0 };
    lines.forEach((l, i) => {
        let share = 0;
        if (docTotal > 0 && l.net > 0) { share = i === lastIdx ? r2(left) : Math.min(r2(docTotal * l.net / base), left); left = r2(left - share); }
        const net = r2(l.net - share);
        t.subtotal += l.gross; t.discount += l.discount; t.net += net; t.tax += r2(net * l.rate / 100);
    });
    Object.keys(t).forEach((k) => (t[k] = r2(t[k])));
    return { ...t, total: r2(t.net + t.tax) };
}

export const hours = (minutes) => r2(Number(minutes || 0) / 60);

export const paymentKindLabel = { receipt: 'قبض', refund: 'ردّ' };
export const accountTypeIcon = { cash: 'Banknote', bank: 'Landmark', wallet: 'Wallet' };

export const expenseStatusTone = { pending: 'amber', approved: 'green', rejected: 'red', cancelled: 'slate' };
export const settlementTone = { unpaid: 'navy', partial: 'amber', paid: 'green', overdue: 'red', to_reimburse: 'plum', reimbursed: 'green' };
