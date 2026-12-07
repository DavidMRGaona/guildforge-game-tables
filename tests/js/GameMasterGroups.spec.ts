import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import GameMasterGroups from '../../resources/js/components/GameMasterGroups.vue';
import type { ShownGameMaster } from '../../resources/js/types/gametables';

let nextId = 0;

function director(overrides: Partial<ShownGameMaster> = {}): ShownGameMaster {
    nextId += 1;

    return {
        id: `gm-${nextId}`,
        displayName: 'Ana G.',
        customTitle: null,
        isMain: true,
        isNamePublic: true,
        ...overrides,
    };
}

/** Each group as its heading and the names listed under it. */
function groups(wrapper: VueWrapper): Array<{ heading: string; names: string[] }> {
    return wrapper.findAll('[data-testid="game-master-group"]').map((group) => ({
        heading: group.get('h3').text(),
        names: group.findAll('li').map((item) => item.text()),
    }));
}

describe('GameMasterGroups', () => {
    it('heads the director with their title and lists the name alone', () => {
        const wrapper = mount(GameMasterGroups, {
            props: { gameMasters: [director({ customTitle: 'Narradora' })] },
        });

        expect(groups(wrapper)).toEqual([{ heading: 'Narradora', names: ['Ana G.'] }]);
        expect(wrapper.text()).not.toContain('(');
    });

    it('never repeats a title that matches the default heading', () => {
        const wrapper = mount(GameMasterGroups, {
            props: { gameMasters: [director({ customTitle: 'Director de juego' })] },
        });

        expect(groups(wrapper)).toEqual([{ heading: 'Director de juego', names: ['Ana G.'] }]);
    });

    it('heads a director without a title with the default one', () => {
        const wrapper = mount(GameMasterGroups, { props: { gameMasters: [director()] } });

        expect(groups(wrapper)).toEqual([{ heading: 'Director de juego', names: ['Ana G.'] }]);
    });

    it('puts the default heading in the plural for several directors', () => {
        const wrapper = mount(GameMasterGroups, {
            props: {
                gameMasters: [
                    director(),
                    director({ displayName: 'Luis P.', customTitle: 'Director de juego' }),
                ],
            },
        });

        expect(groups(wrapper)).toEqual([
            { heading: 'Directores de juego', names: ['Ana G.', 'Luis P.'] },
        ]);
    });

    it('keeps a title of their own as written, whoever shares it', () => {
        const wrapper = mount(GameMasterGroups, {
            props: {
                gameMasters: [
                    director({ customTitle: 'Keeper' }),
                    director({ displayName: 'Luis P.', customTitle: 'Keeper' }),
                ],
            },
        });

        expect(groups(wrapper)).toEqual([{ heading: 'Keeper', names: ['Ana G.', 'Luis P.'] }]);
    });

    it('gives each title its own heading, in the order they come', () => {
        const wrapper = mount(GameMasterGroups, {
            props: {
                gameMasters: [
                    director({ customTitle: 'Narradora' }),
                    director({ displayName: 'Luis P.', customTitle: 'Keeper' }),
                ],
            },
        });

        expect(groups(wrapper)).toEqual([
            { heading: 'Narradora', names: ['Ana G.'] },
            { heading: 'Keeper', names: ['Luis P.'] },
        ]);
    });

    it('lists the co-directors after the main directors', () => {
        const wrapper = mount(GameMasterGroups, {
            props: {
                gameMasters: [
                    director({ displayName: 'Luis P.', isMain: false }),
                    director({ customTitle: 'Narradora' }),
                    director({ displayName: 'Eva R.', isMain: false }),
                ],
            },
        });

        expect(groups(wrapper)).toEqual([
            { heading: 'Narradora', names: ['Ana G.'] },
            { heading: 'Co-directores de juego', names: ['Luis P.', 'Eva R.'] },
        ]);
    });

    it('names a director who keeps their name private as reserved, without numbering', () => {
        const wrapper = mount(GameMasterGroups, {
            props: {
                gameMasters: [
                    director({ displayName: '', isNamePublic: false, customTitle: 'Narrador' }),
                    director({ displayName: '', isNamePublic: false, customTitle: 'Narrador' }),
                ],
            },
        });

        expect(groups(wrapper)).toEqual([
            { heading: 'Narrador', names: ['Nombre reservado', 'Nombre reservado'] },
        ]);
        expect(wrapper.text()).not.toContain('#');
    });

    it('draws nothing without directors', () => {
        const wrapper = mount(GameMasterGroups, { props: { gameMasters: [] } });

        expect(groups(wrapper)).toEqual([]);
    });
});
