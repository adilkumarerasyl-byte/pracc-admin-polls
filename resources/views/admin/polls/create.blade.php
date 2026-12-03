@extends('layouts.admin')

@section('title', 'Создание опроса')

@section('content')
<div class="page-header">
    <h1>Новый опрос</h1>
    <a href="{{ route('admin.polls.index') }}" class="btn">Назад к списку</a>
</div>

<form method="POST" action="{{ route('admin.polls.store') }}" id="poll-form">
    @csrf
    @include('admin.polls._form', [
        'poll' => null,
        'canEditStructure' => true,
        'canReorderAndChangeCategory' => true,
        'isReadOnlyUser' => false,
    ])
    <div style="margin-top: 16px;">
        <button type="submit" class="btn btn-primary">Создать опрос (черновик)</button>
    </div>
</form>
@endsection
