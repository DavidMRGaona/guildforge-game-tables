<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\GameTables\Domain\Enums\ParticipantRole;
use Modules\GameTables\Infrastructure\Legal\PrivacyPolicyLink;

final class GuestRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Anyone can register as a guest
    }

    /**
     * One guest per email and table, whatever the case it is typed in.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => [
                'sometimes',
                'string',
                Rule::in([ParticipantRole::Player->value, ParticipantRole::Spectator->value]),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
            'gdpr_consent' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        // The words of the box, which names the policy only while it can be read
        $consentRequired = app(PrivacyPolicyLink::class)->url() !== null
            ? __('game-tables::messages.validation.gdpr_consent_required')
            : __('game-tables::messages.validation.data_consent_required');

        return [
            'first_name.required' => __('game-tables::messages.validation.first_name_required'),
            'first_name.max' => __('game-tables::messages.validation.first_name_max'),
            'email.required' => __('game-tables::messages.validation.email_required'),
            'email.email' => __('game-tables::messages.validation.email_invalid'),
            'phone.max' => __('game-tables::messages.validation.phone_max'),
            'role.in' => __('game-tables::messages.validation.invalid_role'),
            'notes.max' => __('game-tables::messages.validation.notes_max'),
            'gdpr_consent.required' => $consentRequired,
            'gdpr_consent.accepted' => $consentRequired,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => __('game-tables::messages.fields.first_name'),
            'email' => __('game-tables::messages.fields.email'),
            'phone' => __('game-tables::messages.fields.phone'),
            'role' => __('game-tables::messages.fields.role'),
            'notes' => __('game-tables::messages.fields.notes'),
            'gdpr_consent' => __('game-tables::messages.fields.gdpr_consent'),
        ];
    }
}
