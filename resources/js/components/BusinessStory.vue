<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { useLocale } from '@/composables/useLocale';
import { drawStory, publicBookingUrl, savedColor, storyColors, type StoryColor } from '@/lib/businessStory';
import { Copy, Download, ImagePlus, Smartphone } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    business: {
        name: string;
        slug: string;
        address: string | null;
        brand_color?: string;
        photos?: { url: string; is_logo?: boolean }[];
    };
    dirty: boolean;
}>();

const { t, isEn } = useLocale();
const open = ref(false);
const color = ref<StoryColor>('teal');
const showAddress = ref(true);
const file = ref<File>();
const logoError = ref(false);
const preview = ref('');
const url = ref('');
const shortened = ref(false);
const failed = ref(false);
const retry = ref(0);
const copyStatus = ref<'copied' | 'manual' | null>(null);
const storedLogo = computed(() => props.business.photos?.find((photo) => photo.is_logo)?.url);

watch(open, (active) => {
    file.value = undefined;
    logoError.value = false;
    copyStatus.value = null;
    if (active) {
        color.value = savedColor(props.business.brand_color);
        showAddress.value = true;
    }
});

function resetLogo(): void {
    file.value = undefined;
    logoError.value = false;
}

function chooseLogo(event: Event): void {
    const input = event.target as HTMLInputElement;
    const chosen = input.files?.[0];
    input.value = '';
    if (!chosen) return;
    logoError.value = !['image/png', 'image/jpeg', 'image/webp'].includes(chosen.type) || chosen.size > 2 * 1024 * 1024;
    file.value = logoError.value ? undefined : chosen;
}

async function copyLink(): Promise<void> {
    try {
        await navigator.clipboard.writeText(url.value);
        copyStatus.value = 'copied';
    } catch {
        copyStatus.value = 'manual';
    }
}

