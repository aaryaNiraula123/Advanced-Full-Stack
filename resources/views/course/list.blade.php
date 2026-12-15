@extends('layouts.app')
@section('title', 'Courses')
@section('content')
    <h1>Courses</h1>

    <a href="{{ route('courses.create') }}" class="btn">Create Course</a>

    <div class="form-group">
        <label for="course-search">Search Courses</label>
        <input
            type="search"
            id="course-search"
            placeholder="Search by course name..."
        >
        <small id="course-search-status" class="hint" style="display:none;"></small>
    </div>

    <table border="1" cellpadding="10">
        <thead><tr><th>ID</th><th>Name</th><th>Duration</th><th>Fee</th><th>Difficulty</th><th>Actions</th></tr></thead>
        <tbody id="course-results">
        @forelse($courses as $course)
            <tr>
                <td>{{ $course->id }}</td>
                <td>{{ $course->name }}</td>
                <td>{{ $course->duration }}</td>
                <td>Rs. {{ number_format($course->fee, 2) }}</td>
                <td>{{ $course->difficulty }}</td>
                <td>
                    <a href="{{ route('courses.show', $course) }}">View</a>
                    @can('manage-course', $course)
                        <a href="{{ route('courses.edit', $course) }}">Edit</a>
                        <form action="{{ route('courses.destroy', $course) }}" method="POST" class="inline-form" onsubmit="return confirm('Are you sure you want to delete this record?')" style="display:inline">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn">Delete</button>
                        </form>
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">No courses found.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

<script>
const searchInput = document.querySelector('#course-search');
const courseResults = document.querySelector('#course-results');
const searchStatus = document.querySelector('#course-search-status');

let searchTimeout = null;
let courseController = null;

async function searchCourses(search) {
    // Abort the previous request if it is still running.
    if (courseController) {
        courseController.abort();
    }
    courseController = new AbortController();

    const params = new URLSearchParams();
    params.set('search', search);

    try {
        searchStatus.style.display = 'inline';
        searchStatus.textContent = 'Searching...';

        const response = await fetch(`{{ route('courses.search') }}?${params.toString()}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: courseController.signal,
        });

        if (!response.ok) {
            throw new Error(`Server error: ${response.status}`);
        }

        const data = await response.json();
        const courses = Array.isArray(data.courses) ? data.courses : [];

        if (courses.length === 0) {
            courseResults.innerHTML = `
                <tr>
                    <td colspan="6">No courses found.</td>
                </tr>
            `;
        } else {
            courseResults.innerHTML = courses.map(buildTableRow).join('');
        }

        searchStatus.style.display = 'none';
        searchStatus.textContent = '';
    } catch (error) {
        if (error.name === 'AbortError') {
            return;
        }
        console.error(error);
        searchStatus.style.display = 'inline';
        searchStatus.textContent = 'Could not load courses. Please try again.';
        courseResults.innerHTML = `
            <tr>
                <td colspan="6">Failed to load courses.</td>
            </tr>
        `;
    }
}

searchInput.addEventListener('input', function () {
    // Debounce: wait for a short pause before sending request.
    clearTimeout(searchTimeout);
    const value = this.value;
    searchTimeout = setTimeout(() => {
        searchCourses(value);
    }, 300);
});

function buildTableRow(course) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fee = Number(course.fee).toFixed(2);
    const name = escapeHtml(course.name ?? '');
    const difficulty = escapeHtml(course.difficulty ?? '');

    const manageActions = course.can_manage ? `
        <a href="/courses/${course.id}/edit">Edit</a>
        <form action="/courses/${course.id}" method="POST" class="inline-form" onsubmit="return confirm('Are you sure you want to delete this record?')" style="display:inline">
            <input type="hidden" name="_token" value="${csrfToken}" autocomplete="off">
            <input type="hidden" name="_method" value="DELETE">
            <button type="submit" class="btn">Delete</button>
        </form>
    ` : '';

    return `
<tr>
    <td>${course.id}</td>
    <td>${name}</td>
    <td>${course.duration ?? ''}</td>
    <td>Rs. ${fee}</td>
    <td>${difficulty}</td>
    <td>
        <a href="/courses/${course.id}">View</a>
        ${manageActions}
    </td>
</tr>`;
}

function escapeHtml(value) {
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
</script>
@endsection
