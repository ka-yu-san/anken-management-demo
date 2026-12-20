@extends('layout')
@section('title',$invoice ? '請求書' : '見積書')
@section('content')
<div class="paper">
    <div class="bar no-print">
        <div class="actions"><a href="/#projects">案件一覧へ</a><a href="/projects/{{ $p->id }}">案件編集へ</a></div>
        <button class="primary" onclick="window.print()">印刷 / PDF保存</button>
    </div>
    <article>
        <div class="bar"><span class="hint">架空の見本・取引には使用できません</span><span>{{ $invoice ? 'INV' : 'EST' }}-{{ $p->id }}</span></div>
        <h1>{{ $invoice ? '請求書' : '見積書' }}</h1>
        <div class="bar recipient">
            <h2>{{ $p->client }} 御中</h2>
            <p>作成日　{{ today()->format('Y年m月d日') }}<br>発行元　青葉制作室（架空）</p>
        </div>
        <div class="bar amount"><span>{{ $invoice ? 'ご請求' : 'お見積' }}金額（税込）</span><strong>¥{{ number_format($p->amount) }}</strong></div>
        <table>
            <thead><tr><th>品目</th><th>数量</th><th class="num">税込金額</th></tr></thead>
            <tbody><tr><td>{{ $p->title }}</td><td>一式</td><td class="num">¥{{ number_format($p->amount) }}</td></tr></tbody>
        </table>
        <p>{{ $invoice ? '完了日　'.$p->completed_on : '納期　'.$p->due }}</p>
    </article>
</div>
@endsection
