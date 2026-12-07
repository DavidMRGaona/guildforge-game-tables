import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import CampaignShow from '../../resources/js/pages/Campaigns/Show.vue';
import GameTableShow from '../../resources/js/pages/GameTables/Show.vue';
import type {
    Campaign,
    CampaignGameMaster,
    GameMaster,
    GameTable,
    JoinBox,
} from '../../resources/js/types/gametables';

// No module draws anything in the pages' slots
vi.mock('@/composables/useModuleSlots', () => ({
    useModuleSlots: (): unknown => ({
        getSlotComponents: (): never[] => [],
        hasSlotComponents: (): boolean => false,
    }),
}));

const director: GameMaster & CampaignGameMaster = {
    id: 'gm-1',
    gameTableId: 'table-1',
    displayName: 'Ana G.',
    role: 'main',
    roleLabel: 'Director principal',
    // What the person typed when creating the table, the very words of the default heading
    customTitle: 'Director de juego',
    isMain: true,
    isNamePublic: true,
};

const coDirector: GameMaster & CampaignGameMaster = {
    ...director,
    id: 'gm-2',
    displayName: '',
    role: 'co_gm',
    roleLabel: 'Co-director',
    customTitle: null,
    isMain: false,
    isNamePublic: false,
};

const table = {
    id: 'table-1',
    title: 'Una noche en la cripta',
    slug: 'una-noche-en-la-cripta',
    campaignId: null,
    status: 'scheduled',
    statusLabel: 'Programada',
    statusColor: 'success',
    tableFormat: 'in_person',
    tableFormatLabel: 'Presencial',
    tableFormatColor: 'success',
    startsAt: '2030-01-01T18:00:00Z',
    durationMinutes: 120,
    registrationOpensAt: null,
    effectiveRegistrationClosesAt: null,
    membersEarlyAccessDays: 0,
    genres: [],
    safetyTools: [],
    contentWarnings: [],
    customWarnings: [],
    gameMasters: [director, coDirector],
    currentPlayers: 0,
    currentSpectators: 0,
    waitingListCount: 0,
    minPlayers: 2,
    maxPlayers: 5,
    maxSpectators: 0,
    spotsAvailable: 5,
    spectatorSpotsAvailable: 0,
} as unknown as GameTable;

const campaign = {
    id: 'campaign-1',
    title: 'La cripta olvidada',
    slug: 'la-cripta-olvidada',
    status: 'active',
    statusLabel: 'Activa',
    statusColor: 'success',
    tableFormat: 'in_person',
    tableFormatLabel: 'Presencial',
    tableFormatColor: 'success',
    themes: [],
    safetyTools: [],
    contentWarnings: [],
    customWarnings: [],
    genres: [],
    gameMasters: [director, coDirector],
    gameTables: [],
    currentPlayers: 0,
    currentSession: 1,
    totalSessions: 0,
    sessionCount: null,
    maxPlayers: null,
} as unknown as Campaign;

const joinBox: JoinBox = {
    state: 'members_only',
    requested_at: null,
    roster_url: null,
    pending_requests: 0,
};

const pages = {
    'game table': (): ReturnType<typeof mount> => mount(GameTableShow, { props: { table } }),
    campaign: (): ReturnType<typeof mount> => mount(CampaignShow, { props: { campaign, joinBox } }),
};

describe.each(Object.entries(pages))('Directors on the %s page', (_name, render) => {
    it('heads each name with its title, never in brackets', () => {
        const groups = render()
            .findAll('[data-testid="game-master-group"]')
            .map((group) => [
                group.get('h3').text(),
                ...group.findAll('li').map((li) => li.text()),
            ]);

        expect(groups).toEqual([
            ['Director de juego', 'Ana G.'],
            ['Co-director de juego', 'Nombre reservado'],
        ]);
        expect(groups.flat().join(' ')).not.toMatch(/[()]/);
    });
});
