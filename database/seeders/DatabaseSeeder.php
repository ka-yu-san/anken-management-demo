<?php

namespace Database\Seeders;

use App\Models\{Project, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing') || User::exists()) {
            throw new \RuntimeException('新規のデモDB専用です');
        }
        $password = config('demo.password');
        if (!is_string($password) || strlen($password) < 16 || trim($password) === '' || strlen($password) > 72) {
            throw new \RuntimeException('デモ専用のパスワードを16〜72バイトで設定してください。');
        }

        foreach (['admin'=>'青木 葵','sato'=>'佐藤 海','mori'=>'森 花'] as $key=>$name) {
            $users[$key] = User::forceCreate([
                'name'=>$name, 'email'=>$key.'@example.test', 'is_admin'=>$key==='admin',
                'password'=>Hash::make($password),
            ]);
        }
        foreach ([
            ['採用サイト制作','七色工房','sato',-2,80,320000],
            ['春のカタログ','北庭商会','mori',0,90,180000],
            ['店舗撮影','月見堂','sato',3,0,66000],
            ['予約フォーム改修','北庭商会','mori',12,35,154000],
            ['ロゴ制作','七色工房','sato',0,100,99000],
            ['商品ページ更新','月見堂','mori',0,100,44000],
            ['会社案内','風音企画','sato',0,100,231000],
            ['展示会パネル','北庭商会','mori',0,100,132000],
        ] as $i=>[$title,$client,$owner,$days,$progress,$amount]) {
            $date = $i >= 6 ? today()->subMonthsNoOverflow($i-5) : today()->addDays($days);
            $p = new Project(compact('title','client','progress','amount') + [
                'user_id'=>$users[$owner]->id, 'due'=>$date->toDateString(),
            ]);
            if ($progress === 100) $p->completed_on = $p->due;
            $p->save();
        }
    }
}
