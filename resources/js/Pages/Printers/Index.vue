<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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

// Add Printer dialog
const showAddDialog = ref(false);
const form = useForm({
    name: '',
    ip_address: '',
    port: 9100,
    paper_width: 80,
    condensed: false,
});

function createPrinter() {
    form.post('/printers', {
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
    ip_address: '',
    port: 9100,
    paper_width: 80,
    condensed: false,
});

function openEditDialog(printer) {
    editingPrinter.value = printer;
    editForm.name = printer.name;
    editForm.ip_address = printer.ip_address;
    editForm.port = printer.port;
    editForm.paper_width = printer.paper_width;
    editForm.condensed = printer.condensed;
    showEditDialog.value = true;
}

function updatePrinter() {
    editForm.put(`/printers/${editingPrinter.value.id}`, {
        onSuccess: () => {
            editForm.reset();
            showEditDialog.value = false;
            editingPrinter.value = null;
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
                        {{ printer.ip_address }}:{{ printer.port }}
                        <span class="ml-2">{{ printer.paper_width }}mm paper</span>
                        <span v-if="printer.condensed" class="ml-2">Condensed</span>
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
                        Connect to a thermal printer on your local network.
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
                            <Label for="printer-ip">IP Address</Label>
                            <Input
                                id="printer-ip"
                                v-model="form.ip_address"
                                placeholder="e.g. 192.168.1.50"
                                :class="{ 'border-red-500': form.errors.ip_address }"
                            />
                            <p v-if="form.errors.ip_address" class="text-sm text-red-600">
                                {{ form.errors.ip_address }}
                            </p>
                        </div>

                        <div class="grid grid-cols-3 gap-4">
                            <div class="space-y-2">
                                <Label for="printer-port">Port</Label>
                                <Input
                                    id="printer-port"
                                    v-model.number="form.port"
                                    type="number"
                                    :class="{ 'border-red-500': form.errors.port }"
                                />
                                <p v-if="form.errors.port" class="text-sm text-red-600">
                                    {{ form.errors.port }}
                                </p>
                            </div>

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
                            <Label for="edit-printer-ip">IP Address</Label>
                            <Input
                                id="edit-printer-ip"
                                v-model="editForm.ip_address"
                                placeholder="e.g. 192.168.1.50"
                                :class="{ 'border-red-500': editForm.errors.ip_address }"
                            />
                            <p v-if="editForm.errors.ip_address" class="text-sm text-red-600">
                                {{ editForm.errors.ip_address }}
                            </p>
                        </div>

                        <div class="grid grid-cols-3 gap-4">
                            <div class="space-y-2">
                                <Label for="edit-printer-port">Port</Label>
                                <Input
                                    id="edit-printer-port"
                                    v-model.number="editForm.port"
                                    type="number"
                                    :class="{ 'border-red-500': editForm.errors.port }"
                                />
                                <p v-if="editForm.errors.port" class="text-sm text-red-600">
                                    {{ editForm.errors.port }}
                                </p>
                            </div>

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
