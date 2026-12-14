<script setup lang="ts">
// The way to a pending request's conversation in the private messages (game-tables#360): a link
// once somebody wrote in it, else a button that opens it there. The thread never shows here.
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import BaseButton from '@/components/ui/BaseButton.vue';
import { buttonClasses } from '@/utils/buttonClasses';
import type { JoinConversationLink } from '../../types/gametables';

interface Props {
    link: JoinConversationLink;
    label: string;
}

const props = defineProps<Props>();

const { t } = useI18n();

const opening = ref(false);
const linkClass = [buttonClasses({ variant: 'secondary', size: 'sm' }), 'w-full sm:w-auto'];

function open(): void {
    if (opening.value) {
        return;
    }
    opening.value = true;
    router.post(
        props.link.start_url,
        {},
        {
            onFinish: () => {
                opening.value = false;
            },
        }
    );
}
</script>

<template>
    <Link v-if="link.url" :href="link.url" :class="linkClass" data-testid="join-conversation-link">
        {{ label }}
        <span
            v-if="link.unread > 0"
            class="ml-1 rounded-full bg-primary-600 px-1.5 text-xs font-semibold text-white"
        >
            <span aria-hidden="true">{{ link.unread }}</span>
            <span class="sr-only">{{ t('campaigns.join.unread', link.unread) }}</span>
        </span>
    </Link>
    <BaseButton
        v-else
        variant="secondary"
        size="sm"
        class="w-full sm:w-auto"
        :loading="opening"
        data-testid="join-conversation-link"
        @click="open"
    >
        {{ label }}
    </BaseButton>
</template>
