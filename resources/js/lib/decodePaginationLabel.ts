/**
 * Decodes standard HTML entities produced by Laravel pagination labels
 * (e.g. "&laquo; Previous", "Next &raquo;") without using dangerouslySetInnerHTML.
 */
export function decodePaginationLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&lsaquo;/g, '‹')
        .replace(/&rsaquo;/g, '›')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/&quot;/g, '"')
        .replace(/&#0?39;/g, "'")
        .replace(/&nbsp;/g, '\u00A0')
        .replace(/<[^>]+>/g, '');
}
