<nav>
    <div class="nav-inner">
        <a class="brand" href="{{ url('/') }}">Workshop</a>
        <div class="nav-links">
            @auth
                <a href="{{ route('courses.index') }}">Courses</a>
                <a href="{{ route('students.index') }}">Students</a>
                <span>{{ auth()->user()->name }}@if(auth()->user()->isAdmin()) (Admin)@endif</span>
                <form action="{{ route('logout') }}" method="POST" style="display:inline">
                    @csrf
                    <button type="submit">Log Out</button>
                </form>
            @endauth

            @guest
                <a href="{{ route('register') }}">Register</a>
                <a href="{{ route('login') }}">Login</a>
            @endguest
        </div>
    </div>
</nav>
