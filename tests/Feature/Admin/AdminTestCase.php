<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Tests\Feature\Tickets\TicketTestCase;

abstract class AdminTestCase extends TicketTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin', 'mfa_enabled' => false]);
    }

    protected function asAdmin(): static
    {
        return $this->actingAs($this->admin);
    }
}
