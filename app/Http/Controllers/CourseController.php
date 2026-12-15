<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCourseRequest;
use App\Http\Requests\UpdateCourseRequest;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $courses = $user->isAdmin()
            ? Course::latest()->get()
            : $user->courses()->latest()->get();

        return view('course.list', ['courses' => $courses]);
    }

    public function search(Request $request): JsonResponse
    {
        $search = (string) $request->query('search', '');
        $user = $request->user();

        $query = Course::query();

        // Normal users only search their own courses. Admins can search all courses.
        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        if ($search !== '') {
            $query->where('name', 'like', '%' . $search . '%');
        }

        $courses = $query->latest()->get()->map(function (Course $course) use ($user) {
            return [
                'id' => $course->id,
                'name' => $course->name,
                'duration' => $course->duration,
                'fee' => $course->fee,
                'difficulty' => $course->difficulty,
                'is_active' => $course->is_active,
                'user_id' => $course->user_id,
                'can_manage' => $user->isAdmin() || $user->id === $course->user_id,
            ];
        })->values();

        return response()->json([
            'courses' => $courses,
        ]);
    }

    public function create(): View
    {
        return view('course.create');
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        $course = $request->user()->courses()->create($request->validated());

        return redirect()->route('courses.index')
            ->with('success', "Course {$course->name} created successfully!");
    }

    public function show(Course $course): View
    {
        Gate::authorize('manage-course', $course);

        return view('course.detail', ['course' => $course]);
    }

    public function edit(Course $course): View
    {
        Gate::authorize('manage-course', $course);

        return view('course.edit', ['course' => $course]);
    }

    public function update(UpdateCourseRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('manage-course', $course);
        $course->update($request->validated());

        return redirect()->route('courses.show', $course)
            ->with('success', 'Course updated successfully!');
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('manage-course', $course);
        $course->delete();

        return redirect()->route('courses.index')
            ->with('success', 'Course deleted successfully!');
    }
}
