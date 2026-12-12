/** Copy on HTTPS and local HTTP, returning false when browser policies block both paths. */
export async function copyText(text: string): Promise<boolean> {
    if (!text) return false;
    if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // Some browsers expose the API but deny access on local HTTP.
        }
    }
    if (typeof document === 'undefined') return false;
    const previous = document.activeElement;
    const input = document.createElement('textarea');
    input.value = text;
    input.readOnly = true;
    input.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
    document.body.appendChild(input);
    try {
        input.focus();
        input.select();
        input.setSelectionRange(0, text.length);
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        input.remove();
        if (previous instanceof HTMLElement) previous.focus();
    }
}
