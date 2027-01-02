import QRCode from 'qrcode';

export const storyColors = { teal: '#0f766e', indigo: '#4338ca', berry: '#9d174d', forest: '#166534' } as const;
export type StoryColor = keyof typeof storyColors;

export function savedColor(value?: string): StoryColor {
    return value && Object.hasOwn(storyColors, value) ? (value as StoryColor) : 'teal';
}

export function publicBookingUrl(link: string, origin: string, slug: string): string {
    const url = new URL(link, origin);
    if (!slug || url.origin !== origin || url.pathname !== `/b/${encodeURIComponent(slug)}`) throw new Error('Expected a public booking page');
    return url.origin + url.pathname;
}

// Wrap at words first. A long unspaced name or URL must not overflow the card.
export function wrapStoryText(value: string, width: number, measure: (text: string) => number): string[] {
    const lines: string[] = [];
    let line = '';
    for (const word of value.trim().split(/\s+/)) {
        const next = line ? `${line} ${word}` : word;
        if (measure(next) <= width) {
            line = next;
            continue;
        }
        if (line) lines.push(line);
        line = '';
        for (const char of word) {
            if (line && measure(line + char) > width) {
                lines.push(line);
                line = '';
            }
            line += char;
        }
    }
    if (line) lines.push(line);
    return lines;
}

interface StoryContent {
    name: string;
    address: string;
    url: string;
    color: StoryColor;
    logo?: HTMLImageElement;
    title: string;
    hint: string;
    rtl: boolean;
}

/** A single raster serves as both the preview and the downloaded PNG. */
export async function drawStory(card: StoryContent): Promise<{ png: string; shortened: boolean }> {
    const canvas = document.createElement('canvas');
    canvas.width = 1080;
    canvas.height = 1920;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('Canvas unavailable');

    const family = card.rtl ? 'Vazirmatn' : 'Inter';
    const font = (size: number, weight: number) => `${weight} ${size}px ${family}, Vazirmatn, sans-serif`;
    const [qr] = await Promise.all([
        QRCode.toCanvas(card.url, { errorCorrectionLevel: 'M', margin: 4, width: 480 }),
        document.fonts.load(font(60, 700)),
        document.fonts.load(font(36, 400)),
    ]);
    const accent = storyColors[card.color];
    ctx.fillStyle = accent;
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.direction = card.rtl ? 'rtl' : 'ltr';

    const panel = (x: number, y: number, w: number, h: number, radius: number) => {
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, radius);
        ctx.fill();
    };
    let shortened = false;
    const block = (text: string, y: number, height: number, maxSize: number, minSize: number, weight: number, color: string) => {
        const width = 828;
        const measure = (line: string) => ctx.measureText(line).width;
        for (let size = maxSize; size >= minSize; size -= 2) {
            ctx.font = font(size, weight);
            const spacing = Math.ceil(size * 1.45);
            const limit = Math.max(1, Math.floor(height / spacing));
            const lines = wrapStoryText(text, width, measure);
            if (lines.length > limit && size > minSize) continue;
            if (lines.length > limit) {
                shortened = true;
                lines.length = limit;
                const last = Array.from(lines[limit - 1]);
                while (last.length && measure(last.join('') + '…') > width) last.pop();
                lines[limit - 1] = last.join('') + '…';
            }
            ctx.fillStyle = color;
            const first = y - ((lines.length - 1) * spacing) / 2;
            lines.forEach((line, index) => ctx.fillText(line, 540, first + index * spacing, width));
            break;
        }
    };

    panel(450, 210, 180, 180, 46);
    if (card.logo) {
        const scale = 144 / Math.max(card.logo.naturalWidth, card.logo.naturalHeight);
        const width = card.logo.naturalWidth * scale;
        const height = card.logo.naturalHeight * scale;
        ctx.drawImage(card.logo, 540 - width / 2, 300 - height / 2, width, height);
    } else {
        ctx.font = font(92, 700);
        ctx.fillStyle = accent;
        ctx.fillText(Array.from(card.name.trim())[0] || '•', 540, 302, 140);
    }
    block(card.name, 522, 222, 76, 34, 700, '#ffffff');
    panel(68, 660, 944, 1030, 56);
    block(card.title, 752, 96, 60, 36, 700, accent);
    block(card.hint, 822, 58, 34, 26, 400, '#334155');
    ctx.drawImage(qr, 300, 856);

    // Visually separate the scan area from the human-readable destination.
    ctx.save();
    ctx.strokeStyle = '#cbd5e1';
    ctx.lineWidth = 3;
    ctx.setLineDash([14, 13]);
    ctx.beginPath();
    ctx.moveTo(108, 1360);
    ctx.lineTo(972, 1360);
    ctx.stroke();
    for (const x of [68, 1012]) {
        ctx.fillStyle = accent;
        ctx.beginPath();
        ctx.arc(x, 1360, 24, 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.restore();
    ctx.save();
    ctx.direction = 'ltr';
    block(card.url.replace(/^https?:\/\//, ''), card.address ? 1434 : 1520, 108, 36, 24, 700, accent);
    ctx.restore();
    if (card.address) block(card.address, 1572, 166, 36, 26, 400, '#334155');
    return { png: canvas.toDataURL('image/png'), shortened };
}
