<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureMessagingIsAvailable;
use App\Http\Middleware\ThrottleWhereListed;
use Illuminate\Support\Facades\Route;
use Modules\GameTables\Http\Controllers\CampaignController;
use Modules\GameTables\Http\Controllers\CampaignInvitationController;
use Modules\GameTables\Http\Controllers\CampaignJoinController;
use Modules\GameTables\Http\Controllers\CampaignRosterController;
use Modules\GameTables\Http\Controllers\FrontendCampaignController;
use Modules\GameTables\Http\Controllers\FrontendGameTableController;
use Modules\GameTables\Http\Controllers\GameTableController;
use Modules\GameTables\Http\Controllers\GuestConfirmationController;
use Modules\GameTables\Http\Controllers\JoinRequestConversationController;
use Modules\GameTables\Http\Controllers\ParticipantInformationController;
use Modules\GameTables\Http\Controllers\RegistrationController;
use Modules\GameTables\Http\Controllers\TableRegistrationsController;

/*
|--------------------------------------------------------------------------
| GameTables Module Web Routes
|--------------------------------------------------------------------------
*/

// Game tables routes
Route::prefix('mesas')->name('gametables.')->group(function (): void {
    Route::get('/', [GameTableController::class, 'index'])->name('index');
    Route::get('/calendario', [GameTableController::class, 'calendar'])->name('calendar');

    // Cancellation by token (public, no auth required)
    Route::get('/cancelar/{token}', [RegistrationController::class, 'showCancelConfirmation'])
        ->name('cancel-confirmation');
    Route::delete('/cancelar/{token}', [RegistrationController::class, 'cancelByToken'])
        ->name('cancel-by-token');

    // Guest email confirmation (public): the page only shows, its button confirms
    Route::get('/confirmar/{token}', [GuestConfirmationController::class, 'show'])
        ->middleware('throttle:game-tables-guest-confirmation')
        ->name('confirm-guest');
    Route::post('/confirmar/{token}', [GuestConfirmationController::class, 'store'])
        ->middleware('throttle:game-tables-guest-confirmation')
        ->name('confirm-guest.store');

    // Frontend creation routes (authenticated) - MUST be before {slug} route
    Route::middleware('auth')->group(function (): void {
        Route::get('/crear', [FrontendGameTableController::class, 'create'])->name('create');
        Route::post('/crear', [FrontendGameTableController::class, 'store'])->name('store');
        Route::get('/mis-mesas', [FrontendGameTableController::class, 'myTables'])->name('my-tables');
        Route::get('/mis-mesas/{gameTable}/editar', [FrontendGameTableController::class, 'edit'])->name('edit');
        Route::put('/mis-mesas/{gameTable}', [FrontendGameTableController::class, 'update'])->name('update');
        Route::post('/mis-mesas/{gameTable}/enviar-revision', [FrontendGameTableController::class, 'submitForReview'])->name('submit-review');
        Route::delete('/mis-mesas/{gameTable}', [FrontendGameTableController::class, 'destroy'])->name('destroy');
        // «Información para los inscritos»: the author or a director, at any time and without review (game-tables#376)
        Route::get('/mis-mesas/{gameTable}/informacion-inscritos', [ParticipantInformationController::class, 'editTable'])->name('participant-information.edit');
        Route::put('/mis-mesas/{gameTable}/informacion-inscritos', [ParticipantInformationController::class, 'updateTable'])
            ->middleware(ThrottleWhereListed::class.':game-tables-participant-information')
            ->name('participant-information.update');

        // «Gestionar inscritos»: the directors of a table that delegates its registrations
        Route::get('/mis-mesas/{gameTable}/inscritos', [TableRegistrationsController::class, 'show'])->name('registrations');
        Route::post('/mis-mesas/{gameTable}/inscritos/{participantId}/aprobar', [TableRegistrationsController::class, 'approve'])
            ->whereUuid('participantId')
            ->middleware('throttle:game-tables-table-registrations')
            ->name('registrations.approve');
        Route::post('/mis-mesas/{gameTable}/inscritos/{participantId}/rechazar', [TableRegistrationsController::class, 'reject'])
            ->whereUuid('participantId')
            ->middleware('throttle:game-tables-table-registrations')
            ->name('registrations.reject');
    });

    // Guest registration (no auth required), limited per IP
    Route::post('/{gameTable}/inscripcion-invitado', [RegistrationController::class, 'registerGuest'])
        ->middleware('throttle:game-tables-guest-registration')
        ->name('register-guest');

    // Registration routes (authenticated)
    Route::middleware('auth')->group(function (): void {
        Route::post('/{gameTable}/inscripcion', [RegistrationController::class, 'register'])->name('register');
        Route::delete('/{gameTable}/inscripcion', [RegistrationController::class, 'cancel'])->name('cancel');
    });

    // Show route with slug - MUST be last to avoid matching specific routes like /crear
    Route::get('/{slug}', [GameTableController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('show');
});

// Campaigns routes (separate from mesas - a campaign can have multiple mesas)
Route::prefix('campanas')->name('campaigns.')->group(function (): void {
    Route::get('/', [CampaignController::class, 'index'])->name('index');

    // Frontend creation routes (authenticated)
    Route::middleware('auth')->group(function (): void {
        Route::get('/crear', [FrontendCampaignController::class, 'create'])->name('frontend-create');
        Route::post('/crear', [FrontendCampaignController::class, 'store'])->name('frontend-store');
        Route::get('/mis-campanas', [FrontendCampaignController::class, 'myCampaigns'])->name('my-campaigns');
        // A malformed id is not found (the id column is a uuid: PostgreSQL refuses to compare it)
        Route::get('/mis-campanas/{id}/editar', [FrontendCampaignController::class, 'edit'])->whereUuid('id')->name('frontend-edit');
        Route::put('/mis-campanas/{id}', [FrontendCampaignController::class, 'update'])->whereUuid('id')->name('frontend-update');
        Route::post('/mis-campanas/{id}/enviar-revision', [FrontendCampaignController::class, 'submitForReview'])->whereUuid('id')->name('submit-review');
        Route::delete('/mis-campanas/{id}', [FrontendCampaignController::class, 'destroy'])->whereUuid('id')->name('frontend-destroy');
        // «Información para los inscritos»: its direction, at any time and without review (game-tables#376)
        Route::get('/mis-campanas/{id}/informacion-inscritos', [ParticipantInformationController::class, 'editCampaign'])
            ->whereUuid('id')
            ->name('participant-information.edit');
        Route::put('/mis-campanas/{id}/informacion-inscritos', [ParticipantInformationController::class, 'updateCampaign'])
            ->whereUuid('id')
            ->middleware(ThrottleWhereListed::class.':game-tables-participant-information')
            ->name('participant-information.update');

        // Roster page of the direction (the emails link to it)
        Route::get('/mis-campanas/{id}/plantilla', [CampaignRosterController::class, 'show'])->name('roster');
        Route::put('/mis-campanas/{id}/plantilla/ajustes', [CampaignRosterController::class, 'updateSettings'])->name('roster.settings');
        Route::post('/mis-campanas/{id}/plantilla/invitaciones', [CampaignRosterController::class, 'invite'])
            ->middleware('throttle:game-tables-campaign-roster-add')
            ->name('roster.invite');
        Route::post('/mis-campanas/{id}/plantilla/invitaciones/{invitationId}/reenviar', [CampaignRosterController::class, 'resendInvitation'])
            ->middleware('throttle:game-tables-campaign-roster-add')
            ->name('roster.invitation.resend');
        Route::delete('/mis-campanas/{id}/plantilla/invitaciones/{invitationId}', [CampaignRosterController::class, 'cancelInvitation'])->name('roster.invitation.cancel');
        Route::delete('/mis-campanas/{id}/plantilla/jugadores/{userId}', [CampaignRosterController::class, 'remove'])->name('roster.remove');
        Route::post('/mis-campanas/{id}/plantilla/solicitudes/{requestId}/aceptar', [CampaignRosterController::class, 'accept'])->name('roster.accept');
        Route::post('/mis-campanas/{id}/plantilla/solicitudes/{requestId}/rechazar', [CampaignRosterController::class, 'reject'])->name('roster.reject');
        Route::post('/mis-campanas/{id}/plantilla/ausencias', [CampaignRosterController::class, 'toggleAbsence'])->name('roster.absence');

        // The player's side, from the campaign page; requests are limited per user
        Route::post('/{slug}/solicitud', [CampaignJoinController::class, 'request'])
            ->where('slug', '[a-z0-9-]+')
            ->middleware('throttle:game-tables-campaign-join')
            ->name('join.request');
        Route::delete('/{slug}/solicitud', [CampaignJoinController::class, 'withdraw'])
            ->where('slug', '[a-z0-9-]+')
            ->name('join.withdraw');
        // Either side of a pending request, to its conversation in the private messages (game-tables#360)
        Route::post('/solicitudes/{requestId}/conversacion', [JoinRequestConversationController::class, 'open'])
            ->whereUuid('requestId')
            ->middleware([EnsureMessagingIsAvailable::class, ThrottleWhereListed::class.':messages-post'])
            ->name('join.conversation');
        Route::delete('/{slug}/plantilla', [CampaignJoinController::class, 'leave'])
            ->where('slug', '[a-z0-9-]+')
            ->name('leave');
    });

    // The profile tab's actions: the account's own invitations, picked by id
    Route::prefix('invitaciones/perfil/{invitationId}')
        ->whereUuid('invitationId')
        ->middleware(['auth', 'email.verified-if-required'])
        ->name('invitation.')
        ->group(function (): void {
            Route::post('/aceptar', [CampaignInvitationController::class, 'profileAccept'])->name('profile-accept');
            Route::post('/rechazar', [CampaignInvitationController::class, 'profileReject'])->name('profile-reject');
        });

    // The link of the invitation email: the page and rejecting need only the token (no account),
    // accepting an account with the invited email. Before /{slug}, which would swallow the path
    Route::prefix('invitaciones/{token}')
        ->where(['token' => '[A-Za-z0-9]{64}'])
        ->middleware('throttle:game-tables-campaign-invitation')
        ->name('invitation.')
        ->group(function (): void {
            Route::get('/', [CampaignInvitationController::class, 'show'])->name('show');
            Route::get('/iniciar-sesion', [CampaignInvitationController::class, 'login'])->name('login');
            Route::get('/crear-cuenta', [CampaignInvitationController::class, 'register'])->name('register');
            Route::get('/verificar', [CampaignInvitationController::class, 'verify'])->name('verify');
            Route::post('/aceptar', [CampaignInvitationController::class, 'accept'])
                ->middleware(['auth', 'email.verified-if-required'])
                ->name('accept');
            Route::post('/rechazar', [CampaignInvitationController::class, 'reject'])->name('reject');
            Route::post('/cerrar-sesion', [CampaignInvitationController::class, 'logout'])->name('logout');
        });

    Route::get('/{slug}', [CampaignController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')
        ->name('show');
});
