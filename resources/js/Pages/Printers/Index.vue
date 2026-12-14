<script setup>
import { Head, router, useForm, useHttp, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog, DialogContent, DialogDescription, DialogFooter,
    DialogHeader, DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps({
    printers: { type: Array, required: true },
});

const page = usePage();

// Relay status, requested once per printer after mount (no polling)
const statusHttp = useHttp({});
const printerStatuses = ref({});

const statusBadges = {
    checking: { label: 'Checking', classes: 'text-gray-600 bg-gray-50 border-gray-200' },
    online: { label: 'Online', classes: 'text-green-700 bg-green-50 border-green-200' },
    unreachable: { label: 'Printer unreachable', classes: 'text-amber-700 bg-amber-50 border-amber-200' },
    offline: { label: 'Offline', classes: 'text-red-700 bg-red-50 border-red-200' },
};

function statusBadge(printer) {
    const status = printerStatuses.value[printer.id];
    if (!status) return { ...statusBadges.checking, title: '' };
    if (!status.online) return { ...statusBadges.offline, title: status.message ?? '' };
    if (!status.printer_reachable) return { ...statusBadges.unreachable, title: status.message ?? '' };
    return { ...statusBadges.online, title: '' };
}

// Latest status request per printer; a response from an older request is ignored
const statusRequestGenerations = {};

function checkPrinterStatus(printer) {
    const generation = (statusRequestGenerations[printer.id] ?? 0) + 1;
    statusRequestGenerations[printer.id] = generation;
    const isLatest = () => statusRequestGenerations[printer.id] === generation;

    return statusHttp
        .get(`/printers/${printer.id}/status`, {
            onSuccess: (status) => {
                if (isLatest()) {
                    printerStatuses.value[printer.id] = status;
                }
            },
        })
        .catch(() => {
            if (isLatest()) {
                printerStatuses.value[printer.id] = { online: false, printer_reachable: false, message: null };
            }
        });
}

function checkMissingPrinterStatuses() {
    props.printers
        .filter((printer) => !printerStatuses.value[printer.id])
        .forEach(checkPrinterStatus);
}

onMounted(checkMissingPrinterStatuses);

// Newly added printers get one check; no polling
watch(() => props.printers.map((printer) => printer.id), checkMissingPrinterStatuses);

const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));

// Install command issued by the last request; only present in that one response
const relaySetup = computed(() => page.props.flash?.relay_setup ?? null);

const copiedPrinterId = ref(null);
let copiedTimer = null;

async function copyInstallCommand(printer) {
    try {
        await navigator.clipboard.writeText(relaySetup.value.command);
    } catch {
        return;
    }
    copiedPrinterId.value = printer.id;
    clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copiedPrinterId.value = null), 2000);
}

function formatExpiry(isoTimestamp) {
    return new Date(isoTimestamp).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
}

function formatRelativeTime(isoTimestamp) {
    const seconds = Math.round((new Date(isoTimestamp).getTime() - Date.now()) / 1000);
    const units = [
        ['year', 31536000], ['month', 2592000], ['day', 86400], ['hour', 3600], ['minute', 60],
    ];
    const formatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    for (const [unit, unitSeconds] of units) {
        if (Math.abs(seconds) >= unitSeconds) {
            return formatter.format(Math.round(seconds / unitSeconds), unit);
        }
    }
    return 'just now';
}

const requestingSetupLink = ref(null);

function requestSetupLink(printer) {
    requestingSetupLink.value = printer.id;
    router.post(`/printers/${printer.id}/setup-link`, {}, {
        preserveScroll: true,
        onFinish: () => (requestingSetupLink.value = null),
    });
}

// Add Printer dialog
const showAddDialog = ref(false);
const form = useForm({
    name: '',
    endpoint_url: '',
    token_source: isAdmin.value ? 'generate' : 'manual',
    shim_token: '',
    cf_access_client_id: '',
    cf_access_client_secret: '',
    paper_width: 80,
    condensed: false,
});

function createPrinter() {
    form.transform((data) => (
        data.token_source === 'generate' ? { ...data, shim_token: '' } : data
    )).post('/printers', {
        onSuccess: () => {
            form.reset();
            showAddDialog.value = false;
        },
    });
}

// Edit Printer dialog
const showEditDialog = ref(false);
const editingPrinter = ref(null);
const editForm = useForm({
    name: '',
    endpoint_url: '',
    shim_token: '',
    cf_access_client_id: '',
    cf_access_client_secret: '',
    paper_width: 80,
    condensed: false,
});

function openEditDialog(printer) {
    editingPrinter.value = printer;
    editForm.name = printer.name;
    editForm.endpoint_url = printer.endpoint_url ?? '';
    editForm.shim_token = '';
    editForm.cf_access_client_id = printer.cf_access_client_id ?? '';
    editForm.cf_access_client_secret = '';
    editForm.paper_width = printer.paper_width;
    editForm.condensed = printer.condensed;
    showEditDialog.value = true;
}

