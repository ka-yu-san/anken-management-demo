@extends('layout')
@section('title',$project->exists ? '案件を編集' : '案件を登録')
@section('content')
<section class="editor">
    <a href="/#projects">案件一覧に戻る</a>
    <h1>{{ $project->exists ? '案件を編集' : '案件を登録' }}</h1>
    @if(auth()->user()->is_admin && $project->exists)
    <div class="papers">
        <h2>帳票出力</h2>
        @include('documents',['item'=>$project])
        <span class="hint">帳票には保存済みの内容が反映されます。</span>
    </div>
    @endif
    <form method="post" action="/projects{{ $project->exists ? '/'.$project->id : '' }}">
        @csrf
        @if($project->exists)
            @method('PUT')
            <input type="hidden" name="lock_version" value="{{ old('lock_version', $project->lock_version) }}">
        @endif
        @if(auth()->user()->is_admin)
        <fieldset>
            <legend>案件情報</legend>
            <div class="fields">
                <label>案件名<input name="title" required maxlength="100" value="{{ old('title',$project->title) }}"></label>
                <label>取引先<input name="client" required maxlength="100" value="{{ old('client',$project->client) }}"></label>
                <label>担当者<select name="user_id" required>
                    @foreach($owners as $u)<option value="{{ $u->id }}" @selected(old('user_id',$project->user_id)==$u->id)>{{ $u->name }}</option>@endforeach
                </select></label>
                <label>納期<input name="due" type="date" required value="{{ old('due',$project->due) }}"></label>
                <label>税込金額（円）<input name="amount" type="number" required min="0" max="999999999" value="{{ old('amount',$project->amount) }}"></label>
            </div>
        </fieldset>
        @else
        <div class="readonly">
            <h2>{{ $project->title }}</h2><p>{{ $project->client }}　納期 {{ $project->due }}　税込 ¥{{ number_format($project->amount) }}</p>
        </div>
        @endif
        <fieldset>
            <legend>進捗とメモ</legend>
            <div class="rate">
                <label>進捗率（%）<input name="progress" type="number" min="0" max="100" required aria-describedby="rule" value="{{ old('progress',$project->progress ?? 0) }}"></label>
                <span class="hint" id="rule">0%は未着手、1〜99%は進行中、100%は完了です。<br>完了を取り消すと売上集計から外れます。</span>
            </div>
            <label>メモ（任意）<textarea rows="3" name="memo" maxlength="2000">{{ old('memo',$project->memo) }}</textarea></label>
        </fieldset>
        <div class="actions"><button class="primary">{{ $project->exists ? '変更を保存' : '案件を登録' }}</button><a href="/#projects">キャンセル</a></div>
    </form>
</section>
<script>
const form = document.querySelector('main form');
let changed = false;
form.addEventListener('input', () => changed = true);
form.addEventListener('submit', () => changed = false);
window.addEventListener('beforeunload', e => { if(changed){e.preventDefault();e.returnValue = '';} });
</script>
@endsection
