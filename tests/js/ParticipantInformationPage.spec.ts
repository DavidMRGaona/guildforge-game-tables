import { describe, expect, it, vi } from 'vitest';
import type { VNode } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import ParticipantInformationPage from '../../resources/js/pages/GameTables/ParticipantInformation.vue';

// The page sends its form through Inertia's useForm: a reactive stand-in that records the visit
const sent = vi.hoisted(() => ({ url: '', data: '' }));

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h, reactive } = await import('vue');
    type StandInForm = Record<string, unknown> & { put: (url: string) => void };
    const { page } = await import('./support/page');

    return {
        usePage: (): typeof page => page,
        useForm: (data: Record<string, string>): StandInForm => {
            const form: StandInForm = reactive({
                ...data,
                errors: {} as Record<string, string>,
                processing: false,
                put(url: string): void {
                    sent.url = url;
                    sent.data = String(form.participant_information);
                },
            });

            return form;
        },
        Link: defineComponent({
            // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
            name: 'Link',
            props: { href: { type: String, required: true } },
            setup(props, { slots }) {
                return (): VNode => h('a', { href: props.href }, slots.default?.());
            },
        }),
    };
});

function pageFor(kind: 'table' | 'campaign', text: string | null, maxLength = 10): VueWrapper {
    return mount(ParticipantInformationPage, {
        props: {
            record: { kind, title: 'La cripta olvidada' },
            editor: { text, maxLength, url: '/mesas/mis-mesas/la-cripta/informacion-inscritos' },
            backUrl: '/mesas/la-cripta',
        },
    });
}

describe('ParticipantInformation page', () => {
    it('starts with the stored text and says who reads it', () => {
        const wrapper = pageFor('table', 'Trae dados');

        expect((wrapper.find('textarea').element as HTMLTextAreaElement).value).toBe('Trae dados');
        expect(wrapper.text()).toContain('De la mesa «La cripta olvidada»');
        expect(wrapper.text()).toContain('lista de espera');
        expect(wrapper.find('a[href="/mesas/la-cripta"]').exists()).toBe(true);
    });

    it('names the campaign and its roster on a campaign', () => {
        const wrapper = pageFor('campaign', null);

        expect(wrapper.text()).toContain('De la campaña «La cripta olvidada»');
        expect(wrapper.text()).toContain('plantilla');
    });

    it('counts code points and a line break once, as the server does', async () => {
        const wrapper = pageFor('table', null);

        await wrapper.find('textarea').setValue('ñ\r\nñ');

        expect(wrapper.text()).toContain('3 / 10 caracteres');
    });

    it('does not send a text over the maximum', async () => {
        const wrapper = pageFor('table', null, 3);

        await wrapper.find('textarea').setValue('abcd');

        const save = wrapper.find('button[type="submit"]');
        expect(save.attributes('disabled')).toBeDefined();
        expect(wrapper.find('textarea').attributes('aria-invalid')).toBe('true');
    });

    it('sends the text to its own address', async () => {
        const wrapper = pageFor('table', null);

        await wrapper.find('textarea').setValue('Sala 3');
        await wrapper.find('form').trigger('submit');

        expect(sent.url).toBe('/mesas/mis-mesas/la-cripta/informacion-inscritos');
        expect(sent.data).toBe('Sala 3');
    });
});
