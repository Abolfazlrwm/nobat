<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { useContactLink } from '@/composables/useContactLink';
import { useLocale } from '@/composables/useLocale';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';

const props = defineProps<{ bookingStep?: number }>();
const page = usePage<SharedData>();
const { t, num } = useLocale();
const contact = useContactLink();
const panel = ['/calendar', '/appointments', '/services', '/working-hours'];
const customer = computed(() => props.bookingStep !== undefined);
const currentUrl = computed(() => new URL(page.url, 'https://nobat.test'));
const step = computed(() => props.bookingStep ?? panel.indexOf(currentUrl.value.pathname));
const visible = computed(() => {
    if (!page.props.demo || step.value < 0) return false;

    const mode = currentUrl.value.searchParams.get('tour');
    if (customer.value) return mode === 'customer' && currentUrl.value.pathname === '/b/pars-clinic';

    return mode === 'manager' && page.props.auth.user?.roles.includes('manager');
});
const collapsed = ref(false);
const region = ref<HTMLElement>();
const last = computed(() => step.value === 3);
const hint = computed(() => t(`tour.${customer.value ? 'booking' : 'panel'}.${step.value}`));

function showHint(): void {
    if (visible.value && !collapsed.value && customer.value) region.value?.scrollIntoView({ block: 'start' });
}

onMounted(showHint);
watch(step, showHint, { flush: 'post' });
</script>

<template>
    <section v-if="visible" id="tour" ref="region" :aria-label="t('tour.label')" class="mx-4 mt-4 scroll-mt-20 rounded-xl border bg-primary/5 p-4">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-semibold text-primary">
                {{ t(customer ? 'tour.customer' : 'tour.manager') }} · {{ t('tour.progress', { n: num(step + 1), total: num(4) }) }}
            </p>
            <Button type="button" variant="ghost" class="shrink-0 px-2" :aria-expanded="!collapsed" @click="collapsed = !collapsed">
                {{ t(collapsed ? 'tour.resume' : 'tour.skip') }}
            </Button>
        </div>
        <div v-if="!collapsed">
            <p aria-live="polite" class="mt-1 text-sm leading-7">{{ hint }}</p>
            <div v-if="!customer || last" class="mt-3 flex flex-wrap gap-2">
                <Button v-if="!customer && step > 0" as-child variant="outline">
                    <Link :href="`${panel[step - 1]}?tour=manager`">{{ t('wizard.prev') }}</Link>
                </Button>
                <Button v-if="!last" as-child>
                    <Link :href="`${panel[step + 1]}?tour=manager`">{{ t('tour.next') }}</Link>
                </Button>
                <template v-else>
                    <Button v-if="contact" as-child>
                        <a href="/#contact">{{ t('landing.ownerCta') }}</a>
                    </Button>
                    <Button as-child variant="outline">
                        <a href="/#demo">{{ t('tour.again') }}</a>
                    </Button>
                </template>
            </div>
        </div>
    </section>
</template>
