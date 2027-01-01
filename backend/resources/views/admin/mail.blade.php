@extends('admin.layout')
@section('content')
<div class="admin-heading"><div><h1>{{ $title }}</h1><p>Şifre sıfırlama, hesap güvenliği ve destek e-postaları bu ayarlarla gönderilir.</p></div></div>

<form class="panel fields" method="post" action="{{ route('admin.mail.update') }}">
    @csrf
    <h2>SMTP ayarları</h2>
    <div class="field-grid">
        <label>SMTP sunucusu<input name="host" required maxlength="253" autocapitalize="none" spellcheck="false" value="{{ old('host', $smtp['host']) }}"></label>
        <label>Port<input name="port" type="number" min="1" max="65535" required value="{{ old('port', $smtp['port']) }}"></label>
        <label>Güvenlik<select name="encryption" required>@foreach(\App\Administration\MailSettings::ENCRYPTION as $key => $label)<option value="{{ $key }}" @selected(old('encryption', $smtp['encryption']) === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>Kullanıcı adı<input name="username" required maxlength="254" autocomplete="off" autocapitalize="none" spellcheck="false" value="{{ old('username', $smtp['username']) }}"></label>
        <label>Şifre<input name="password" type="password" maxlength="200" autocomplete="new-password" @required(! $smtp['has_password']) placeholder="{{ $smtp['has_password'] ? 'Kayıtlı. Değiştirmek için yenisini yaz.' : '' }}"></label>
        <label>Gönderici adresi<input name="from_address" type="email" required maxlength="254" value="{{ old('from_address', $smtp['from_address']) }}"></label>
        <label>Gönderici adı<input name="from_name" required maxlength="80" value="{{ old('from_name', $smtp['from_name']) }}"></label>
    </div>
    <p>Şifre şifrelenerek saklanır ve burada gösterilmez. Boş bırakırsan kayıtlı şifre kullanılmaya devam eder.</p>
    <button class="button">Kaydet</button>
</form>

<form class="panel fields" method="post" action="{{ route('admin.mail.test') }}">
    @csrf
    <h2>Test e-postası</h2>
    <p>Kaydedilmiş ayarlarla hemen gönderilir. Yukarıda değişiklik yaptıysan önce kaydet.</p>
    <label>Alıcı<input name="test_email" type="email" required maxlength="254" value="{{ old('test_email', auth('admin')->user()->email) }}"></label>
    <button class="button">Test e-postası gönder</button>
</form>
@endsection
