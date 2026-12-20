<div class="documents">
<a href="/projects/{{ $item->id }}/quote">見積書</a>
@if($item->completed_on)
<a href="/projects/{{ $item->id }}/invoice">請求書</a>
@else
<span>請求書は完了後</span>
@endif
</div>
