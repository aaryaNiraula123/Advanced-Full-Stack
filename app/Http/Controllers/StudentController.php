<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Course;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StudentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): View
    {
        Gate::authorize('viewAnyStudent');

        return view('student.list');
    }

    public function data(Request $request): JsonResponse
    {
        Gate::authorize('viewAnyStudent');

        $search = (string) $request->query('search', '');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 10;
        $user = $request->user();

        $query = Student::query()->with('course')->latest();

        // Normal users only see/search their own students. Admin can see all.
        if (! $user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%');
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $students = $query
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get()
            ->map(function (Student $student) use ($user) {
                return [
                    'id' => $student->id,
                    'name' => $student->name,
                    'email' => $student->email,
                    'phone' => $student->phone,
                    'address' => $student->address,
                    'date_of_birth' => optional($student->date_of_birth)->format('Y-m-d'),
                    'age' => $student->age,
                    'course_name' => $student->course?->name ?? 'No course',
                    'can_manage' => $user->isAdmin() || $user->id === $student->user_id,
                ];
            })
            ->values();

        return response()->json([
            'students' => $students,
            'current_page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): View
    {
        Gate::authorize('createStudent');
        $user = $request->user();
        $courses = Course::where('is_active', true)
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->get();

        return view('student.create', ['courses' => $courses]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreStudentRequest $request): RedirectResponse
    {
        Gate::authorize('createStudent');
        $student = $request->user()->students()->create($request->validated());

        return redirect()->route('students.index')
            ->with('success', "Student {$student->name} created successfully!");
    }

    /**
     * Display the specified resource.
     */
    public function show(Student $student): View
    {
        Gate::authorize('manage-student', $student);

        return view('student.detail', ['student' => $student->load('course')]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Student $student): View
    {
        Gate::authorize('manage-student', $student);
        $user = $request->user();
        $courses = Course::where('is_active', true)
            ->when(! $user->isAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->get();

        return view('student.edit', [
            'student' => $student,
            'courses' => $courses,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        Gate::authorize('manage-student', $student);
        $student->update($request->validated());

        return redirect()->route('students.show', $student)
            ->with('success', 'Student updated successfully!');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Student $student): RedirectResponse
    {
        Gate::authorize('manage-student', $student);
        $student->delete();

        return redirect()->route('students.index')
            ->with('success', 'Student deleted successfully!');
    }

    public function export(Request $request)
    {
        Gate::authorize('viewAnyStudent');
        $user = $request->user();

        $students = Student::query()->with('course')->latest()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->get();

        $filename = 'students_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($students) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['name', 'email', 'phone', 'address', 'date_of_birth', 'course_id', 'course_name']);
            foreach ($students as $student) {
                fputcsv($handle, [
                    $student->name,
                    $student->email,
                    $student->phone,
                    $student->address,
                    optional($student->date_of_birth)->format('Y-m-d'),
                    $student->course_id,
                    $student->course?->name,
                ]);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('createStudent');

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $path = $request->file('csv_file')->getRealPath();
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return back()->with('success', 'Could not read the CSV file.');
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return back()->with('success', 'The CSV file is empty.');
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        $index = array_flip($header);

        $required = ['name', 'email', 'date_of_birth'];
        foreach ($required as $column) {
            if (! array_key_exists($column, $index)) {
                fclose($handle);
                return back()->with('success', 'CSV must include columns: name, email, date_of_birth (optional: phone, address, course_id).');
            }
        }

        $user = $request->user();
        $created = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $name = trim((string) ($row[$index['name']] ?? ''));
            $email = trim((string) ($row[$index['email']] ?? ''));
            $dob = trim((string) ($row[$index['date_of_birth']] ?? ''));
            $phone = isset($index['phone']) ? trim((string) ($row[$index['phone']] ?? '')) : '';
            $address = isset($index['address']) ? trim((string) ($row[$index['address']] ?? '')) : '';
            $courseId = isset($index['course_id']) ? trim((string) ($row[$index['course_id']] ?? '')) : '';

            if ($name === '' || $email === '' || $dob === '') {
                $skipped++;
                continue;
            }

            $course = null;
            if ($courseId !== '') {
                $course = Course::where('id', $courseId)
                    ->where('is_active', true)
                    ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
                    ->first();
                if (! $course) {
                    $skipped++;
                    continue;
                }
            }

            $exists = Student::where('email', $email)->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            try {
                $user->students()->create([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'address' => $address !== '' ? $address : null,
                    'date_of_birth' => $dob,
                    'course_id' => $course?->id,
                ]);
                $created++;
            } catch (\Throwable $e) {
                $skipped++;
            }
        }

        fclose($handle);

        return redirect()->route('students.index')
            ->with('success', "CSV import complete. Created: {$created}, Skipped: {$skipped}.");
    }
}