// Discard a late render if the manager changes a setting, closes the dialog
// or navigates to another profile before the logo and fonts finish loading.
watch(
    [open, color, file, showAddress, storedLogo, () => props.business, isEn, retry],
    async ([active], _, onCleanup) => {
        let stale = false;
        onCleanup(() => {
            stale = true;
        });
        preview.value = '';
        failed.value = false;
        shortened.value = false;
        url.value = '';
        if (!active) return;

        const business = props.business;
        const local = file.value ? URL.createObjectURL(file.value) : '';
        try {
            const link = route('businesses.show', { business: business.slug });
            url.value = publicBookingUrl(link, window.location.origin, business.slug);
            let logo: HTMLImageElement | undefined;
            const source = local || storedLogo.value;
            if (source) {
                try {
                    if (!local && new URL(source, window.location.origin).origin !== window.location.origin) throw new Error('Invalid logo origin');
                    logo = new Image();
                    logo.src = source;
                    await logo.decode();
                    if (!logo.naturalWidth || !logo.naturalHeight) throw new Error('Empty image');
                } catch {
                    logo = undefined;
                    if (!stale) logoError.value = true;
                }
            }
            if (stale) return;
            const result = await drawStory({
                name: business.name,
                address: showAddress.value ? (business.address?.trim() ?? '') : '',
                url: url.value,
                color: color.value,
                logo,
                title: t('story.headline'),
                hint: t('story.scan'),
                rtl: !isEn.value,
            });
            if (!stale) {
                preview.value = result.png;
                shortened.value = result.shortened;
            }
        } catch {
            if (!stale) failed.value = true;
        } finally {
            if (local) URL.revokeObjectURL(local);
        }
    },
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button type="button" variant="outline" class="mt-3 min-h-11 w-full">
                <Smartphone aria-hidden="true" />
                {{ t('story.open') }}
            </Button>
        </DialogTrigger>
        <DialogContent class="max-h-[94dvh] w-[calc(100%-1rem)] max-w-2xl grid-rows-[auto_minmax(0,1fr)_auto] rounded-xl p-4 sm:p-6">
            <DialogHeader class="px-6 text-start sm:text-start">
                <DialogTitle>{{ t('story.open') }}</DialogTitle>
                <DialogDescription>{{ dirty ? t('story.saved') : t('story.description') }}</DialogDescription>
            </DialogHeader>
            <div class="grid min-h-0 min-w-0 items-center gap-4 overflow-y-auto p-1 sm:grid-cols-2 sm:gap-6">
                <div class="flex h-[34dvh] items-center justify-center rounded-lg bg-muted p-2 sm:h-[min(62dvh,510px)]" :aria-busy="!preview && !failed">
                    <img
                        v-if="preview"
                        :src="preview"
                        :alt="t('story.preview', { name: business.name })"
                        class="h-full max-w-full rounded-md object-contain"
                        data-story-preview
                    />
                    <div v-else-if="failed" class="space-y-3 text-center">
                        <p role="alert" class="text-sm">{{ t('story.failed') }}</p>
                        <Button type="button" variant="outline" @click="retry++">{{ t('story.retry') }}</Button>
                    </div>
                    <span v-else role="status" class="text-sm">{{ t('story.loading') }}</span>
                </div>
                <div class="min-w-0 space-y-3 text-sm">
                    <fieldset>
                        <legend class="mb-1 font-semibold">{{ t('story.palette') }}</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <label
                                v-for="(hex, key) in storyColors"
                                :key="key"
                                class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-2"
                                :class="{ 'border-primary bg-primary/5': color === key }"
                            >
                                <input v-model="color" type="radio" name="story-color" :value="key" />
                                <span class="size-3 shrink-0 rounded-full" :style="{ backgroundColor: hex }"></span>
                                {{ t(`story.${key}`) }}
                            </label>
                        </div>
                    </fieldset>
                    <div class="space-y-1">
                        <label class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md border font-medium focus-within:ring-2">
                            <ImagePlus class="size-4" aria-hidden="true" />
                            {{ t('story.choose') }}
                            <input type="file" class="sr-only" accept="image/png,image/jpeg,image/webp" @change="chooseLogo" />
                        </label>
                        <button v-if="file" type="button" class="min-h-11 text-primary underline" @click="resetLogo">
                            {{ t('story.reset') }}
                        </button>
                        <p class="text-xs leading-5 text-muted-foreground">{{ t('story.local') }}</p>
                        <p v-if="logoError" role="alert" class="text-xs text-destructive">{{ t('story.logoError') }}</p>
                    </div>
                    <label v-if="business.address?.trim()" class="flex min-h-11 cursor-pointer items-center gap-2">
                        <input v-model="showAddress" type="checkbox" class="size-4" />
                        {{ t('story.address') }}
                    </label>
                    <p v-if="shortened" role="status" class="text-xs leading-5">{{ t('story.shortened') }}</p>
                </div>
            </div>
            <div class="grid min-w-0 grid-cols-2 gap-2 border-t pt-3">
                <Button v-if="preview" as-child class="h-auto min-h-12 px-2 text-center whitespace-normal">
                    <a :href="preview" :download="`nobat-${business.slug}-story.png`">
                        <Download aria-hidden="true" />
                        {{ t('story.download') }}
                    </a>
                </Button>
                <Button v-else type="button" class="h-auto min-h-12 px-2 whitespace-normal" disabled>{{ t('story.download') }}</Button>
                <Button type="button" variant="outline" class="h-auto min-h-12 px-2 whitespace-normal" :disabled="!url" @click="copyLink">
                    <Copy aria-hidden="true" />
                    {{ t('story.copy') }}
                </Button>
                <p role="status" class="col-span-2 text-center text-xs text-muted-foreground empty:hidden">
                    <span v-if="copyStatus === 'copied'">{{ t('story.copied') }}</span>
                    <bdi v-else-if="copyStatus === 'manual'" class="break-all select-all" dir="ltr">{{ url }}</bdi>
                </p>
            </div>
        </DialogContent>
    </Dialog>
</template>
