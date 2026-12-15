import { bookingMobile } from '@/lib/bookingMobile';
import { describe, expect, it } from 'vitest';

describe('bookingMobile', () => {
    it.each(['09120000000', ' ۰۹۱۲ ۰۰۰ ۰۰۰۰ ', '٠٩١٢-٠٠٠-٠٠٠٠', '+۹۸ (۹۱۲) ۰۰۰ ۰۰۰۰', '989120000000', '09۱۲٠0۰۰0۰۰'])(
        'normalizes %s to one local number',
        (raw) => {
            expect(bookingMobile(raw)).toBe('09120000000');
        },
    );

    it.each(['', '0912', '+9809120000000', '+1 912 000 0000', '09120000000x', '02100000000', '091200000000'])(
        'rejects incomplete or unsupported input %s',
        (raw) => {
            expect(bookingMobile(raw)).toBeNull();
        },
    );
});
