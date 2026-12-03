@extends('layouts.admin')

@section('title', 'Статистика — ' . $poll->title)

@section('content')
<div class="page-header">
    <div>
        <h1>Статистика: {{ $poll->title }}</h1>
        <div class="help-text">
            Учтено прохождений (без исключённых): <strong>{{ $stats['poll']['responses_count'] }}</strong>
            @if($poll->trashed())
                · Опрос удалён (только просмотр)
            @endif
        </div>
    </div>
    <div class="actions">
        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn">Ответы</a>
        @if(!$poll->trashed())
            <a href="{{ route('admin.polls.edit', $poll) }}" class="btn">К опросу</a>
        @endif
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.stats.show', $poll) }}" class="filter-bar">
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

        <div>
            <button type="submit" class="btn btn-primary">Применить</button>
            <a href="{{ route('admin.polls.stats.show', $poll) }}" class="btn">Сбросить</a>
        </div>
    </form>
</div>

@foreach($stats['questions'] as $qIndex => $q)
    <div class="card">
        <h2 style="margin-top:0; font-size: 17px;">
            {{ $qIndex + 1 }}. {{ $q['text'] }}
            <span class="help-text" style="font-weight: 400;">
                — ответили {{ $q['answered'] }}
                @if(!$q['is_required'])
                    · пропущено {{ $q['skipped'] }}
                @endif
            </span>
        </h2>

        @if($q['type'] === 'single')
            @foreach($q['options'] as $opt)
                <div style="margin-bottom: 10px;">
                    <div style="display:flex; justify-content:space-between;">
                        <span>{{ $opt['text'] }}</span>
                        <strong>{{ \App\Support\FormatHelper::pluralizeAnswers($opt['count']) }} ({{ $opt['percent'] }} %)</strong>
                    </div>
                    <div class="stat-bar-bg">
                        <div class="stat-bar-fill" style="width: {{ $opt['percent'] }}%;"></div>
                    </div>
                </div>
            @endforeach
        @elseif($q['type'] === 'multiple')
            <div class="help-text" style="margin-bottom: 10px;">
                Процент рассчитывается от числа респондентов, ответивших на этот вопрос (сумма процентов может превышать 100 %).
            </div>
            @foreach($q['options'] as $opt)
                <div style="margin-bottom: 10px;">
                    <div style="display:flex; justify-content:space-between;">
                        <span>{{ $opt['text'] }}</span>
                        <strong>{{ \App\Support\FormatHelper::pluralizeAnswers($opt['count']) }} ({{ $opt['percent'] }} %)</strong>
                    </div>
                    <div class="stat-bar-bg">
                        <div class="stat-bar-fill" style="width: {{ min(100, $opt['percent']) }}%;"></div>
                    </div>
                </div>
            @endforeach
        @elseif($q['type'] === 'scale')
            <div style="margin-bottom: 12px;">
                Среднее: <strong>{{ $q['average'] !== null ? number_format((float) $q['average'], 2, '.', '') : '—' }}</strong>
                · Медиана: <strong>{{ $q['median'] ?? '—' }}</strong>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Значение</th>
                        <th>Количество ответов</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($q['distribution'] as $val => $cnt)
                        <tr>
                            <td>{{ $val }}</td>
                            <td>{{ \App\Support\FormatHelper::pluralizeAnswers($cnt) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @elseif($q['type'] === 'text')
            @if(empty($q['latest_answers']))
                <div class="help-text">Текстовых ответов пока нет.</div>
            @else
                <div class="help-text" style="margin-bottom: 8px;">Последние {{ count($q['latest_answers']) }} ответов:</div>
                <ul style="margin:0; padding-left: 20px;">
                    @foreach($q['latest_answers'] as $textAnswer)
                        <li style="margin-bottom: 6px; white-space: pre-wrap;">{{ $textAnswer }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
@endforeach
@endsection
