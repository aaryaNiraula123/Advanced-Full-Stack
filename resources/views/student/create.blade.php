@extends('layouts.app')
@section('title', 'Create Student')
@section('content')
    <div class="page-header">
        <div>
            <h1>Create Student</h1>
            <p class="hint">Add a new student to your records.</p>
        </div>
        <a href="{{ route('students.index') }}" class="button-secondary">Back to Students</a>
    </div>

    <div class="form-card">
        @include('partials.errors')
        <form action="{{ route('students.store') }}" method="POST">
            @csrf
            @include('student._form')
            <div class="form-actions">
                <button type="submit">Create Student</button>
                <a href="{{ route('students.index') }}" class="button-secondary">Cancel</a>
            </div>
        </form>
    </div>
@endsection
