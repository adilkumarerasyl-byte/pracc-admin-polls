@extends('layouts.admin')

@section('title', 'Удалённые опросы')

@section('content')
<div class="page-header">
    <h1>Удалённые опросы (только просмотр)</h1>
    <a href="{{ route('admin.polls.index') }}" class="btn">К активным опросам</a>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Заголовок</th>
                <th>Категория</th>
                <th>Ответов</th>
                <th>Удалён ({{ \App\Support\FormatHelper::timezone() }})</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse($polls as $poll)
                <tr>
                    <td>{{ $poll->id }}</td>
                    <td>{{ $poll->title }}</td>
                    <td>{{ $poll->category?->title ?? '—' }}</td>
                    <td>{{ $poll->responses_count }}</td>
                    <td>{{ \App\Support\FormatHelper::formatDateTime($poll->deleted_at) }}</td>
                    <td>
                        <div class="actions">
                            <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-sm">Ответы</a>
                            <a href="{{ route('admin.polls.stats.show', $poll) }}" class="btn btn-sm">Статистика</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">Удалённых опросов нет.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
</div>
@endsection
