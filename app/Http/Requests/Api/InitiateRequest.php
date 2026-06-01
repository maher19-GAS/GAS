<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\DataTransferObjects\DeviceContext;
use App\Enums\AuthAction;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a POST /auth/v2/initiate payload.
 */
final class InitiateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tenant' => ['nullable', 'string', 'max:191'],
            'user_hint' => ['nullable', 'string', 'max:191'],
            'action' => ['nullable', 'string', 'max:64'],
            'context' => ['nullable', 'array'],
            'context.ip' => ['nullable', 'string', 'max:45'],
            'context.device_info' => ['nullable', 'array'],
            'context.session_id' => ['nullable', 'string', 'max:191'],
            'client_metadata' => ['nullable', 'array'],
        ];
    }

    public function action(): AuthAction
    {
        $action = $this->input('action');

        return AuthAction::fromString(is_string($action) ? $action : null);
    }

    public function deviceContext(): DeviceContext
    {
        $context = $this->input('context');
        $context = is_array($context) ? $context : [];

        if (! isset($context['ip']) || ! is_string($context['ip'])) {
            $context['ip'] = $this->ip() ?? '0.0.0.0';
        }

        return DeviceContext::fromArray($context);
    }

    public function userHint(): ?string
    {
        $hint = $this->input('user_hint');

        return is_string($hint) && $hint !== '' ? $hint : null;
    }

    public function clientId(): ?string
    {
        $header = $this->header('X-Client-ID');

        return is_string($header) && $header !== '' ? $header : null;
    }
}
