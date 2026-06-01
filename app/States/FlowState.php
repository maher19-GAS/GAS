<?php

declare(strict_types=1);

namespace App\States;

use App\Models\AuthFlow;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * Base state for the GAS authentication flow state machine.
 *
 * Valid transitions:
 *   Pending -> AwaitingCredential | AwaitingIdentitySelection | Failed
 *   AwaitingCredential -> AwaitingIdentitySelection | AwaitingStepUp | Completed | Failed
 *   AwaitingIdentitySelection -> AwaitingStepUp | Completed | Failed
 *   AwaitingStepUp -> Completed | Failed
 *
 * @extends State<AuthFlow>
 */
abstract class FlowState extends State
{
    /**
     * Stable string identifier persisted to the database.
     */
    abstract public function name(): string;

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(Pending::class)
            ->allowTransition(Pending::class, AwaitingCredential::class)
            ->allowTransition(Pending::class, AwaitingIdentitySelection::class)
            ->allowTransition(Pending::class, Failed::class)
            ->allowTransition(AwaitingCredential::class, AwaitingIdentitySelection::class)
            ->allowTransition(AwaitingCredential::class, AwaitingStepUp::class)
            ->allowTransition(AwaitingCredential::class, Completed::class)
            ->allowTransition(AwaitingCredential::class, Failed::class)
            ->allowTransition(AwaitingIdentitySelection::class, AwaitingStepUp::class)
            ->allowTransition(AwaitingIdentitySelection::class, Completed::class)
            ->allowTransition(AwaitingIdentitySelection::class, Failed::class)
            ->allowTransition(AwaitingStepUp::class, Completed::class)
            ->allowTransition(AwaitingStepUp::class, Failed::class);
    }
}
