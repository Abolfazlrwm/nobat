/** Match the local mobile format used by booking, waitlist and discount checks.
 * Keep the typed value intact in the form. Only normalize a complete number.
 */
export function bookingMobile(value: string): string | null {
    const latin = value.trim().replace(/[۰-۹٠-٩]/g, (digit) => {
        const zero = digit >= '۰' ? '۰' : '٠';
        return String(digit.charCodeAt(0) - zero.charCodeAt(0));
    });
    const compact = latin.replace(/[\s()-]/g, '');
    const local = compact.replace(/^\+?98(?=9\d{9}$)/, '0');

    return /^09\d{9}$/.test(local) ? local : null;
}
