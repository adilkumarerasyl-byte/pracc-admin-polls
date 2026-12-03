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
        <div class="topbar-inner">
            <div class="topbar-left">
                <a href="{{ route('admin.polls.index') }}" class="brand">
                    <span class="brand-icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                            <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                            <line x1="12" y1="22.08" x2="12" y2="12"/>
                        </svg>
                    </span>
                    <span>Admin Polls</span>
                </a>
                <nav class="nav-links">
                    <a href="{{ route('admin.polls.index') }}" class="{{ request()->routeIs('admin.polls.*') && !request()->routeIs('admin.polls.deleted') ? 'active' : '' }}">Опросы</a>
                    <a href="{{ route('admin.polls.deleted') }}" class="{{ request()->routeIs('admin.polls.deleted') ? 'active' : '' }}">Удалённые</a>
                    <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">Категории</a>
                    <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}">Журнал</a>
                    @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.api-tokens.index') }}" class="{{ request()->routeIs('admin.api-tokens.*') ? 'active' : '' }}">
                            API-токены
                            <span class="nav-pill">REST</span>
                        </a>
                    @endif
                </nav>
            </div>
            <div class="topbar-right">
                <span class="user-chip">{{ auth()->user()->name }} ({{ auth()->user()->isAdmin() ? 'Администратор' : 'Аналитик' }})</span>
                <form method="POST" action="{{ route('admin.logout') }}" class="inline-form">
                    @csrf
                    <button type="submit" class="btn-link">Выйти</button>
                </form>
            </div>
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
                <div>
                    Короткая ссылка создана:
                    <strong class="code-mono">{{ session('created_short_link_url') }}</strong>
                </div>
            </div>
        @endif
        @if(session('created_api_token'))
            <div class="alert alert-warning">
                <div>
                    API-токен создан. Скопируйте его сейчас — повторно он показан не будет:<br>
                    <strong class="code-mono">{{ session('created_api_token') }}</strong>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
