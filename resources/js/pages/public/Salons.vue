<script setup lang="ts">
import HeroBookingDemo from '@/components/landing/HeroBookingDemo.vue';
import { Button } from '@/components/ui/button';
import { useContactLink } from '@/composables/useContactLink';
import { useLocale } from '@/composables/useLocale';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { ServiceItem, SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, CalendarClock, Link2, Scissors } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    example: { name: string; slug: string; cover: string | null; services: ServiceItem[] } | null;
}>();

const { t, num, price, isEn } = useLocale();
const page = usePage<SharedData>();
const contact = useContactLink();
const coverFailed = ref(false);
const steps = [
    { key: 'catalog', icon: Scissors },
    { key: 'hours', icon: CalendarClock },
    { key: 'publish', icon: Link2 },
];
</script>

<template>
    <Head :title="t('salons.title')">
        <meta name="description" :content="t('salons.body')" />
        <meta property="og:title" :content="t('salons.title')" />
        <meta property="og:description" :content="t('salons.body')" />
    </Head>
    <PublicLayout>
        <section class="border-b bg-primary/5">
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-10 lg:grid-cols-2 lg:gap-16 lg:py-16">
                <div>
                    <p class="flex items-center gap-2 text-sm font-semibold text-primary">
                        <Scissors class="size-4" aria-hidden="true" />
                        {{ t('salons.title') }}
                    </p>
                    <h1 class="mt-4 text-3xl leading-relaxed font-bold text-balance md:text-4xl md:leading-relaxed">
                        {{ t('salons.lead') }}
                        <span class="block text-primary">{{ t('salons.headline') }}</span>
                    </h1>
                    <p class="mt-4 max-w-lg leading-8 text-muted-foreground">{{ t('salons.body') }}</p>
                    <div class="mt-6 grid gap-3 sm:flex sm:flex-wrap">
                        <Button v-if="contact" as-child class="min-h-12 px-5">
                            <a v-bind="contact">{{ t('salons.contact') }}</a>
                        </Button>
                        <Button as-child variant="outline" class="min-h-12 px-5">
                            <a :href="example ? '#sample' : '#setup'">{{ t(example ? 'salons.preview' : 'salons.setup') }}</a>
                        </Button>
                    </div>
                </div>
                <article v-if="example" id="sample" tabindex="-1" class="scroll-mt-20 overflow-hidden rounded-2xl border bg-background shadow-sm">
                    <img v-if="example.cover && !coverFailed" :src="example.cover" alt="" class="h-36 w-full object-cover" @error="coverFailed = true" />
                    <div class="p-5">
                        <h2 class="text-xl font-bold">
                            <bdi>{{ example.name }}</bdi>
                        </h2>
                        <p class="mt-2 text-sm text-muted-foreground">{{ t('salons.choose') }}</p>
                        <ul class="my-4 divide-y rounded-xl border">
                            <li v-for="service in example.services" :key="service.id">
                                <Link
                                    class="flex min-h-16 items-center gap-3 rounded-xl p-3 text-sm hover:bg-muted focus-visible:ring-2 focus-visible:ring-primary"
                                    :href="route('businesses.show', { business: example.slug, service_id: service.id })"
                                >
                                    <span class="min-w-0 flex-1">
                                        <bdi class="block font-semibold">{{ service.name }}</bdi>
                                        <span class="text-muted-foreground">{{ t('wizard.minutes', { n: num(service.duration_minutes) }) }}</span>
                                    </span>
                                    <bdi class="font-medium">{{ price(service.price) }}</bdi>
                                    <component :is="isEn ? ArrowRight : ArrowLeft" class="size-4 text-primary" aria-hidden="true" />
                                </Link>
                            </li>
                        </ul>
                        <p class="text-sm leading-6 text-muted-foreground">{{ t('salons.demo') }}</p>
                    </div>
                </article>
                <HeroBookingDemo v-else />
            </div>
        </section>
        <section id="setup" tabindex="-1" class="mx-auto max-w-6xl scroll-mt-16 px-4 py-12">
            <h2 class="text-2xl font-bold">{{ t('salons.setup') }}</h2>
            <ol class="my-6 grid gap-6 md:grid-cols-3">
                <li v-for="step in steps" :key="step.key" class="border-t pt-5">
                    <h3 class="flex items-center gap-2 font-semibold">
                        <component :is="step.icon" class="size-5 text-primary" aria-hidden="true" />
                        {{ t(`salons.${step.key}`) }}
                    </h3>
                    <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ t(`salons.${step.key}Body`) }}</p>
                </li>
            </ol>
            <div v-if="contact" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-muted/40 p-5">
                <p class="leading-7">{{ t('salons.ask') }}</p>
                <div class="grid w-full gap-3 sm:flex sm:w-auto">
                    <Button as-child class="min-h-12">
                        <a v-bind="contact">{{ t('salons.contact') }}</a>
                    </Button>
                    <Button v-if="page.props.contactEmail && !contact.href.startsWith('mailto:')" as-child variant="outline" class="min-h-12">
                        <a :href="`mailto:${page.props.contactEmail}`">{{ t('landing.ownerEmail') }}</a>
                    </Button>
                </div>
            </div>
            <Link :href="route('home')" class="mt-5 inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-4">
                {{ t('salons.back') }}
            </Link>
        </section>
    </PublicLayout>
</template>
