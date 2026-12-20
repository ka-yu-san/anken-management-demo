# このMacで専用デモを確認する

[READMEに戻る](README.md) ｜ [Windows手順](WINDOWS.md)

手順1〜5は常設環境、手順6は別の空DBを使った再導入用です。対象は `32b102f` に対応する初期化済みのローカル環境です。既存の稼働版と同じUbuntu VMを使用し、アプリ、DB、ソケット、認証設定を分離しています。以下はMacのターミナルで実行します。追加ツール、SSH鍵、ポート公開は不要です。

**すでに起動中なら「2. データを確認する」から始めます。** 初回用の `composer install`、鍵生成、DB初期化、Seeder実行を繰り返さないでください。

## 1. 状態を確認し、停止中のものだけ起動する

```sh
multipass info anken-demo
```

VMが停止中の場合のみ `multipass start anken-demo` を実行します。VMが起動している状態で、専用コンテナ2個を確認します。

```sh
multipass exec anken-demo -- sudo docker inspect --format '{{.Name}} {{.State.Status}}' anken-local-32b102f-db anken-local-32b102f-app
```

`running` は起動済み、`exited` は停止中です。見つからない場合は別のコンテナを使わず中止します。停止中ならDBから順に起動します。

```sh
multipass exec anken-demo -- sudo docker start anken-local-32b102f-db
multipass exec anken-demo -- sudo docker start anken-local-32b102f-app
```

## 2. データを確認する

```sh
multipass exec anken-demo -- sudo docker exec anken-local-32b102f-app php artisan migrate:status
```

ユーザー、キャッシュ、ジョブ、案件、版番号追加の5件に `Ran` と表示されます。起動直後に接続できない場合は数秒待ち、状態確認を再度行います。接続先が異なる場合や未適用がある場合は初期化せず中止します。

```sh
multipass exec anken-demo -- sudo docker exec -e HOME=/tmp anken-local-32b102f-app php artisan tinker --execute='dump(app()->environment(), DB::connection()->getDriverName(), DB::selectOne("SELECT DATABASE() AS db")->db, count(DB::select("SHOW TABLES")));'
multipass exec anken-demo -- sudo docker exec -e HOME=/tmp anken-local-32b102f-app php artisan tinker --execute='dump(App\Models\User::where("is_admin", true)->count(), App\Models\User::where("is_admin", false)->count(), App\Models\Project::count(), App\Models\Project::where("lock_version", 0)->count());'
```

- 1つ目は `local`、`mysql`、`anken_demo_32b102f`、10テーブルです。
- 2つ目は初期状態で管理者1人、一般スタッフ2人、架空案件8件、版番号0の案件8件です。編集後は版番号0の件数が減ることがあります。
- `HOME=/tmp` はTinkerの実行時だけ有効です。既定のホームに書き込めないため指定します。`db:show --counts` はこのPHP環境にないintl拡張が必要なので使用しません。

## 3. HTTPの応答を確認する

```sh
multipass exec anken-demo -- sudo docker exec anken-local-32b102f-app curl -fsS -o /dev/null -w 'up %{http_code}\n' http://127.0.0.1:18473/up
multipass exec anken-demo -- sudo docker exec anken-local-32b102f-app curl -fsS -o /dev/null -w 'login %{http_code}\n' http://127.0.0.1:18473/login
multipass exec anken-demo -- sudo docker exec anken-local-32b102f-app curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' http://127.0.0.1:18473/
```

期待値は順に `up 200`、`login 200`、`302 http://127.0.0.1:18473/login` です。未ログインでの転送は正常です。これだけで認証後の画面操作までは確認できません。

### Macのブラウザで見られる範囲

この `127.0.0.1` はアプリコンテナ自身です。両コンテナはネットワークを無効にしており、公開ポートもありません。Macのブラウザに18473番を入力してもこの画面には届きません。READMEの8100番は別の端末構成でPHPを直接起動した場合の例です。

