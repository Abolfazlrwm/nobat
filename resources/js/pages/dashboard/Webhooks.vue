<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Copy, ExternalLink, Plus, RefreshCw, Send, Trash2, Webhook as WebhookIcon } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface EndpointRow {
    id: number;
    url: string;
    events: string[];
    is_active: boolean;
    failure_count: number;
    created_at?: string | null;
}

interface DeliveryRow {
    id: number;
    event: string;
    url: string;
    status: 'pending' | 'success' | 'failed';
    attempts: number;
    response_code?: number | null;
    last_error?: string | null;
    next_attempt_at?: string | null;
    delivered_at?: string | null;
    created_at?: string | null;
}

const props = defineProps<{
    issued?: { id: number; secret: string } | null;
    endpoints: EndpointRow[];
    deliveries: DeliveryRow[];
    events: string[];
}>();

const { t, dateTime } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.webhooks.title'), href: '/webhooks' },
]);

const form = useForm({
    url: '',
    events: [] as string[],
});

function toggleEvent(event: string): void {
    const index = form.events.indexOf(event);
    if (index === -1) form.events.push(event);
    else form.events.splice(index, 1);
}

function createEndpoint(): void {
    form.post(route('webhooks.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function toggleEndpoint(endpoint: EndpointRow): void {
    router.patch(route('webhooks.toggle', { webhookEndpoint: endpoint.id }), {}, { preserveScroll: true });
}

function destroyEndpoint(endpoint: EndpointRow): void {
    router.delete(route('webhooks.destroy', { webhookEndpoint: endpoint.id }), { preserveScroll: true });
}

const pinging = ref<number | null>(null);

function pingEndpoint(endpoint: EndpointRow): void {
    pinging.value = endpoint.id;
    router.post(route('webhooks.ping', { webhookEndpoint: endpoint.id }), {}, { preserveScroll: true, onFinish: () => (pinging.value = null) });
}

function redeliver(delivery: DeliveryRow): void {
    router.post(route('webhooks.redeliver', { webhookDelivery: delivery.id }), {}, { preserveScroll: true });
}

const copied = ref(false);

async function copySecret(): Promise<void> {
    if (!props.issued) return;

    await navigator.clipboard.writeText(props.issued.secret);
    copied.value = true;
}

function statusVariant(status: DeliveryRow['status']): 'default' | 'destructive' | 'secondary' {
    if (status === 'success') return 'default';
    if (status === 'failed') return 'destructive';

    return 'secondary';
}

function statusLabel(status: DeliveryRow['status']): string {
    return t(`panel.webhooks.status_${status}`);
}
</script>

<template>
    <Head :title="t('panel.webhooks.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div>
                <h1 class="text-xl font-bold">{{ t('panel.webhooks.title') }}</h1>
                <p class="text-sm text-muted-foreground">{{ t('panel.webhooks.subtitle') }}</p>
            </div>

            <Card v-if="issued" class="border-emerald-500/40 bg-emerald-500/5">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-base">
                        <WebhookIcon class="size-4 text-emerald-600" />
                        {{ t('panel.webhooks.secretTitle') }}
                    </CardTitle>
                    <CardDescription>{{ t('panel.webhooks.secretDesc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <code class="block overflow-x-auto rounded-md bg-muted p-3 text-xs" dir="ltr">{{ issued.secret }}</code>
                    <Button size="sm" variant="outline" @click="copySecret">
                        <Copy class="size-4" />
                        {{ copied ? t('panel.webhooks.copied') : t('panel.webhooks.copy') }}
                    </Button>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{ t('panel.webhooks.newTitle') }}</CardTitle>
                    <CardDescription>{{ t('panel.webhooks.newDesc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <form class="flex flex-wrap items-center gap-2" @submit.prevent="createEndpoint">
                        <Input
                            v-model="form.url"
                            type="url"
                            dir="ltr"
                            :placeholder="t('panel.webhooks.urlPlaceholder')"
                            class="h-9 min-w-64 flex-1 sm:max-w-md"
                        />
                        <Button size="sm" class="gap-1" :disabled="form.processing || form.events.length === 0">
                            <Plus class="size-4" />
                            {{ t('panel.webhooks.create') }}
                        </Button>
                    </form>

                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <label v-for="event in props.events" :key="event" class="flex cursor-pointer items-center gap-2 text-sm">
                            <Checkbox :checked="form.events.includes(event)" @update:checked="toggleEvent(event)" />
                            <code class="text-xs" dir="ltr">{{ event }}</code>
                        </label>
                    </div>
                    <p v-if="form.errors.url" class="text-sm text-destructive">{{ form.errors.url }}</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{ t('panel.webhooks.listTitle') }}</CardTitle>
                    <CardDescription>{{ t('panel.webhooks.listDesc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <p v-if="endpoints.length === 0" class="text-sm text-muted-foreground">{{ t('panel.webhooks.empty') }}</p>
                    <div
                        v-for="endpoint in endpoints"
                        :key="endpoint.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 font-medium" dir="ltr">
                                <WebhookIcon class="size-4 shrink-0 text-muted-foreground" />
                                <a
                                    :href="endpoint.url"
                                    target="_blank"
                                    rel="noopener"
                                    class="flex items-center gap-1 truncate text-xs hover:underline"
                                >
                                    {{ endpoint.url }}
                                    <ExternalLink class="size-3 shrink-0" />
                                </a>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <Badge v-for="event in endpoint.events" :key="event" variant="outline" dir="ltr">{{ event }}</Badge>
                                <Badge v-if="endpoint.failure_count > 0" variant="destructive">
                                    {{ t('panel.webhooks.failures', { n: endpoint.failure_count }) }}
                                </Badge>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                class="gap-1"
                                :title="t('panel.webhooks.pingHint')"
                                :disabled="!endpoint.is_active || pinging === endpoint.id"
                                @click="pingEndpoint(endpoint)"
                            >
                                <Send class="size-4" />
                                {{ t('panel.webhooks.ping') }}
                            </Button>
                            <Button size="sm" :variant="endpoint.is_active ? 'outline' : 'default'" @click="toggleEndpoint(endpoint)">
                                {{ endpoint.is_active ? t('panel.webhooks.deactivate') : t('panel.webhooks.activate') }}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                class="text-destructive hover:text-destructive"
                                :aria-label="t('panel.common.delete')"
                                @click="destroyEndpoint(endpoint)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">{{ t('panel.webhooks.logTitle') }}</CardTitle>
                    <CardDescription>{{ t('panel.webhooks.logDesc') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <p v-if="deliveries.length === 0" class="text-sm text-muted-foreground">{{ t('panel.webhooks.logEmpty') }}</p>
                    <div
                        v-for="delivery in deliveries"
                        :key="delivery.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
                    >
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <Badge :variant="statusVariant(delivery.status)">{{ statusLabel(delivery.status) }}</Badge>
                                <code class="text-xs font-medium" dir="ltr">{{ delivery.event }}</code>
                            </div>
                            <p class="truncate text-xs text-muted-foreground" dir="ltr">{{ delivery.url }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ t('panel.webhooks.attempts', { n: delivery.attempts }) }}
                                <template v-if="delivery.response_code"> • HTTP {{ delivery.response_code }}</template>
                                <template v-if="delivery.last_error"> • {{ delivery.last_error }}</template>
                                <template v-if="delivery.next_attempt_at && delivery.status === 'pending'">
                                    • {{ t('panel.webhooks.nextAttempt') }} {{ dateTime(delivery.next_attempt_at) }}
                                </template>
                                <template v-if="delivery.delivered_at"> • {{ dateTime(delivery.delivered_at) }}</template>
                            </p>
                        </div>
                        <Button v-if="delivery.status !== 'pending'" size="sm" variant="outline" class="gap-1" @click="redeliver(delivery)">
                            <RefreshCw class="size-3.5" />
                            {{ t('panel.webhooks.redeliver') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
