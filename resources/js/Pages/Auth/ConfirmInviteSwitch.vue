<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';

const props = defineProps({
    currentUserName: String,
    currentUserEmail: String,
    inviteeName: String,
    inviteeEmail: String,
    confirmUrl: String,
});

const processing = ref(false);

function continueAsInvitee() {
    router.post(props.confirmUrl, {}, {
        onStart: () => { processing.value = true; },
        onFinish: () => { processing.value = false; },
    });
}

function stayAsCurrentUser() {
    router.visit('/');
}
</script>

<template>
    <div class="min-h-screen bg-background">
        <Head title="Switch account?" />

        <div class="flex justify-center px-4 py-12 sm:py-20">
            <div class="w-full max-w-sm space-y-6">
                <div class="space-y-2 text-center">
                    <h1 class="font-display text-[26px] text-foreground">
                        Switch account?
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        You're signed in as {{ currentUserName }} ({{ currentUserEmail }}).
                        Continue to set up {{ inviteeName }} ({{ inviteeEmail }})? This signs you out first.
                    </p>
                </div>

                <div class="space-y-3">
                    <Button type="button" class="w-full" :disabled="processing" @click="continueAsInvitee">
                        Continue as {{ inviteeName }}
                    </Button>
                    <Button type="button" variant="outline" class="w-full" :disabled="processing" @click="stayAsCurrentUser">
                        Stay signed in as {{ currentUserName }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
