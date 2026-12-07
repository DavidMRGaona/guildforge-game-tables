<script setup lang="ts">
import { User } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { ShownGameMaster } from '../types/gametables';

interface Props {
    /** The directors in the order the table or campaign lists them */
    gameMasters: readonly ShownGameMaster[];
}

interface GameMasterGroup {
    heading: string;
    names: Array<{ id: string; name: string; isReserved: boolean }>;
}

const props = defineProps<Props>();

const { t } = useI18n();

const MAIN_HEADING = 'gameTables.gameMasterHeading';
const CO_HEADING = 'gameTables.coGameMasterHeading';

/**
 * The directors grouped under the title they are shown with, so a name never carries it in
 * brackets: «Narradora» over «Ana G.». The main directors come first, then the co-directors;
 * each title gets one heading, in the order it first appears. `customTitle` already holds the
 * title the server chose (their own, else the game system's for a main director); without one
 * a director goes under the default heading of their role, which turns plural for several,
 * while a title of their own is kept as written.
 */
const groups = computed((): GameMasterGroup[] => {
    const defaults = { main: t(MAIN_HEADING, 1), co: t(CO_HEADING, 1) };
    const ordered = [
        ...props.gameMasters.filter((gm) => gm.isMain),
        ...props.gameMasters.filter((gm) => !gm.isMain),
    ];
    const byTitle = new Map<string, GameMasterGroup['names']>();

    for (const gm of ordered) {
        const title = gm.customTitle?.trim() || (gm.isMain ? defaults.main : defaults.co);
        const isReserved = !gm.isNamePublic;
        const names = byTitle.get(title) ?? [];

        names.push({
            id: gm.id,
            name: isReserved ? t('gameTables.reservedName') : gm.displayName,
            isReserved,
        });
        byTitle.set(title, names);
    }

    return [...byTitle].map(([title, names]) => ({
        heading:
            title === defaults.main
                ? t(MAIN_HEADING, names.length)
                : title === defaults.co
                  ? t(CO_HEADING, names.length)
                  : title,
        names,
    }));
});
</script>

<template>
    <div v-for="group in groups" :key="group.heading" data-testid="game-master-group">
        <h3 class="mb-1 text-sm font-semibold text-base-primary">
            {{ group.heading }}
        </h3>
        <ul class="space-y-1 text-base-secondary">
            <li v-for="gm in group.names" :key="gm.id" class="flex items-center">
                <User class="mr-2 h-5 w-5 shrink-0 text-primary" aria-hidden="true" />
                <span :class="{ italic: gm.isReserved }">{{ gm.name }}</span>
            </li>
        </ul>
    </div>
</template>
