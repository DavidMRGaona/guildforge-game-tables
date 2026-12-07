<script setup lang="ts">
import { Clock, Plus, Star, User } from '@lucide/vue';
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { VENUE_TIMEZONE } from '@/utils/datetime';
import { useVerificationGate } from '@/composables/useVerificationGate';
import { buttonClasses } from '@/utils/buttonClasses';
import VerificationBlockedButton from './VerificationBlockedButton.vue';

interface Props {
    event: {
        id: string;
        slug: string;
        [key: string]: unknown;
    };
}

interface EventCreationEligibility {
    eligible: boolean;
    reason: string | null;
    can_create_at: string | null;
    can_create_tables: boolean;
    can_create_campaigns: boolean;
    // The event has an early access tier, whoever reads it
    has_early_access: boolean;
    public_open_date: string | null;
    requires_authentication: boolean;
    // The reader is in that tier: they may create before the general opening
    user_has_early_access: boolean;
}

const props = defineProps<Props>();
const { t, locale } = useI18n();

const page = usePage();
// GET /mesas/crear is closed to accounts that must verify their email
const gate = useVerificationGate();
const isAuthenticated = computed(() => {
    const auth = page.props.auth as { user?: unknown } | undefined;
    return auth?.user != null;
});

const eligibility = computed((): EventCreationEligibility | null => {
    return page.props.eventCreationEligibility as EventCreationEligibility | null;
});

// State: Can create now
const canCreateNow = computed(() => {
    if (!eligibility.value) return false;
    return eligibility.value.eligible && eligibility.value.can_create_tables;
});

// State: Has a future date restriction
const hasFutureDateRestriction = computed(() => {
    if (!eligibility.value) return false;
    return !eligibility.value.eligible && eligibility.value.can_create_at !== null;
});

// State: Early access for members (not logged in, has early access tier)
const showEarlyAccessForMembers = computed(() => {
    if (!eligibility.value) return false;
    return (
        !isAuthenticated.value &&
        hasFutureDateRestriction.value &&
        eligibility.value.has_early_access
    );
});

// State: General opening pending (not logged in, no early access)
const showGeneralOpeningPending = computed(() => {
    if (!eligibility.value) return false;
    return (
        !isAuthenticated.value &&
        hasFutureDateRestriction.value &&
        !eligibility.value.has_early_access
    );
});

// State: Logged in, waiting (in the early access tier or not)
const showWaitingAuthenticated = computed(() => {
    if (!eligibility.value) return false;
    return isAuthenticated.value && hasFutureDateRestriction.value;
});

// State: Requires login (no date restriction, just needs authentication)
const showLoginRequired = computed(() => {
    if (!eligibility.value) return false;
    return (
        !isAuthenticated.value &&
        !hasFutureDateRestriction.value &&
        eligibility.value.requires_authentication
    );
});

// Formatted dates
const userOpenDate = computed(() => {
    if (!eligibility.value?.can_create_at) return null;
    return new Date(eligibility.value.can_create_at);
});

const publicOpenDate = computed(() => {
    if (!eligibility.value?.public_open_date) return null;
    return new Date(eligibility.value.public_open_date);
});

const formattedUserDate = computed(() => {
    if (!userOpenDate.value) return '';
    return userOpenDate.value.toLocaleDateString(locale.value, {
        timeZone: VENUE_TIMEZONE,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

const formattedPublicDate = computed(() => {
    if (!publicOpenDate.value) return '';
    return publicOpenDate.value.toLocaleDateString(locale.value, {
        timeZone: VENUE_TIMEZONE,
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
});

const createTableUrl = computed(() => {
    return `/mesas/crear?event=${props.event.slug}`;
});

// Beside the event every action is as wide as the column and looks like the core's secondary
// buttons (core#893); the notices of a later opening keep their colours at the same width
const actionClasses = buttonClasses({ variant: 'outline', size: 'sm', block: true });
const noticeClasses =
    'flex w-full items-center justify-center gap-2 rounded-md border px-4 py-2.5 text-center text-sm';
</script>

<template>
    <!-- State 1b: Could create now, but the account must verify its email first -->
    <VerificationBlockedButton
        v-if="canCreateNow && gate.blocked.value"
        :reason="gate.reason('createTable')"
        :button-class="actionClasses"
        block
    >
        <!-- Plus icon -->
        <Plus class="h-4 w-4" aria-hidden="true" />
        <span>{{ t('gameTables.eventActions.createTable') }}</span>
    </VerificationBlockedButton>

    <!-- State 1: Can create now -->
    <Link v-else-if="canCreateNow" :href="createTableUrl" :class="actionClasses">
        <!-- Plus icon -->
        <Plus class="h-4 w-4" aria-hidden="true" />
        <span>{{ t('gameTables.eventActions.createTable') }}</span>
    </Link>

    <!-- State 2: Early access for members (not logged in) -->
    <Link
        v-else-if="showEarlyAccessForMembers"
        href="/iniciar-sesion"
        class="flex w-full flex-col items-center gap-1 rounded-md border border-info/40 bg-info/10 px-4 py-2.5 text-center text-sm transition-colors hover:bg-info/20"
    >
        <span class="flex items-center justify-center gap-2 font-medium text-base-primary">
            <!-- Star icon -->
            <Star class="h-4 w-4" aria-hidden="true" />
            <span>{{ t('gameTables.eventActions.earlyAccessForMembers') }}</span>
            <!-- Clock icon -->
            <Clock class="h-4 w-4" aria-hidden="true" />
        </span>
        <span class="text-info">
            {{ t('gameTables.eventActions.generalOpeningAt', { date: formattedPublicDate }) }}
        </span>
    </Link>

    <!-- State 3: General opening pending (not logged in, no early access) -->
    <div
        v-else-if="showGeneralOpeningPending"
        :class="[noticeClasses, 'border-default bg-page text-base-secondary']"
        role="status"
    >
        <!-- Clock icon -->
        <Clock class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span>{{ t('gameTables.eventActions.publicOpeningAt', { date: formattedUserDate }) }}</span>
    </div>

    <!-- State 4: Logged in, waiting, in the early access tier -->
    <div
        v-else-if="showWaitingAuthenticated && eligibility?.user_has_early_access"
        :class="[noticeClasses, 'border-info/40 bg-info-light text-base-primary']"
        role="status"
    >
        <!-- Star icon -->
        <Star class="h-4 w-4 shrink-0" aria-hidden="true" />
        <!-- Clock icon -->
        <Clock class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span>{{
            t('gameTables.eventActions.earlyAccessActiveFrom', { date: formattedUserDate })
        }}</span>
    </div>

    <!-- State 5: Logged in, waiting without early access -->
    <div
        v-else-if="showWaitingAuthenticated"
        :class="[noticeClasses, 'border-default bg-page text-base-secondary']"
        role="status"
    >
        <!-- Clock icon -->
        <Clock class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span>{{ t('gameTables.eventActions.creationOpensAt', { date: formattedUserDate }) }}</span>
    </div>

    <!-- State 6: Requires login (no date restriction) -->
    <Link v-else-if="showLoginRequired" href="/iniciar-sesion" :class="actionClasses">
        <!-- User icon -->
        <User class="h-4 w-4" aria-hidden="true" />
        <span>{{ t('gameTables.eventActions.loginToCreate') }}</span>
    </Link>
</template>
