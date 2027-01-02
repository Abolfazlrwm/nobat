<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import HeroBookingDemo from '@/components/landing/HeroBookingDemo.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useContactLink } from '@/composables/useContactLink';
import { useLocale } from '@/composables/useLocale';
import { vReveal } from '@/directives/reveal';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { BusinessSummary, SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, Building2, CalendarClock, Check, Copy, Mail, MapPin, Search, Send, Star, Store, Users, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    businesses: BusinessSummary[];
    total?: number;
    categories?: { value: string; label: string }[];
    filters?: { q: string | null; category: string | null };
}>();

const page = usePage<SharedData>();
const { t, isEn, num } = useLocale();

// Server-side directory search: ?q= and ?category= land in the controller,
// so every filtered view is a shareable URL — and the full list stays
// cached, filtering happens in memory.
const searchQuery = ref(props.filters?.q ?? '');
const activeCategory = ref<string | null>(props.filters?.category ?? null);
const filtersActive = computed(() => !!(props.filters?.q || props.filters?.category));

let debounceTimer: ReturnType<typeof setTimeout> | undefined;

function applyFilters(): void {
    router.get(
        route('home'),
        {
            q: searchQuery.value.trim() || undefined,
            category: activeCategory.value ?? undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

watch(searchQuery, () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(applyFilters, 350);
});

function toggleCategory(value: string): void {
    activeCategory.value = activeCategory.value === value ? null : value;
    applyFilters();
}

function clearFilters(): void {
    searchQuery.value = '';
    activeCategory.value = null;
    applyFilters();
}

// WebSite structured data for crawlers — Inertia renders client-side,
// so the ld+json node is appended to the head after mount.
let structuredData: HTMLScriptElement | undefined;

onMounted(() => {
    const node = document.createElement('script');
    node.type = 'application/ld+json';
    node.textContent = JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'WebSite',
        name: 'Nobat | نوبت',
        url: route('home'),
    });
    document.head.appendChild(node);
    structuredData = node;
});

const featureIcons = [Building2, Users, CalendarClock];

const features = computed(() =>
    featureIcons.map((icon, i) => ({
        icon,
        title: t(`landing.features.${i}.title`),
        description: t(`landing.features.${i}.description`),
    })),
);

const managerLogin = useForm({ email: 'manager@nobat.ir', password: '', remember: false });
const canTourPanel = computed(() => !page.props.auth.user || page.props.auth.user.roles.includes('manager'));

function startManagerTour(): void {
    if (!page.props.demo || !canTourPanel.value || managerLogin.processing) return;

    const openCalendar = () => router.visit('/calendar?tour=manager');
    if (page.props.auth.user) {
        openCalendar();
        return;
    }

    managerLogin.password = 'password';
    managerLogin.post(route('login'), {
        onSuccess: openCalendar,
        onFinish: () => managerLogin.reset('password'),
    });
}

const demoAccounts = computed(() => [
    { label: t('landing.demoSuperAdmin'), email: 'admin@nobat.ir' },
    { label: t('landing.demoClinicManager'), email: 'manager@nobat.ir' },
    { label: t('landing.demoClinicStaff'), email: 'staff@nobat.ir' },
    { label: t('landing.demoSalonManager'), email: 'salon@nobat.ir' },
]);

// Demo credentials are meant to be typed into the login form; a copy button
// saves the visitor from retyping them. Clipboard access can be refused
// (insecure origin, permissions) — then the address stays selectable text.
const copiedEmail = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

async function copyEmail(email: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(email);
    } catch {
        return;
    }

    copiedEmail.value = email;
    clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copiedEmail.value = null), 1800);
}

onBeforeUnmount(() => {
    clearTimeout(debounceTimer);
    clearTimeout(copiedTimer);
    // Inertia keeps the document alive between visits: drop the node so
    // returning to the landing never stacks duplicate WebSite entries.
    structuredData?.remove();
});

/** First letter of a business name, for its monogram tile. */
function monogram(name: string): string {
    return Array.from(name.trim())[0] ?? '·';
}

// English reads left-to-right; Persian and Arabic both point "forward" left.
const forwardIcon = computed(() => (isEn.value ? ArrowRight : ArrowLeft));

