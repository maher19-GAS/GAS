<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\AuthFlow;
use App\States\AwaitingCredential;
use App\States\Completed;
use App\States\Failed;
use App\States\Pending;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\ModelStates\Exceptions\TransitionNotFound;
use Tests\TestCase;

final class FlowStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_flow_starts_pending(): void
    {
        $flow = AuthFlow::factory()->create();

        $this->assertInstanceOf(Pending::class, $flow->state);
    }

    public function test_valid_transition_is_allowed(): void
    {
        $flow = AuthFlow::factory()->create();

        $flow->state->transitionTo(AwaitingCredential::class);

        $this->assertInstanceOf(AwaitingCredential::class, $flow->fresh()?->state);
    }

    public function test_cannot_skip_directly_to_completed(): void
    {
        $flow = AuthFlow::factory()->create();

        $this->expectException(TransitionNotFound::class);

        $flow->state->transitionTo(Completed::class);
    }

    public function test_can_fail_from_pending(): void
    {
        $flow = AuthFlow::factory()->create();

        $flow->state->transitionTo(Failed::class);

        $this->assertInstanceOf(Failed::class, $flow->fresh()?->state);
    }
}
