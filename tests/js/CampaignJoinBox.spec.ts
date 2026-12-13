import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import CampaignJoinBox from '../../resources/js/components/campaigns/CampaignJoinBox.vue';
import type { JoinBox } from '../../resources/js/types/gametables';
import { signIn } from './support/page';

const conversation = {
    conversationId: null,
    contextType: 'game-tables.join-request',
    contextId: 'r1',
    signature: 'Ana',
    canWrite: true,
    refusal: null,
    maxLength: 500,
    remaining: 20,
    unread: 0,
    channel: null,
};

function mountBox(joinBox: JoinBox): ReturnType<typeof mount> {
    return mount(CampaignJoinBox, {
        props: {
            joinBox,
            campaignTitle: 'La cripta olvidada',
            campaignSlug: 'la-cripta-olvidada',
            associationRole: 'Miembros',
        },
        global: {
            // The core's thread is tested in the core: here only where it goes
            stubs: {
                ConversationThread: {
                    props: ['handle', 'compact'],
                    template: '<div data-testid="thread-stub">{{ handle.contextId }}</div>',
                },
            },
        },
    });
}

describe('CampaignJoinBox', () => {
    it('names the configured role on a members-only roster', () => {
        signIn();

        const text = mountBox({
            state: 'members_only',
            requested_at: null,
            roster_url: null,
            pending_requests: 0,
        }).text();

        expect(text).toContain('Solo para el rol Miembros');
        expect(text).toContain('Esta campaña solo admite solicitudes del rol Miembros.');
        expect(text).not.toContain('socios');
    });

    it('lets the person talk with the direction while the request is pending (game-tables#360)', () => {
        signIn();

        const wrapper = mountBox({
            state: 'pending',
            requested_at: '02/11/2026',
            roster_url: null,
            pending_requests: 0,
            conversation,
        });

        expect(wrapper.find('[data-testid="join-conversation"]').text()).toContain(
            'Mensajes con la dirección'
        );
        expect(wrapper.find('[data-testid="thread-stub"]').text()).toBe('r1');
    });

    it('shows no conversation without a handle (impersonating, or any failure)', () => {
        signIn();

        const wrapper = mountBox({
            state: 'pending',
            requested_at: '02/11/2026',
            roster_url: null,
            pending_requests: 0,
            conversation: null,
        });

        expect(wrapper.find('[data-testid="join-conversation"]').exists()).toBe(false);
    });
});
