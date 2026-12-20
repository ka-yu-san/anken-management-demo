# MacでDocker Desktopを準備する

[README](README.md) ｜ [導入済みの方は共通手順へ](DOCKER_DESKTOP.md)

1. Appleメニューの「このMacについて」でチップとmacOSの版を確認します。
2. [Docker公式のMacインストール手順](https://docs.docker.com/desktop/setup/install/mac-install/) で対応OSと要件を確認し、AppleシリコンまたはIntelに合うインストーラを選びます。
3. ダウンロードしたディスクイメージを開き、Dockerを「アプリケーション」に移動します。Docker Desktopを開き、使用条件と初期設定を確認してエンジンの起動を待ちます。導入済みなら再インストールは不要です。
4. ターミナルを開きます。作業フォルダへ移動するには、`cd` と半角スペースを入力し、FinderからフォルダをドラッグしてReturnを押します。

初回の8000番の使用状況は次のコマンドで確認できます。

```sh
lsof -nP -iTCP:8000 -sTCP:LISTEN
```

待受が表示されたらそのプロセスを止めずに用途を確認します。既存デモなら初期化は不要です。

**次は [Windows・Mac共通手順](DOCKER_DESKTOP.md) に進みます。** Multipass、SSH転送、Node中継の準備は不要です。

AppleシリコンのMacでの実測範囲は[README](README.md)に記載しています。Intel Macは未検証です。
