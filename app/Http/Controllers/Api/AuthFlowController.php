<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\Auth\AuthFlowException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ContinueRequest;
use App\Http\Requests\Api\InitiateRequest;
use App\Services\Orchestration\OrchestrationEngine;
use Illuminate\Http\JsonResponse;

/**
 * Public, stateless authentication API (base path /api/auth/v2).
 */
final class AuthFlowController extends Controller
{
    public function __construct(
        private readonly OrchestrationEngine $engine,
    ) {
    }

    /**
     * POST /auth/v2/initiate
     */
    public function initiate(InitiateRequest $request): JsonResponse
    {
        try {
            $result = $this->engine->initiate(
                action: $request->action(),
                context: $request->deviceContext(),
                userHint: $request->userHint(),
                clientId: $request->clientId(),
            );
        } catch (AuthFlowException $e) {
            return $this->error($e);
        }

        return response()->json($result->toArray());
    }

    /**
     * POST /auth/v2/continue
     */
    public function continue(ContinueRequest $request): JsonResponse
    {
        try {
            $result = $this->engine->continue(
                flowId: $request->flowId(),
                response: $request->response(),
                context: $request->deviceContext(),
            );
        } catch (AuthFlowException $e) {
            return $this->error($e);
        }

        return response()->json($result->toArray());
    }

    private function error(AuthFlowException $e): JsonResponse
    {
        return response()->json([
            'error' => $e->errorCode,
            'message' => $e->getMessage(),
        ], $e->status);
    }
}
