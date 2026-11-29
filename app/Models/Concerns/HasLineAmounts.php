<?php

namespace App\Models\Concerns;

/**
 * Amounts of a document line (quote or invoice) from quantity, unit price, discount % and tax %.
 * Computed, never stored; each step rounds to cents.
 */
trait HasLineAmounts
{
    public function gross(): float
    {
        return round((float) $this->quantity * (float) $this->unit_price, 2);
    }

    public function discountAmount(): float
    {
        return round($this->gross() * (float) $this->discount_percent / 100, 2);
    }

    /** The line after its own discount, before its share of a document-level discount. */
    public function netBeforeDocDiscount(): float
    {
        return round($this->gross() - $this->discountAmount(), 2);
    }

    /** Line total after its discount and its share of the invoice discount (invoice lines only), before tax. */
    public function net(): float
    {
        return round($this->netBeforeDocDiscount() - (float) ($this->doc_discount ?? 0), 2);
    }

    public function taxAmount(): float
    {
        return round($this->net() * (float) $this->tax_rate / 100, 2);
    }
}
