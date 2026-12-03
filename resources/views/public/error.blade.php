@extends('layouts.public')

@section('title', $title ?? 'Опрос недоступен')

@section('content')
<div class="card" style="text-align: center; padding: 36px 24px;">
    <h1 style="margin-top: 0;">{{ $message ?? 'Опрос недоступен' }}</h1>
</div>
@endsection
