<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title','案件管理') | 青葉制作室</title>
<link rel="stylesheet" href="/desk.css?v=4">
</head>
<body>
<header>
    <nav aria-label="メイン">
        <div class="brand">青葉制作室 <span>案件管理デモ</span></div>
        @auth
        <div class="menu">
            <a href="/#projects">案件一覧</a>
            <a href="/#sales">月別売上</a>
        </div>
        <form class="account" action="/logout" method="post">
            @csrf
            <span>{{ auth()->user()->name }}（{{ auth()->user()->is_admin ? '管理者' : 'スタッフ' }}）</span>
            <button class="text">ログアウト</button>
        </form>
        @endauth
    </nav>
</header>
<main>
    @if(session('saved'))<p class="notice" role="status">{{ session('saved') }}</p>@endif
    @if($errors->any())
    <div role="alert">
        <strong>入力内容をご確認ください。</strong>
        @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
    @endif
    @yield('content')
</main>
</body>
</html>
