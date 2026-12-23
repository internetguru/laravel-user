<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApplicationRequestsDisabledTest extends TestCase
{
    public function test_without_the_flag_there_is_no_way_to_ask_for_a_role_but_invitations_stay()
    {
        $this->assertFalse(Route::has('users.requests.store'));
        $this->assertTrue(Route::has('users.invitations.store'));
        $this->assertTrue(Route::has('instances.invitation.accept'));
    }
}
