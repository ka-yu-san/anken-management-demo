<?php

namespace Tests\Feature;

use App\Models\{Project, User};
use Illuminate\Support\Facades\{DB, Mail, Http};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DeskTest extends TestCase
{
    private string $demoPassword;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertFalse(app()->configurationIsCached());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $this->demoPassword = bin2hex(random_bytes(24));
        config(['demo.password' => $this->demoPassword]);
        $this->artisan('migrate', ['--database' => 'sqlite'])->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 7, 15)->startOfDay());
        $this->seed();
    }

    private function user(string $name = 'admin'): User
    {
        return User::whereEmail($name.'@example.test')->firstOrFail();
    }

    public function test_login_and_logout(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->post('/login',['email'=>'admin@example.test','password'=>bin2hex(random_bytes(24))])->assertSessionHasErrors('email');
        $this->post('/login',['email'=>'admin@example.test','password'=>$this->demoPassword])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user());
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public static function invalidProjectRoutes(): iterable
    {
        $ids = [
            'letters' => 'abc',
            'scientific notation' => '1e0',
            'zero' => '0',
            'max plus one' => substr((string) PHP_INT_MIN, 1),
            '256 digits' => str_repeat('9', 256),
        ];

        foreach ($ids as $case => $id) {
            yield "edit: $case" => ['GET', "/projects/$id"];
            yield "update: $case" => ['PUT', "/projects/$id"];
            yield "quote: $case" => ['GET', "/projects/$id/quote"];
            yield "invoice: $case" => ['GET', "/projects/$id/invoice"];
        }
    }

    #[DataProvider('invalidProjectRoutes')]
    public function test_invalid_project_id_returns_404(string $method, string $uri): void
    {
        $this->actingAs($this->user())->call($method, $uri)->assertNotFound();
    }

    public function test_maximum_integer_id_does_not_alias_overflowing_ids(): void
    {
        $project = Project::whereNotNull('completed_on')->firstOrFail();
        DB::table('projects')->where('id', $project->id)->update(['id' => PHP_INT_MAX]);
        $this->actingAs($this->user());
        $url = '/projects/'.PHP_INT_MAX;

        $this->get($url)->assertOk()->assertSee($project->title);
        $this->get($url.'/invoice')->assertOk()->assertSee($project->title);
        $this->get('/projects/'.substr((string) PHP_INT_MIN, 1))->assertNotFound();
    }

    public function test_missing_project_and_unknown_document_return_404(): void
    {
        $this->actingAs($this->user());
        $id = Project::max('id');
        $missing = '/projects/'.($id + 1);

        $this->get($missing)->assertNotFound();
        $this->put($missing)->assertNotFound();
        $this->get($missing.'/quote')->assertNotFound();
        $this->get($missing.'/invoice')->assertNotFound();
        $this->get('/projects/'.$id.'/unknown')->assertNotFound();
    }

    public function test_staff_scope_and_writes(): void
    {
        $me = $this->user('sato');
        $mine = Project::visible($me)->firstOrFail();
        $other = Project::visible($this->user('mori'))->firstOrFail();
        $this->actingAs($me)->get('/')->assertOk()->assertSee($mine->title)->assertDontSee($other->title);
        $this->get('/projects/'.$other->id)->assertNotFound();
        $this->put('/projects/'.$other->id,['progress'=>100])->assertNotFound();
        $this->get('/csv')->assertForbidden();
        $this->post('/projects')->assertForbidden();
        $this->get('/projects/'.$mine->id.'/quote')->assertForbidden();
        $this->put('/projects/'.$mine->id,['progress'=>20,'amount'=>1,'lock_version'=>0])->assertSessionHasErrors('amount');
        $this->put('/projects/'.$mine->id,['progress'=>100,'lock_version'=>0])->assertRedirect('/');
        $this->assertSame('2026-07-15',$mine->refresh()->completed_on);
        $this->assertNull($mine->alert());
        $this->put('/projects/'.$mine->id,['progress'=>50,'lock_version'=>1])->assertRedirect('/');
        $this->assertNull($mine->refresh()->completed_on);
        $this->assertSame('進行中',$mine->stage());
    }

    public function test_dashboard_and_deadline_preview(): void
    {
        Mail::fake();
        Http::fake();
        $this->actingAs($this->user())->get('/')->assertOk()->assertSee('期限超過')
            ->assertSee('納期まで3日以内')->assertSee('チャット')
            ->assertViewHas('alerts',fn ($rows)=>$rows->count()===3)
            ->assertViewHas('months',fn ($m)=>(int)$m['2026/07']->sales===143000 && (int)$m['2026/07']->qty===2);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Http::assertNothingSent();
    }

    public function test_create_filter_csv_and_print(): void
    {
        $uid = $this->user('sato')->id;
        $data = ['title'=>'=1+1','client'=>'見本社','user_id'=>$uid,'progress'=>0,'amount'=>12345,'due'=>'2026-07-30'];
        $this->actingAs($this->user())->post('/projects',['progress'=>101]+$data)->assertSessionHasErrors('progress');
        $this->post('/projects',$data)->assertRedirect('/');
        $p = Project::whereTitle('=1+1')->firstOrFail();
        $filter = '?'.http_build_query(['q'=>'見本','owner'=>$uid,'stage'=>'未着手','from'=>$p->due,'to'=>$p->due]);
        $this->get('/'.$filter)->assertOk()->assertViewHas('projects',fn ($rows)=>$rows->total()===1);
        $csv = $this->get('/csv'.$filter)->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF",$csv);
        $this->assertStringContainsString("'=1+1",$csv);
        $this->assertStringNotContainsString('採用サイト制作',$csv);
        $this->get('/projects/'.$p->id.'/quote')->assertOk()->assertSee('見積書');
        $this->get('/projects/'.$p->id.'/invoice')->assertForbidden();
        $this->put('/projects/'.$p->id,['progress'=>100,'lock_version'=>0]+$data)->assertRedirect('/');
        $this->get('/projects/'.$p->id.'/invoice')->assertOk()->assertSee('請求書');
    }

    public function test_admin_document_links_on_list_and_edit(): void
    {
        $open = Project::whereNull('completed_on')->firstOrFail();
        $done = Project::whereNotNull('completed_on')->firstOrFail();
        $this->actingAs($this->user());
        foreach (['/', '/projects/'.$done->id] as $url) {
            $this->get($url)->assertOk()->assertSee('帳票')
                ->assertSee('href="/projects/'.$done->id.'/quote">見積書</a>',false)
                ->assertSee('href="/projects/'.$done->id.'/invoice">請求書</a>',false);
        }
        foreach (['/', '/projects/'.$open->id] as $url) {
            $this->get($url)->assertOk()->assertSee('請求書は完了後')
                ->assertSee('href="/projects/'.$open->id.'/quote"',false)
                ->assertDontSee('/projects/'.$open->id.'/invoice');
        }
        $this->get('/projects/'.$done->id.'/invoice')->assertSee('印刷 / PDF保存')->assertSee('案件編集へ');
    }

    public function test_staff_documents_are_hidden_and_forbidden(): void
    {
        $me = $this->user('sato');
        $id = Project::visible($me)->whereNotNull('completed_on')->firstOrFail()->id;
        $this->actingAs($me);
        foreach (['/', '/projects/'.$id] as $url) {
            $this->get($url)->assertOk()->assertDontSee('見積書')->assertDontSee('請求書');
        }
        $this->get('/projects/'.$id.'/invoice')->assertForbidden();
        $this->get('/projects/'.$id.'/quote')->assertForbidden();
    }

    public function test_completed_then_reopened(): void
    {
        $p = Project::whereNull('completed_on')->firstOrFail();
        $data = $p->only('title','client','amount','user_id','due');
        $url = '/projects/'.$p->id;
        $this->actingAs($this->user());
        $this->put($url,$data+['progress'=>100,'lock_version'=>0])->assertRedirect('/');
        $this->get($url)->assertSee($url.'/invoice');
        $this->get($url.'/invoice')->assertOk();
        $this->put($url,$data+['progress'=>99,'lock_version'=>1])->assertRedirect('/');
        $this->get($url)->assertDontSee($url.'/invoice');
        $this->get($url.'/invoice')->assertForbidden();
    }

    public function test_stale_admin_cannot_undo_staff_completion_in_the_same_second(): void
    {
        $staff = $this->user('sato');
        $p = Project::visible($staff)->whereNull('completed_on')->firstOrFail();
        $url = '/projects/'.$p->id;
        $stale = ['lock_version'=>0, 'amount'=>1234, 'memo'=>'<古い画面>'] +
            $p->only('title','client','user_id','due','progress');
        $stamp = $p->updated_at;

        $this->actingAs($staff)->put($url, [
            'lock_version'=>0, 'progress'=>100, 'memo'=>'納品済み',
        ])->assertRedirect('/');
        $this->assertTrue($stamp->equalTo($p->fresh()->updated_at));
        $this->actingAs($this->user())->put($url, $stale)
            ->assertStatus(409)->assertSee('納品済み')->assertSee('<古い画面>')
            ->assertDontSee('<古い画面>', false)->assertSee('1234')
            ->assertDontSee('変更を保存');
        $this->assertDatabaseHas('projects', [
            'id'=>$p->id, 'progress'=>100, 'completed_on'=>'2026-07-15',
            'memo'=>'納品済み', 'amount'=>$p->amount, 'lock_version'=>1,
        ]);
        $this->get($url.'/invoice')->assertOk();
        $this->get($url)->assertSee('name="lock_version" value="1"', false);
        $this->put($url, ['lock_version'=>1, 'progress'=>100, 'memo'=>'再確認'] + $stale)
            ->assertRedirect('/');
        $this->assertDatabaseHas('projects', ['id'=>$p->id, 'amount'=>1234, 'lock_version'=>2]);
    }

    public function test_staff_retry_validation_and_reassignment(): void
    {
        $staff = $this->user('sato');
        $p = Project::visible($staff)->firstOrFail();
        $url = '/projects/'.$p->id;
        $this->actingAs($staff);
        foreach ([[], ['lock_version'=>-1], ['lock_version'=>'x']] as $bad) {
            $this->put($url, $bad + ['progress'=>10])->assertSessionHasErrors('lock_version');
        }
        $this->put($url, ['progress'=>90,'lock_version'=>0])->assertRedirect('/');
        $this->from($url)->put($url, ['progress'=>101,'lock_version'=>'0'])->assertSessionHasErrors('progress');
        $this->get($url)->assertSee('name="lock_version" value="0"', false);
        $this->put($url, ['progress'=>91,'memo'=>'未保存メモ','lock_version'=>0])
            ->assertStatus(409)->assertSee('未保存メモ')->assertDontSee('税込金額');
        $this->actingAs($this->user())->put($url, [
            'user_id'=>$this->user('mori')->id, 'lock_version'=>1, 'memo'=>'新担当のみ',
        ] + $p->fresh()->only('title','client','due','progress','amount'))->assertRedirect('/');
        $this->actingAs($staff)->get($url)->assertNotFound();
        $this->put($url, ['lock_version'=>1,'progress'=>50])->assertNotFound()->assertDontSee('新担当のみ');
    }

    public function test_literal_search_and_paginated_alerts_and_csv(): void
    {
        $p = Project::firstOrFail();
        for ($i=0; $i<18; $i++) {
            Project::create(['title'=>"20%off_!記号$i", 'memo'=>"記録,内訳\n\"見本\""] +
                $p->only('user_id','client','due','progress','amount'));
        }
        $this->actingAs($this->user());
        $filter = '?'.http_build_query(['q'=>'20%off_!']);
        $this->get('/'.$filter)->assertViewHas('projects',fn ($r)=>$r->total()===18 && $r->count()===15)
            ->assertViewHas('alerts',fn ($r)=>$r->total()===21 && $r->count()===15)->assertSee('次の通知');
        $this->get('/'.$filter.'&page=2&alerts_page=2')
            ->assertViewHas('projects',fn ($r)=>$r->count()===3)
            ->assertViewHas('alerts',fn ($r)=>$r->count()===6);
        $csv = $this->get('/csv'.$filter)->assertOk()->streamedContent();
        $this->assertSame(18,substr_count($csv,'20%off_!記号'));
        $this->assertStringContainsString("\"記録,内訳\n\"\"見本\"\"\"",$csv);
    }

    public function test_monthly_charts_use_independent_scales_and_ignore_list_filters(): void
    {
        $page = $this->actingAs($this->user())->get('/?stage=未着手')->assertOk();
        $page->assertSeeText('2026/02 〜 2026/07')->assertSeeText('完了案件数');
        $chart = explode('<section id="sales">', $page->getContent())[1];
        $this->assertSame(12, substr_count($chart, 'class="track"'));
        $this->assertStringContainsString('¥143,000', $chart);
        // July has the most completions; June has the highest sales.
        preg_match_all('/style="width:([0-9.]+)%"/', $chart, $widths);
        $this->assertSame(['61.9', '100', '100', '50', '57.14', '50', '0', '0', '0', '0', '0', '0'], $widths[1]);
    }

    public function test_monthly_charts_with_no_visible_completions(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 1)->startOfDay());
        $page = $this->actingAs($this->user('mori'))->get('/')->assertOk();
        $page->assertSeeText('2026/08 〜 2027/01');
        $chart = explode('<section id="sales">', $page->getContent())[1];
        $this->assertSame(12, substr_count($chart, 'style="width:0%"'));
    }

    public function test_six_months_across_year_boundary_and_staff_scope(): void
    {
        $this->travelTo(now()->setDate(2027,1,1)->startOfDay());
        $p = Project::visible($this->user('sato'))->firstOrFail();
        $p->progress = 100;
        $p->completed_on = '2026-12-31';
        $p->save();
        $this->actingAs($this->user('sato'))->get('/')->assertViewHas('months',
            fn ($m)=>count($m)===6 && (int)$m['2026/12']->sales===(int)$p->amount
                && (int)$m['2027/01']->qty===0 && !isset($m['2026/07']));
        $this->actingAs($this->user('mori'))->get('/')->assertViewHas('months',
            fn ($m)=>(int)$m['2026/12']->qty===0);
    }
}
