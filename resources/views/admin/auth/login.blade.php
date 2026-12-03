@extends('layouts.admin')

@section('title', 'Вход в панель управления')

@section('content')
<div class="login-box">
    <div class="card">
        <h1 style="margin-top: 0; font-size: 20px;">Вход в админ-панель</h1>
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
                    required
                >
                @error('password')
                    <div class="field-error">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%;">Войти</button>
        </form>
    </div>
</div>
@endsection
