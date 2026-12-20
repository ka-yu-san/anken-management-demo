@extends('layout')
@section('title','案件の更新を確認')
@section('content')
<section class="editor">
    <h1>ほかの画面で案件が更新されました</h1>
    <p role="alert">今回の入力は保存されていません。下の表で違いを確認してください。</p>
    <h2>{{ $latest->title }}</h2>
    <p>入力内容はこの画面にだけ表示されます。最新の編集画面を別タブで開き、必要な変更だけを入力し直してください。</p>
    <div class="actions">
        <a class="primary" href="/projects/{{ $latest->id }}" target="_blank" rel="noopener">最新の編集画面を開く（別タブ）</a>
        <a href="/#projects">案件一覧に戻る</a>
    </div>
    <table class="comparison">
        <thead><tr><th>項目</th><th>最新の保存値</th><th>今回の入力（未保存）</th></tr></thead>
        <tbody>
        @foreach(['title'=>'案件名','client'=>'取引先','user_id'=>'担当者','due'=>'納期','amount'=>'税込金額（円）','progress'=>'進捗率（%）','memo'=>'メモ'] as $field=>$label)
            @if(array_key_exists($field, $attempt))
            <tr>
                <th scope="row">{{ $label }}@if((string)$latest->$field !== (string)$attempt[$field])<small class="warning">差異あり</small>@endif</th>
                @foreach([$latest->$field, $attempt[$field]] as $value)
                <td>{{ $field === 'user_id' ? $owners->get($value, '不明') : ($value ?? '（空欄）') }}</td>
                @endforeach
            </tr>
            @endif
        @endforeach
        </tbody>
    </table>
</section>
@endsection