function updatePrinter() {
    editForm.put(`/printers/${editingPrinter.value.id}`, {
        onSuccess: () => {
            const editedPrinter = editingPrinter.value;
            editForm.reset();
            showEditDialog.value = false;
            editingPrinter.value = null;
            delete printerStatuses.value[editedPrinter.id];
            checkPrinterStatus(editedPrinter);
        },
    });
}

// Expanded jobs tracking
const expandedPrinters = ref({});

function toggleJobs(printerId) {
    expandedPrinters.value[printerId] = !expandedPrinters.value[printerId];
}

// Actions with loading states
const settingDefault = ref(null);
const testingPrint = ref(null);

function setDefault(printer) {
    settingDefault.value = printer.id;
    router.patch(`/printers/${printer.id}/default`, {}, {
        onFinish: () => settingDefault.value = null,
    });
}

function testPrint(printer) {
    testingPrint.value = printer.id;
    router.post(`/printers/${printer.id}/test-print`, {}, {
        onFinish: () => testingPrint.value = null,
    });
}

function deletePrinter(printer) {
    if (!confirm(`Delete printer "${printer.name}"?`)) return;
    router.delete(`/printers/${printer.id}`);
}

// Status badge helpers
function statusColor(status) {
    switch (status) {
        case 'completed': return 'text-green-700 bg-green-50 border-green-200';
        case 'failed': return 'text-red-700 bg-red-50 border-red-200';
        default: return 'text-yellow-700 bg-yellow-50 border-yellow-200';
    }
}
</script>

