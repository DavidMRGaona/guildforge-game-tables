<script setup lang="ts">
import { Check, X } from '@lucide/vue';
import { ref, watch, computed, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { FormSelect } from '@/components/form';
import { trackFilter } from '@/utils/analytics';
import { tableFilterQuery } from '../utils/tableFilterQuery';
import type {
    CampaignFilter,
    GameSystem,
    GameTableFilters,
    EventFilter,
    FilterOption,
} from '../types/gametables';

interface Props {
    gameSystems: GameSystem[];
    events?: EventFilter[];
    currentFilters: GameTableFilters;
    basePath: string;
    // Status choices without the "all" entry; the table statuses when empty
    statuses?: FilterOption[];
    // The campaigns list has neither a format nor an event filter
    showFormat?: boolean;
    showEvent?: boolean;
    // The genres the list offers (its records' active ones and the chosen one); none hides it
    genres?: FilterOption[];
    // The campaign the list is narrowed to (its page links here); it has no select, only a pill
    campaign?: CampaignFilter | null;
    // Query the page keeps across filter changes (the calendar's month)
    keepParams?: Record<string, string>;
}

const props = withDefaults(defineProps<Props>(), {
    events: () => [],
    statuses: () => [],
    genres: () => [],
    campaign: null,
    keepParams: () => ({}),
    showFormat: true,
    showEvent: true,
});

const { t } = useI18n();

const selectedSystems = ref<string[]>(props.currentFilters.systems || []);
const selectedFormat = ref<string>(props.currentFilters.format || '');
const selectedStatus = ref<string>(props.currentFilters.status || '');
const selectedEvent = ref<string>(props.currentFilters.event || '');
const selectedGenre = ref<string>(props.currentFilters.genre || '');
const selectedCampaign = ref<string>(props.currentFilters.campaign || '');

// The "all" entry of each filter is the select's placeholder, worth ''
const formatOptions: FilterOption[] = [
    { value: 'in_person', label: t('gameTables.formats.inPerson') },
    { value: 'online', label: t('gameTables.formats.online') },
    { value: 'hybrid', label: t('gameTables.formats.hybrid') },
];

const tableStatuses: FilterOption[] = [
    { value: 'scheduled', label: t('gameTables.statuses.scheduled') },
    { value: 'in_progress', label: t('gameTables.statuses.inProgress') },
    { value: 'full', label: t('gameTables.statuses.full') },
    { value: 'completed', label: t('gameTables.statuses.completed') },
    { value: 'cancelled', label: t('gameTables.statuses.cancelled') },
];

const statusOptions: FilterOption[] = props.statuses.length > 0 ? props.statuses : tableStatuses;

function applyFilters(): void {
    const params = tableFilterQuery({
        systems: selectedSystems.value,
        format: selectedFormat.value,
        status: selectedStatus.value,
        event: selectedEvent.value,
        campaign: selectedCampaign.value,
        genre: selectedGenre.value,
    });

    router.visit(props.basePath, {
        data: { ...props.keepParams, ...params },
        preserveState: true,
        preserveScroll: true,
    });
}

/**
 * Says to the usage analytics that a filter changed (core#944). Called from the handlers a person
 * triggers, never from the watcher that applies the filters: a reload or Back would count again.
 */
function reportFilter(key: string, value: string | null): void {
    trackFilter(key, value === '' ? null : value);
}

/** The system's public slug: the list and the URL use ids, which never leave the page. */
function systemSlug(systemId: string): string | null {
    return props.gameSystems.find((system) => system.id === systemId)?.slug ?? null;
}

/** A multiple choice reports the value just toggled, and `none` once the list is empty. */
function reportSystem(systemId: string): void {
    if (selectedSystems.value.length === 0) {
        reportFilter('system', null);

        return;
    }

    const slug = systemSlug(systemId);

    if (slug !== null && slug !== '') {
        reportFilter('system', slug);
    }
}

function toggleSystem(systemId: string): void {
    const index = selectedSystems.value.indexOf(systemId);
    if (index === -1) {
        selectedSystems.value = [...selectedSystems.value, systemId];
    } else {
        selectedSystems.value = selectedSystems.value.filter((id) => id !== systemId);
    }

    reportSystem(systemId);
}

function chooseFormat(value: string | number | null): void {
    selectedFormat.value = choice(value);
    reportFilter('format', selectedFormat.value);
}

function chooseStatus(value: string | number | null): void {
    selectedStatus.value = choice(value);
    reportFilter('status', selectedStatus.value);
}

function chooseEvent(value: string | number | null): void {
    selectedEvent.value = choice(value);
    // An open filter: only that it was used leaves, never the event
    reportFilter('event', selectedEvent.value === '' ? null : 'set');
}

function chooseGenre(value: string | number | null): void {
    selectedGenre.value = choice(value);
    reportFilter('genre', selectedGenre.value);
}

function isSystemSelected(systemId: string): boolean {
    return selectedSystems.value.includes(systemId);
}

function clearFilters(): void {
    // Each filter that was set is reported as cleared (the campaign deep link is not a filter)
    if (selectedSystems.value.length > 0) {
        reportFilter('system', null);
    }
    if (selectedFormat.value !== '') {
        reportFilter('format', null);
    }
    if (selectedStatus.value !== '') {
        reportFilter('status', null);
    }
    if (selectedEvent.value !== '') {
        reportFilter('event', null);
    }
    if (selectedGenre.value !== '') {
        reportFilter('genre', null);
    }

    selectedSystems.value = [];
    selectedFormat.value = '';
    selectedStatus.value = '';
    selectedEvent.value = '';
    selectedGenre.value = '';
    selectedCampaign.value = '';
    applyFilters();
}

function removeSystemFilter(systemId: string): void {
    selectedSystems.value = selectedSystems.value.filter((id) => id !== systemId);
    reportSystem(systemId);
}

function removeFormatFilter(): void {
    selectedFormat.value = '';
    reportFilter('format', null);
}

function removeStatusFilter(): void {
    selectedStatus.value = '';
    reportFilter('status', null);
}

function removeEventFilter(): void {
    selectedEvent.value = '';
    reportFilter('event', null);
}

function removeGenreFilter(): void {
    selectedGenre.value = '';
    reportFilter('genre', null);
}

function removeCampaignFilter(): void {
    selectedCampaign.value = '';
}

const hasFilters = computed(
    () =>
        selectedSystems.value.length > 0 ||
        selectedFormat.value !== '' ||
        selectedStatus.value !== '' ||
        selectedEvent.value !== '' ||
        selectedGenre.value !== '' ||
        selectedCampaign.value !== ''
);

const activeFilterPills = computed(() => {
    const pills: Array<{ key: string; label: string; remove: () => void }> = [];

    if (selectedCampaign.value && props.campaign?.id === selectedCampaign.value) {
        pills.push({
            key: 'campaign',
            label: `${t('gameTables.filters.campaign')}: ${props.campaign.title}`,
            remove: removeCampaignFilter,
        });
    }

    for (const systemId of selectedSystems.value) {
        const system = props.gameSystems.find((s) => s.id === systemId);
        if (system) {
            pills.push({
                key: `system-${systemId}`,
                label: system.name,
                remove: () => removeSystemFilter(systemId),
            });
        }
    }

    if (selectedFormat.value) {
        const format = formatOptions.find((o) => o.value === selectedFormat.value);
        if (format) {
            pills.push({
                key: 'format',
                label: format.label,
                remove: removeFormatFilter,
            });
        }
    }

    if (selectedStatus.value) {
        const status = statusOptions.find((o) => o.value === selectedStatus.value);
        if (status) {
            pills.push({
                key: 'status',
                label: status.label,
                remove: removeStatusFilter,
            });
        }
    }

    if (selectedEvent.value) {
        const event = props.events.find((e) => e.id === selectedEvent.value);
        if (event) {
            pills.push({
                key: 'event',
                label: event.title,
                remove: removeEventFilter,
            });
        }
    }

    if (selectedGenre.value) {
        const genre = props.genres.find((g) => g.value === selectedGenre.value);
        if (genre) {
            pills.push({
                key: 'genre',
                label: genre.label,
                remove: removeGenreFilter,
            });
        }
    }

    return pills;
});

const hasEvents = computed(() => props.events.length > 0);
const hasGenres = computed(() => props.genres.length > 0);

// Four selects fit a row on wide screens; fewer keep three columns, as before
const selectGridClass = computed(() => {
    const selects =
        1 + Number(props.showFormat) + Number(props.showEvent) + Number(hasGenres.value);

    return selects > 3 ? 'lg:grid-cols-4' : 'lg:grid-cols-3';
});
const eventOptions = computed<FilterOption[]>(() =>
    props.events.map((event) => ({ value: event.id, label: event.title }))
);

/** The value a select hands back, '' for its "all" entry. */
function choice(value: string | number | null): string {
    return value === null ? '' : String(value);
}

// True while local state is being realigned with the server's answer, so the
// watcher below does not navigate again and loop.
let syncingFromServer = false;

watch(
    () => props.currentFilters,
    (filters) => {
        syncingFromServer = true;
        selectedSystems.value = [...(filters.systems ?? [])];
        selectedFormat.value = filters.format ?? '';
        selectedStatus.value = filters.status ?? '';
        selectedEvent.value = filters.event ?? '';
        selectedGenre.value = filters.genre ?? '';
        selectedCampaign.value = filters.campaign ?? '';
        void nextTick(() => {
            syncingFromServer = false;
        });
    },
    { deep: true }
);

watch(
    [
        selectedSystems,
        selectedFormat,
        selectedStatus,
        selectedEvent,
        selectedGenre,
        selectedCampaign,
    ],
    () => {
        if (syncingFromServer) {
            return;
        }

        applyFilters();
    }
);
</script>

<template>
    <div class="rounded-lg border border-default bg-surface p-4 shadow-sm">
        <!-- Game system chips (full width row) -->
        <div
            v-if="gameSystems.length > 0"
            role="group"
            :aria-label="t('gameTables.filters.gameSystem')"
            class="mb-4"
        >
            <span class="mb-2 block text-sm font-medium text-base-secondary">
                {{ t('gameTables.filters.gameSystem') }}
            </span>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="system in gameSystems"
                    :key="system.id"
                    type="button"
                    :aria-pressed="isSystemSelected(system.id)"
                    :class="[
                        'inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium transition-colors',
                        isSystemSelected(system.id)
                            ? 'bg-primary text-white ring-2 ring-primary-600 ring-offset-1 ring-offset-surface'
                            : 'bg-base-secondary/10 text-base-secondary hover:bg-base-secondary/20',
                    ]"
                    @click="toggleSystem(system.id)"
                >
                    <Check
                        v-if="isSystemSelected(system.id)"
                        class="h-3.5 w-3.5"
                        :stroke-width="3"
                        aria-hidden="true"
                    />
                    {{ system.name }}
                </button>
            </div>
        </div>

        <!-- Dropdown filters row -->
        <div :class="['grid grid-cols-1 gap-4 sm:grid-cols-2', selectGridClass]">
            <!-- Format Filter -->
            <div v-if="showFormat">
                <label
                    for="format-filter"
                    class="mb-1.5 block text-sm font-medium text-base-secondary"
                >
                    {{ t('gameTables.filters.format') }}
                </label>
                <FormSelect
                    id="format-filter"
                    :model-value="selectedFormat"
                    :options="formatOptions"
                    :placeholder="t('gameTables.filters.allFormats')"
                    @update:model-value="chooseFormat($event)"
                />
            </div>

            <!-- Status Filter -->
            <div>
                <label
                    for="status-filter"
                    class="mb-1.5 block text-sm font-medium text-base-secondary"
                >
                    {{ t('gameTables.filters.status') }}
                </label>
                <FormSelect
                    id="status-filter"
                    :model-value="selectedStatus"
                    :options="statusOptions"
                    :placeholder="t('gameTables.filters.allStatuses')"
                    @update:model-value="chooseStatus($event)"
                />
            </div>

            <!-- Event Filter (always visible where events apply) -->
            <div v-if="showEvent">
                <label
                    for="event-filter"
                    class="mb-1.5 block text-sm font-medium text-base-secondary"
                >
                    {{ t('gameTables.filters.event') }}
                </label>
                <FormSelect
                    id="event-filter"
                    :model-value="selectedEvent"
                    :options="eventOptions"
                    :placeholder="
                        hasEvents
                            ? t('gameTables.filters.allEvents')
                            : t('gameTables.filters.noEvents')
                    "
                    :disabled="!hasEvents"
                    @update:model-value="chooseEvent($event)"
                />
            </div>

            <!-- Genre Filter (only when the list has genres to offer) -->
            <div v-if="hasGenres">
                <label
                    for="genre-filter"
                    class="mb-1.5 block text-sm font-medium text-base-secondary"
                >
                    {{ t('gameTables.filters.genre') }}
                </label>
                <FormSelect
                    id="genre-filter"
                    :model-value="selectedGenre"
                    :options="genres"
                    :placeholder="t('gameTables.filters.allGenres')"
                    @update:model-value="chooseGenre($event)"
                />
            </div>
        </div>

        <!-- Active filter pills -->
        <div v-if="hasFilters" class="mt-4 flex flex-wrap items-center gap-2">
            <span
                v-for="pill in activeFilterPills"
                :key="pill.key"
                class="inline-flex items-center gap-1 rounded-full bg-primary-light px-2.5 py-1 text-xs font-medium text-base-primary"
            >
                {{ pill.label }}
                <button
                    type="button"
                    :aria-label="`${t('gameTables.filters.removeFilter')}: ${pill.label}`"
                    class="ml-0.5 inline-flex h-4 w-4 items-center justify-center rounded-full transition-colors hover:bg-primary-500/20"
                    @click.prevent="pill.remove()"
                >
                    <X class="h-3 w-3" aria-hidden="true" />
                </button>
            </span>

            <button
                type="button"
                class="text-xs font-medium text-base-secondary transition-colors hover:underline"
                @click="clearFilters"
            >
                {{ t('gameTables.filters.clearAll') }}
            </button>
        </div>
    </div>
</template>
