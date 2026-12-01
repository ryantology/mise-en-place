<script setup>
import { Head, router } from '@inertiajs/vue3';
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineProps({
    passkeys: { type: Array, required: true },
});

const passkeyName = ref('');
const removeError = ref(null);

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => {
        passkeyName.value = '';
        router.reload({ only: ['passkeys'] });
    },
});

function addPasskey() {
    register(passkeyName.value.trim() || 'New passkey');
}

function removePasskey(passkey) {
    if (!confirm(`Remove the passkey "${passkey.name}"?`)) return;
    removeError.value = null;
    router.delete(`/user/passkeys/${passkey.id}`, {
        preserveScroll: true,
        onError: (errors) => {
            removeError.value = errors.passkey ?? 'Could not remove this passkey.';
        },
    });
}

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString() : null;
}
</script>

<template>
    <AppLayout>
        <Head title="Account" />

        <div class="mx-auto max-w-2xl px-4 py-8 sm:px-6 lg:px-8">
            <h1 class="font-display text-[26px] text-foreground mb-6">Account</h1>

            <Card>
                <CardHeader>
                    <CardTitle>Passkeys</CardTitle>
                </CardHeader>
                <CardContent class="space-y-6">
                    <p v-if="removeError" class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                        {{ removeError }}
                    </p>

                    <ul class="divide-y">
                        <li
                            v-for="passkey in passkeys"
                            :key="passkey.id"
                            class="flex items-center justify-between gap-4 py-3"
                        >
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-foreground">{{ passkey.name }}</p>
                                <p class="text-xs text-muted-foreground">
                                    Added {{ formatDate(passkey.created_at) }}
                                    <template v-if="passkey.last_used_at">
                                        , last used {{ formatDate(passkey.last_used_at) }}
                                    </template>
                                    <template v-else>, never used</template>
                                </p>
                            </div>
                            <Button variant="outline" size="sm" @click="removePasskey(passkey)">
                                Remove
                            </Button>
                        </li>
                    </ul>

                    <form class="space-y-3" @submit.prevent="addPasskey">
                        <div class="space-y-2">
                            <Label for="passkey-name">Add a passkey</Label>
                            <Input
                                id="passkey-name"
                                v-model="passkeyName"
                                type="text"
                                name="name"
                                maxlength="255"
                                placeholder="Name, for example Phone"
                            />
                        </div>
                        <Button type="submit" :disabled="isLoading || !isSupported">
                            Add passkey
                        </Button>
                        <p v-if="!isSupported" class="text-sm text-muted-foreground">
                            This browser does not support passkeys.
                        </p>
                        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
                    </form>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
