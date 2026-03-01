<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const createdPrinter = computed(() => page.props.flash?.created_printer);

// Add Printer dialog
const showAddDialog = ref(false);
const showTokenDialog = ref(false);
const tokenData = ref(null);
const form = useForm({ name: '' });

function createPrinter() {
    form.post('/printers', {
        onSuccess: () => {
            form.reset();
            showAddDialog.value = false;
            if (createdPrinter.value) {
                tokenData.value = createdPrinter.value;
                showTokenDialog.value = true;
            }
        },
    });
}

// Watch for created_printer flash data on page load
watch(createdPrinter, (val) => {
    if (val) {
        tokenData.value = val;
        showTokenDialog.value = true;
    }
}, { immediate: true });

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
    if (!confirm(`Delete printer "${printer.name}"? Any pending jobs for this printer will be orphaned.`)) return;
    router.delete(`/printers/${printer.id}`);
}

// Copy to clipboard
const copied = ref(false);
function copyToken() {
    if (tokenData.value?.api_token) {
        navigator.clipboard.writeText(tokenData.value.api_token);
        copied.value = true;
        setTimeout(() => copied.value = false, 2000);
    }
}

// Status badge helpers
function statusColor(status) {
    switch (status) {
        case 'completed': return 'text-green-700 bg-green-50 border-green-200';
        case 'failed': return 'text-red-700 bg-red-50 border-red-200';
        case 'sent': return 'text-blue-700 bg-blue-50 border-blue-200';
        default: return 'text-yellow-700 bg-yellow-50 border-yellow-200';
    }
}
</script>

<template>
    <AppLayout>
        <Head title="Printers" />

        <!-- Flash messages -->
        <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
            <p class="text-sm text-green-800">{{ flashSuccess }}</p>
        </div>

        <div v-if="flashError" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3">
            <p class="text-sm text-red-800">{{ flashError }}</p>
        </div>

        <!-- Header -->
        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold">Printers</h1>
            <Button @click="showAddDialog = true">Add Printer</Button>
        </div>

        <!-- Empty state -->
        <div v-if="printers.length === 0" class="text-center py-12 text-muted-foreground">
            <p>No printers registered yet.</p>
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
                                class="inline-block h-2.5 w-2.5 rounded-full"
                                :class="printer.is_online ? 'bg-green-500' : 'bg-gray-300'"
                                :title="printer.is_online ? 'Online' : 'Offline'"
                            />
                            <span
                                v-if="printer.is_default"
                                class="text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-full px-2 py-0.5"
                            >
                                Default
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
                                {{ testingPrint === printer.id ? 'Sending...' : 'Test Print' }}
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
                    <p v-if="printer.last_seen_at" class="text-sm text-muted-foreground mb-3">
                        Last seen: {{ new Date(printer.last_seen_at).toLocaleString() }}
                    </p>
                    <p v-else class="text-sm text-muted-foreground mb-3">
                        Never connected
                    </p>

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
                                    <span v-if="job.completed_at">
                                        &mdash; {{ new Date(job.completed_at).toLocaleString() }}
                                    </span>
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
                        Register a new print agent. You'll receive an API token to configure on your Raspberry Pi.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="createPrinter">
                    <div class="space-y-4 py-4">
                        <div class="space-y-2">
                            <Label for="printer-name">Name</Label>
                            <Input
                                id="printer-name"
                                v-model="form.name"
                                placeholder="e.g. Kitchen Pi"
                                :class="{ 'border-red-500': form.errors.name }"
                            />
                            <p v-if="form.errors.name" class="text-sm text-red-600">
                                {{ form.errors.name }}
                            </p>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="showAddDialog = false">
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            {{ form.processing ? 'Creating...' : 'Create' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Token Display Dialog -->
        <Dialog v-model:open="showTokenDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Printer Created</DialogTitle>
                    <DialogDescription>
                        Save this API token now. It won't be shown again.
                    </DialogDescription>
                </DialogHeader>

                <div v-if="tokenData" class="space-y-4 py-4">
                    <div class="space-y-2">
                        <Label>Agent ID</Label>
                        <p class="text-sm font-mono bg-muted rounded-md p-2">
                            {{ tokenData.id }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label>API Token</Label>
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-mono bg-muted rounded-md p-2 flex-1 break-all">
                                {{ tokenData.api_token }}
                            </p>
                            <Button variant="outline" size="sm" @click="copyToken">
                                {{ copied ? 'Copied!' : 'Copy' }}
                            </Button>
                        </div>
                    </div>
                </div>

                <DialogFooter>
                    <Button @click="showTokenDialog = false">
                        Done
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
