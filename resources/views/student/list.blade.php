@extends('layouts.app')
@section('title', 'Students')
@section('content')
    <h1>Students</h1>

    @can('createStudent')
        <div class="page-actions">
            <a href="{{ route('students.create') }}" class="btn">Create Student</a>

            <div class="csv-actions">
                <a href="{{ route('students.export') }}" class="button-secondary">Export CSV</a>
                <form action="{{ route('students.import') }}" method="POST" enctype="multipart/form-data" class="import-form">
                    @csrf
                    <label class="file-input-wrap">
                        <span class="file-input-label">Import CSV file</span>
                        <input type="file" name="csv_file" accept=".csv,text/csv" required>
                    </label>
                    <button type="submit" class="btn">Import CSV</button>
                </form>
            </div>
        </div>
        <p class="hint import-hint">Export downloads your students as CSV. Import accepts: <code>name,email,phone,address,date_of_birth,course_id</code> (phone/address/course_id optional). Date: <code>YYYY-MM-DD</code>.</p>
    @endcan

    <div class="form-group">
        <label for="student-search">Search Students</label>
        <input
            type="search"
            id="student-search"
            placeholder="Search students..."
        >
        <small id="student-search-status" class="hint" style="display:none;"></small>
    </div>

    <table border="1" cellpadding="10">
        <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Address</th><th>Age</th><th>Course</th><th>Actions</th></tr></thead>
        <tbody id="student-table-body">
            {{-- Students will be loaded using Fetch API --}}
        </tbody>
    </table>

    <div id="student-pagination" style="margin-top: 12px;">
        <button type="button" id="student-previous" disabled>Previous</button>
        <span id="student-page">Page 1</span>
        <button type="button" id="student-next">Next</button>
    </div>

<script>
let currentStudentPage = 1;
let lastStudentPage = 1;
let studentController = null;
let studentSearchTimeout = null;

async function loadStudents(page = 1) {
    // Abort the previous request if a new one starts.
    if (studentController) {
        studentController.abort();
    }
    studentController = new AbortController();

    const search = document.querySelector('#student-search').value;
    const params = new URLSearchParams();
    params.set('search', search);
    params.set('page', String(page));

    const status = document.querySelector('#student-search-status');

    try {
        status.style.display = 'inline';
        status.textContent = 'Loading...';

        const response = await fetch(`{{ route('students.data') }}?${params.toString()}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: studentController.signal,
        });

        if (!response.ok) {
            throw new Error(`Server error: ${response.status}`);
        }

        const data = await response.json();

        currentStudentPage = Number(data.current_page || 1);
        lastStudentPage = Number(data.last_page || 1);

        renderStudents(data);
        updateStudentPagination(currentStudentPage, lastStudentPage);

        status.style.display = 'none';
        status.textContent = '';
    } catch (error) {
        if (error.name === 'AbortError') {
            return;
        }
        console.error(error);
        status.style.display = 'inline';
        status.textContent = 'Could not load students. Please try again.';
        document.querySelector('#student-table-body').innerHTML = `
            <tr>
                <td colspan="8">Failed to load students.</td>
            </tr>
        `;
    }
}

function renderStudents(data) {
    const tbody = document.querySelector('#student-table-body');
    let studentTableRows = '';
    const students = Array.isArray(data.students) ? data.students : [];

    if (students.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8">No students found.</td>
            </tr>
        `;
        return;
    }

    students.forEach(student => {
        const manageActions = student.can_manage ? `
                    <a href="/students/${student.id}/edit">Edit</a>
                    <form action="/students/${student.id}" method="POST" class="inline-form" onsubmit="return confirm('Are you sure you want to delete this record?')" style="display:inline">
                        <input type="hidden" name="_token" value="${getCsrfToken()}" autocomplete="off">
                        <input type="hidden" name="_method" value="DELETE">
                        <button type="submit" class="btn">Delete</button>
                    </form>
        ` : '';

        studentTableRows += `
            <tr>
                <td>${student.id}</td>
                <td>${escapeHtml(student.name ?? '')}</td>
                <td>${escapeHtml(student.email ?? '')}</td>
                <td>${escapeHtml(student.phone ?? '')}</td>
                <td>${escapeHtml(student.address ?? '')}</td>
                <td>${student.age ?? ''}</td>
                <td>${escapeHtml(student.course_name ?? 'No course')}</td>
                <td>
                    <a href="/students/${student.id}">View</a>
                    ${manageActions}
                </td>
            </tr>
        `;
    });

    tbody.innerHTML = studentTableRows;
}

function updateStudentPagination(currentPage, lastPage) {
    const previousButton = document.querySelector('#student-previous');
    const nextButton = document.querySelector('#student-next');
    const pageLabel = document.querySelector('#student-page');

    // Disable Previous on the first page.
    previousButton.disabled = currentPage === 1;

    // Disable Next on the last page.
    nextButton.disabled = currentPage === lastPage;

    // Display the current page.
    pageLabel.textContent = `Page ${currentPage}`;
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function escapeHtml(value) {
    return String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

document.addEventListener('DOMContentLoaded', function () {
    // Load the first page of students using Fetch API.
    loadStudents(1);
});

document.querySelector('#student-next').addEventListener('click', function () {
    // Make sure the current page is not already the last page.
    if (currentStudentPage >= lastStudentPage) {
        return;
    }
    // Load the next page.
    loadStudents(currentStudentPage + 1);
});

document.querySelector('#student-previous').addEventListener('click', function () {
    // Make sure the current page is not page 1.
    if (currentStudentPage <= 1) {
        return;
    }
    // Load the previous page.
    loadStudents(currentStudentPage - 1);
});

document.querySelector('#student-search').addEventListener('input', function () {
    // Cancel the previous timeout.
    clearTimeout(studentSearchTimeout);

    // Start a new timeout. Searching always starts from page 1.
    studentSearchTimeout = setTimeout(() => {
        loadStudents(1);
    }, 300);
});
</script>
@endsection
