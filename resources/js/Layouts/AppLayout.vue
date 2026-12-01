<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const isSignedIn = computed(() => page.props.auth?.user != null);

function signOut() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-background">
        <nav v-if="isSignedIn">
            <div class="mx-auto flex items-center justify-center gap-6 px-4 py-4 sm:px-6 lg:px-8">
                <Link
                    href="/"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Home
                </Link>
                <Link
                    href="/recipes"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Recipes
                </Link>
                <Link
                    href="/recipes/create"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Add Recipe
                </Link>
                <Link
                    href="/printers"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Printers
                </Link>
                <Link
                    v-if="page.props.auth?.user?.is_admin"
                    href="/users"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Users
                </Link>
                <Link
                    href="/account"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                >
                    Account
                </Link>
                <button
                    type="button"
                    class="text-[11px] font-medium uppercase tracking-[1.5px] text-muted-foreground hover:text-foreground transition-colors"
                    @click="signOut"
                >
                    Sign out
                </button>
            </div>
        </nav>

        <main>
            <slot />
        </main>
    </div>
</template>
