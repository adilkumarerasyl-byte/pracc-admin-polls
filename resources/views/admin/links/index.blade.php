@extends('layouts.admin')

@section('title', 'Короткие ссылки — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Короткие ссылки: {{ $poll->title }}</h1>
        <div class="help-text">Формат кода (вариант 4): 9 строчных согласных латинских букв.</div>
    </div>
    <div class="actions">
        <a href="{{ route('admin.polls.edit', $poll) }}" class="btn">К опросу</a>
        <a href="{{ route('admin.polls.index') }}" class="btn">Все опросы</a>
    </div>
</div>

@if(auth()->user()->isAdmin())
<div class="card">
    <h2 style="margin-top:0; font-size: 16px;">Создать короткую ссылку</h2>
    <form method="POST" action="{{ route('admin.polls.links.store', $poll) }}" class="form-row" style="align-items: flex-end;">
        @csrf
        <div class="form-group" style="flex: 2;">
            <label for="name">Название <span class="required-star">*</span></label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control" maxlength="64" placeholder="Например: Рассылка в Telegram" required>
            @error('name') <div class="field-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="max_responses">Лимит прохождений</label>
            <input id="max_responses" type="number" name="max_responses" value="{{ old('max_responses') }}" min="1" class="form-control" placeholder="Без лимита">
            @error('max_responses') <div class="field-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="expires_at">Срок действия ({{ \App\Support\FormatHelper::timezone() }})</label>
            <input id="expires_at" type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" class="form-control">
            @error('expires_at') <div class="field-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group" style="flex: 0 0 auto;">
            <button type="submit" class="btn btn-primary">Создать ссылку</button>
        </div>
    </form>
</div>
@endif

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>Название</th>
                <th>URL</th>
                <th>Переходы</th>
                <th>Прохождения</th>
                <th>Конверсия</th>
                <th>Остаток лимита</th>
                <th>Срок действия</th>
                <th>Статус</th>
                @if(auth()->user()->isAdmin())
                    <th>Действия</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($links as $link)
                <tr>
                    <td>{{ $link->name }}</td>
                    <td><a href="{{ $link->full_url }}" target="_blank" class="code-mono">{{ $link->full_url }}</a></td>
                    <td>{{ $link->clicks_count }}</td>
                    <td>{{ $link->responses_count }}</td>
                    <td>{{ $link->conversion_display }}</td>
                    <td>{{ $link->remaining_limit !== null ? $link->remaining_limit : '—' }}</td>
                    <td style="white-space: nowrap;">{{ \App\Support\FormatHelper::formatDateTime($link->expires_at) }}</td>
                    <td>
                        @php $st = $link->computed_status; @endphp
                        <span class="badge {{ $st === 'активна' ? 'badge-active' : ($st === 'неактивна' ? 'badge-inactive' : 'badge-warning') }}">
                            {{ $st }}
                        </span>
                    </td>
                    @if(auth()->user()->isAdmin())
                        <td>
                            <div class="actions">
                                <form method="POST" action="{{ route('admin.polls.links.toggle', [$poll, $link]) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="btn btn-sm">
                                        {{ $link->is_active ? 'Деактивировать' : 'Активировать' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.polls.links.destroy', [$poll, $link]) }}" class="inline-form" onsubmit="return confirm('Удалить короткую ссылку? Ответы пользователей сохранятся.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                                </form>
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="9">Коротких ссылок для этого опроса пока нет.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
