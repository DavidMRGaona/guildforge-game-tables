<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Feature\Http\Controllers;

use PHPUnit\Framework\TestCase;

/**
 * These tests read the guest sign-up modal, which must behave as a dialog for keyboard and screen
 * reader users. Its consent is in tests/js/GuestRegistrationModal.spec.ts.
 */
final class GuestRegistrationModalSourceTest extends TestCase
{
    private function source(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4).'/resources/js/components/GuestRegistrationModal.vue');
    }

    public function test_the_modal_is_a_native_modal_dialog_named_by_its_heading(): void
    {
        $source = $this->source();

        // showModal() gives the dialog role, keeps focus inside, makes the page behind inert and closes on Escape
        $this->assertStringContainsString('<dialog', $source);
        $this->assertStringContainsString('dialog.showModal();', $source);
        $this->assertStringContainsString('dialog.close();', $source);
        $this->assertStringContainsString(':aria-labelledby="titleId"', $source);
        $this->assertStringContainsString('<h3 :id="titleId"', $source);
    }

    public function test_escape_closes_the_modal_unless_a_sign_up_is_being_sent(): void
    {
        $source = $this->source();

        $this->assertStringContainsString('@cancel.prevent="handleClose"', $source);
        $this->assertStringContainsString("if (!loading.value) {\n        emit('close');", $source);
    }
}
