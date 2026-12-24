<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_as_customer(): void
    {
        $res = $this->post('/register', [
            'name' => 'Nguyen Van A',
            'email' => 'a@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $res->assertRedirect(route('home'));
        $user = User::where('email', 'a@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('customer', $user->role);
        $this->assertNotSame('password123', $user->password); // đã mã hóa
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_cannot_escalate_role(): void
    {
        $this->post('/register', [
            'name' => 'Hacker',
            'email' => 'h@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
            'is_active' => 1,
        ]);

        $this->assertSame('customer', User::where('email', 'h@example.com')->value('role'));
    }

    public function test_register_rejects_duplicate_email_and_invalid_data(): void
    {
        User::factory()->create(['email' => 'dup@example.com']);

        $this->from('/register')->post('/register', [
            'name' => '', 'email' => 'dup@example.com', 'password' => '123', 'password_confirmation' => '999',
        ])->assertSessionHasErrors(['name', 'email', 'password']);

        $this->post('/register', ['name' => 'X', 'email' => 'not-an-email', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertSessionHasErrors('email');
    }

    public function test_login_success_and_failure(): void
    {
        $user = User::factory()->create(['email' => 'u@example.com', 'password' => 'secret1234']);

        $this->post('/login', ['email' => 'u@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'u@example.com', 'password' => 'secret1234'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_locked_user_cannot_login(): void
    {
        $user = User::factory()->create(['email' => 'l@example.com', 'password' => 'secret1234']);
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => 'l@example.com', 'password' => 'secret1234'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_guest_is_redirected_from_protected_pages(): void
    {
        $this->get('/orders')->assertRedirect(route('login'));
        $this->get('/checkout')->assertRedirect(route('login'));
        $this->get('/profile')->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_profile_email_must_stay_unique_and_password_change_works(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['email' => 'me@example.com', 'password' => 'oldpass123']);

        $this->actingAs($user)->put('/profile', ['name' => 'Me', 'email' => 'taken@example.com'])
            ->assertSessionHasErrors('email');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrongpass', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'oldpass123', 'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(\Hash::check('newpass123', $user->fresh()->password));
    }
}