前回のブラウザ試験は別の隔離コピーと一時中継を使用し、試験後に停止しました。現在の構成でMacから対話操作をするには、別途ローカル中継などの接続経路が必要です。外部公開は必須ではありません。この手順では中継を作成せず、ネットワーク設定も変更しません。秘密設定を表示したり、認証を省略したりしないでください。

## 4. デモだけを停止する

```sh
multipass exec anken-demo -- sudo docker stop -t 20 anken-local-32b102f-app
multipass exec anken-demo -- sudo docker stop -t 20 anken-local-32b102f-db
multipass exec anken-demo -- sudo docker inspect --format '{{.Name}} {{.State.Status}}' anken-local-32b102f-db anken-local-32b102f-app
```

両方が `exited` なら停止済みです。再開は手順1に戻ります。VM全体を停止すると既存の稼働版にも影響します。コンテナの削除、DBの再作成、初期化コマンドは不要です。

## 5. 常設デモの初回構築と前回の実測

- VM内の保存先は `/home/ubuntu/anken-local-32b102f/` です。`app/` がLaravel、`mysql-data/` が永続データ、`socket/` が専用ソケットです。DBの内容はホストと共有していません。
- 専用環境を作成した際に、GitHubの対象コミットとの照合後、ソース54ファイルを新規領域へ転送しました。109件の依存物は既存のものとロックファイルの版・参照の一致を確認してコピーし、Composer 2.11.4でオフライン準備しました。PHP 8.4.29、Laravel 13.48.0、MySQL 8.4.13です。別の検証環境で実施した空のvendorからの導入試験とは区別しています。
- 専用MySQLが空であることを確認後、同梱の移行5件を適用し、架空データを一度だけ投入しました。初回構築時には再起動前後の案件データのハッシュも一致しました。
- 前回は専用コンテナだけを停止・再開し、移行状態、件数、HTTP応答とソース54ファイルの一致を確認しました。終了時は2個とも起動中です。標準テストは別の使い捨てコンテナでネットワークとDBソケットを使わず、SQLiteメモリDBで34テスト・429 assertionsが成功しました。
- 前回はVM・コンテナの新規作成、初期化の再実行、VM全体の再起動、Macブラウザでのログイン後の操作は行っていません。別環境での機能検証はREADMEの「テストと制約」を参照してください。

## 6. 別の空DBで初回導入を試す場合だけ

**通常の再開は手順1へ戻ります。** 以下は、上記の専用デモと同じ既存イメージ・PHP拡張・依存物があるMacで、もう一つの使い捨て環境を組み立てた手順です。一般のMac向けのゼロからのOS構築や、Mac本体にPHPを導入する手順は含みません。

### 準備と転送

- Macのターミナルで `multipass shell anken-demo` を実行します。以降「Mac側」と書かれた箇所以外は、UbuntuのBashで実行します。失敗したら次に進まず、既存のコンテナやデータを流用しないでください。
- `sudo docker image inspect php:8.4-cli composer:2 mysql:8.4 --format '{{.Id}}'` で3イメージが存在することを確認します。以下の手順ではイメージ取得を禁止しています。
- ここで使うのは文書更新前の基準コミット `32b102f` のソース54ファイルです。専用デモ作成時のハッシュ一覧、Composer、PHP拡張、vendorが既にあることが前提です。照合エラー時は中止します。手順書を追加した後のリポジトリはこの照合条件と異なります。
- 新しい保存先とコンテナ名が未使用であることを確認します。以下の `exit 1` は衝突時にUbuntu側のシェルを終了します。

```sh
umask 077
cd "$HOME"
test ! -e anken-rehearsal32 && test ! -L anken-rehearsal32 || exit 1
test -z "$(sudo docker ps -aq --filter name=rehearsal32)" || exit 1
mkdir anken-rehearsal32
cd anken-rehearsal32
mkdir data socket secrets
cp -R ../anken-local-32b102f/runtime runtime
cp ../anken-local-32b102f/composer.phar .
cp ../anken-local-32b102f/source.sha256 .
```

