<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workshop 2')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<x-navbar />
<main class="container">
    @if(session('success'))
        <p class="notice"><strong>{{ session('success') }}</strong></p>
    @endif
    @yield('content')
</main>
</body>
</html>
