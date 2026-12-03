@extends('layouts.admin')

@section('title', 'Ответы — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Ответы: {{ $poll->title }}</h1>
        @if($poll->trashed())
            <div class="help-text">Опрос удалён (доступен только просмотр).</div>
        @endif
    </div>
    <div class="actions">
        <a href="{{ route('admin.polls.responses.export', array_merge(['poll' => $poll->id], array_filter($filters))) }}" class="btn btn-primary">Экспорт CSV</a>
        <a href="{{ route('admin.polls.stats.show', $poll) }}" class="btn">Статистика</a>
        @if(!$poll->trashed())
            <a href="{{ route('admin.polls.edit', $poll) }}" class="btn">К опросу</a>
        @endif
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.responses.index', $poll) }}" class="filter-bar">
        <div class="form-group">
            <label for="short_link_id">Короткая ссылка</label>
            <select id="short_link_id" name="short_link_id" class="form-control">
                <option value="">Все ссылки</option>
                @foreach($links as $link)
                    <option value="{{ $link->id }}" @selected((string) ($filters['short_link_id'] ?? '') === (string) $link->id)>
                        {{ $link->name }} ({{ $link->code }}){{ $link->trashed() ? ' [удалена]' : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="date_from">Дата с ({{ \App\Support\FormatHelper::timezone() }})</label>
            <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control">
        </div>

        <div class="form-group">
            <label for="date_to">Дата по ({{ \App\Support\FormatHelper::timezone() }})</label>
            <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control">
        </div>

        <div class="form-group" style="display:flex; align-items:center; height: 36px;">
            <label class="choice-label" style="margin:0; padding:0;">
                <input type="checkbox" name="suspicious" value="1" @checked(!empty($filters['suspicious']))>
                <span>Только подозрительные</span>
            </label>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Применить</button>
            <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn">Сбросить</a>
        </div>
    </form>
</div>

@forelse($responses as $response)
    @php
        $link = $response->shortLink;
        $answersByQuestion = $response->answers->keyBy('question_id');
    @endphp
    <div class="card">
        <div class="page-header" style="margin-bottom: 10px;">
            <div>
                <strong>Прохождение #{{ $response->id }}</strong>
                · {{ \App\Support\FormatHelper::formatDateTime($response->created_at, 'd.m.Y H:i:s') }} ({{ \App\Support\FormatHelper::timezone() }})
                · Длительность: <strong>{{ \App\Support\FormatHelper::formatDuration($response->duration_seconds) }}</strong>
                @if($response->is_suspicious)
                    <span class="badge badge-warning">Подозрительное</span>
                @endif
                @if($response->is_excluded)
                    <span class="badge badge-inactive">Исключено</span>
                @endif
            </div>
            @if(auth()->user()->isAdmin())
                <form method="POST" action="{{ route('admin.polls.responses.exclude', [$poll, $response]) }}" class="inline-form">
                    @csrf
                    <button type="submit" class="btn btn-sm {{ $response->is_excluded ? '' : 'btn-danger' }}">
                        {{ $response->is_excluded ? 'Вернуть в статистику' : 'Исключить' }}
                    </button>
                </form>
            @endif
        </div>

        <div class="help-text" style="margin-bottom: 12px;">
            Ссылка:
            @if($link)
                <strong>{{ $link->name }}</strong> (<span class="code-mono">{{ $link->code }}</span>)
                @if($link->trashed())
                    <span class="badge badge-inactive">ссылка удалена</span>
                @endif
            @else
                —
            @endif
            · IP: <span class="code-mono">{{ $response->ip_address }}</span>
            · User-Agent: <span class="code-mono">{{ $response->user_agent ?: '—' }}</span>
        </div>

        <div>
            @foreach($poll->questions as $qIndex => $question)
                @php $answer = $answersByQuestion->get($question->id); @endphp
                <div style="padding: 8px 0; border-top: 1px solid #eef2f7;">
                    <div style="font-weight: 600;">
                        {{ $qIndex + 1 }}. {{ $answer ? $answer->question_text_snapshot : $question->text }}
                    </div>
                    @if($answer === null)
                        <div class="help-text">Пропущено</div>
                    @elseif(in_array($answer->question_type_snapshot, ['single', 'multiple'], true))
                        @php
                            $selectedIds = $answer->selectedOptions->pluck('question_option_id')->map(fn ($id) => (int) $id)->all();
                            $selectedMap = $answer->selectedOptions->keyBy('question_option_id');
                            $displayed = $answer->displayed_options_snapshot;
                        @endphp
                        @if(is_array($displayed) && $displayed !== [])
                            <div style="margin-top: 4px; font-size: 13px;">
                                Порядок вариантов у респондента:
                                <ol style="margin: 4px 0 0 18px; padding: 0;">
                                    @foreach($displayed as $dispOpt)
                                        @php
                                            $optId = (int) ($dispOpt['id'] ?? 0);
                                            $isSelected = in_array($optId, $selectedIds, true);
                                            $optText = $isSelected && $selectedMap->has($optId)
                                                ? $selectedMap->get($optId)->option_text_snapshot
                                                : ($dispOpt['text'] ?? '');
                                        @endphp
                                        <li style="{{ $isSelected ? 'font-weight: 700; color: #065f46;' : 'color: #6b7280;' }}">
                                            {{ $optText }} @if($isSelected) ✓ @endif
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @else
                            <div style="margin-top: 4px;">
                                {{ $answer->selectedOptions->pluck('option_text_snapshot')->implode(' | ') }}
                            </div>
                        @endif
                    @elseif($answer->question_type_snapshot === 'scale')
                        <div style="margin-top: 4px;">Оценка: <strong>{{ $answer->scale_value }}</strong></div>
                    @else
                        <div style="margin-top: 4px; white-space: pre-wrap;">{{ $answer->text_value }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="card">Ответов по заданным фильтрам пока нет.</div>
@endforelse

{{ $responses->links() }}
@endsection
