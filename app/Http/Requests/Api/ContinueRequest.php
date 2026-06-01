<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\DataTransferObjects\DeviceContext;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a POST /auth/v2/continue payload.
 */
final class ContinueRequest extends FormRequest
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
            'flow_id' => ['required', 'uuid'],
            'response' => ['required', 'array'],
            'context' => ['nullable', 'array'],
            'context.ip' => ['nullable', 'string', 'max:45'],
            'context.device_info' => ['nullable', 'array'],
            'context.session_id' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function flowId(): string
    {
        $flowId = $this->input('flow_id');

        return is_string($flowId) ? $flowId : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function response(): array
    {
        $response = $this->input('response');

        return is_array($response) ? $response : [];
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
}
