import { describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import GameMasterSection from '../../resources/js/components/GameMasterSection.vue';

const author = {
    user_id: 'user-1',
    first_name: 'John',
    last_name: 'Doe',
    email: 'john@example.com',
    phone: '',
    custom_title: '',
    is_name_public: true,
    role: 'main' as const,
};

const jane = {
    id: 'gm-jane',
    user_id: null,
    first_name: 'Jane',
    last_name: 'Doe',
    email: 'jane@example.com',
    phone: '600 000 002',
    custom_title: 'Ayudante',
    is_name_public: true,
    role: 'co_gm' as const,
};

const richard = { ...jane, id: 'gm-richard', first_name: 'Richard', email: 'richard@example.com' };

const NOTICE = 'Esta persona borró sus datos';

function section(directors: (typeof author | typeof jane)[], anonymizedIds?: string[]): VueWrapper {
    return mount(GameMasterSection, {
        props: {
            modelValue: directors,
            currentUser: { id: 'user-1', name: 'John Doe', email: 'john@example.com' },
            ...(anonymizedIds !== undefined ? { anonymizedIds } : {}),
        },
        global: { stubs: { teleport: true } },
    });
}

function inputs(wrapper: VueWrapper, row: number): HTMLInputElement[] {
    return ['first_name', 'last_name', 'email', 'phone', 'custom_title'].map(
        (field) => wrapper.get(`#gm-${row}-${field}`).element as HTMLInputElement
    );
}

function sectionOf(publicName: string | null, isNamePublic = true): VueWrapper {
    return mount(GameMasterSection, {
        props: {
            modelValue: [{ ...author, is_name_public: isNamePublic }],
            currentUser: {
                id: 'user-1',
                name: 'John Doe',
                public_name: publicName,
                email: 'john@example.com',
            },
        },
        global: { stubs: { teleport: true } },
    });
}

describe('GameMasterSection', () => {
    it('says which name the pages will show, never the account name', () => {
        const hint = sectionOf('Johnny').get('[data-testid="public-name-hint"]').text();

        expect(hint).toContain('Johnny');
        expect(hint).not.toContain('John Doe');
    });

    it('explains why no name will be shown and how to choose one', () => {
        const hint = sectionOf(null).get('[data-testid="public-name-hint"]').text();

        expect(hint).toContain('Tu cuenta no tiene nombre público');
        expect(hint).toContain('ajustes de tu cuenta');
    });

    it('says nothing about the name when it is hidden', () => {
        expect(sectionOf('Johnny', false).find('[data-testid="public-name-hint"]').exists()).toBe(
            false
        );
    });

    it('shows a co-director whose data was erased as a guest, locked and explained', () => {
        // The form still holds what it was opened with: none of it is shown
        const wrapper = section([author, jane, richard], ['gm-jane']);

        expect(inputs(wrapper, 1).map((input) => input.value)).toEqual([
            'Invitado/a',
            '',
            '',
            '',
            '',
        ]);
        expect(inputs(wrapper, 1).every((input) => input.disabled)).toBe(true);
        expect(wrapper.text()).toContain(NOTICE);
        expect(wrapper.html()).not.toContain('jane@example.com');

        expect(inputs(wrapper, 2).map((input) => input.value)).toContain('richard@example.com');
        expect(inputs(wrapper, 2).some((input) => input.disabled)).toBe(false);
    });

    it('lets the author remove them', async () => {
        const wrapper = section([author, jane, richard], ['gm-jane']);

        await wrapper.get('button[aria-label="Eliminar co-director #1"]').trigger('click');
        await wrapper.findComponent({ name: 'ConfirmDialog' }).vm.$emit('confirm');

        expect(wrapper.emitted('remove')).toEqual([[1]]);
        expect(wrapper.emitted('update:modelValue')).toEqual([[[author, richard]]]);
    });

    it('asks for no consent when nobody else is left to give it', () => {
        expect(section([author, jane], ['gm-jane']).find('#gm_gdpr_consent').exists()).toBe(false);
        expect(
            section([author, jane, richard], ['gm-jane']).find('#gm_gdpr_consent').exists()
        ).toBe(true);
    });

    it('leaves every co-director editable when nobody erased their data', () => {
        const wrapper = section([author, jane]);

        expect(inputs(wrapper, 1).some((input) => input.disabled)).toBe(false);
        expect(wrapper.text()).not.toContain(NOTICE);
        expect(wrapper.find('#gm_gdpr_consent').exists()).toBe(true);
    });
});
