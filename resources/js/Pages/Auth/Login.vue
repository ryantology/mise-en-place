<script setup>
import { Head, router } from '@inertiajs/vue3';
import { usePasskeyVerify } from '@laravel/passkeys/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const { verify, isLoading, error, isSupported } = usePasskeyVerify({
    autofill: true,
    onSuccess: (response) => router.visit(response.redirect),
});
</script>

<template>
    <div class="min-h-screen bg-background">
        <Head title="Sign in" />

        <div class="flex justify-center px-4 py-12 sm:py-20">
            <div class="w-full max-w-sm space-y-6">
                <h1 class="text-center font-display text-[26px] text-foreground">
                    Mise En Place
                </h1>

                <form class="space-y-4" @submit.prevent="verify">
                    <div class="space-y-2">
                        <Label for="email">Email</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autocomplete="email webauthn"
                        />
                    </div>

                    <Button type="submit" class="w-full" :disabled="isLoading">
                        Sign in with passkey
                    </Button>

                    <p v-if="!isSupported" class="text-sm text-muted-foreground">
                        This browser does not support passkeys.
                    </p>
                    <p v-if="error" class="text-sm text-destructive">
                        {{ error }}
                    </p>
                </form>
            </div>
        </div>
    </div>
</template>
