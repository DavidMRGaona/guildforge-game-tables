import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import EventTablesLink from '../../resources/js/components/EventTablesLink.vue';
import { buttonClasses } from '@/utils/buttonClasses';

const event = { id: 'event-1', slug: 'jornadas' };

describe('EventTablesLink', () => {
    it('links to the tables of the event as a full-width outline button', () => {
        const link = mount(EventTablesLink, { props: { event, gameTableCount: 2 } }).get(
            'a[href="/mesas?event=jornadas"]'
        );

        // Same look and width as the core's secondary buttons beside the event (core#893)
        expect(link.classes()).toEqual(
            expect.arrayContaining(
                buttonClasses({ variant: 'outline', size: 'sm', block: true }).split(' ')
            )
        );
        expect(link.text()).toContain('2');
    });

    it('draws nothing without tables', () => {
        expect(mount(EventTablesLink, { props: { event, gameTableCount: 0 } }).html()).toBe(
            '<!--v-if-->'
        );
    });
});
