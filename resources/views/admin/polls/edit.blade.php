@extends('layouts.admin')

@section('title', 'Редактирование опроса')

@section('content')
<div class="page-header">
    <div>
        <h1>{{ $isReadOnlyUser ? 'Просмотр опроса' : 'Редактирование опроса' }}: {{ $poll->title }}</h1>
        <div class="help-text">
            Статус: <span class="badge badge-{{ $poll->status }}">{{ $poll->statusLabel() }}</span>
            @if($hasResponses)
                · Есть ответы ({{ $poll->responses()->count() }}) — разрешено менять только заголовок, описание, период и тексты вопросов/вариантов.
            @elseif(!$canEditStructure)
                · Опрос {{ mb_strtolower($poll->statusLabel()) }}, ответов нет — структура зафиксирована, можно менять метаданные, тексты и порядок вопросов/вариантов.
            @endif
        </div>
    </div>
    <div class="actions">
        <a href="{{ route('admin.polls.links.index', $poll) }}" class="btn">Короткие ссылки</a>
        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn">Ответы</a>
        <a href="{{ route('admin.polls.stats.show', $poll) }}" class="btn">Статистика</a>
        <a href="{{ route('admin.polls.index') }}" class="btn">К списку</a>
    </div>
</div>

@if(!$isReadOnlyUser)
    <div class="card">
        <div class="actions">
            @if($poll->status === 'draft' || ($poll->status === 'closed' && ($poll->ends_at === null || $poll->ends_at->isFuture())))
                <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                    @csrf
                    <input type="hidden" name="status" value="published">
                    <button type="submit" class="btn btn-primary">Опубликовать</button>
                </form>
            @endif
            @if($poll->status === 'published')
                <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                    @csrf
                    <input type="hidden" name="status" value="closed">
                    <button type="submit" class="btn">Закрыть опрос</button>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.polls.copy', $poll) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn">Копировать опрос</button>
            </form>
        </div>
    </div>
@endif

<form method="POST" action="{{ route('admin.polls.update', $poll) }}" id="poll-form">
    @csrf
    @method('PUT')
    @include('admin.polls._form', [
        'poll' => $poll,
        'canEditStructure' => $canEditStructure,
        'canReorderAndChangeCategory' => $canReorderAndChangeCategory,
        'isReadOnlyUser' => $isReadOnlyUser,
    ])
    @if(!$isReadOnlyUser)
        <div style="margin-top: 16px;">
            <button type="submit" class="btn btn-primary">Сохранить изменения</button>
        </div>
    @endif
</form>
@endsection
