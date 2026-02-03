@extends('layouts.app')

@section('content')
  <h2>CSRF Test</h2>

  <form method="POST" action="/csrf-test">
    @csrf

    <label>
      Name:
      <input type="text" name="name" value="Lawrence">
    </label>

    <button type="submit">Submit</button>
  </form>

  <hr>

  <p>Manual negative test:</p>
  <form method="POST" action="/csrf-test">
    <label>
      Name:
      <input type="text" name="name" value="No Token">
    </label>
    <button type="submit">Submit without CSRF token</button>
  </form>
@endsection
