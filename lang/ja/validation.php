<?php

return [
    'required' => ':attributeを入力してください。',
    'email' => 'メールアドレスの形式を確認してください。',
    'date_format' => ':attributeを正しい日付で入力してください。',
    'after_or_equal' => ':attributeには:date以降の日付を指定してください。',
    'min' => ['numeric' => ':attributeは:min以上で入力してください。'],
    'integer' => ':attributeは整数で入力してください。',
    'string' => ':attributeは文字列で入力してください。',
    'between' => ['numeric'=>':attributeは:minから:maxまでの整数で入力してください。'],
    'max' => ['string'=>':attributeは:max文字以内で入力してください。'],
    'exists' => ':attributeが見つかりません。',
    'in' => ':attributeを選択肢から選んでください。',
    'missing' => ':attributeを変更する権限がありません。',
    'attributes' => [
        'lock_version'=>'案件の版番号',
        'email'=>'メールアドレス','password'=>'パスワード','title'=>'案件名',
        'client'=>'取引先','amount'=>'税込金額','memo'=>'メモ','progress'=>'進捗率',
        'user_id'=>'担当者','due'=>'納期','q'=>'検索語','owner'=>'担当者',
        'stage'=>'状態','from'=>'開始日','to'=>'終了日',
    ],
    'custom'=>['to'=>['after_or_equal'=>'納期の終了日は開始日以降にしてください。']],
];
