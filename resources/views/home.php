@extends('layouts.app')

@section('content')
  <p>Hi, <strong>{{ $name }}</strong>!</p>

  <p>
    User URL: <a href="{{ route('users.show', ['id' => 42]) }}">User 42</a>
  </p>

  @include('partials.note', ['text' => 'This is an included partial.'])
@endsection
