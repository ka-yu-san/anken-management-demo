<?php

namespace App\Http\Controllers;

use App\Models\{Project, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class Desk extends Controller
{
    public function login(Request $r)
    {
        $data = $r->validate(['email'=>'required|email','password'=>'required|string']);
        if (!Auth::attempt($data)) {
            return back()->withErrors(['email'=>'メールアドレスまたはパスワードを確認してください。']);
        }
        $r->session()->regenerate();
        return redirect()->intended('/');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/login');
    }

    private function filtered(Request $r)
    {
        $r->validate([
            'q'=>'nullable|string|max:100','owner'=>'nullable|integer',
            'stage'=>'nullable|in:未着手,進行中,完了',
            'from'=>'nullable|date_format:Y-m-d',
            'to'=>'nullable|date_format:Y-m-d'.($r->filled('from') ? '|after_or_equal:from' : ''),
        ]);
        $query = Project::visible($r->user())->with('owner');
        if ($r->filled('q')) {
            $term = '%'.strtr($r->input('q'), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q
                ->whereRaw("title LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("client LIKE ? ESCAPE '!'", [$term]));
        }
        if ($r->filled('owner')) $query->where('user_id',$r->input('owner'));
        if ($r->filled('from')) $query->where('due','>=',$r->input('from'));
        if ($r->filled('to')) $query->where('due','<=',$r->input('to'));
        match ($r->input('stage')) {
            '未着手'=>$query->where('progress',0),
            '進行中'=>$query->whereBetween('progress',[1,99]),
            '完了'=>$query->where('progress',100),
            default=>null,
        };
        return $query->orderBy('due')->orderBy('id');
    }

    public function index(Request $r)
    {
        $projects = $this->filtered($r)->paginate(15)->withQueryString();
        $base = Project::visible($r->user());
        $alerts = (clone $base)->with('owner')->whereNull('completed_on')
            ->where('due','<=',today()->addDays(3)->toDateString())->orderBy('due')->orderBy('id')
            ->paginate(15, ['*'], 'alerts_page')->withQueryString();
        $start = today()->startOfMonth()->subMonths(5);
        $totals = (clone $base)
            ->whereBetween('completed_on', [$start->toDateString(), today()->endOfMonth()->toDateString()])
            ->selectRaw('substr(completed_on, 1, 7) as period, count(*) as qty, sum(amount) as sales')
            ->groupBy('period')->get()->keyBy('period');
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $start->copy()->addMonths($i);
            $months[$month->format('Y/m')] = $totals->get($month->format('Y-m'))
                ?? (object) ['qty' => 0, 'sales' => 0];
        }
        $owners = $r->user()->is_admin ? User::orderBy('name')->get() : collect([$r->user()]);
        return view('desk',compact('projects','alerts','months','owners'));
    }

    public function csv(Request $r)
    {
        abort_unless($r->user()->is_admin,403);
        $query = $this->filtered($r);
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output','w');
            fwrite($out,"\xEF\xBB\xBF");
            $write = function ($row) use ($out) {
                fputcsv($out,array_map(fn ($v) => preg_match('/^[\s\p{Z}\x{FEFF}]*[=+@\-\t\r\n＝＋－＠]/u',(string)$v)
                    ? "'".$v : $v,$row),',','"','',"\r\n");
            };
            $write(['ID','案件名','取引先','担当者','納期','状態','進捗%','税込金額','完了日','メモ']);
            foreach ($query->lazy() as $p) {
                $write([$p->id,$p->title,$p->client,$p->owner->name,$p->due,$p->stage(),
                    $p->progress,$p->amount,$p->completed_on,$p->memo]);
            }
            fclose($out);
        },'projects.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    private function form(Project $project)
    {
        $owners = auth()->user()->is_admin ? User::orderBy('name')->get() : collect([auth()->user()]);
        return view('edit',compact('project','owners'));
    }

    public function create(Request $r)
    {
        abort_unless($r->user()->is_admin,403);
        return $this->form(new Project);
    }

    public function edit(Request $r, int $project)
    {
        return $this->form(Project::visible($r->user())->findOrFail($project));
    }

    private function save(Request $r, Project $project)
    {
        $rules = ['progress'=>'required|integer|between:0,100','memo'=>'nullable|string|max:2000'];
        $admin = [
            'title'=>'required|string|max:100','client'=>'required|string|max:100',
            'user_id'=>['required','integer',Rule::exists('users','id')],
            'due'=>'required|date_format:Y-m-d|after_or_equal:1000-01-01',
            'amount'=>'required|integer|between:0,999999999',
        ];
        $rules += $r->user()->is_admin ? $admin : array_fill_keys(array_keys($admin), 'missing');
        $rules['lock_version'] = $project->exists ? 'required|integer|min:0' : 'missing';
        $data = $r->validate($rules);

        if (!$project->exists) {
            Project::create($data);
        } else {
            $version = (int) $data['lock_version'];
            unset($data['lock_version']);

            if (!$project->saveIfCurrent($r->user(), $version, $data)) {
                $latest = Project::visible($r->user())->findOrFail($project->id);

                return response()->view('conflict', [
                    'latest' => $latest,
                    'attempt' => $data,
                    'owners' => $r->user()->is_admin ? User::pluck('name', 'id') : collect(),
                ], 409)->header('Cache-Control', 'no-store');
            }
        }
        return redirect('/')->with('saved','案件を保存しました。');
    }

    public function store(Request $r)
    {
        abort_unless($r->user()->is_admin,403);
        return $this->save($r,new Project);
    }

    public function update(Request $r, int $project)
    {
        return $this->save($r,Project::visible($r->user())->findOrFail($project));
    }

    public function paper(Request $r, int $project, string $kind)
    {
        abort_unless($r->user()->is_admin,403);
        $p = Project::findOrFail($project);
        $invoice = $kind === 'invoice';
        abort_if($invoice && !$p->completed_on,403);
        return view('paper',compact('p','invoice'));
    }
}
