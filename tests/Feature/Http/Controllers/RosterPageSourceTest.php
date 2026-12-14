<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Http\Controllers;

use PHPUnit\Framework\TestCase;

/**
 * The module has no Vue test harness: these tests read the roster page source to pin
 * what a browser check found.
 */
final class RosterPageSourceTest extends TestCase
{
    private function source(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4).'/resources/js/pages/Campaigns/Roster.vue');
    }

    /**
     * Compares without whitespace or trailing commas: Prettier decides where the code breaks
     * its lines, and adds a trailing comma when it breaks a list.
     */
    private function assertCodeContains(string $needle, string $source, string $message = ''): void
    {
        $this->assertStringContainsString($this->compact($needle), $this->compact($source), $message);
    }

    private function compact(string $code): string
    {
        return (string) preg_replace('/,(?=[)\]}]|$)/', '', (string) preg_replace('/\s+/', '', $code));
    }

    /**
     * Module stylesheets load in a cascade layer below the core utilities, so the attendance cells
     * use theme tokens (their value flips with the theme) instead of a light/dark colour pair.
     */
    public function test_the_going_cell_uses_theme_tokens(): void
    {
        $source = $this->source();

        $this->assertCodeContains(
            "going: 'border-success/40 bg-success-light text-base-primary',",
            $source
        );
        $this->assertStringNotContainsString('dark:', $source);
    }

    /**
     * A refusal (member, limits) comes back as a successful visit with an error
     * flash: the typed email stays so it can be corrected; only a real invitation clears it.
     */
    public function test_the_invite_form_keeps_the_email_after_a_refusal(): void
    {
        $source = $this->source();

        $this->assertCodeContains("onSuccess: () => {\n            if (!flashError.value) inviteForm.reset();\n        },", $source);
        $this->assertStringNotContainsString('onSuccess: () => inviteForm.reset(),', $source);
    }

    /**
     * Pending invitations stay listed (to resend or cancel them) when the roster is full: only the
     * invite section depends on can_add (or on the reason the campaign takes no new players).
     */
    public function test_pending_invitations_do_not_depend_on_room_in_the_roster(): void
    {
        $source = $this->source();

        $this->assertCodeContains('<section v-if="invitations.length > 0"', $source);
        $this->assertCodeContains('<section v-if="can_add || invite_refusal" :class="sectionClass" aria-labelledby="roster-invite-title">', $source);
        $this->assertSame(1, substr_count($source, 'v-if="can_add'));
    }

    /**
     * A player's and a requester's name opens the public profile the server gave (game-tables#366):
     * the link's text is the name, the address is never built here, and without one the name stays text.
     */
    public function test_names_link_to_the_profile_the_server_gave(): void
    {
        $source = $this->source();

        $this->assertCodeContains('<Link v-if="player.profile_path" :href="player.profile_path" :class="profileLinkClass">{{ player.name }}</Link>', $source);
        $this->assertCodeContains('<template v-else>{{ player.name }}</template>', $source);
        $this->assertCodeContains('<Link v-if="request.profile_path" :href="request.profile_path" :class="profileLinkClass">{{ request.user_name }}</Link>', $source);
        $this->assertCodeContains('<template v-else>{{ request.user_name }}</template>', $source);
        $this->assertStringNotContainsString('/miembros/', $source);
    }

    /**
     * Each pending invitation shows how many times it was sent, as the panel does.
     */
    public function test_invitation_rows_show_the_send_count(): void
    {
        $root = dirname(__DIR__, 4).'/resources/js/locales/';

        $this->assertCodeContains("t('campaigns.roster.invitations.sends', { count: invitation.send_count })", $this->source());
        $this->assertCodeContains("sends: 'Envíos: {count}',", (string) file_get_contents($root.'es.ts'));
        $this->assertCodeContains("sends: 'Sends: {count}',", (string) file_get_contents($root.'en.ts'));
    }

    /**
     * WCAG 2.5.3: a cell's accessible name starts with its visible text («✓ Va»).
     */
    public function test_the_cell_name_starts_with_its_visible_text(): void
    {
        $source = $this->source();
        $root = dirname(__DIR__, 4).'/resources/js/locales/';

        $this->assertCodeContains("t('campaigns.roster.attendance.accessibleName', {\n".'        label: `${stateIcons[state]} ${stateLabel(state)}`,', $source);
        $this->assertCodeContains("accessibleName: '{label} — {name}, {date}. {action}',", (string) file_get_contents($root.'es.ts'));
        $this->assertCodeContains("accessibleName: '{label} — {name}, {date}. {action}',", (string) file_get_contents($root.'en.ts'));
    }
}
