@extends('layouts.admin')

@section('title', 'API-токены')

@section('content')
<div class="page-header">
    <h1>API-токены</h1>
</div>

<div class="card">
    <h2 style="margin-top:0; font-size: 16px;">Создать токен</h2>
    <form method="POST" action="{{ route('admin.api-tokens.store') }}" class="filter-bar">
        @csrf
        <div class="form-group" style="flex: 1; min-width: 260px;">
            <label for="name">Название токена</label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control" maxlength="100" placeholder="Например: Дашборд аналитики" required>
            @error('name') <div class="field-error">{{ $message }}</div> @enderror
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Сгенерировать токен</button>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Название</th>
                <th>Создал</th>
                <th>Создан ({{ \App\Support\FormatHelper::timezone() }})</th>
                <th>Последнее использование</th>
                <th>Статус</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tokens as $token)
                <tr>
                    <td>{{ $token->id }}</td>
                    <td>{{ $token->name }}</td>
                    <td>{{ $token->user?->name ?? '—' }}</td>
                    <td style="white-space: nowrap;">{{ \App\Support\FormatHelper::formatDateTime($token->created_at) }}</td>
                    <td style="white-space: nowrap;">{{ \App\Support\FormatHelper::formatDateTime($token->last_used_at) }}</td>
                    <td>
                        @if($token->isRevoked())
                            <span class="badge badge-inactive">Отозван ({{ \App\Support\FormatHelper::formatDateTime($token->revoked_at) }})</span>
                        @else
                            <span class="badge badge-active">Активен</span>
                        @endif
                    </td>
                    <td>
                        @if(!$token->isRevoked())
                            <form method="POST" action="{{ route('admin.api-tokens.revoke', $token) }}" class="inline-form" onsubmit="return confirm('Отозвать токен?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">Отозвать</button>
                            </form>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">Токенов пока нет.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
