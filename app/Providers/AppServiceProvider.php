<?php

namespace App\Providers;

use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-course', function (User $user, Course $course): bool {
            return $user->isAdmin() || $user->id === $course->user_id;
        });

        Gate::define('createCourse', fn (User $user): bool => true);

        Gate::define('manage-student', function (User $user, Student $student): bool {
            return $user->isAdmin() || $user->id === $student->user_id;
        });

        Gate::define('viewAnyStudent', fn (User $user): bool => true);
        Gate::define('createStudent', fn (User $user): bool => true);
        Gate::define('viewStudent', fn (User $user, Student $student): bool => $user->isAdmin() || $user->id === $student->user_id);
        Gate::define('updateStudent', fn (User $user, Student $student): bool => $user->isAdmin() || $user->id === $student->user_id);
        Gate::define('deleteStudent', fn (User $user, Student $student): bool => $user->isAdmin() || $user->id === $student->user_id);
    }
}
