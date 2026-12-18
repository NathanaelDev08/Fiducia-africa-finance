export interface InvoiceDraftLine {
    quantity: number;
    unit_price: number;
    tax_rate: number;
}

export function calculateInvoiceTotal(items: readonly InvoiceDraftLine[]): number {
    return items.reduce((total, item) => {
        const lineHt = Math.round(item.quantity * item.unit_price);
        const lineTax = Math.round(lineHt * item.tax_rate / 100);

        return total + lineHt + lineTax;
    }, 0);
}
