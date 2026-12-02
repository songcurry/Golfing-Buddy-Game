<?php

namespace Tests\Feature;

use Tests\TestCase;

final class HttpBoundaryTest extends TestCase
{
    public function test_backend_root_identifies_the_api(): void
    {
        $this->getJson('/')->assertOk()->assertJsonPath('name', 'Ballmate API');
    }

    public function test_health_endpoint_is_available_without_a_database(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_guest_can_read_session_state_without_a_database(): void
    {
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.user', null);
    }

    public function test_guest_cannot_publish_or_change_a_roster(): void
    {
        $this->postJson('/api/games/1')->assertUnauthorized();
        foreach (['/api/games', '/api/games/1/join', '/api/games/1/leave', '/api/games/1/cancel', '/api/games/1/finish', '/api/games/1/check-ins/2', '/api/player-profile', '/api/notifications/read-all', '/api/games/1/balance-teams'] as $url) {
            $this->postJson($url)->assertUnauthorized();
        }
    }

    public function test_registration_checks_input_before_database_access(): void
    {
        $this->postJson('/api/auth/register', ['name' => '', 'email' => 'bad', 'password' => 'short'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_login_checks_input_before_database_access(): void
    {
        $this->postJson('/api/auth/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_invalid_filters_are_rejected_before_database_access(): void
    {
        $this->getJson('/api/games?format=other&date=bad&page=-1')->assertUnprocessable()->assertJsonValidationErrors(['format', 'date', 'page']);
    }

    public function test_registration_endpoint_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/register', [])->assertUnprocessable();
        }
        $this->postJson('/api/auth/register', [])->assertStatus(429);
    }

    public function test_csrf_is_required_outside_the_testing_environment(): void
    {
        $this->app['env'] = 'local';
        $this->postJson('/api/auth/login', [])->assertStatus(419);
    }

    public function test_non_numeric_game_id_is_not_routed(): void
    {
        $this->getJson('/api/games/not-a-number')->assertNotFound();
    }
}
