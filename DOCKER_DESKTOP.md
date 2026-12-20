# Docker Desktop 共通手順 － Windows・Mac

[README](README.md) ｜ 導入前は [Windows](WINDOWS.md) または [Mac](MAC.md) へ

この手順は架空データのローカルデモ専用です。**すでに初期化した環境は「停止と再開」へ**。Webが起動中なら [ログイン画面](http://127.0.0.1:8000/login) を開くだけです。別のターミナルで同じフォルダを開くには、下の「作業場所」を参照してください。

## 作業場所

Docker Desktop を起動し、Windows は PowerShell、Mac はターミナルを使います。以下のコマンドは両方で共通です。1行ずつ実行し、失敗したら次へ進まないでください。

1. 初回は配布されたソース一式を、自分だけが使えるローカルの新しいフォルダに展開します。ZIPの中では作業しません。既存環境の設定、DB、バックアップをコピーしないでください。
2. `compose.yaml`、`Dockerfile`、`.dockerignore`、`desktop.env.example`、`composer.lock`、`artisan` が並ぶフォルダを開き、そこを端末の作業場所にします。入手した版にDocker用ファイルがなければここで止めます。
3. 次のコマンドで接続先を確認します。ローカルのDocker Desktopを使い、リモートや他のエンジンには接続しません。

```text
docker context ls
docker version
docker compose version
docker info --format '{{.OSType}}'
```

現在の接続先（*）がこのPCのDocker Desktopで、Serverのバージョンが28以上、Composeが `docker compose start --help` で `--wait` に対応し、最後の出力が `linux` であることを確認します。Macでの確認先は `desktop-linux` です。接続先を上書きする環境変数や、下記4項目と同名の環境変数がある端末は使わないでください。

## 1. 初回のみ － 重複を確認する

```text
docker ps -a --filter label=com.docker.compose.project=anken-desktop-qa
docker volume ls --filter name=anken-desktop-qa
docker network ls --filter name=anken-desktop-qa
```

同名の資源、既存の `desktop.env` や `.env`、使用中の8000番がある場合は新規作成を中止します。別フォルダでもプロジェクト名は同じです。初期化済みの本人の環境なら元のフォルダで再開します。所在不明の資源は消さないでください。

## 2. 初回のみ － デモ専用設定を用意する

エクスプローラーまたはFinderで `desktop.env.example` を複製し、同じ場所に **`desktop.env`** として保存します。拡張子を表示して末尾の `.txt` や `.example` が残っていないことを確認します。Laravel用の `.env.example` は使いません。

信頼できるパスワード管理機能で、**各項目ごとに別のランダムな半角英数字32文字**を生成します。先頭は英字にします。プレーンテキストエディタで各行の `=` の右に入れ、UTF-8で保存します。空白・引用符は加えません。

| 項目 | 用途 |
|---|---|
| `ANKEN_DESKTOP_KEY` | Laravelの暗号化鍵。ここでは32バイトの文字列をそのまま使用 |
| `ANKEN_DESKTOP_DB_PASS` | アプリからMySQLへの接続 |
| `ANKEN_DESKTOP_ROOT_PASS` | MySQLの初期管理用 |
| `ANKEN_DESKTOP_LOGIN` | 初期登録する架空アカウントの共通ログイン用。入力用に管理機能に保管 |

設定ファイルは自分だけが読める場所に保管し、共有・コミットしません。Dockerの管理者はコンテナの環境変数を参照できます。設定検査では必ず `--quiet` を付けます。設定を作り直しても初期化済みDBの認証情報は更新されません。

## 3. 初回のみ － ビルドと空DBの確認

初回はDocker Hubの公式イメージと、Packagist・GitHub等からの依存物取得にネット接続が必要になることがあります。以下はこのデモのフォルダで実行します。

```text
docker compose --env-file desktop.env config --quiet
docker compose --env-file desktop.env build desktop-web
docker compose --env-file desktop.env up -d --wait desktop-db
docker compose --env-file desktop.env ps
```

`desktop-db` が `healthy` になったら、一時的なWebコンテナからDBの接続先とテーブル数を読み取ります。次の1行は値を表示せず、条件を満たした場合だけ成功メッセージを出します。

```text
docker compose --env-file desktop.env run --rm --no-deps desktop-web php -d display_errors=0 -d log_errors=0 -r "if (getenv('DB_CONNECTION') === 'mysql' && getenv('DB_HOST') === 'desktop-db' && getenv('DB_PORT') === '3306' && getenv('DB_DATABASE') === 'anken_desktop_demo' && ((new PDO('mysql:host=desktop-db;port=3306;dbname=anken_desktop_demo', getenv('DB_USERNAME'), getenv('DB_PASSWORD')))->query('SHOW TABLES')->fetchAll() === [])) { echo 'Empty desktop demo DB confirmed'; } else { exit(1); }"
```

**「Empty desktop demo DB confirmed」が出た場合だけ**次へ進みます。無表示・エラー・既存テーブルありの場合は停止します。初期化途中のDBに繰り返し投入しないでください。

## 4. 初回のみ － 架空データを入れて起動する

```text
docker compose --env-file desktop.env run --rm --no-deps desktop-web php artisan migrate --seed --no-interaction
docker compose --env-file desktop.env up -d --wait desktop-web
docker compose --env-file desktop.env exec -T desktop-web php artisan migrate:status
docker compose --env-file desktop.env ps
```

移行5件がすべて適用済みで、Webは `127.0.0.1:8000->8000/tcp`、DBは `healthy` が目安です。MySQLの3306番はコンテナ内専用です。ホストへのDBポート割り当てやWebの全インターフェース公開があれば利用を中止してください。

## 5. ブラウザで確認する

1. 同じPCで [http://127.0.0.1:8000/login](http://127.0.0.1:8000/login) を開き、画面のレイアウトと青いログインボタンを確認します。
2. 管理者を選び、初回に保管した `ANKEN_DESKTOP_LOGIN` の値でログインします。DB用の値は使いません。
3. 初期状態で全案件8件、「展示会」の検索結果1件を確認します。編集画面は保存せずに戻り、見積書と完了案件の請求書を確認します。
4. 「月別売上」を開き、当月を含む直近6か月の税込売上と完了案件数が、完了月ごとに数値と横棒で表示されることを確認します。売上と件数はそれぞれの期間内最大値を基準とし、一覧の検索条件には連動しません。
5. 再読み込み後もCSSが反映されることを確認し、ログアウトします。スタッフで試す場合は自分の担当分だけが表示されます。

ログイン後のルートURLは末尾のスラッシュの有無にかかわらず同じ画面です。装飾がない場合はブラウザの開発者ツールで `/desk.css?v=5` がHTTP 200・`text/css` か確認します。中継やポート転送の追加は不要です。

## 停止と再開

作業場所と接続先を確認してから、同じ `desktop.env` を使います。この構成ではDocker Desktop起動時の自動再開は設定していません。

**停止** － 編集を終えてログアウトし、次を実行します。

```text
docker compose --env-file desktop.env stop
docker compose --env-file desktop.env ps -a
```

WebとDBの両方が停止しても、データは専用ボリュームに残ります。

**再開** － Docker Desktopの起動後、既存のコンテナを開始します。

```text
docker compose --env-file desktop.env start --wait
docker compose --env-file desktop.env ps
```

DBがhealthyでWebが起動したら [ログイン画面](http://127.0.0.1:8000/login) を開きます。コンテナが見つからないときは、接続先・フォルダ・プロジェクト名を確認してください。設定生成、移行、初期データ投入は繰り返しません。ボリュームの削除やDBの再初期化はデータを失うため行いません。
