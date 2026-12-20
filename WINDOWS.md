# WindowsでDocker Desktopを準備する

[README](README.md) ｜ [導入済みの方は共通手順へ](DOCKER_DESKTOP.md)

**Windows実機では未検証です。** 以下はLinuxコンテナを使うための手順と確認の目安です。

1. 「設定」→「システム」→「バージョン情報」でWindowsの版とシステムの種類を確認します。
2. [Docker公式のWindowsインストール手順](https://docs.docker.com/desktop/setup/install/windows-install/) で対応OS、CPU、メモリ、仮想化、WSL 2の要件を確認します。WSL 2を使う場合はPowerShellで `wsl --version` を確認します。要件不足や管理者権限が必要な場合は、端末の管理方針に従ってください。
3. 公式ページでCPUに合うインストーラを選び、案内に沿って導入します。ここではWSL 2を使い、Linuxコンテナで動かす想定です。再起動を求められた場合は完了後にDocker Desktopを開き、使用条件を確認してエンジンの起動を待ちます。導入済みなら再インストールは不要です。
4. エクスプローラーでファイル名拡張子を表示し、展開した作業フォルダを「ターミナルで開く」で開きます。PowerShellを選びます。メニューがない場合はPowerShellで `Set-Location -LiteralPath 'C:\demo\anken-management-demo'` の例を実際の展開先に置き換えます。

初回の8000番の使用状況は次のコマンドで確認できます。

```powershell
Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -eq 8000 }
```

待受が表示されたらそのプロセスを止めずに用途を確認します。既存デモなら初期化は不要です。

**次は [Windows・Mac共通手順](DOCKER_DESKTOP.md) に進みます。** Windows版のPHP、Composer、MySQLを別途導入したり、Windows側にDBを作ったりする必要はありません。

## 実機での確認欄

- [ ] Docker Desktopの接続先とLinuxコンテナを確認
- [ ] 新規DBの空状態、移行5件、架空案件8件を確認
- [ ] ログイン、CSS、検索、帳票、ログアウトを確認
- [ ] 停止・再開後のデータ保持を確認

不具合を記録する場合は手順番号と症状だけを共有し、設定値やログ全文は貼り付けないでください。
