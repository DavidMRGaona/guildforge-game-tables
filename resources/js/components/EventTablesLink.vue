<script setup lang="ts">
import { ChevronRight, Dice5 } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { buttonClasses } from '@/utils/buttonClasses';

interface Props {
    event: {
        id: string;
        slug: string;
        [key: string]: unknown;
    };
    gameTableCount?: number | null;
}

const props = defineProps<Props>();
const { t } = useI18n();

// A secondary action beside the event, as wide as the column like the core's own (core#893)
const linkClasses = buttonClasses({ variant: 'outline', size: 'sm', block: true });
</script>

<template>
    <Link
        v-if="gameTableCount && gameTableCount > 0"
        :href="`/mesas?event=${props.event.slug}`"
        :class="linkClasses"
    >
        <!-- Dice icon (SVG) -->
        <Dice5 class="h-4 w-4" aria-hidden="true" />
        <span>{{ t('gameTables.viewEventTablesCount', { count: gameTableCount }) }}</span>
        <!-- Right arrow -->
        <ChevronRight class="h-4 w-4" aria-hidden="true" />
    </Link>
</template>
