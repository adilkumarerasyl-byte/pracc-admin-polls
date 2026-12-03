<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Polls') — Панель управления</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    @auth
    <header class="topbar">
        <div class="topbar-left">
            <a href="{{ route('admin.polls.index') }}" class="brand">Admin Polls</a>
            <nav class="nav-links">
                <a href="{{ route('admin.polls.index') }}" class="{{ request()->routeIs('admin.polls.*') && !request()->routeIs('admin.polls.deleted') ? 'active' : '' }}">Опросы</a>
                <a href="{{ route('admin.polls.deleted') }}" class="{{ request()->routeIs('admin.polls.deleted') ? 'active' : '' }}">Удалённые</a>
                <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">Категории</a>
                <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}">Журнал</a>
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('admin.api-tokens.index') }}" class="{{ request()->routeIs('admin.api-tokens.*') ? 'active' : '' }}">API-токены</a>
                @endif
            </nav>
        </div>
        <div class="topbar-right">
            <span>{{ auth()->user()->name }} ({{ auth()->user()->isAdmin() ? 'Администратор' : 'Аналитик' }})</span>
            <form method="POST" action="{{ route('admin.logout') }}" class="inline-form">
                @csrf
                <button type="submit" class="btn-link">Выйти</button>
            </form>
        </div>
    </header>
    @endauth

    <main class="container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if(session('created_short_link_url'))
            <div class="alert alert-info">
                Короткая ссылка создана:
                <strong class="code-mono">{{ session('created_short_link_url') }}</strong>
            </div>
        @endif
        @if(session('created_api_token'))
            <div class="alert alert-warning">
                API-токен создан. Скопируйте его сейчас — повторно он показан не будет:<br>
                <strong class="code-mono">{{ session('created_api_token') }}</strong>
            </div>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
