<?php

namespace Tests\Unit;

use App\Enums\TicketState;
use PHPUnit\Framework\TestCase;

class TicketStateTest extends TestCase
{
    public function test_closed_tickets_can_be_reopened(): void
    {
        $this->assertTrue(TicketState::Closed->canTransitionTo(TicketState::Open));
    }

    public function test_deleted_tickets_are_final(): void
    {
        foreach (TicketState::cases() as $target) {
            if ($target !== TicketState::Deleted) {
                $this->assertFalse(TicketState::Deleted->canTransitionTo($target), $target->value);
            }
        }
    }

    public function test_active_states(): void
    {
        $this->assertTrue(TicketState::Paused->isActive());
        $this->assertFalse(TicketState::Closed->isActive());
    }
}
