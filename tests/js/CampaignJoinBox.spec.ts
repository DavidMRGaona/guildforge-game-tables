import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';
import CampaignJoinBox from '../../resources/js/components/campaigns/CampaignJoinBox.vue';
import type { JoinBox } from '../../resources/js/types/gametables';
import { signIn } from './support/page';

const startUrl = '/campanas/solicitudes/r1/conversacion';

function pending(conversation: JoinBox['conversation']): JoinBox {
    return {
        state: 'pending',
        requested_at: '02/11/2026',
        roster_url: null,
        pending_requests: 0,
        conversation,
    };
}

function mountBox(joinBox: JoinBox): ReturnType<typeof mount> {
    return mount(CampaignJoinBox, {
        props: {
            joinBox,
            campaignTitle: 'La cripta olvidada',
            campaignSlug: 'la-cripta-olvidada',
            associationRole: 'Miembros',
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

    it('sends the person to the private messages to talk with the direction (game-tables#360)', () => {
        signIn();
        vi.mocked(router.post).mockClear();

        const wrapper = mountBox(pending({ url: null, start_url: startUrl, unread: 0 }));

        expect(wrapper.find('[data-testid="join-conversation-hint"]').text()).toContain(
            'Escríbele por mensaje privado'
        );
        // The thread itself never shows on the campaign page
        expect(wrapper.find('textarea').exists()).toBe(false);

        // Nobody wrote yet: the button opens the conversation there
        const button = wrapper.get('[data-testid="join-conversation-link"]');
        expect(button.text()).toContain('Escribir a la dirección');
        button.trigger('click');
        expect(router.post).toHaveBeenCalledWith(startUrl, {}, expect.any(Object));
    });

    it('links to the conversation once somebody wrote, with its unread count', () => {
        signIn();

        const link = mountBox(pending({ url: '/mensajes/c1', start_url: startUrl, unread: 2 })).get(
            '[data-testid="join-conversation-link"]'
        );

        expect(link.element.tagName).toBe('A');
        expect(link.attributes('href')).toBe('/mensajes/c1');
        expect(link.text()).toContain('2 mensajes sin leer');
    });

    it('offers no conversation without a link (impersonating, or any failure)', () => {
        signIn();

        const wrapper = mountBox(pending(null));

        expect(wrapper.find('[data-testid="join-conversation-hint"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="join-conversation-link"]').exists()).toBe(false);
    });
});
