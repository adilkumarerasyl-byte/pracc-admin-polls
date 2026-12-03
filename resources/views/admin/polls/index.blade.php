@extends('layouts.admin')

@section('title', 'Опросы')

@section('content')
<div class="page-header">
    <div>
        <h1>Опросы</h1>
        <p class="page-subtitle">Управление опросами, публикацией, короткими ссылками и статистикой.</p>
    </div>
    @if(auth()->user()->isAdmin())
        <a href="{{ route('admin.polls.create') }}" class="btn btn-primary btn-pill">+ Создать опрос</a>
    @endif
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.polls.index') }}" class="filter-bar">
        <div class="form-group">
            <label for="search">Поиск по заголовку</label>
            <input id="search" type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Введите название...">
        </div>

        <div class="form-group">
            <label for="category_id">Категория</label>
            <select id="category_id" name="category_id" class="form-control">
                <option value="">Все категории</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>
                        {{ $category->title }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="status">Статус</label>
            <select id="status" name="status" class="form-control">
                <option value="">Все статусы</option>
                <option value="draft" @selected(request('status') === 'draft')>Черновик</option>
                <option value="published" @selected(request('status') === 'published')>Опубликован</option>
                <option value="closed" @selected(request('status') === 'closed')>Закрыт</option>
            </select>
        </div>

        <div class="form-group">
            <label for="sort">Сортировка</label>
            <select id="sort" name="sort" class="form-control">
                <option value="created_desc" @selected($sort === 'created_desc')>Сначала новые</option>
                <option value="created_asc" @selected($sort === 'created_asc')>Сначала старые</option>
                <option value="responses_desc" @selected($sort === 'responses_desc')>Больше ответов</option>
                <option value="responses_asc" @selected($sort === 'responses_asc')>Меньше ответов</option>
            </select>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Применить</button>
            <a href="{{ route('admin.polls.index') }}" class="btn">Сбросить</a>
        </div>
    </form>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Заголовок</th>
                <th>Категория</th>
                <th>Статус</th>
                <th>Период ({{ \App\Support\FormatHelper::timezone() }})</th>
                <th>Ответов</th>
                <th>Создан</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse($polls as $poll)
                <tr>
                    <td>{{ $poll->id }}</td>
                    <td>
                        <strong>{{ $poll->title }}</strong>
                        @if($poll->shuffle_options)
                            <div><span class="badge badge-info">Перемешивание вариантов</span></div>
                        @endif
                    </td>
                    <td>{{ $poll->category?->title ?? '—' }}</td>
                    <td>
                        <span class="badge badge-{{ $poll->status }}">{{ $poll->statusLabel() }}</span>
                    </td>
                    <td style="font-size: 12px; white-space: nowrap;">
                        С: {{ \App\Support\FormatHelper::formatDateTime($poll->starts_at) }}<br>
                        По: {{ \App\Support\FormatHelper::formatDateTime($poll->ends_at) }}
                    </td>
                    <td>{{ $poll->responses_count }}</td>
                    <td style="white-space: nowrap;">{{ \App\Support\FormatHelper::formatDateTime($poll->created_at) }}</td>
                    <td>
                        <div class="actions">
                            <a href="{{ route('admin.polls.edit', $poll) }}" class="btn btn-sm">
                                {{ auth()->user()->isAdmin() ? 'Редактировать' : 'Просмотр' }}
                            </a>
                            <a href="{{ route('admin.polls.links.index', $poll) }}" class="btn btn-sm">Ссылки</a>
                            <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-sm">Ответы</a>
                            <a href="{{ route('admin.polls.stats.show', $poll) }}" class="btn btn-sm">Статистика</a>

                            @if(auth()->user()->isAdmin())
                                @if($poll->status === 'draft' || ($poll->status === 'closed' && ($poll->ends_at === null || $poll->ends_at->isFuture())))
                                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                                        @csrf
                                        <input type="hidden" name="status" value="published">
                                        <button type="submit" class="btn btn-sm btn-primary">Опубликовать</button>
                                    </form>
                                @endif
                                @if($poll->status === 'published')
                                    <form method="POST" action="{{ route('admin.polls.status', $poll) }}" class="inline-form">
                                        @csrf
                                        <input type="hidden" name="status" value="closed">
                                        <button type="submit" class="btn btn-sm">Закрыть</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.polls.copy', $poll) }}" class="inline-form">
                                    @csrf
                                    <button type="submit" class="btn btn-sm">Копировать</button>
                                </form>
                                <form method="POST" action="{{ route('admin.polls.destroy', $poll) }}" class="inline-form" onsubmit="return confirm('Удалить опрос? Восстановление невозможно.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">Опросы не найдены.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
</div>
@endsection
