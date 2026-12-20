@extends('layout')
@section('title','ログイン')
@section('content')
<section class="login">
    <h1>案件管理にログイン</h1>
    <p>架空のデータを使ったデモです。管理者は全案件、スタッフは自分の担当案件を確認できます。</p>
    <form method="post" action="/login">
        @csrf
        <label>デモアカウント<select name="email">
            <option value="admin@example.test">青木 葵（管理者）</option>
            <option value="sato@example.test">佐藤 海（スタッフ）</option>
            <option value="mori@example.test">森 花（スタッフ）</option>
        </select></label>
        <label>パスワード<input type="password" name="password" required autocomplete="current-password"></label>
        <p class="hint">初期データ作成時に設定したデモ専用パスワードを入力してください。</p>
        <button class="primary">ログイン</button>
    </form>
</section>
@endsection