**Mac側の別ターミナル**で、展開済みのソースのルート（artisanがある場所）で次を実行します。未使用の作業コピーだけを使い、.envやvendorなどが混ざったディレクトリは転送しません。例の `app` は転送後の新規フォルダ名です。実測では同じ内容の照合済みディレクトリを転送しました。

```sh
multipass transfer --recursive "$PWD" anken-demo:/home/ubuntu/anken-rehearsal32/app
```

### オフラインで既存の依存物を再利用

Ubuntu側に戻ります。以下のハッシュ検査でエラーが出たら、後続のコピーには進まないでください。

```sh
cd "$HOME/anken-rehearsal32"
umask 077
cd app
sha256sum -c ../source.sha256 --quiet
test "$(find . -type f | wc -l)" = 54 && test ! -e .env && test ! -e vendor || exit 1
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing storage/logs bootstrap/cache
cp -R "$HOME/anken-local-32b102f/app/vendor" vendor
cd ..
sudo docker run --rm --pull never --network none --user "$(id -u):$(id -g)" \
  -e COMPOSER_DISABLE_NETWORK=1 -e COMPOSER_HOME=/tmp/composer \
  -v "$PWD/app:/check" -w /check -v "$PWD/composer.phar:/composer.phar:ro" \
  -v "$PWD/runtime:/opt/anken:ro" -v "$PWD/runtime/anken.ini:/usr/local/etc/php/conf.d/anken.ini:ro" \
  php:8.4-cli sh -ec 'php /composer.phar --version; php /composer.phar dump-autoload --no-plugins --no-scripts -o; php /composer.phar check-platform-reqs'
```

### 新規DBとアプリを作る

Ubuntu側で通常のシェルを使います。コマンドのトレースや画面録画は無効の状態で作業し、生成した秘密値を表示・転記しません。新規領域専用の値を作り、ファイルとソケットで接続します。既存デモの.envは使いません。

```sh
cd "$HOME/anken-rehearsal32"
umask 077
test -z "$(ls -A data)" && test -z "$(ls -A secrets)" && test ! -e app/.env || exit 1
chmod 750 socket
openssl rand -hex 32 > secrets/db
openssl rand -hex 32 > secrets/root
sed -e 's/^DB_DATABASE=.*/DB_DATABASE=rehearsal32/' -e 's/^DB_USERNAME=.*/DB_USERNAME=demo_local/' -e '/^DB_PASSWORD=/d' -e '/^DEMO_PASSWORD=/d' -e 's|^APP_URL=.*|APP_URL=http://127.0.0.1:18474|' app/.env.example >app/.env
printf '\nDB_SOCKET=/dbsock/mysqld.sock\nDB_PASSWORD=%s\nDEMO_PASSWORD=%s\nSESSION_COOKIE=rehearsal32\n' "$(cat secrets/db)" "$(openssl rand -hex 24)" >>app/.env
sudo docker run --pull never -d --network none --name rehearsal32-db --cpus 1 --memory 1g \
  -v "$PWD/data:/var/lib/mysql" -v "$PWD/socket:/var/run/mysqld" \
  -v "$PWD/secrets/db:/dbpass:ro" -v "$PWD/secrets/root:/rootpass:ro" \
  -e MYSQL_DATABASE=rehearsal32 -e MYSQL_USER=demo_local \
  -e MYSQL_PASSWORD_FILE=/dbpass -e MYSQL_ROOT_PASSWORD_FILE=/rootpass \
  mysql:8.4 --skip-networking
```

MySQLの初期化を待ちます。次のコンテナは起動時点で設定を読み込むため、**鍵を生成した直後にアプリだけを再起動**します。この再起動を省いた初回試験ではログイン画面が500になり、例外名は `MissingAppKeyException` でした。鍵生成のやり直しは不要です。

```sh
cd "$HOME/anken-rehearsal32"
umask 077
sudo docker run --pull never -d --network none --name rehearsal32-app --cpus 1 --memory 512m \
  --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD/app:/check" -w /check \
  -v "$PWD/runtime:/opt/anken:ro" -v "$PWD/runtime/anken.ini:/usr/local/etc/php/conf.d/anken.ini:ro" \
  -v "$PWD/socket:/dbsock:ro" php:8.4-cli \
  php artisan serve --host=127.0.0.1 --port=18474 --no-reload
sudo docker exec rehearsal32-app php artisan key:generate --no-interaction
sudo docker restart -t 5 rehearsal32-app
```

