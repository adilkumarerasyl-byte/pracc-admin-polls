@extends('layouts.admin')

@section('title', 'Журнал действий')

@section('content')
<div class="page-header">
    <h1>Журнал действий</h1>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.audit.index') }}" class="filter-bar">
        <div class="form-group">
            <label for="user_id">Пользователь</label>
            <select id="user_id" name="user_id" class="form-control">
                <option value="">Все</option>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>
                        {{ $user->name }} ({{ $user->login }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="entity_type">Сущность</label>
            <select id="entity_type" name="entity_type" class="form-control">
                <option value="">Все</option>
                @foreach($entityTypes as $typeKey => $typeLabel)
                    <option value="{{ $typeKey }}" @selected(request('entity_type') === $typeKey)>
                        {{ $typeLabel }} ({{ $typeKey }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="date_from">Дата с</label>
            <input id="date_from" type="date" name="date_from" value="{{ request('date_from') }}" class="form-control">
        </div>

        <div class="form-group">
            <label for="date_to">Дата по</label>
            <input id="date_to" type="date" name="date_to" value="{{ request('date_to') }}" class="form-control">
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Применить</button>
            <a href="{{ route('admin.audit.index') }}" class="btn">Сбросить</a>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>Дата и время ({{ \App\Support\FormatHelper::timezone() }})</th>
                <th>Пользователь</th>
                <th>IP</th>
                <th>Действие</th>
                <th>Сущность</th>
                <th>Старые значения</th>
                <th>Новые значения</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr>
                    <td style="white-space: nowrap;">{{ \App\Support\FormatHelper::formatDateTime($log->created_at, 'd.m.Y H:i:s') }}</td>
                    <td>{{ $log->user?->name ?? '—' }}</td>
                    <td class="code-mono">{{ $log->ip_address ?? '—' }}</td>
                    <td><span class="badge badge-info">{{ $log->action }}</span></td>
                    <td>{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                    <td>
                        @if($log->old_values !== null)
                            <pre class="code-mono" style="margin:0; white-space: pre-wrap;">{{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @if($log->new_values !== null)
                            <pre class="code-mono" style="margin:0; white-space: pre-wrap;">{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">Записи в журнале отсутствуют.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $logs->links() }}
</div>
@endsection
