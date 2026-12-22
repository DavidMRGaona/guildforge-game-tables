<script setup lang="ts">
import { computed, useId } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { useFlashMessages } from '@/composables/useFlashMessages';
import { buttonClasses } from '@/utils/buttonClasses';
import type { ParticipantInformationPage } from '../../types/gametables';
import { fieldStateClass } from '../../utils/fieldStateClass';

/**
 * «Información para los inscritos» of a table or campaign, changed from the site by its author or
 * direction at any time, published or not, without review (game-tables#376). Only they reach this
 * page: the server decides.
 */
const props = defineProps<ParticipantInformationPage>();

const { t } = useI18n();
const { success: flashSuccess, error: flashError } = useFlashMessages();
const fieldId = useId();
const hintId = useId();
const countId = useId();
const errorId = useId();

// `loaded` tells the server a text nobody touched here: it is left as it is stored by then
const form = useForm({
    participant_information: props.editor.text ?? '',
    loaded: props.editor.text ?? '',
});

// Code points, a line break once: the rule the server applies (browsers send breaks as \r\n)
const length = computed(() => [...form.participant_information.replace(/\r\n/g, '\n')].length);
const tooLong = computed(() => length.value > props.editor.maxLength);
const invalid = computed(() => !!form.errors.participant_information || tooLong.value);

const describedBy = computed(() =>
    [hintId, countId, form.errors.participant_information ? errorId : null]
        .filter((id): id is string => id !== null)
        .join(' ')
);

function save(): void {
    form.put(props.editor.url, {
        preserveScroll: true,
        // Shows what is stored: it may not be what the page was opened with
        onSuccess: () => {
            form.participant_information = props.editor.text ?? '';
            form.loaded = props.editor.text ?? '';
        },
    });
}
</script>

<template>
    <div class="bg-surface shadow">
        <div class="mx-auto max-w-3xl px-4 py-6 sm:px-6 lg:px-8">
            <Link
                :href="backUrl"
                class="-my-3 inline-flex min-h-[44px] items-center gap-1 text-sm text-base-secondary hover:underline focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 focus:ring-offset-surface"
            >
                <span aria-hidden="true">←</span>
                {{ t('gameTables.participantInformation.back') }}
            </Link>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-base-primary">
                {{ t('gameTables.participantInformation.label') }}
            </h1>
            <p class="mt-2 break-words text-base text-base-secondary">
                {{
                    record.kind === 'campaign'
                        ? t('gameTables.participantInformation.ofCampaign', { title: record.title })
                        : t('gameTables.participantInformation.ofTable', { title: record.title })
                }}
            </p>
        </div>
    </div>

    <div class="mx-auto max-w-3xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div
            v-if="flashSuccess"
            role="status"
            class="rounded-lg bg-success-light p-4 text-sm text-base-primary"
        >
            {{ flashSuccess }}
        </div>
        <div
            v-if="flashError"
            role="alert"
            class="rounded-lg bg-error-light p-4 text-sm text-base-primary"
        >
            {{ flashError }}
        </div>

        <form
            class="space-y-3 rounded-lg border border-default bg-surface p-4 sm:p-6"
            @submit.prevent="save"
        >
            <label :for="fieldId" class="block text-sm font-medium text-base-secondary">
                {{ t('gameTables.participantInformation.label') }}
            </label>
            <p :id="hintId" class="text-sm text-base-muted">
                {{
                    record.kind === 'campaign'
                        ? t('gameTables.participantInformation.hintCampaign')
                        : t('gameTables.participantInformation.hintTable')
                }}
            </p>
            <textarea
                :id="fieldId"
                v-model="form.participant_information"
                name="participant_information"
                rows="8"
                :aria-describedby="describedBy"
                :aria-invalid="invalid"
                :class="fieldStateClass(invalid)"
                class="block w-full rounded-lg border bg-surface px-4 py-2.5 text-base-primary placeholder-base-muted focus:outline-none focus:ring-2"
            />
            <p
                :id="countId"
                class="text-right text-xs"
                :class="tooLong ? 'text-error' : 'text-base-muted'"
            >
                {{
                    t('gameTables.participantInformation.count', {
                        count: length,
                        max: editor.maxLength,
                    })
                }}
            </p>
            <p v-if="form.errors.participant_information" :id="errorId" class="text-sm text-error">
                {{ form.errors.participant_information }}
            </p>
            <div class="flex flex-wrap justify-end gap-3">
                <Link :href="backUrl" :class="buttonClasses({ variant: 'secondary' })">
                    {{ t('gameTables.participantInformation.cancel') }}
                </Link>
                <BaseButton type="submit" variant="primary" :disabled="form.processing || tooLong">
                    {{ t('gameTables.participantInformation.save') }}
                </BaseButton>
            </div>
        </form>
    </div>
</template>
