<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_hashed_user_with_the_user_role_and_authenticates_them(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
            'is_admin' => true,
        ]);

        $response->assertRedirect(route('students.index'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'new@example.com',
            'role' => 'user',
            'is_admin' => false,
        ]);

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertNotSame('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);

        $this->post(route('register.store'), $this->registrationAttributes([
            'email' => 'existing@example.com',
        ]))->assertSessionHasErrors('email');
    }

    public function test_registration_rejects_invalid_email(): void
    {
        $this->post(route('register.store'), $this->registrationAttributes([
            'email' => 'not-an-email',
        ]))->assertSessionHasErrors('email');
    }

    public function test_registration_requires_fields_and_confirmed_password(): void
    {
        $this->post(route('register.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'password']);

        $this->post(route('register.store'), $this->registrationAttributes([
            'password_confirmation' => 'different-password',
        ]))->assertSessionHasErrors('password');
    }

    public function test_users_can_log_in_with_a_regenerated_session_and_log_out(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $this->get(route('login'))->assertOk();
        $sessionIdBeforeLogin = session()->getId();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect(route('students.index'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionIdBeforeLogin, session()->getId());

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('courses.index'))->assertRedirect(route('login'));
    }

    public function test_invalid_login_uses_the_same_error_for_unknown_email_and_wrong_password(): void
    {
        User::factory()->create(['email' => 'known@example.com', 'password' => 'password123']);

        foreach ([
            ['email' => 'unknown@example.com', 'password' => 'password123'],
            ['email' => 'known@example.com', 'password' => 'wrong-password'],
        ] as $credentials) {
            $this->post(route('login.store'), $credentials)
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        }

        $this->assertGuest();
    }

    public function test_unauthenticated_users_are_redirected_from_application_routes(): void
    {
        $this->get(route('courses.index'))->assertRedirect(route('login'));
        $this->get(route('courses.create'))->assertRedirect(route('login'));
        $this->get(route('students.index'))->assertRedirect(route('login'));
        $this->get(route('students.create'))->assertRedirect(route('login'));
        $this->get(route('register'))->assertOk();
        $this->get(route('login'))->assertOk();
        $this->get('/')->assertOk();
        $this->get('/logout')->assertMethodNotAllowed();
    }

    public function test_users_can_only_access_their_own_courses(): void
    {
        $owner = User::factory()->create();
        $anotherUser = User::factory()->create();
        $ownedCourse = $owner->courses()->create($this->courseAttributes('Owned Course'));
        $anotherCourse = $anotherUser->courses()->create($this->courseAttributes('Another Course'));

        $this->actingAs($owner)
            ->get(route('courses.index'))
            ->assertOk()
            ->assertSee('Owned Course')
            ->assertDontSee('Another Course');

        $this->get(route('courses.show', $anotherCourse))->assertForbidden();
        $this->get(route('courses.edit', $anotherCourse))->assertForbidden();
        $this->put(route('courses.update', $anotherCourse), $this->courseAttributes('Updated Course'))
            ->assertForbidden();
        $this->delete(route('courses.destroy', $anotherCourse))->assertForbidden();
        $this->assertDatabaseHas('courses', ['id' => $anotherCourse->id]);
        $this->get(route('courses.show', $ownedCourse))->assertOk();
    }

    public function test_course_creation_uses_the_authenticated_user_as_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner)
            ->post(route('courses.store'), [
                ...$this->courseAttributes('New Course'),
                'user_id' => $otherUser->id,
            ])
            ->assertRedirect(route('courses.index'));

        $this->assertDatabaseHas('courses', [
            'name' => 'New Course',
            'user_id' => $owner->id,
        ]);
    }

    public function test_administrators_can_manage_courses_owned_by_other_users(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $course = $owner->courses()->create($this->courseAttributes('Other User Course'));

        $this->actingAs($admin)
            ->get(route('courses.index'))
            ->assertOk()
            ->assertSee('Other User Course');
        $this->get(route('courses.show', $course))->assertOk();
        $this->get(route('courses.edit', $course))->assertOk();
        $this->put(route('courses.update', $course), $this->courseAttributes('Updated by Admin'))
            ->assertRedirect(route('courses.show', $course));
        $this->assertDatabaseHas('courses', [
            'id' => $course->id,
            'name' => 'Updated by Admin',
            'user_id' => $owner->id,
        ]);
        $this->delete(route('courses.destroy', $course))->assertRedirect(route('courses.index'));
        $this->assertDatabaseMissing('courses', ['id' => $course->id]);
    }

    public function test_students_are_shared_and_manageable_by_all_authenticated_users(): void
    {
        $student = Student::create([
            'name' => 'Shared Student',
            'email' => 'shared@example.com',
            'date_of_birth' => '2000-01-01',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee('Shared Student');

        $this->get(route('students.show', $student))->assertOk();
        $this->put(route('students.update', $student), [
            'name' => 'Updated Shared Student',
            'email' => 'shared@example.com',
            'date_of_birth' => '2000-01-01',
        ])->assertRedirect(route('students.show', $student));
        $this->assertDatabaseHas('students', ['id' => $student->id, 'name' => 'Updated Shared Student']);

        $this->delete(route('students.destroy', $student))->assertRedirect(route('students.index'));
        $this->assertDatabaseMissing('students', ['id' => $student->id]);
    }

    public function test_admin_seeder_creates_a_hashed_admin_using_configured_credentials(): void
    {
        config([
            'admin.name' => 'Workshop Admin',
            'admin.email' => 'admin@example.com',
            'admin.password' => 'configured-password',
        ]);

        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertNotSame('configured-password', $admin->password);
        $this->assertTrue(Hash::check('configured-password', $admin->password));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{name: string, email: string, password: string, password_confirmation: string}
     */
    private function registrationAttributes(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    /**
     * @return array{name: string, description: string, duration: int, fee: float, difficulty: string, is_active: bool}
     */
    private function courseAttributes(string $name): array
    {
        return [
            'name' => $name,
            'description' => 'Course description',
            'duration' => 12,
            'fee' => 100.00,
            'difficulty' => 'Easy',
            'is_active' => true,
        ];
    }
}
