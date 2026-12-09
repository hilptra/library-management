<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_login_successfully(): void
    {
        $response = $this->post('/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'phone' => '08123456789',
        ]);

        $response->assertRedirect('/member/dashboard');
        $this->assertAuthenticated();

        // Logout
        $this->post('/logout');
        $this->assertGuest();

        // Try logging in with the same password
        $loginResponse = $this->post('/login', [
            'email' => 'budi@example.com',
            'password' => 'secret123',
        ]);

        $loginResponse->assertRedirect('/member/dashboard');
        $this->assertAuthenticated();
    }

    public function test_suspended_user_cannot_login_and_active_middleware_blocks_suspended_session(): void
    {
        $suspendedUser = User::factory()->create([
            'email' => 'suspended@example.com',
            'password' => 'secret123',
            'role' => 'member',
            'status' => 'suspended',
        ]);

        // Tidak bisa login saat status suspended
        $this->post('/login', [
            'email' => 'suspended@example.com',
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Jika sesi sudah aktif lalu akun di-suspend, middleware EnsureUserIsActive langsung logout
        $activeUser = User::factory()->create([
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->actingAs($activeUser);
        $activeUser->status = 'suspended';
        $activeUser->save();

        $this->get('/member/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