<template>
    <AppLayout>
        <Head title="Printers" />

        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
        <!-- Flash messages -->
        <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
            <p class="text-sm text-green-800">{{ flashSuccess }}</p>
        </div>

        <div v-if="flashError" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3">
            <p class="text-sm text-red-800">{{ flashError }}</p>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-6">
            <h1 class="font-display text-2xl">Printers</h1>
            <Button @click="showAddDialog = true">Add Printer</Button>
        </div>

        <!-- Empty state -->
        <div v-if="printers.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No printers configured yet.</p>
            <Button variant="link" class="mt-2" @click="showAddDialog = true">
                Add your first printer
            </Button>
        </div>

        <!-- Printer cards -->
        <div v-else class="grid gap-4">
            <Card v-for="printer in printers" :key="printer.id">
                <CardHeader>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <CardTitle class="text-base">{{ printer.name }}</CardTitle>
                            <span
                                v-if="printer.is_default"
                                class="text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-full px-2 py-0.5"
                            >
                                Default
                            </span>
                            <span
                                class="text-xs font-medium border rounded-full px-2 py-0.5"
                                :class="statusBadge(printer).classes"
                                :title="statusBadge(printer).title"
                            >
                                {{ statusBadge(printer).label }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                v-if="!printer.is_default"
                                variant="outline"
                                size="sm"
                                :disabled="settingDefault === printer.id"
                                @click="setDefault(printer)"
                            >
                                {{ settingDefault === printer.id ? 'Setting...' : 'Set Default' }}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="testingPrint === printer.id"
                                @click="testPrint(printer)"
                            >
                                {{ testingPrint === printer.id ? 'Printing...' : 'Test Print' }}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="openEditDialog(printer)"
                            >
                                Edit
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="text-red-600 hover:text-red-700 hover:bg-red-50"
                                @click="deletePrinter(printer)"
                            >
                                Delete
                            </Button>
                        </div>
                    </div>
                </CardHeader>
                <CardContent>
                    <p class="text-sm text-muted-foreground mb-3">
                        {{ printer.endpoint_url || 'No endpoint set' }}
                        <span v-if="!printer.has_shim_token" class="ml-2 text-red-600">Token missing</span>
                        <span class="ml-2">{{ printer.paper_width }}mm paper</span>
                        <span v-if="printer.condensed" class="ml-2">Condensed</span>
                    </p>

                    <p
                        v-if="printer.relay_setup_pending"
                        class="text-sm text-amber-700 mb-3"
                    >
                        Waiting for relay setup
                    </p>
                    <p
                        v-else-if="printer.relay_set_up_at"
                        class="text-sm text-muted-foreground mb-3"
                    >
                        Relay set up {{ formatRelativeTime(printer.relay_set_up_at) }}
                    </p>

                    <div
                        v-if="relaySetup && relaySetup.printer_id === printer.id"
                        class="mb-3 rounded-md border bg-muted/40 p-3 space-y-2"
                    >
                        <p class="text-sm font-medium">Install command</p>
                        <p class="text-sm text-muted-foreground">
                            Run this on the machine connected to the printer.
                        </p>
                        <div class="flex items-start gap-2">
                            <pre
                                class="flex-1 overflow-x-auto rounded-md border bg-background p-2 text-xs"
                                aria-label="Install command"
                            ><code>{{ relaySetup.command }}</code></pre>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="copyInstallCommand(printer)"
                            >
                                {{ copiedPrinterId === printer.id ? 'Copied' : 'Copy' }}
                            </Button>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Works once. Expires at {{ formatExpiry(relaySetup.expires_at) }}.
                        </p>
                    </div>

                    <div v-if="isAdmin" class="mb-3">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="requestingSetupLink === printer.id"
                            @click="requestSetupLink(printer)"
                        >
                            {{ requestingSetupLink === printer.id ? 'Creating...' : 'New install command' }}
                        </Button>
                    </div>

                    <!-- Recent Jobs toggle -->
                    <div v-if="printer.recent_jobs && printer.recent_jobs.length > 0">
                        <button
                            class="text-sm text-muted-foreground hover:text-foreground flex items-center gap-1"
                            @click="toggleJobs(printer.id)"
                        >
                            <span class="text-xs">{{ expandedPrinters[printer.id] ? '&#9660;' : '&#9654;' }}</span>
                            Recent Jobs ({{ printer.recent_jobs.length }})
                        </button>

                        <div v-if="expandedPrinters[printer.id]" class="mt-2 space-y-2">
                            <div
                                v-for="job in printer.recent_jobs"
                                :key="job.id"
                                class="flex items-center justify-between text-sm border rounded-md p-2"
                            >
                                <div class="flex items-center gap-2">
                                    <span>{{ job.recipe_title || 'Untitled' }}</span>
                                    <span
                                        class="text-xs font-medium border rounded-full px-2 py-0.5"
                                        :class="statusColor(job.status)"
                                    >
                                        {{ job.status }}
                                    </span>
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ new Date(job.requested_at).toLocaleString() }}
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        No recent jobs
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Add Printer Dialog -->
        <Dialog v-model:open="showAddDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add Printer</DialogTitle>
                    <DialogDescription>
                        Connect to a receipt-relay that is attached to your thermal printer.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="createPrinter">
                    <div class="space-y-4 py-4">
                        <div class="space-y-2">
                            <Label for="printer-name">Name</Label>
                            <Input
                                id="printer-name"
                                v-model="form.name"
                                placeholder="e.g. Kitchen Printer"
                                :class="{ 'border-red-500': form.errors.name }"
                            />
                            <p v-if="form.errors.name" class="text-sm text-red-600">
                                {{ form.errors.name }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="printer-endpoint">Relay URL</Label>
                            <Input
                                id="printer-endpoint"
                                v-model="form.endpoint_url"
                                placeholder="https://receipt-printer.example.com"
                                :class="{ 'border-red-500': form.errors.endpoint_url }"
                            />
                            <p v-if="form.errors.endpoint_url" class="text-sm text-red-600">
                                {{ form.errors.endpoint_url }}
                            </p>
                        </div>

                        <fieldset v-if="isAdmin" class="space-y-2">
                            <legend class="text-sm font-medium">Relay token</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="form.token_source" type="radio" value="generate" />
                                Set up a new relay
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input v-model="form.token_source" type="radio" value="manual" />
                                I already have a relay token
                            </label>
                            <p v-if="form.token_source === 'generate'" class="text-sm text-muted-foreground">
                                After you add the printer, you get an install command to run on the machine connected to it.
                            </p>
                            <p v-if="form.errors.token_source" class="text-sm text-red-600">
                                {{ form.errors.token_source }}
                            </p>
                        </fieldset>

                        <div v-if="form.token_source === 'manual'" class="space-y-2">
                            <Label for="printer-token">Relay Token</Label>
                            <Input
                                id="printer-token"
                                v-model="form.shim_token"
                                type="password"
                                autocomplete="off"
                                placeholder="Relay token"
                                :class="{ 'border-red-500': form.errors.shim_token }"
                            />
                            <p v-if="form.errors.shim_token" class="text-sm text-red-600">
                                {{ form.errors.shim_token }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="printer-access-id">Access Client ID (optional)</Label>
                            <Input
                                id="printer-access-id"
                                v-model="form.cf_access_client_id"
                                autocomplete="off"
                                placeholder="Cloudflare Access client ID"
                                :class="{ 'border-red-500': form.errors.cf_access_client_id }"
                            />
                            <p v-if="form.errors.cf_access_client_id" class="text-sm text-red-600">
                                {{ form.errors.cf_access_client_id }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="printer-access-secret">Access Client Secret</Label>
                            <Input
                                id="printer-access-secret"
                                v-model="form.cf_access_client_secret"
                                type="password"
                                autocomplete="off"
                                placeholder="Access client secret"
                                :class="{ 'border-red-500': form.errors.cf_access_client_secret }"
                            />
                            <p v-if="form.errors.cf_access_client_secret" class="text-sm text-red-600">
                                {{ form.errors.cf_access_client_secret }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <Label for="printer-paper">Paper Width</Label>
                                <select
                                    id="printer-paper"
                                    v-model.number="form.paper_width"
                                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <option :value="80">80mm (standard)</option>
                                    <option :value="58">58mm (narrow)</option>
                                </select>
                            </div>

                            <div class="space-y-2">
                                <Label for="printer-pitch">Character Pitch</Label>
                                <select
                                    id="printer-pitch"
                                    v-model="form.condensed"
                                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <option :value="false">Normal</option>
                                    <option :value="true">Condensed</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showAddDialog = false">
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Adding...' : 'Add Printer' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Edit Printer Dialog -->
        <Dialog v-model:open="showEditDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit Printer</DialogTitle>
                    <DialogDescription>
                        Update printer settings.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="updatePrinter">
                    <div class="space-y-4 py-4">
                        <div class="space-y-2">
                            <Label for="edit-printer-name">Name</Label>
                            <Input
                                id="edit-printer-name"
                                v-model="editForm.name"
                                placeholder="e.g. Kitchen Printer"
                                :class="{ 'border-red-500': editForm.errors.name }"
                            />
                            <p v-if="editForm.errors.name" class="text-sm text-red-600">
                                {{ editForm.errors.name }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="edit-printer-endpoint">Relay URL</Label>
                            <Input
                                id="edit-printer-endpoint"
                                v-model="editForm.endpoint_url"
                                placeholder="https://receipt-printer.example.com"
                                :class="{ 'border-red-500': editForm.errors.endpoint_url }"
                            />
                            <p v-if="editForm.errors.endpoint_url" class="text-sm text-red-600">
                                {{ editForm.errors.endpoint_url }}
                            </p>
                            <p v-else class="text-sm text-muted-foreground">
                                <template v-if="editingPrinter?.shim_token_generated && isAdmin">
                                    Changing the URL creates a new token and a new install command. Enter the access client secret again below.
                                </template>
                                <template v-else>
                                    Changing the URL? Enter the relay token and access client secret again below.
                                </template>
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="edit-printer-token">Relay Token</Label>
                            <Input
                                id="edit-printer-token"
                                v-model="editForm.shim_token"
                                type="password"
                                autocomplete="off"
                                placeholder="Leave blank to keep"
                                :class="{ 'border-red-500': editForm.errors.shim_token }"
                            />
                            <p v-if="editForm.errors.shim_token" class="text-sm text-red-600">
                                {{ editForm.errors.shim_token }}
                            </p>
                            <p v-else-if="editingPrinter?.shim_token_generated && isAdmin" class="text-sm text-muted-foreground">
                                Leave blank to keep the current token. If you change the endpoint, the app creates a new token and a new install command.
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="edit-printer-access-id">Access Client ID (optional)</Label>
                            <Input
                                id="edit-printer-access-id"
                                v-model="editForm.cf_access_client_id"
                                autocomplete="off"
                                placeholder="Cloudflare Access client ID"
                                :class="{ 'border-red-500': editForm.errors.cf_access_client_id }"
                            />
                            <p v-if="editForm.errors.cf_access_client_id" class="text-sm text-red-600">
                                {{ editForm.errors.cf_access_client_id }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="edit-printer-access-secret">Access Client Secret</Label>
                            <Input
                                id="edit-printer-access-secret"
                                v-model="editForm.cf_access_client_secret"
                                type="password"
                                autocomplete="off"
                                placeholder="Leave blank to keep"
                                :class="{ 'border-red-500': editForm.errors.cf_access_client_secret }"
                            />
                            <p v-if="editForm.errors.cf_access_client_secret" class="text-sm text-red-600">
                                {{ editForm.errors.cf_access_client_secret }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <Label for="edit-printer-paper">Paper Width</Label>
                                <select
                                    id="edit-printer-paper"
                                    v-model.number="editForm.paper_width"
                                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <option :value="80">80mm (standard)</option>
                                    <option :value="58">58mm (narrow)</option>
                                </select>
                            </div>

                            <div class="space-y-2">
                                <Label for="edit-printer-pitch">Character Pitch</Label>
                                <select
                                    id="edit-printer-pitch"
                                    v-model="editForm.condensed"
                                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-sm transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                                >
                                    <option :value="false">Normal</option>
                                    <option :value="true">Condensed</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showEditDialog = false">
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="editForm.processing">
                            {{ editForm.processing ? 'Saving...' : 'Save Changes' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
        </div>
    </AppLayout>
</template>