起動完了後に接続先を照合します。接続拒否なら数秒待ち、確認コマンドだけを再実行します。

```sh
sudo docker exec rehearsal32-app php artisan tinker --execute='dump(app()->environment(), DB::connection()->getDriverName(), DB::selectOne("SELECT DATABASE() AS db")->db, count(DB::select("SHOW TABLES")));'
```

`local`、`mysql`、`rehearsal32`、テーブル0件のときだけ進みます。

```sh
sudo docker exec rehearsal32-app php artisan migrate --no-interaction
sudo docker exec rehearsal32-app php artisan migrate:status
sudo docker exec rehearsal32-app php artisan tinker --execute='dump(App\Models\User::where("is_admin", true)->count(), App\Models\User::where("is_admin", false)->count(), App\Models\Project::count(), App\Models\Project::where("lock_version", 0)->count());'
```

5件がRan、人数と案件数がすべて0であることを確認してから、一度だけ架空データを投入します。

```sh
sudo docker exec rehearsal32-app php artisan db:seed --no-interaction
sudo docker exec rehearsal32-app php artisan tinker --execute='dump(App\Models\User::where("is_admin", true)->count(), App\Models\User::where("is_admin", false)->count(), App\Models\Project::count(), App\Models\Project::where("lock_version", 0)->count());'
sudo docker exec rehearsal32-app curl -fsS -o /dev/null -w 'login %{http_code}\n' http://127.0.0.1:18474/login
sudo docker exec rehearsal32-app curl -fsS -o /dev/null -w 'up %{http_code}\n' http://127.0.0.1:18474/up
sudo docker exec rehearsal32-app curl -sS -o /dev/null -w 'guest %{http_code}\n' http://127.0.0.1:18474/
sudo docker exec rehearsal32-app php vendor/bin/phpunit -c phpunit.xml --colors=never
```

### 停止・再開

Ubuntu側で、今回の再導入用コンテナだけを操作します。

```sh
sudo docker stop -t 5 rehearsal32-app
sudo docker stop -t 20 rehearsal32-db
sudo docker inspect -f '{{.Name}} {{.State.Status}}' rehearsal32-db rehearsal32-app
sudo docker start rehearsal32-db
sudo docker start rehearsal32-app
```

再開後は数秒待ち、先ほどの接続先・件数・curlの確認だけを繰り返します。初期化済みならテーブル10件、人数と案件は1・2・8・8です。通常終了時は停止の2行だけを実行します。停止だけでは検証用のDBと設定は残ります。

### 再導入試験の結果

- Macから既存のUbuntu VMを操作。PHP 8.4.29、Composer 2.11.4、Laravel 13.48.0、MySQL 8.4.13。空DBから移行5件、架空の管理者1人・スタッフ2人・案件8件、全案件の版番号0を確認しました。
- 初回の鍵読み込みエラーを解消後、コンテナ内のcurlでログイン画面200、ヘルスチェック200、未ログインの一覧302を確認しました。認証後の追加確認では、デモ専用の値をコンテナ内でのみ扱いました。管理者は一覧8件、検索1件、CSVは見出しを含む2行、見積書と請求書の番号を確認。スタッフは一覧4件、CSVは403、他担当の編集は404でした。上記の公開用コマンド例には認証情報を扱うログイン操作を含めていません。
- 停止・再開後もDB名、10テーブル、移行5件、件数、HTTP応答、ソース54ファイルが一致。標準SQLiteメモリテストは再開前後とも34テスト・429 assertions成功。今回のMySQLはデモ動作確認用です。
- 再導入用の一時環境は検証後に削除しました。手順1の常設デモ2個は停止・変更していません。Macブラウザの直接操作、Windows実機、OS・VMの構築、空のvendorからの再取得はこの試験に含みません。
