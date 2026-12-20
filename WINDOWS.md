# Windowsで案件管理デモを動かす

[READMEに戻る](README.md) ｜ 基準ソース `32b102f` ｜ Windows 11・PowerShellを想定

**Windows実機では未検証です。** 以下は確認手順と期待値です。MacのUbuntu VMで確認したLaravel・MySQLの結果は [Mac用手順](MAC.md) に分けています。

この方法はWindows上でPHP、MySQL、ブラウザを直接使います。Mac用のMultipass、Docker、SSH、中継ツール、Node.jsは使いません。自分のPC内だけで実行し、実データを入力しないでください。

- 初めての方は手順1から順に実施します。コマンドは1行ずつ実行し、失敗したら先に進まないでください。
- 一度導入した方は [手順7](#restart) へ進みます。DB、鍵、ユーザーの作成は初回だけです。
- Windowsの確認記録には末尾のチェック表を使えます。パスワード、鍵、Cookie、設定ファイルの内容は記録しません。

## 1. 前提を確認する

通常のPowerShellを開きます。管理者としての起動や実行ポリシーの変更は不要です。

| 用意するもの | 確認ポイント |
|---|---|
| [PHP for Windows](https://windows.php.net/download/) | CLI版のPHP 8.4系を想定。基準は8.4.29 |
| [Composer 2](https://getcomposer.org/doc/00-intro.md#installation-windows) | PHP CLIと同じPHPを使う。ZIP展開にPHPのzip拡張または対応する展開ツールが必要 |
| [MySQL Community Server](https://dev.mysql.com/downloads/mysql/) | 8.4系。自分のPCのデモ専用インスタンスを使用。MySQLクライアントとDBを新規作成できる管理手段も必要 |
| Webブラウザ・テキストエディター | Edgeなど。設定ファイルをUTF-8（BOMなし）で保存できるもの |

```powershell
Get-Command php, composer, mysql
php -v
php --ini
php -m
composer --version
mysql --version
Get-Service -Name '*mysql*'
```

PHPの主な確認項目はPDO、pdo_mysql、mbstring、openssl、curl、fileinfo、dom、xml、xmlwriter、tokenizer、sessionです。標準テストにはpdo_sqliteも必要です。最終確認には手順4のComposerの検査を使います。mysqlの版表示はクライアントの版です。サーバーの版は手順3で確認します。

コマンドが見つからない場合は、先に既存のインストール先を確認してください。必要なものがない場合、取得可能な環境で公式案内に従って用意し、新しいPowerShellで確認をやり直します。既存の業務用サーバー、会社の共有DB、他のアプリのDBには接続しません。デモ専用のMySQLを用意できない場合はここで止めます。

## 2. ソースを新しい場所に展開する

1. リポジトリへの閲覧権限がある場合は、GitHubで [基準コミットのファイル一覧](https://github.com/ka-yu-san/anken-management-demo/tree/32b102f420649fc195b8af8e53581ab7183aab9d) を開き、Code から Download ZIP を選びます。権限がなければ提供者から受け取った同じ版のソースZIPを使います。手順書だけのフォルダにはアプリ本体がありません。
2. エクスプローラーで「すべて展開」を選びます。同期・公開されない新しいローカルフォルダを使います。既存フォルダへの上書きは避けてください。
3. 展開した中の `artisan` と `composer.lock` が直接入っているフォルダで「ターミナルで開く」を選びます。以降のPowerShellコマンドはここで実行します。

```powershell
Get-Location
Get-Item -Force .\artisan, .\composer.json, .\composer.lock, .\.env.example, .\phpunit.xml
Test-Path .\.env
Test-Path .\bootstrap\cache\config.php
Test-Path .\vendor
Get-ChildItem Env: | Where-Object { $_.Name -match '^(APP_|DB_|DEMO_|SESSION_|CACHE_|QUEUE_|MAIL_)' } | Select-Object -ExpandProperty Name
```

3つの結果はすべて `False` が初回の想定です。最後のコマンドは既存の環境変数の名前だけを表示します。既存設定が見つかった場合は、値を公開せず、接続先の上書きがない専用の環境でやり直してください。

## 3. ローカルに新しいDBを作る

例ではMySQLの接続先を `127.0.0.1:3306`、DB名を `ankenwin32demo` とします。これはMacのDBとは別です。ポートを変える場合は、以下の接続コマンドと設定ファイルを揃えます。

1. 自分のPCでデモ用に確保したMySQLであることを確認します。サービスが停止中ならWindowsの「サービス」から**その専用サービスだけ**を起動します。3306番が別用途の場合は接続しないでください。
2. MySQLの管理画面またはクライアントで、対象の接続を再確認してから次のSQLを実行します。SQLはPowerShellに直接貼り付けません。

```sql
SELECT VERSION(), @@hostname, @@port;
SHOW DATABASES LIKE 'ankenwin32demo';
```

サーバー・ポートが意図どおりで、同名DBが0件のときだけ次を実行します。同名DBがあれば削除も再利用もせず、初回なら未使用の別名に変更し、以降の例も読み替えてください。

```sql
CREATE DATABASE ankenwin32demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

3. 既存の管理画面で新規のデモ専用ユーザーを作成します。例えば [MySQL WorkbenchのUsers and Privileges](https://dev.mysql.com/doc/workbench/en/wb-mysql-connections-navigator-management-users-and-privileges.html) では Add Account を開き、接続元を `127.0.0.1` に限定し、固有のユーザー名とこのDBだけのパスワードを設定します。管理者ロールは付けません。Schema Privileges で新規DB名だけを指定し、読み書きとマイグレーションに必要な SELECT、INSERT、UPDATE、DELETE、CREATE、ALTER、INDEX、REFERENCES、DROP をそのDB内だけ許可します。全DB対象の権限や接続元のワイルドカードは使いません。管理画面がない場合は管理担当者に専用ユーザーの準備を依頼してください。
4. PowerShellから**専用ユーザー**で接続します。ユーザー名は入力プロンプトで指定し、パスワードはMySQLの非表示プロンプトで入力します。

```powershell
$demoUser = Read-Host '作成したデモ専用ユーザー名'
mysql --protocol=TCP --host=127.0.0.1 --port=3306 --user="$demoUser" --password --database=ankenwin32demo
```

`mysql>` で以下を実行します。

```sql
SELECT DATABASE(), @@port;
SHOW TABLES;
exit
```

DB名が一致し、テーブルが0件であることを確認します。1件でもあれば初期化を中止します。アプリには管理者アカウントを設定しません。

## 4. アプリを準備する

PowerShellに戻り、手順2のフォルダで実行します。

```powershell
New-Item -ItemType Directory -Force -Path 'storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/framework/testing','storage/logs','bootstrap/cache' | Out-Null
if (Test-Path .\.env) { throw '既存の.envがあります。初回設定を中止してください。' } else { Copy-Item -LiteralPath .\.env.example -Destination .\.env -ErrorAction Stop }
notepad.exe .\.env
```

開いたファイルの既存行を編集します。二重に追記しないでください。

| 項目 | 設定 |
|---|---|
| APP_ENV / APP_DEBUG | `local` / `false` |
| APP_URL | `http://127.0.0.1:8100`。ひな形の8000番から変更 |
| APP_KEY | この時点では空欄。後で自動生成 |
| DB_CONNECTION / DB_HOST / DB_PORT | `mysql` / `127.0.0.1` / `3306` |
| DB_DATABASE | `ankenwin32demo` または手順3で作った専用DB名 |
| DB_USERNAME / DB_PASSWORD | 手順3の専用アカウントの値。管理者の値は使用不可 |
| DEMO_PASSWORD | 架空の3人で共用する初回ログイン専用の値。DB用と別のランダムな半角英数字32〜72文字を推奨 |
| SESSION_DRIVER / CACHE_STORE / QUEUE_CONNECTION / MAIL_MAILER | ひな形の `file` / `file` / `sync` / `array` を維持 |

空白や `#` を含む設定値はdotenvの引用規則に注意してください。UTF-8（BOMなし）で保存し、エディターを閉じます。`.env.txt` にしないでください。設定内容は画面共有しません。

以下は依存パッケージの取得が許可された環境でのみ実行します。各コマンドの終了を待ち、エラーなら停止します。

```powershell
composer install
composer check-platform-reqs
php artisan key:generate
php artisan --version
```

`composer.lock` の指定版を使用します。`composer update` や要件チェックの無効化は行いません。鍵の生成は初回の1回だけです。Laravel 13系であることを確認します。

## 5. Laravelから再確認し、架空データを入れる

```powershell
php artisan tinker --execute="dump(app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), DB::connection()->getDriverName(), DB::selectOne('SELECT DATABASE() AS db')->db, count(DB::select('SHOW TABLES')));"
```

**初回の実行条件**は `local`、意図したローカルホスト・ポート、`mysql`、作成した専用DB名、テーブル数 `0` のすべてが一致することです。エラーや不一致があればここで止めます。

```powershell
php artisan migrate
php artisan migrate:status
```

ユーザー・キャッシュ・ジョブ・案件・版番号追加の5件がすべて `Ran` になったことを確認後、初回だけSeederを実行します。

```powershell
php artisan db:seed
php artisan tinker --execute="dump(App\Models\User::where('is_admin', true)->count(), App\Models\User::where('is_admin', false)->count(), App\Models\Project::count(), App\Models\Project::where('lock_version', 0)->count());"
```

期待値は順に管理者1人、スタッフ2人、案件8件、版番号0の案件8件です。すべて架空データです。投入済みのDBに再度Seederを実行しません。

## 6. 起動とブラウザ確認

```powershell
php artisan serve --host=127.0.0.1 --port=8100
```

このPowerShellは開いたままにします。起動ログに表示されたURLを確認し、同じPCのブラウザで [ログイン画面](http://127.0.0.1:8100/login) を開きます。ネットワークへの公開、ポート開放、ファイアウォールの変更は不要です。8100番が別用途の場合は起動を止め、未使用の番号にAPP_URLと起動コマンドの両方を合わせてください。

| 確認する順序 | 初期状態の期待値 |
|---|---|
| 管理者を選択し、手順4のDEMO_PASSWORDでログイン | 全8件。案件登録とCSV出力を利用可能 |
| 「展示会パネル」で検索 | 1件、完了、税込132,000円 |
| 検索結果のCSVと帳票 | CSVは見出し10列＋データ1行。見積書と請求書の両方を表示可能 |
| 条件を解除しログアウト。一般スタッフでログイン | 担当4件。進捗とメモだけ編集可能。管理者用の出力操作は非表示 |
| 任意の更新確認 | 管理者で架空の新規案件を1件登録すると9件。進捗100%で完了。再開後も登録内容を保持 |

PDFは印刷画面でPDF保存先を選びます。紙への印刷は不要です。Excelで文字化けする場合は「データ」からテキストまたはCSVを取り込み、UTF-8とカンマ区切りを明示します。過去のMac版Excel確認はWindows版での表示保証にはなりません。

<a id="restart"></a>
## 7. 停止・再開

1. ブラウザでログアウトし、起動したPowerShellで `Ctrl+C` を押します。終了確認があれば応答します。DBや作業フォルダは削除しません。
2. MySQLを止める必要がある場合だけ、自分のデモ専用サービスを「サービス」から停止します。他のサービスには触れません。
3. 再開時は同じ専用MySQLを先に起動し、同じ作業フォルダでPowerShellを開きます。手順5の接続確認で同じDB名であることを確認します。初期化後はテーブル数が10の想定です。

```powershell
php artisan migrate:status
php artisan serve --host=127.0.0.1 --port=8100
```

5件の `Ran` と、再ログイン後の件数・編集結果を確認します。再開時に鍵生成、初期データ投入、DB再作成は不要です。`migrate:fresh` や `db:wipe` は実行しません。

## 8. 切り分けと任意テスト

| 困ったとき | 確認すること |
|---|---|
| artisanが見つからない | ZIPを展開した親ではなく、artisanがある階層でPowerShellを開く |
| 拡張不足・could not find driver | `php --ini` と `php -m` でCLIの設定・pdo_mysqlを確認。Composerの要件エラーを無視しない |
| 接続拒否・Access denied | サービス、TCPの接続先、DB名、専用ユーザーの接続元・権限を再確認。管理者への切り替えや既存DBの削除はしない |
| 起動後に500 | 鍵生成済みか、保存名が.envか、書き込み先があるかを確認。設定変更後はサーバーを停止して再起動。既存の鍵を再生成しない |
| ログインできない | 初回投入時のデモ用の値を確認。設定ファイルだけ書き換えても既存ユーザーのパスワードは変わらない |
| DBの状態が不明 | Seederを繰り返さず、DB名・移行状態・件数を確認して中止する |

任意の回帰テストは、pdo_sqliteが利用でき、設定キャッシュのないデモ用コピーで実行します。標準構成はSQLiteメモリDBを使います。Windowsの結果は未確認です。

```powershell
php vendor/bin/phpunit -c phpunit.xml --colors=never
```

### Windows実機での確認記録

- [ ] Windows、PHP、Composer、MySQLの版と動作するCLIを確認
- [ ] 新規専用DBの空状態を確認し、移行5件と初期データ件数を照合
- [ ] 管理者・スタッフの表示、検索、帳票、CSVを確認
- [ ] 停止・再開後にデータ保持を確認
- [ ] 任意のPDF保存、Windows版Excel表示、自動テストの結果を記録

不具合を報告する場合は、手順番号・エラーの種類・期待値と結果のみを共有し、設定ファイル全文や認証情報を添付しないでください。
