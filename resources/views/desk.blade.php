@extends('layout')
@section('title','案件一覧')
@section('content')
@php($admin = auth()->user()->is_admin)
@php($current = collect($months)->last())
<section id="projects">
    <div class="bar">
        <h1>{{ $admin ? '全案件' : '自分の担当案件' }}</h1>
        @if($admin)<a class="primary" href="/new">案件を登録</a>@endif
    </div>
    <div class="summary">
        <details @if(request()->has('alerts_page')) open @endif>
            <summary>期限アラート <strong>{{ $alerts->total() }}件</strong>　<span>通知例を確認</span></summary>
            <p class="hint">未完了で納期が過ぎた案件と、今日から3日先までの案件です。実際には送信されません。</p>
            @forelse($alerts as $a)
            <details class="alert-item">
                <summary><strong>{{ $a->alert() }}</strong>　{{ $a->due }}　{{ $a->title }}（{{ $a->owner->name }}）</summary>
                <p>メール宛先　{{ $a->owner->email }}<br>件名　【{{ $a->alert() }}】{{ $a->title }}<br>
                {{ $a->owner->name }}さん、納期は{{ $a->due }}です。進捗の確認をお願いします。</p>
                <p>チャット　＠{{ $a->owner->name }} 「{{ $a->title }}」は現在{{ $a->progress }}%です。</p>
                <a href="/projects/{{ $a->id }}">案件を確認</a>
            </details>
            @empty<p>対象案件はありません。</p>@endforelse
            @if($alerts->hasPages())
            <div class="pages">
                @if($alerts->previousPageUrl())<a href="{{ $alerts->previousPageUrl() }}">前の通知</a>@endif
                {{ $alerts->currentPage() }} / {{ $alerts->lastPage() }}
                @if($alerts->nextPageUrl())<a href="{{ $alerts->nextPageUrl() }}">次の通知</a>@endif
            </div>
            @endif
        </details>
        <a href="#sales">今月の売上 <strong>¥{{ number_format($current->sales) }}</strong>　完了 {{ $current->qty }}件</a>
    </div>
    <form class="filters" method="get" action="/" aria-label="案件の絞り込み">
        <label>案件名・取引先<input type="search" name="q" placeholder="キーワードを入力" maxlength="100" value="{{ request('q') }}"></label>
        <label>ステータス<select name="stage"><option value="">すべて</option>
        @foreach(['未着手','進行中','完了'] as $s)<option @selected(request('stage')===$s)>{{ $s }}</option>@endforeach
        </select></label>
        <label>担当者<select name="owner"><option value="">すべて</option>
        @foreach($owners as $u)<option value="{{ $u->id }}" @selected(request('owner')==$u->id)>{{ $u->name }}</option>@endforeach
        </select></label>
        <label>納期（開始）<input type="date" name="from" value="{{ request('from') }}"></label>
        <label>納期（終了）<input type="date" name="to" value="{{ request('to') }}"></label>
        <div class="actions"><button class="secondary">検索</button><a href="/">条件を解除</a></div>
    </form>
    <div class="bar results">
        <h2>案件一覧 <span>{{ number_format($projects->total()) }}件</span></h2>
        @if($admin)<a href="{{ url('/csv').'?'.http_build_query(request()->only(['q','stage','owner','from','to'])) }}">検索結果をCSV出力</a>@endif
    </div>
    <table class="records" aria-label="案件一覧">
        <thead><tr><th>案件名 / 取引先</th><th>担当者</th><th>納期</th><th>進捗</th><th class="num">税込金額</th><th>{{ $admin ? '編集・帳票出力' : '操作' }}</th></tr></thead>
        <tbody>
        @forelse($projects as $p)
        <tr>
            <td><a class="subject" href="/projects/{{ $p->id }}">{{ $p->title }}</a><small>{{ $p->client }}</small></td>
            <td data-label="担当者">{{ $p->owner->name }}</td>
            <td data-label="納期"><time datetime="{{ $p->due }}">{{ str_replace('-','/',$p->due) }}</time>
                @if($p->alert())<small class="warning">{{ $p->alert() }}</small>@endif
            </td>
            <td data-label="進捗"><div class="progress"><span>{{ $p->stage() }}</span><span>{{ $p->progress }}%</span></div></td>
            <td data-label="税込" class="num">¥{{ number_format($p->amount) }}</td>
            <td><div class="actions"><a href="/projects/{{ $p->id }}">編集</a>
                @if($admin)
                    @include('documents',['item'=>$p])
                @endif
            </div></td>
        </tr>
        @empty<tr><td colspan="6">該当案件はありません。検索条件を変更してください。</td></tr>@endforelse
        </tbody>
    </table>
    @if($projects->hasPages())
    <div class="pages">
        @if($projects->previousPageUrl())<a href="{{ $projects->previousPageUrl() }}">前へ</a>@endif
        {{ $projects->currentPage() }} / {{ $projects->lastPage() }}
        @if($projects->nextPageUrl())<a href="{{ $projects->nextPageUrl() }}">次へ</a>@endif
    </div>
    @endif
</section>
<section id="sales">
    @php($maxSales = max(1, collect($months)->max('sales')))
    @php($maxCount = max(1, collect($months)->max('qty')))
    <div class="bar"><h2>月別売上と完了件数</h2><a href="#projects">案件一覧に戻る</a></div>
    <p class="hint" id="sales-scope">
        {{ array_key_first($months) }} 〜 {{ array_key_last($months) }}（直近6か月）<br>
        このデモでは案件数を「完了案件数」と仮定し、閲覧できる案件の税込金額と件数を完了月ごとに集計します。
        一覧の検索条件は反映されません。横棒は売上・件数それぞれの期間内最大値を基準にしています。
    </p>
    <table class="totals" aria-label="月別売上と完了件数" aria-describedby="sales-scope">
        <thead><tr><th scope="col">完了月</th><th scope="col" class="num">売上（税込）</th><th scope="col" class="num">完了案件数</th></tr></thead>
        <tbody>
        @foreach(array_reverse($months, true) as $month => $m)
        <tr>
            <th scope="row">{{ $month }}</th>
            <td class="num">
                ¥{{ number_format($m->sales) }}
                <div class="track" aria-hidden="true"><div style="width:{{ round(100 * $m->sales / $maxSales, 2) }}%"></div></div>
            </td>
            <td class="num">
                {{ number_format($m->qty) }}件
                <div class="track" aria-hidden="true"><div style="width:{{ round(100 * $m->qty / $maxCount, 2) }}%"></div></div>
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
</section>
@endsection
