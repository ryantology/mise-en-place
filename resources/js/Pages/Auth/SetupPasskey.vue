<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { usePasskeyRegister } from '@laravel/passkeys/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const page = usePage();
const userName = computed(() => page.props.auth?.user?.name);
const passkeyName = ref('This device');

const { register, isLoading, error, isSupported } = usePasskeyRegister({
    onSuccess: () => router.visit('/'),
});

function createPasskey() {
    register(passkeyName.value.trim() || 'This device');
}

function signOut() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-background">
        <Head title="Set up your passkey" />

        <div class="flex justify-center px-4 py-12 sm:py-20">
            <div class="w-full max-w-sm space-y-6">
                <div class="space-y-2 text-center">
                    <h1 class="font-display text-[26px] text-foreground">
                        Welcome, {{ userName }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Create a passkey on this device. You will use it to sign in from now on.
                    </p>
                </div>

                <form class="space-y-4" @submit.prevent="createPasskey">
                    <div class="space-y-2">
                        <Label for="passkey-name">Passkey name</Label>
                        <Input
                            id="passkey-name"
                            v-model="passkeyName"
                            type="text"
                            name="name"
                            maxlength="255"
                        />
                    </div>

                    <Button type="submit" class="w-full" :disabled="isLoading || !isSupported">
                        {{ error ? 'Try again' : 'Create passkey' }}
                    </Button>

                    <p v-if="!isSupported" class="text-sm text-muted-foreground">
                        This browser does not support passkeys.
                    </p>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                </form>

                <div class="text-center">
                    <button
                        type="button"
                        class="text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                        @click="signOut"
                    >
                        Sign out
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
