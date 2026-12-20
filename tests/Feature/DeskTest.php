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
        $this->put('/projects/'.$mine->id,['progress'=>20,'amount'=>1])->assertSessionHasErrors('amount');
        $this->put('/projects/'.$mine->id,['progress'=>100])->assertRedirect('/');
        $this->assertSame('2026-07-15',$mine->refresh()->completed_on);
        $this->assertNull($mine->alert());
        $this->put('/projects/'.$mine->id,['progress'=>50])->assertRedirect('/');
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
        $this->put('/projects/'.$p->id,['progress'=>100]+$data)->assertRedirect('/');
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
        $this->put($url,$data+['progress'=>100])->assertRedirect('/');
        $this->get($url)->assertSee($url.'/invoice');
        $this->get($url.'/invoice')->assertOk();
        $this->put($url,$data+['progress'=>99])->assertRedirect('/');
        $this->get($url)->assertDontSee($url.'/invoice');
        $this->get($url.'/invoice')->assertForbidden();
    }
}
