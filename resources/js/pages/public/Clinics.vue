<script setup lang="ts">
import HeroBookingDemo from '@/components/landing/HeroBookingDemo.vue';
import { Button } from '@/components/ui/button';
import { useContactLink } from '@/composables/useContactLink';
import { useLocale } from '@/composables/useLocale';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { CalendarClock, Check, Clock3 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    examples: { id: number; name: string; minutes: number; times: string[] }[];
}>();

const { t, num, dateTime } = useLocale();
const contact = useContactLink();
const selected = ref(props.examples[0]?.id);
const service = computed(() => props.examples.find((item) => item.id === selected.value) ?? props.examples[0]);
</script>

<template>
    <Head :title="t('clinic.link')">
        <meta name="description" :content="t('clinic.body')" />
        <meta property="og:title" :content="t('clinic.link')" />
        <meta property="og:description" :content="t('clinic.body')" />
    </Head>
    <PublicLayout>
        <section class="border-b bg-primary/5">
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-10 lg:grid-cols-2 lg:gap-14 lg:py-16">
                <div>
                    <p class="flex items-center gap-2 text-sm font-medium text-primary">
                        <CalendarClock class="size-5" aria-hidden="true" /> {{ t('clinic.link') }}
                    </p>
                    <h1 class="mt-4 text-3xl leading-relaxed font-bold text-balance md:text-4xl md:leading-relaxed">
                        {{ t('clinic.headline') }}
                        <span class="block text-primary">{{ t('clinic.lead') }}</span>
                    </h1>
                    <p class="mt-4 leading-8 text-muted-foreground">{{ t('clinic.body') }}</p>
                    <Button as-child class="mt-6 min-h-12 w-full sm:w-auto">
                        <a href="#clinic-setup">{{ t('clinic.plan') }}</a>
                    </Button>
                </div>
                <article v-if="service" id="clinic-preview" class="rounded-2xl border bg-background p-5 shadow-sm sm:p-7">
                    <h2 class="text-xl font-bold">{{ t('clinic.demo') }}</h2>
                    <p class="mt-2 text-sm leading-6 text-muted-foreground">{{ t('clinic.help') }}</p>
                    <div class="my-5 grid gap-2 sm:grid-cols-2">
                        <button
                            v-for="item in examples"
                            :key="item.id"
                            type="button"
                            :aria-pressed="service.id === item.id"
                            class="min-h-14 rounded-lg border p-3 text-start text-sm focus-visible:ring-2 focus-visible:ring-primary"
                            :class="service.id === item.id ? 'border-primary bg-primary/5 font-semibold' : 'hover:bg-muted'"
                            @click="selected = item.id"
                        >
                            <span class="flex items-center justify-between gap-2">
                                <bdi>{{ item.name }}</bdi>
                                <Check v-if="service.id === item.id" class="size-4 shrink-0 text-primary" aria-hidden="true" />
                            </span>
                            <span class="mt-1 block text-xs text-muted-foreground">{{ t('wizard.minutes', { n: num(item.minutes) }) }}</span>
                        </button>
                    </div>
                    <div aria-live="polite" aria-atomic="true" class="border-t pt-3">
                        <span class="sr-only">{{ service.name }}</span>
                        <ul v-if="service.times.length" class="space-y-2">
                            <li v-for="time in service.times" :key="time" class="flex items-center gap-3 text-sm">
                                <Clock3 class="size-4 text-primary" aria-hidden="true" />
                                <time :datetime="time" dir="auto">{{ dateTime(time) }}</time>
                            </li>
                        </ul>
                        <p v-else class="text-sm">{{ t('clinic.none') }}</p>
                    </div>
                </article>
                <HeroBookingDemo v-else />
            </div>
        </section>
        <section id="clinic-setup" tabindex="-1" class="mx-auto max-w-6xl scroll-mt-16 px-4 py-12">
            <h2 class="text-2xl font-bold">{{ t('clinic.plan') }}</h2>
            <ol class="my-6 grid gap-5 md:grid-cols-3">
                <li v-for="step in 3" :key="step" class="flex items-start gap-3 border-t pt-4 leading-7">
                    <span class="rounded-md bg-muted px-2 font-medium">{{ num(step) }}</span>
                    {{ t(`clinic.step${step}`) }}
                </li>
            </ol>
            <div v-if="contact" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5">
                <p class="max-w-2xl text-sm leading-7">{{ t('clinic.privacy') }}</p>
                <Button as-child class="min-h-12 w-full sm:w-auto">
                    <a v-bind="contact">{{ t('clinic.contact') }}</a>
                </Button>
            </div>
            <Link :href="route('home')" class="mt-4 inline-flex min-h-11 items-center text-sm text-primary underline">{{ t('clinic.back') }}</Link>
        </section>
    </PublicLayout>
</template>