const contactLink = useContactLink();
const isTelegram = computed(() => /^https:\/\/t\.me\//i.test(contactLink.value?.href ?? ''));
const isEmail = computed(() => /^mailto:/i.test(contactLink.value?.href ?? ''));
</script>

<template>
    <Head :title="t('landing.pageTitle')">
        <meta name="description" :content="t('landing.heroSubtitle')" />
        <meta property="og:title" :content="t('landing.pageTitle')" />
        <meta property="og:description" :content="t('landing.heroSubtitle')" />
        <meta property="og:type" content="website" />
    </Head>

    <PublicLayout>
        <section class="border-b bg-primary/5">
            <FlashMessages />
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-10 lg:grid-cols-2 lg:gap-16 lg:py-16">
                <div>
                    <p class="flex items-center gap-2 text-sm font-medium text-primary">
                        <CalendarClock class="size-4" aria-hidden="true" />
                        {{ t('landing.eyebrow') }}
                    </p>
                    <h1 class="mt-4 text-4xl leading-snug font-extrabold tracking-tight text-balance md:text-5xl md:leading-snug">
                        {{ t('landing.heroTitleA') }}
                        <span class="block text-primary">{{ t('landing.heroTitleB') }}</span>
                    </h1>
                    <p class="mt-4 max-w-lg leading-8 text-pretty text-muted-foreground md:text-lg md:leading-8">
                        {{ t('landing.heroSubtitle') }}
                    </p>
                    <div class="mt-6 grid gap-3 sm:flex sm:flex-wrap">
                        <Button as-child class="press h-12 px-6">
                            <a href="#businesses">
                                {{ t('landing.ctaBook') }}
                                <component :is="forwardIcon" aria-hidden="true" />
                            </a>
                        </Button>
                        <Button as-child variant="outline" class="press h-12 px-6">
                            <a href="#owners">
                                <Store aria-hidden="true" />
                                {{ t('landing.ctaOwner') }}
                            </a>
                        </Button>
                    </div>
                </div>
                <HeroBookingDemo />
            </div>
        </section>

        <!-- businesses directory -->
        <section id="businesses" tabindex="-1" class="scroll-mt-16">
            <div class="mx-auto max-w-6xl px-4 py-12">
                <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                    <div class="max-w-xl">
                        <h2 class="text-2xl font-bold tracking-tight md:text-3xl">{{ t('landing.dirTitle') }}</h2>
                        <p class="mt-2 text-muted-foreground">{{ t('landing.dirSubtitle') }}</p>
                    </div>
                    <p class="text-sm text-muted-foreground tabular-nums" aria-live="polite">
                        {{ t('landing.resultCount', { n: num(businesses.length) }) }}
                    </p>
                </div>

                <!-- search + category filter: every combination is a shareable URL -->
                <div class="mt-8 flex flex-col gap-3 md:flex-row md:items-center">
                    <div class="relative md:w-80">
                        <Search class="pointer-events-none absolute inset-s-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            v-model="searchQuery"
                            type="search"
                            class="h-11 bg-background ps-10"
                            :aria-label="t('landing.searchPlaceholder')"
                            :placeholder="t('landing.searchPlaceholder')"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-for="category in categories ?? []"
                            :key="category.value"
                            type="button"
                            class="press min-h-11 rounded-full border px-3 text-xs font-medium transition-colors"
                            :class="
                                activeCategory === category.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:border-primary/40 hover:text-foreground'
                            "
                            :aria-pressed="activeCategory === category.value"
                            @click="toggleCategory(category.value)"
                        >
                            {{ category.label }}
                        </button>
                        <button
                            v-if="filtersActive"
                            type="button"
                            class="flex items-center gap-1 rounded-full border border-dashed px-3 py-1.5 text-xs text-muted-foreground hover:text-foreground"
                            @click="clearFilters"
                        >
                            <X class="size-3" />
                            {{ t('landing.clearFilters') }}
                        </button>
                    </div>
                </div>

                <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Card
                        v-for="(business, i) in businesses"
                        :key="business.id"
                        v-reveal="(i % 3) * 70"
                        class="group relative gap-4 transition-[border-color,box-shadow] duration-200 hover:border-primary/40 hover:shadow-[0_8px_24px_-12px_hsl(var(--primary)/0.35)]"
                    >
                        <CardHeader>
                            <div class="flex items-start gap-3">
                                <span
                                    aria-hidden="true"
                                    class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-lg font-bold text-primary"
                                >
                                    {{ monogram(business.name) }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <CardTitle class="text-base leading-7">{{ business.name }}</CardTitle>
                                    <p v-if="business.category_label" class="text-xs text-muted-foreground">{{ business.category_label }}</p>
                                </div>
                            </div>
                            <CardDescription class="mt-2 line-clamp-2 min-h-10 leading-6">{{ business.description }}</CardDescription>
                        </CardHeader>
                        <CardContent class="mt-auto space-y-4">
                            <div class="flex items-center gap-2 text-sm text-muted-foreground">
                                <MapPin class="size-4 shrink-0" />
                                <span class="line-clamp-1">{{ business.address }}</span>
                            </div>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                <span class="flex items-center gap-1">
                                    <CalendarClock class="size-3.5" />
                                    {{ t('landing.serviceCount', { n: num(business.services_count ?? 0) }) }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <Users class="size-3.5" />
                                    {{ t('landing.staffCount', { n: num(business.staff_count ?? 0) }) }}
                                </span>
                                <span v-if="business.rating_avg" class="flex items-center gap-1">
                                    <Star class="size-3.5 fill-amber-400 text-amber-400" />
                                    <span class="font-medium text-foreground">{{ num(business.rating_avg ?? 0) }}</span>
                                    {{ t('landing.ratingOutOf') }}
                                    {{ t('landing.reviewCount', { n: num(business.rating_count ?? 0) }) }}
                                </span>
                            </div>

                            <Button
                                as-child
                                variant="outline"
                                class="press w-full transition-colors group-hover:border-primary group-hover:bg-primary group-hover:text-primary-foreground"
                            >
                                <Link :href="`/b/${business.slug}`">{{ t('landing.viewAndBook') }}</Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>

                <div v-if="businesses.length === 0" class="mt-10 rounded-xl border border-dashed px-6 py-14 text-center text-muted-foreground">
                    {{ filtersActive ? t('landing.noResults') : t('landing.empty') }}
                </div>
            </div>
        </section>

        <section id="owners" tabindex="-1" class="scroll-mt-16 border-y bg-background">
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-12 lg:grid-cols-2 lg:gap-16 lg:py-16">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-3 text-sm font-medium text-primary">
                        <p>{{ t('landing.featuresEyebrow') }}</p>
                        <Link :href="route('salons')" class="inline-flex min-h-11 items-center gap-1 underline underline-offset-4">
                            {{ t('salons.link') }}
                            <component :is="forwardIcon" class="size-4" aria-hidden="true" />
                        </Link>
                    </div>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-balance md:text-3xl">{{ t('landing.featuresTitle') }}</h2>
                    <dl class="mt-6 space-y-5">
                        <div v-for="feature in features" :key="feature.title">
                            <dt class="flex items-center gap-3 font-semibold">
                                <component :is="feature.icon" class="size-5 text-primary" aria-hidden="true" />
                                {{ feature.title }}
                            </dt>
                            <dd class="mt-1 ps-8 text-sm leading-7 text-muted-foreground">{{ feature.description }}</dd>
                        </div>
                    </dl>
                    <div class="mt-6 grid gap-3 sm:flex sm:flex-wrap">
                        <Button v-if="contactLink" as-child class="press h-12 px-5">
                            <a href="#contact">{{ t('landing.setup') }}</a>
                        </Button>
                        <Button as-child variant="outline" class="press h-12 px-5">
                            <a v-if="page.props.demo" href="#demo">{{ t('landing.ctaDashboard') }}</a>
                            <Link v-else-if="page.props.auth.user" :href="route('dashboard')">{{ t('nav.dashboard') }}</Link>
                            <Link v-else :href="route('login')">{{ t('landing.ctaSignIn') }}</Link>
                        </Button>
                    </div>
                </div>
                <figure class="overflow-hidden rounded-2xl border bg-card shadow-sm">
                    <img src="/demo-calendar.webp" width="1016" height="638" loading="lazy" class="w-full" :alt="t('landing.calendarAlt')" />
                    <figcaption class="border-t px-4 py-3 text-center text-sm text-muted-foreground">{{ t('landing.calendarCaption') }}</figcaption>
                </figure>
            </div>
        </section>

        <!-- live demo: credentials you can actually use, so only on a demo installation -->
        <section v-if="page.props.demo" id="demo" tabindex="-1" class="mx-auto max-w-6xl scroll-mt-16 px-4 py-12">
            <div class="rounded-2xl border bg-card p-5 md:p-8">
                <p class="text-sm font-medium text-primary">{{ t('landing.demoBadge') }}</p>
                <h2 class="mt-2 text-2xl font-bold tracking-tight md:text-3xl">{{ t('landing.demoTitle') }}</h2>
                <p class="mt-2 text-sm leading-7 text-muted-foreground">{{ t('tour.privacy') }}</p>
                <div class="mt-6 grid gap-4 md:grid-cols-2">
                    <div class="flex flex-col rounded-xl border p-5">
                        <CalendarClock class="size-6 text-primary" aria-hidden="true" />
                        <h3 class="mt-3 font-semibold">{{ t('tour.customer') }}</h3>
                        <p class="mt-1 mb-5 text-sm leading-7 text-muted-foreground">{{ t('tour.bookingIntro') }}</p>
                        <Button as-child variant="outline" class="mt-auto h-12">
                            <a href="/b/pars-clinic?tour=customer#tour">{{ t('tour.startBooking') }}</a>
                        </Button>
                    </div>
                    <div class="flex flex-col rounded-xl border bg-primary/5 p-5">
                        <Store class="size-6 text-primary" aria-hidden="true" />
                        <h3 class="mt-3 font-semibold">{{ t('tour.manager') }}</h3>
                        <p class="mt-1 mb-5 text-sm leading-7 text-muted-foreground">{{ t('tour.panelIntro') }}</p>
                        <Button v-if="canTourPanel" class="mt-auto h-12" :disabled="managerLogin.processing" @click="startManagerTour">
                            {{ t('tour.startPanel') }}
                            <component :is="forwardIcon" aria-hidden="true" />
                        </Button>
                        <p v-else class="mt-auto text-sm">{{ t('tour.signOut') }}</p>
                        <p v-if="managerLogin.hasErrors" role="alert" class="mt-2 text-sm text-destructive">{{ t('tour.failed') }}</p>
                    </div>
                </div>
                <details v-if="!page.props.auth.user" class="mt-5">
                    <summary class="cursor-pointer py-2 text-sm font-medium text-primary">{{ t('tour.accounts') }}</summary>
                    <p class="my-3 text-sm leading-7 text-muted-foreground">
                        {{ t('landing.demoText1') }}
                        <code dir="ltr" class="font-mono text-foreground">password</code>
                        {{ t('landing.demoText2') }}
                    </p>
                    <ul class="divide-y rounded-xl border bg-card">
                        <li v-for="account in demoAccounts" :key="account.email" class="flex items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium">{{ account.label }}</p>
                                <p dir="ltr" class="mt-0.5 truncate text-start font-mono text-xs text-muted-foreground rtl:text-end">
                                    {{ account.email }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="press flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-label="t('landing.copyEmail', { email: account.email })"
                                @click="copyEmail(account.email)"
                            >
                                <Check v-if="copiedEmail === account.email" class="size-4 text-emerald-600" />
                                <Copy v-else class="size-4" />
                            </button>
                        </li>
                    </ul>
                    <Button as-child variant="outline" class="mt-4">
                        <Link :href="route('login')">{{ t('landing.demoCta') }}</Link>
                    </Button>
                </details>
            </div>
        </section>

        <section v-if="contactLink" id="contact" tabindex="-1" aria-labelledby="owner-title" class="mx-auto max-w-6xl scroll-mt-16 px-4 py-12">
            <div v-reveal class="flex flex-col gap-6 rounded-2xl border bg-primary/5 p-6 lg:flex-row lg:items-center lg:justify-between lg:p-10">
                <div class="max-w-xl">
                    <h2 id="owner-title" class="text-2xl font-bold tracking-tight text-balance md:text-3xl">{{ t('landing.ownerTitle') }}</h2>
                    <p class="mt-3 leading-8 text-muted-foreground">{{ t('landing.ownerText') }}</p>
                </div>
                <div class="flex shrink-0 flex-col gap-3 sm:flex-row">
                    <Button as-child class="press h-12 px-5">
                        <a v-bind="contactLink">
                            <template v-if="isTelegram">
                                <Send aria-hidden="true" />
                                {{ t('landing.ownerTelegram') }}
                            </template>
                            <template v-else-if="isEmail">
                                <Mail aria-hidden="true" />
                                {{ t('landing.ownerEmail') }}
                            </template>
                            <template v-else>
                                {{ t('landing.ownerCta') }}
                                <component :is="forwardIcon" aria-hidden="true" />
                            </template>
                        </a>
                    </Button>
                    <Button v-if="page.props.contactEmail && !isEmail" as-child variant="outline" class="press h-12 px-5">
                        <a :href="`mailto:${page.props.contactEmail}`">
                            <Mail aria-hidden="true" />
                            {{ t('landing.ownerEmail') }}
                        </a>
                    </Button>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
