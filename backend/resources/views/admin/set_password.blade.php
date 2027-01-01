@extends('admin.layout', ['title' => 'Parola belirle'])
@section('content')
<main class="login-panel">
    <a class="brand" href="/"><img src="{{ asset('web/logo-primary-light.png') }}" alt="SenMiydin?" width="180" height="60"></a>
    <h1>Yönetici parolanı belirle</h1>
    <p>{{ $admin->email }}</p>
    @include('admin.feedback')
    <form action="{{ $action }}" method="post" class="fields">
        @csrf
        <input type="hidden" name="username" autocomplete="username" value="{{ $admin->email }}">
        <label>Yeni parola (en az 10 karakter)<input name="password" type="password" autocomplete="new-password" minlength="10" maxlength="72" required autofocus></label>
        <label>Yeni parola, tekrar<input name="password_confirmation" type="password" autocomplete="new-password" minlength="10" maxlength="72" required></label>
        <button type="submit" class="button">Parolayı kaydet</button>
    </form>
</main>
@endsection
