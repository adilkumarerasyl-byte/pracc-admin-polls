@extends('layouts.admin')

@section('title', 'Вход в панель управления')

@section('content')
<div class="login-shell">
    <div class="login-box">
        <div class="login-header">
            <span class="brand-icon" style="width: 34px; height: 34px;" aria-hidden="true">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                    <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                    <line x1="12" y1="22.08" x2="12" y2="12"/>
                </svg>
            </span>
            <h1>Вход в админ-панель</h1>
            <p>Admin Polls — система управления публичными опросами</p>
        </div>

        <div class="card">
            <form method="POST" action="{{ route('admin.login.submit') }}">
                @csrf

                <div class="form-group">
                    <label for="login">Логин</label>
                    <input
                        id="login"
                        type="text"
                        name="login"
                        value="{{ old('login') }}"
                        class="form-control"
                        placeholder="Введите логин"
                        required
                        autofocus
                    >
                    @error('login')
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <div class="form-group">
                    <label for="password">Пароль</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        class="form-control"
                        placeholder="Введите пароль"
                        required
                    >
                    @error('password')
                        <div class="field-error">{{ $message }}</div>
                    @enderror
                </div>

                <button type="submit" class="btn btn-primary btn-pill" style="width: 100%; margin-top: 6px;">Войти</button>
            </form>
        </div>
    </div>
</div>
@endsection
