<script setup lang="ts">
import HelpLink from '@/components/knowledge/HelpLink.vue';
import { Calendar, ChevronLeft, Clipboard, Clock, MapPin, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import type { GameTable, SubjectSurveyLinks } from '../../types/gametables';
import type { CampaignSessionInfo } from '../../types/registration';
import BaseButton from '@/components/ui/BaseButton.vue';
import AddToCalendarMenu from '@/components/calendar/AddToCalendarMenu.vue';
import type { AddToCalendarLinks } from '@/types/models';
import CapacityBar from '../../components/CapacityBar.vue';
import SurveyLinks from '../../components/SurveyLinks.vue';
import FormatBadge from '../../components/FormatBadge.vue';
import GameMasterGroups from '../../components/GameMasterGroups.vue';
import GenreBadge from '../../components/GenreBadge.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import ContentWarningBadge from '../../components/ContentWarningBadge.vue';
import SafetyToolBadge from '../../components/SafetyToolBadge.vue';
import ModuleSlot from '@/components/layout/ModuleSlot.vue';
import ParticipantInformation from '@/components/records/ParticipantInformation.vue';
import type { LinkedTextLines } from '@/types/linkedText';
import { buildHeroImageUrl } from '@/utils/cloudinary';
import { VENUE_TIMEZONE } from '@/utils/datetime';

interface Props {
    table: GameTable;
    /** Visible name of the site's association member role, named by the early access line */
    associationRole?: string;
    /** Set on a campaign session: whether the campaign is closed to people outside its roster */
    campaignSession?: CampaignSessionInfo | null;
    /** A director of a table that delegates its registrations: offers «Gestionar inscritos» */
    canManageRegistrations?: boolean;
    /** Its surveys for this person, when a surveys module offers any */
    surveyLinks?: SubjectSurveyLinks | null;
    /** «Añadir al calendario» links from the core; null when the public calendar does not show the table */
    calendarLinks?: AddToCalendarLinks | null;
    /** «Información para los inscritos» (its campaign's for a session): registered people and organizers only, [] otherwise */
    participantInformation?: LinkedTextLines;
    // Played online and nothing written: said only to whoever would read it
    participantInformationMissing?: boolean;
    /** Where its author or a director changes it; null for anybody else */
    participantInformationEditUrl?: string | null;
}

const props = defineProps<Props>();

const { t, locale } = useI18n();

const informationLines = computed<LinkedTextLines>(() =>
    props.participantInformationMissing
        ? [[{ text: t('gameTables.participantInformation.none'), href: null }]]
        : (props.participantInformation ?? [])
);

// A closed campaign admits its roster only, whatever the table's own registration type says
const registrationTypeText = computed(() =>
    props.campaignSession?.closed === true
        ? t('gameTables.campaignSession.rosterOnly')
        : props.table.registrationTypeLabel
);

const formattedDate = computed(() => {
    const date = new Date(props.table.startsAt);
    return date.toLocaleDateString(locale.value, {
        timeZone: VENUE_TIMEZONE,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

const formattedTime = computed(() => {
    const date = new Date(props.table.startsAt);
    return date.toLocaleTimeString(locale.value, {
        timeZone: VENUE_TIMEZONE,
        hour: '2-digit',
        minute: '2-digit',
    });
});

// Adding a table that is already over to a personal calendar is of no use
const calendarLinks = computed(() => {
    if (!props.calendarLinks) return null;
    const endsAt = new Date(props.table.startsAt).getTime() + props.table.durationMinutes * 60_000;
    return endsAt > Date.now() ? props.calendarLinks : null;
});

const durationHours = computed(() => {
    return Math.floor(props.table.durationMinutes / 60);
});

const durationMinutesRemainder = computed(() => {
    return props.table.durationMinutes % 60;
});

const formattedDuration = computed(() => {
    const hours = durationHours.value;
    const minutes = durationMinutesRemainder.value;

    if (hours > 0 && minutes > 0) {
        return t('gameTables.durationHoursMinutes', { hours, minutes });
    } else if (hours > 0) {
        return t('gameTables.durationHours', { hours });
    } else {
        return t('gameTables.durationMinutes', { minutes });
    }
});

const formatRegistrationDate = (dateString: string | null): string => {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString(locale.value, {
        timeZone: VENUE_TIMEZONE,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const hasCustomWarnings = computed(() => {
    return props.table.customWarnings && props.table.customWarnings.length > 0;
});

const hasSafetySection = computed(() => {
    return (
        props.table.safetyTools.length > 0 ||
        (props.table.contentWarnings && props.table.contentWarnings.length > 0) ||
        hasCustomWarnings.value
    );
});

const hasRegistrationInfo = computed(() => {
    return (
        props.table.registrationOpensAt ||
        props.table.effectiveRegistrationClosesAt ||
        props.table.membersEarlyAccessDays > 0
    );
});

const imageUrl = computed(() => buildHeroImageUrl(props.table.imagePublicId));
</script>

<template>
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        <!-- Back link -->
        <div class="mb-6">
            <Link
                href="/mesas"
                class="inline-flex items-center text-sm text-base-secondary hover:underline focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 focus:ring-offset-surface"
            >
                <ChevronLeft class="mr-1 h-4 w-4" aria-hidden="true" />
                {{ t('common.back') }}
            </Link>
        </div>

        <article class="overflow-hidden rounded-lg bg-surface shadow">
            <!-- Game Table Image -->
            <div v-if="imageUrl" class="relative">
                <img :src="imageUrl" :alt="table.title" class="h-64 w-full object-cover sm:h-80" />
            </div>

            <div class="p-6 sm:p-8">
                <!-- Section 1: Header -->
                <div class="mb-6">
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <StatusBadge
                            :status="table.status"
                            :label="table.statusLabel"
                            :color="table.statusColor"
                            size="md"
                        />
                        <FormatBadge
                            :format="table.tableFormat"
                            :label="table.tableFormatLabel"
                            :color="table.tableFormatColor"
                            size="md"
                        />
                        <span
                            class="rounded-full bg-muted px-3 py-1 text-sm font-medium text-base-secondary"
                        >
                            {{ table.tableTypeLabel }}
                        </span>
                    </div>

                    <h1 class="mb-4 text-3xl font-bold text-base-primary sm:text-4xl">
                        {{ table.title }}
                        <HelpLink guide="game-tables.sign-up" class="ml-1 align-middle" />
                    </h1>

                    <p class="text-xl font-medium text-primary">
                        {{ table.gameSystemName }}
                    </p>

                    <div
                        v-if="canManageRegistrations || surveyLinks"
                        class="mt-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap"
                    >
                        <Link
                            v-if="canManageRegistrations"
                            :href="`/mesas/mis-mesas/${table.slug}/inscritos`"
                            class="inline-flex min-h-[44px] items-center justify-center rounded-md border border-default px-4 py-2 text-sm font-medium text-base-primary transition-colors hover:bg-muted focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 focus:ring-offset-surface"
                        >
                            {{ t('gameTables.myTables.manageRegistrations') }}
                        </Link>
                        <SurveyLinks
                            v-if="surveyLinks"
                            :links="surveyLinks"
                            :manage-label="
                                table.campaignId
                                    ? t('gameTables.surveys.manageSession')
                                    : t('gameTables.surveys.manage')
                            "
                        />
                    </div>
                </div>

                <!-- Section 2: Key Information -->
                <div class="mb-6 rounded-lg bg-muted p-4">
                    <h2 class="sr-only">{{ t('gameTables.details.gameSystem') }}</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <!-- Date and Time -->
                        <div>
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.dateAndTime') }}
                            </h3>
                            <div class="flex items-center text-base-secondary">
                                <Calendar class="mr-2 h-5 w-5 text-primary" aria-hidden="true" />
                                <div>
                                    <p>{{ formattedDate }}</p>
                                    <p class="text-sm">{{ formattedTime }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Duration -->
                        <div>
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.duration') }}
                            </h3>
                            <div class="flex items-center text-base-secondary">
                                <Clock class="mr-2 h-5 w-5 text-primary" aria-hidden="true" />
                                <span>{{ formattedDuration }}</span>
                            </div>
                        </div>

                        <!-- Location -->
                        <div>
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.location') }}
                            </h3>
                            <div class="flex items-center text-base-secondary">
                                <MapPin class="mr-2 h-5 w-5 text-primary" aria-hidden="true" />
                                <span>{{ table.location || t('gameTables.online') }}</span>
                            </div>
                        </div>

                        <!-- Game Masters (the effective ones: a session inherits the campaign's), one
                        cell per title they are shown with: left out without any -->
                        <GameMasterGroups :game-masters="table.gameMasters" />

                        <!-- Format -->
                        <div>
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.filters.format') }}
                            </h3>
                            <p class="text-base-secondary">
                                {{ table.tableFormatLabel }}
                            </p>
                        </div>

                        <!-- Table Type -->
                        <div>
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.tableType') }}
                            </h3>
                            <p class="text-base-secondary">
                                {{ table.tableTypeLabel }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- An action, not a detail: on the card's surface, where the button stands out from it -->
                <div v-if="calendarLinks" class="mb-6">
                    <AddToCalendarMenu :links="calendarLinks" />
                </div>

                <!-- Section 3: Capacity -->
                <div class="mb-6">
                    <h2 class="mb-4 text-lg font-semibold text-base-primary">
                        {{ t('gameTables.capacity') }}
                    </h2>

                    <!-- Players -->
                    <div class="mb-4">
                        <div class="mb-2 flex items-center justify-between text-sm">
                            <span class="text-base-secondary">
                                {{ t('gameTables.roles.players') }}
                                <span class="text-base-muted">
                                    ({{
                                        t('gameTables.playersRequired', {
                                            min: table.minPlayers,
                                            max: table.maxPlayers,
                                        })
                                    }})
                                </span>
                            </span>
                            <span class="font-medium text-base-primary">
                                {{ table.currentPlayers }} / {{ table.maxPlayers }}
                            </span>
                        </div>
                        <CapacityBar
                            :current="table.currentPlayers"
                            :max="table.maxPlayers"
                            :label="t('gameTables.roles.players')"
                            size="md"
                        />
                        <!-- «Completa» set by hand offers no free seat, whatever the bar shows -->
                        <p
                            v-if="table.spotsAvailable > 0 && table.status !== 'full'"
                            class="mt-1 text-sm text-success"
                        >
                            {{ table.spotsAvailable }} {{ t('gameTables.spotsAvailable') }}
                        </p>
                        <p v-else class="mt-1 text-sm font-medium text-error">
                            {{ t('gameTables.full') }}
                        </p>
                    </div>

                    <!-- Spectators -->
                    <div v-if="table.maxSpectators > 0">
                        <div class="mb-2 flex items-center justify-between text-sm">
                            <span class="text-base-secondary">
                                {{ t('gameTables.roles.spectators') }}
                            </span>
                            <span class="font-medium text-base-primary">
                                {{ table.currentSpectators }} / {{ table.maxSpectators }}
                            </span>
                        </div>
                        <CapacityBar
                            :current="table.currentSpectators"
                            :max="table.maxSpectators"
                            :label="t('gameTables.roles.spectators')"
                            tone="info"
                            size="md"
                        />
                        <p v-if="table.spectatorSpotsAvailable > 0" class="mt-1 text-sm text-info">
                            {{ table.spectatorSpotsAvailable }} {{ t('gameTables.spotsAvailable') }}
                        </p>
                        <p v-else class="mt-1 text-sm text-base-muted">
                            {{ t('gameTables.registration.spectatorsFull') }}
                        </p>
                    </div>
                </div>

                <!-- Section 4: Registration Info (info box; only the icons take the info colour) -->
                <div
                    v-if="hasRegistrationInfo"
                    class="mb-6 rounded-lg border border-info bg-info-light p-4"
                >
                    <h2 class="mb-3 flex items-center text-lg font-semibold text-base-primary">
                        <Clipboard class="mr-2 h-5 w-5 text-info" aria-hidden="true" />
                        {{ t('gameTables.registration.title') }}
                    </h2>

                    <div class="space-y-2 text-sm text-base-primary">
                        <p>
                            <span class="font-medium"
                                >{{ t('gameTables.registrationTypeLabel') || 'Tipo' }}:</span
                            >
                            {{ registrationTypeText }}
                        </p>

                        <p v-if="table.registrationOpensAt">
                            <span class="font-medium"
                                >{{ t('gameTables.registration.opensAtDate') }}:</span
                            >
                            {{ formatRegistrationDate(table.registrationOpensAt) }}
                        </p>

                        <p v-if="table.effectiveRegistrationClosesAt">
                            <span class="font-medium"
                                >{{ t('gameTables.registration.closesAtDate') }}:</span
                            >
                            {{ formatRegistrationDate(table.effectiveRegistrationClosesAt) }}
                        </p>

                        <p
                            v-if="table.membersEarlyAccessDays > 0"
                            class="flex items-center font-medium text-base-primary"
                        >
                            <Clock class="mr-1 h-4 w-4 text-info" aria-hidden="true" />
                            {{
                                t('gameTables.registration.earlyAccessDays', {
                                    days: table.membersEarlyAccessDays,
                                    role: associationRole ?? '',
                                })
                            }}
                        </p>
                    </div>
                </div>

                <!-- Section 5: Synopsis -->
                <div v-if="table.synopsis" class="mb-6">
                    <h2 class="mb-2 text-lg font-semibold text-base-primary">
                        {{ t('gameTables.content.synopsis') }}
                    </h2>
                    <p class="whitespace-pre-line text-base-secondary">
                        {{ table.synopsis }}
                    </p>
                </div>

                <!-- Section 5b: Information for participants, sent only to them and the organizers -->
                <div
                    v-if="informationLines.length > 0 || participantInformationEditUrl"
                    data-testid="participant-information"
                    class="mb-6 space-y-3"
                >
                    <ParticipantInformation :lines="informationLines" :heading-level="2" />
                    <Link
                        v-if="participantInformationEditUrl"
                        :href="participantInformationEditUrl"
                        class="inline-flex min-h-[44px] items-center text-sm font-medium text-primary hover:underline focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 focus:ring-offset-surface"
                    >
                        {{
                            (participantInformation ?? []).length > 0
                                ? t('gameTables.participantInformation.edit')
                                : t('gameTables.participantInformation.add')
                        }}
                    </Link>
                </div>

                <!-- Section 6: Details -->
                <div class="mb-6 space-y-4">
                    <h2 class="text-lg font-semibold text-base-primary">
                        {{ t('gameTables.details.gameSystem') }}
                    </h2>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <!-- Experience Level -->
                        <div v-if="table.experienceLevelLabel">
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.experienceLevel') }}
                            </h3>
                            <p class="text-base-secondary">
                                {{ table.experienceLevelLabel }}
                            </p>
                        </div>

                        <!-- Character Creation -->
                        <div v-if="table.characterCreationLabel">
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.characterCreation') }}
                            </h3>
                            <p class="text-base-secondary">
                                {{ table.characterCreationLabel }}
                            </p>
                        </div>

                        <!-- Language -->
                        <div v-if="table.languageLabel">
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.language') }}
                            </h3>
                            <p class="text-base-secondary">{{ table.languageLabel }}</p>
                        </div>

                        <!-- Tone -->
                        <div v-if="table.toneLabel">
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.tone') }}
                            </h3>
                            <p class="text-base-secondary">{{ table.toneLabel }}</p>
                        </div>

                        <!-- Minimum Age -->
                        <div v-if="table.minimumAge">
                            <h3 class="mb-1 text-sm font-semibold text-base-primary">
                                {{ t('gameTables.minimumAge') }}
                            </h3>
                            <p class="text-base-secondary">
                                {{ t('gameTables.ageRequirement', { age: table.minimumAge }) }}
                            </p>
                        </div>
                    </div>

                    <!-- Genres -->
                    <div v-if="table.genres.length > 0">
                        <h3 class="mb-2 text-sm font-semibold text-base-primary">
                            {{ t('gameTables.genres') }}
                        </h3>
                        <div class="flex flex-wrap gap-2">
                            <GenreBadge
                                v-for="genre in table.genres"
                                :key="genre.key"
                                :label="genre.label"
                                :color="genre.color"
                            />
                        </div>
                    </div>
                </div>

                <!-- Section 7: Safety and Warnings -->
                <div v-if="hasSafetySection" class="mb-6 space-y-4">
                    <h2 class="text-lg font-semibold text-base-primary">
                        {{ t('gameTables.safetyTools') }}
                    </h2>

                    <!-- Safety Tools -->
                    <div v-if="table.safetyTools.length > 0">
                        <div class="flex flex-wrap gap-2">
                            <SafetyToolBadge
                                v-for="(tool, index) in table.safetyTools"
                                :key="index"
                                :tool="tool"
                            />
                        </div>
                    </div>

                    <!-- Content Warnings -->
                    <div v-if="table.contentWarnings && table.contentWarnings.length > 0">
                        <h3 class="mb-2 text-sm font-semibold text-base-primary">
                            {{ t('gameTables.contentWarnings') }}
                        </h3>
                        <div class="flex flex-wrap gap-2">
                            <ContentWarningBadge
                                v-for="(warning, index) in table.contentWarnings"
                                :key="index"
                                :warning="warning"
                            />
                        </div>
                    </div>

                    <!-- Custom Warnings (highlighted amber) -->
                    <div
                        v-if="hasCustomWarnings"
                        class="rounded-lg border border-warning bg-warning-light p-4"
                    >
                        <h3 class="mb-2 flex items-center text-sm font-semibold text-warning">
                            <TriangleAlert class="mr-2 h-5 w-5 text-warning" aria-hidden="true" />
                            {{ t('gameTables.customWarningsTitle') }}
                        </h3>
                        <ul class="list-inside list-disc space-y-1 text-sm text-warning">
                            <li v-for="(warning, index) in table.customWarnings" :key="index">
                                {{ warning }}
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Section 8: Additional Info -->
                <div class="mb-6 space-y-4">
                    <!-- Campaign -->
                    <div v-if="table.campaignTitle">
                        <h3 class="mb-2 text-sm font-semibold text-base-primary">
                            {{ t('gameTables.campaign') }}
                        </h3>
                        <Link
                            :href="`/campanas/${table.campaignId}`"
                            class="text-primary hover:underline"
                        >
                            {{ table.campaignTitle }}
                        </Link>
                    </div>

                    <!-- Notes -->
                    <div v-if="table.notes">
                        <h3 class="mb-2 text-sm font-semibold text-base-primary">
                            {{ t('gameTables.notes') }}
                        </h3>
                        <p class="whitespace-pre-line text-base-secondary">
                            {{ table.notes }}
                        </p>
                    </div>
                </div>

                <!-- Section 9: Module slot for registration actions -->
                <div class="mb-6">
                    <ModuleSlot name="game-table-registration" />
                </div>

                <div class="border-t border-default pt-6">
                    <Link href="/mesas">
                        <BaseButton variant="primary">
                            {{ t('gameTables.viewAll') }}
                        </BaseButton>
                    </Link>
                </div>
            </div>
        </article>

        <!-- Its conversation, drawn by a forum module, below the card as a block of its own.
             The slot leaves a wrapper element even when the module draws nothing, so `empty:`
             never matches: the margin is given only while that wrapper has content. Not `hidden`
             plus a variant to show it: the core's `.hidden` sits in a later cascade layer than
             this module's sheet and would win. -->
        <div
            v-if="table.campaignId === null"
            data-testid="subject-discussion"
            class="has-[[data-slot-key]:not(:empty)]:mt-8"
        >
            <ModuleSlot
                name="subject-discussion"
                :props="{ subjectType: 'game-table', subjectId: table.id }"
            />
        </div>
    </div>
</template>
