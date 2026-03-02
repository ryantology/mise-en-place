<script setup>
import { ref, onMounted, watch } from 'vue';
import QRCode from 'qrcode';

const props = defineProps({
    recipe: {
        type: Object,
        required: true,
    },
    section: {
        type: String,
        default: 'all',
    },
    lineWidth: {
        type: Number,
        default: 42,
    },
});

function separator(char = '-') {
    return char.repeat(props.lineWidth);
}

function wrapText(text, indent = 0) {
    const maxWidth = props.lineWidth - indent;
    const words = text.split(' ');
    const lines = [];
    let current = '';

    for (const word of words) {
        if (current && (current + ' ' + word).length > maxWidth) {
            lines.push(' '.repeat(indent) + current);
            current = word;
        } else {
            current = current ? current + ' ' + word : word;
        }
    }
    if (current) {
        lines.push(' '.repeat(indent) + current);
    }
    return lines;
}

const qrDataUrl = ref('');

async function generateQr() {
    if (props.recipe.source_url) {
        qrDataUrl.value = await QRCode.toDataURL(props.recipe.source_url, {
            width: 120,
            margin: 1,
            color: { dark: '#000000', light: '#ffffff' },
        });
    }
}

onMounted(generateQr);
watch(() => props.recipe.source_url, generateQr);

const sectionLabels = {
    produce: 'PRODUCE',
    meat_seafood: 'MEAT & SEAFOOD',
    dairy: 'DAIRY',
    pantry: 'PANTRY',
    spices: 'SPICES',
    other: 'OTHER',
};
</script>

<template>
    <div
        class="receipt-preview bg-white border border-gray-300 shadow-md rounded-sm py-4 px-3 font-mono text-xs leading-relaxed mx-auto overflow-hidden"
        :style="{ width: (props.lineWidth + 4) + 'ch' }"
    >
        <!-- Shopping List Receipt -->
        <template v-if="section === 'all' || section === 'shopping_list'">
            <div class="text-center font-bold text-sm mb-1">{{ recipe.title }}</div>
            <div class="text-center text-[10px] text-gray-500 mb-2" v-if="recipe.source_url">
                {{ recipe.source_url.replace(/^https?:\/\//, '').substring(0, props.lineWidth) }}
            </div>
            <div>{{ separator('=') }}</div>
            <div class="text-center font-bold my-1">SHOPPING LIST</div>
            <div>{{ separator('=') }}</div>

            <template v-if="recipe.shopping_list">
                <div
                    v-for="(items, section) in recipe.shopping_list"
                    :key="section"
                >
                    <template v-if="items && items.length > 0">
                        <div class="mt-2 mb-1">{{ separator('-') }}</div>
                        <div class="font-bold">{{ sectionLabels[section] || section.toUpperCase() }}</div>
                        <div class="mt-1" v-for="(item, i) in items" :key="i">
                            {{ item.quantity }}  {{ item.item }}
                        </div>
                    </template>
                </div>
            </template>

            <div class="mt-3">{{ separator('=') }}</div>

            <div v-if="qrDataUrl" class="text-center my-2">
                <div class="text-gray-500 mb-1">Scan for full recipe</div>
                <img :src="qrDataUrl" alt="Recipe QR code" class="w-[120px] h-[120px] mx-auto" />
            </div>

            <!-- Auto-cut indicator -->
            <div v-if="section === 'all'" class="my-4 border-t-2 border-dashed border-gray-300 relative">
                <span class="absolute -top-2.5 left-1/2 -translate-x-1/2 bg-gray-100 px-2 text-[9px] text-gray-400 uppercase tracking-wider">cut</span>
            </div>
        </template>

        <!-- Mise En Place Receipt -->
        <template v-if="section === 'all' || section === 'mise_en_place'">
            <div class="text-center font-bold text-sm mb-1">{{ recipe.title }}</div>
            <div>{{ separator('=') }}</div>
            <div class="text-center font-bold my-1">MISE EN PLACE</div>
            <div>{{ separator('=') }}</div>

            <template v-if="recipe.mise_en_place">
                <div
                    v-for="group in recipe.mise_en_place"
                    :key="group.step"
                    class="mt-2"
                >
                    <div>{{ separator('-') }}</div>
                    <div class="font-bold">STEP {{ group.step }}<template v-if="group.label"> - {{ group.label }}</template></div>
                    <div class="mt-1" v-for="(item, i) in (group.dry || [])" :key="'d' + i">
                        {{ item.quantity }}  {{ item.ingredient }}<template v-if="item.prep"> ({{ item.prep }})</template>
                    </div>
                    <template v-if="group.dry?.length > 0 && group.wet?.length > 0">
                        <div class="text-gray-400">  ...</div>
                    </template>
                    <div v-for="(item, i) in (group.wet || [])" :key="'w' + i">
                        {{ item.quantity }}  {{ item.ingredient }}<template v-if="item.prep"> ({{ item.prep }})</template>
                    </div>
                </div>
            </template>

            <div class="mt-3">{{ separator('=') }}</div>

            <div v-if="qrDataUrl" class="text-center my-2">
                <div class="text-gray-500 mb-1">Scan for full recipe</div>
                <img :src="qrDataUrl" alt="Recipe QR code" class="w-[120px] h-[120px] mx-auto" />
            </div>

            <div v-if="section === 'all'" class="my-4 border-t-2 border-dashed border-gray-300 relative">
                <span class="absolute -top-2.5 left-1/2 -translate-x-1/2 bg-gray-100 px-2 text-[9px] text-gray-400 uppercase tracking-wider">cut</span>
            </div>
        </template>

        <!-- Cooking Steps Receipt -->
        <template v-if="section === 'all' || section === 'cooking_steps'">
            <div class="text-center font-bold text-sm mb-1">{{ recipe.title }}</div>
            <div>{{ separator('=') }}</div>
            <div class="text-center font-bold my-1">COOKING STEPS</div>
            <div>{{ separator('=') }}</div>

            <template v-if="recipe.cooking_steps">
                <div
                    v-for="step in recipe.cooking_steps"
                    :key="step.step"
                    class="mt-2"
                >
                    <div class="font-bold">{{ step.step }}.</div>
                    <div
                        v-for="(line, i) in wrapText(step.instruction, 3)"
                        :key="i"
                    >{{ line }}</div>
                </div>
            </template>

            <div class="mt-3">{{ separator('=') }}</div>

            <div v-if="qrDataUrl" class="text-center my-2">
                <div class="text-gray-500 mb-1">Scan for full recipe</div>
                <img :src="qrDataUrl" alt="Recipe QR code" class="w-[120px] h-[120px] mx-auto" />
            </div>
        </template>
    </div>
</template>

<style scoped>
.receipt-preview {
    background: repeating-linear-gradient(
        transparent,
        transparent 18px,
        rgba(0, 0, 0, 0.015) 18px,
        rgba(0, 0, 0, 0.015) 19px
    );
}
</style>
