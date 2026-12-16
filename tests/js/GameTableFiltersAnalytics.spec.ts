import { beforeEach, describe, expect, it, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import { trackFilter } from '@/utils/analytics';
import GameTableFilters from '../../resources/js/components/GameTableFilters.vue';
import type {
    FilterOption,
    GameSystem,
    GameTableFilters as Filters,
} from '../../resources/js/types/gametables';

vi.mock('@/utils/analytics', () => ({ trackFilter: vi.fn() }));

const SYSTEM_ID = '0b1f3c1e-6f3e-4c1a-9d0e-111111111111';
const OTHER_ID = '0b1f3c1e-6f3e-4c1a-9d0e-222222222222';

const systems: GameSystem[] = [
    {
        id: SYSTEM_ID,
        name: 'Sistema de ejemplo',
        slug: 'sistema-de-ejemplo',
        logoUrl: null,
    },
    { id: OTHER_ID, name: 'Otro sistema', slug: 'otro-sistema', logoUrl: null },
];
const genres: FilterOption[] = [{ value: 'horror', label: 'Terror' }];

function filters(currentFilters: Filters = {}): VueWrapper {
    return mount(GameTableFilters, {
        props: {
            gameSystems: systems,
            genres,
            events: [{ id: 'e1', title: 'Jornadas', count: 1 }],
            currentFilters,
            basePath: '/mesas',
        },
    });
}

function select(wrapper: VueWrapper, id: string): VueWrapper {
    const found = wrapper
        .findAllComponents({ name: 'FormSelect' })
        .find((component) => component.props('id') === id);
    expect(found).toBeDefined();

    return found as unknown as VueWrapper;
}

describe('GameTableFilters usage analytics', () => {
    beforeEach(() => {
        vi.mocked(trackFilter).mockClear();
    });

    it('sends the slug of a system, never its id', async () => {
        const wrapper = filters();

        await wrapper.findAll('button[aria-pressed]')[0]?.trigger('click');

        expect(trackFilter).toHaveBeenCalledTimes(1);
        expect(trackFilter).toHaveBeenCalledWith('system', 'sistema-de-ejemplo');
        expect(JSON.stringify(vi.mocked(trackFilter).mock.calls)).not.toContain(SYSTEM_ID);
    });

    it('reports the value just toggled and none when the list gets empty', async () => {
        const wrapper = filters();
        const [first, second] = wrapper.findAll('button[aria-pressed]');

        await first?.trigger('click');
        await second?.trigger('click');
        await first?.trigger('click');
        await second?.trigger('click');

        expect(vi.mocked(trackFilter).mock.calls).toEqual([
            ['system', 'sistema-de-ejemplo'],
            ['system', 'otro-sistema'],
            ['system', 'sistema-de-ejemplo'],
            ['system', null],
        ]);
    });

    it('reports the selects the person changes', async () => {
        const wrapper = filters();

        select(wrapper, 'format-filter').vm.$emit('update:modelValue', 'online');
        select(wrapper, 'status-filter').vm.$emit('update:modelValue', 'scheduled');
        select(wrapper, 'genre-filter').vm.$emit('update:modelValue', 'horror');
        select(wrapper, 'event-filter').vm.$emit('update:modelValue', 'e1');
        await nextTick();

        expect(vi.mocked(trackFilter).mock.calls).toEqual([
            ['format', 'online'],
            ['status', 'scheduled'],
            ['genre', 'horror'],
            // An open filter: only that it was used, never the event
            ['event', 'set'],
        ]);
    });

    it('reports none when a select goes back to all', async () => {
        const wrapper = filters({ format: 'online' });

        select(wrapper, 'format-filter').vm.$emit('update:modelValue', null);
        await nextTick();

        expect(trackFilter).toHaveBeenCalledWith('format', null);
    });

    it('reports none when a pill is removed', async () => {
        const wrapper = filters({ genre: 'horror' });

        await wrapper.find('button[aria-label="Quitar filtro: Terror"]').trigger('click');

        expect(trackFilter).toHaveBeenCalledWith('genre', null);
    });

    it('reports none for each filter that was set when everything is cleared', async () => {
        const wrapper = filters({
            systems: [SYSTEM_ID],
            format: 'online',
            genre: 'horror',
            campaign: 'c1',
        });

        const clear = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Limpiar filtros');
        await clear?.trigger('click');

        expect(vi.mocked(trackFilter).mock.calls).toEqual([
            ['system', null],
            ['format', null],
            ['genre', null],
        ]);
    });

    it('does not report what the page applies from the server or the deep link', async () => {
        const wrapper = filters();

        await wrapper.setProps({
            currentFilters: {
                systems: [SYSTEM_ID],
                format: 'hybrid',
                status: 'full',
                campaign: 'c1',
            },
        });
        await nextTick();

        expect(trackFilter).not.toHaveBeenCalled();
    });

    it('sends nothing for a system without a slug', async () => {
        const wrapper = mount(GameTableFilters, {
            props: {
                gameSystems: [{ ...systems[0], slug: '' } as GameSystem],
                currentFilters: {},
                basePath: '/mesas',
            },
        });

        await wrapper.findAll('button[aria-pressed]')[0]?.trigger('click');

        expect(trackFilter).not.toHaveBeenCalled();
    });
});
