# phpsonic 0.1.0

PHP 8.5 で実装した Subsonic 互換 API の開発版です。Jamstash から利用する基本機能を先行実装しています。Airsonic-CE の Java コードは同梱しません。既存の Airsonic とは別の URL・DB で検証してください。

## 必要なもの

PHP 8.5 CLI、PDO、pdo_sqlite または pdo_mysql、mbstring、ctype、XMLWriter、Argon2id、ffprobe（FFmpeg）、Linux。スキャンには proc_open が必要です。通常の配備には nginx と PHP 8.5 FPM、結合テストには Python 3 が必要です。Composer 依存はありません。

## 初期設定

プロジェクト直下で実行します。PHP 8.5 が php として起動することを確認してください。

```bash
php -v
php -r 'print_r(PDO::getAvailableDrivers()); print_r(password_algos());'
ffprobe -version
mkdir -p var
chmod 750 var
cp -n config/example.php config/local.php
chmod 640 config/local.php
```

config/local.php の music を読み取り可能な音楽専用ディレクトリの絶対パスに変更します。初回は少数のテスト曲を推奨します。全ユーザーがこのフォルダを参照・ダウンロードできます。音源は読み取り専用にして、DB や秘密情報をこのディレクトリに置かないでください。

- SQLite は既定の DSN を使います。DB ファイルと WAL を作成するため var 全体に実行ユーザーの書き込み権限が必要です。
- MariaDB は専用の空 DB を用意し、設定例の mysql: で始まる DSN を選択して user と password を指定します。既存 Airsonic の DB を指定しないでください。下記のパスワードは必ず変更します。

```sql
CREATE DATABASE phpsonic CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
CREATE USER 'phpsonic'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_RANDOM_SECRET';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,INDEX,CREATE TEMPORARY TABLES
ON phpsonic.* TO 'phpsonic'@'127.0.0.1';
```

DB ごとに以下を実行します。DSN 切り替えによる自動データ移行はありません。CLI と FPM は同じ設定・実行ユーザーを推奨します。PHPSONIC_CONFIG 環境変数で設定ファイルの絶対パスを指定できます。

```bash
php bin/console init
read -rsp 'Password (12+ bytes): ' pass; echo
printf '%s\n' "$pass" | php bin/console user:add demo
unset pass
php bin/console scan
php -S 127.0.0.1:8099 -t public public/index.php
```

開発サーバーは localhost 検証用です。別端末で以下を実行し、status が ok になることを確認します。

```bash
read -rsp 'Password: ' pass; echo
printf '%s' "$pass" | curl -sS --data-urlencode p@- -d 'u=demo&v=1.16.1&c=check&f=json' \
  http://127.0.0.1:8099/phpsonic/rest/ping.view
unset pass
```

## nginx と Jamstash

1. 既存の HTTPS server に config/nginx.conf.example を組み込みます。ソース配置先、FPM のソケット、alias を実際の値に合わせます。公開する PHP エントリは public/index.php のみです。プロジェクト全体を公開ディレクトリに配置しないでください。
2. nginx からも音源が読める場合に限り accel を true にします。これで認証後の原音配信を nginx に委譲します。false は PHP による単一区間 Range 配信です。nginx -t で設定確認後にリロードしてください。
3. Jamstash を同一オリジンに置き、接続先を https://サーバー名/phpsonic 、形式を JSON、Jukebox を OFF にします。既存の /airsonic/ は維持してください。
4. 検証用の別ブラウザープロファイルを使用し、フォルダ、検索、M3U8、2曲同時再生、シークを確認してください。新規採番のため旧 ID と一致する保証はありません。DJ の保存データはまだ移行できません。

認証は u と p（平文または enc: + UTF-8 の16進表現）に対応します。enc: は暗号化ではありません。専用ユーザーと HTTPS を使い、クエリ文字列をログに保存しないでください。開発サーバーのログにも注意してください。インターネットへの公開は想定していません。

## 再スキャン

`php bin/console scan` は更新日時（秒）とサイズに変更があった曲だけを再解析します。タグを同じサイズ・日時で編集した場合は `php bin/console scan --full` を使います。同じ相対パスへの再登録時は ID を再利用し、移動・改名は新規扱いです。スキャン中の変更は順次反映します。ffprobe エラー時は途中で停止し、未検出曲の一括非表示を行いません。全曲消失時もマウントを確認するため処理を中断します。

対応範囲・制限は docs/DEVELOPMENT_STATUS.md、テスト手順は AGENTS.md を参照してください。
