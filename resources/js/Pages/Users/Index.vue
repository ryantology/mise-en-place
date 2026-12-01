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

defineProps({
    users: { type: Array, required: true },
});

const page = usePage();
const currentUserId = computed(() => page.props.auth?.user?.id);
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

// Invite dialog
const showInviteDialog = ref(false);
const inviteForm = useForm({
    name: '',
    email: '',
});

function inviteUser() {
    inviteForm.post('/users', {
        onSuccess: () => {
            inviteForm.reset();
            showInviteDialog.value = false;
        },
    });
}

// Resend invite dialog
const showResendDialog = ref(false);
const resendingUser = ref(null);
const resendForm = useForm({
    revoke_existing: false,
});

function openResendDialog(user) {
    resendingUser.value = user;
    resendForm.reset();
    showResendDialog.value = true;
}

function resendInvite() {
    resendForm.post(`/users/${resendingUser.value.id}/invite`, {
        onSuccess: () => {
            showResendDialog.value = false;
            resendingUser.value = null;
        },
    });
}

function removeUser(user) {
    if (!confirm(`Remove ${user.name}? They will lose access immediately.`)) return;
    router.delete(`/users/${user.id}`);
}
</script>

<template>
    <AppLayout>
        <Head title="Users" />

        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
            <div v-if="flashSuccess" class="mb-4 rounded-md border border-green-200 bg-green-50 p-3">
                <p class="text-sm text-green-800">{{ flashSuccess }}</p>
            </div>

            <div v-if="flashError" class="mb-4 rounded-md border border-red-200 bg-red-50 p-3">
                <p class="text-sm text-red-800">{{ flashError }}</p>
            </div>

            <div class="flex items-center justify-between mb-6">
                <h1 class="font-display text-2xl">Users</h1>
                <Button @click="showInviteDialog = true">Invite Person</Button>
            </div>

            <div class="grid gap-4">
                <Card v-for="user in users" :key="user.id">
                    <CardHeader>
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <CardTitle class="text-base">{{ user.name }}</CardTitle>
                                <span
                                    v-if="user.is_admin"
                                    class="text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-full px-2 py-0.5"
                                >
                                    Admin
                                </span>
                                <span
                                    v-if="user.has_pending_invite"
                                    class="text-xs font-medium text-yellow-700 bg-yellow-50 border border-yellow-200 rounded-full px-2 py-0.5"
                                >
                                    Invite pending
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button variant="outline" size="sm" @click="openResendDialog(user)">
                                    Send invite
                                </Button>
                                <Button
                                    v-if="user.id !== currentUserId"
                                    variant="destructive"
                                    size="sm"
                                    @click="removeUser(user)"
                                >
                                    Remove
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <p class="text-sm text-muted-foreground">{{ user.email }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ user.passkey_count }} {{ user.passkey_count === 1 ? 'passkey' : 'passkeys' }}
                        </p>
                    </CardContent>
                </Card>
            </div>
        </div>

        <Dialog v-model:open="showInviteDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Invite Person</DialogTitle>
                    <DialogDescription>
                        They will get an email with a link to set up a passkey. The link works once and expires in 24 hours.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="inviteUser">
                    <div class="space-y-2">
                        <Label for="invite-name">Name</Label>
                        <Input id="invite-name" v-model="inviteForm.name" required />
                        <p v-if="inviteForm.errors.name" class="text-sm text-destructive">{{ inviteForm.errors.name }}</p>
                    </div>
                    <div class="space-y-2">
                        <Label for="invite-email">Email</Label>
                        <Input id="invite-email" v-model="inviteForm.email" type="email" required />
                        <p v-if="inviteForm.errors.email" class="text-sm text-destructive">{{ inviteForm.errors.email }}</p>
                    </div>
                    <DialogFooter>
                        <Button type="submit" :disabled="inviteForm.processing">Send invite</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="showResendDialog">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Send invite</DialogTitle>
                    <DialogDescription>
                        Email {{ resendingUser?.name }} a new invite link. Earlier unused links stop working.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="resendInvite">
                    <label class="flex items-start gap-2 text-sm">
                        <input v-model="resendForm.revoke_existing" type="checkbox" class="mt-1" />
                        <span>
                            Revoke existing passkeys and sign them out everywhere.
                            Use this if a device was lost or stolen.
                        </span>
                    </label>
                    <DialogFooter>
                        <Button type="submit" :disabled="resendForm.processing">Send invite</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
