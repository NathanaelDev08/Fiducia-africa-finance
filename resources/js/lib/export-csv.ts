type CsvValue = string | number | boolean | null | undefined;

export function downloadCsv(
    filename: string,
    headers: string[],
    rows: CsvValue[][],
): void {
    const escapeCell = (value: CsvValue): string => {
        const text = String(value ?? '');
        const safeText = /^[=+\-@]/.test(text) ? `'${text}` : text;
        return `"${safeText.replace(/"/g, '""')}"`;
    };
    const contents = [headers, ...rows]
        .map((row) => row.map(escapeCell).join(';'))
        .join('\r\n');
    const url = URL.createObjectURL(new Blob(['\uFEFF', contents], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 0);
}
