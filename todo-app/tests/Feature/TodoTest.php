<?php

namespace Tests\Feature;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodoTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/todos')->assertRedirect('/login');
    }

    public function test_a_user_can_register_and_is_logged_in(): void
    {
        $this->post('/register', [
            'name' => 'Student',
            'email' => 'student@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/todos');

        $this->assertAuthenticated();
    }

    public function test_a_user_can_log_in(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect('/todos');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_user_can_add_toggle_and_delete_a_todo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/todos', ['title' => 'Learn Rancher'])->assertRedirect('/todos');
        $todo = Todo::firstOrFail();
        $this->assertEquals($user->id, $todo->user_id);

        $this->actingAs($user)->patch("/todos/{$todo->id}")->assertRedirect('/todos');
        $this->assertTrue($todo->fresh()->done);

        $this->actingAs($user)->delete("/todos/{$todo->id}")->assertRedirect('/todos');
        $this->assertDatabaseMissing('todos', ['id' => $todo->id]);
    }

    public function test_a_user_cannot_change_someone_elses_todo(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $todo = $owner->todos()->create(['title' => 'Private']);

        $this->actingAs($other)->patch("/todos/{$todo->id}")->assertForbidden();
        $this->actingAs($other)->delete("/todos/{$todo->id}")->assertForbidden();
    }

    public function test_readiness_endpoint_reports_database(): void
    {
        $this->get('/readyz')->assertOk()->assertJson(['status' => 'ok']);
    }
}
