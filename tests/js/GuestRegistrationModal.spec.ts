import { beforeEach, describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import GuestRegistrationModal from '../../resources/js/components/GuestRegistrationModal.vue';

const policy = 'https://example.org/politica-de-privacidad';

function mountModal(privacyPolicyUrl: string | null): VueWrapper {
    return mount(GuestRegistrationModal, {
        props: {
            isOpen: true,
            tableSlug: 'la-cripta',
            tableStartsAt: '2026-11-04T18:00:00+01:00',
            privacyPolicyUrl,
        },
        global: { stubs: { teleport: true } },
    });
}

function consentText(wrapper: VueWrapper): string {
    return wrapper.get('label[for="guest-gdpr"]').text().replace(/\s+/g, ' ');
}

describe('GuestRegistrationModal and the privacy policy', () => {
    beforeEach(() => {
        // jsdom has no modal dialogs
        HTMLDialogElement.prototype.showModal = function (this: HTMLDialogElement): void {
            this.open = true;
        };
    });

    it('links the policy while it is published', () => {
        const wrapper = mountModal(policy);

        expect(consentText(wrapper)).toBe('Acepto la política de privacidad');
        expect(wrapper.get(`a[href="${policy}"]`).attributes('target')).toBe('_blank');
    });

    it('asks for the same consent without a link when there is no policy to read', () => {
        const wrapper = mountModal(null);

        expect(consentText(wrapper)).toBe(
            'Acepto el tratamiento de mis datos para gestionar mi inscripción'
        );
        expect(wrapper.find('label[for="guest-gdpr"] a').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('política de privacidad');
    });
});
