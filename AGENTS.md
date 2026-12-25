# phpsonic 開発ルール

- PHP 8.5、SQLite、MariaDB を維持し、SQL の値には PDO プレースホルダーを使う。
- 実際の音源や既存 Airsonic DB に書き込まない。秘密情報、DB、ログ、音源をコミットしない。
- Jamstash 互換性を優先し、ID の JSON 型、相対パス、重複曲、フォルダ階層、認証、アクセス境界の回帰を確認する。
- API と DB の変更時は両 DB でテストする。ドキュメントの対応状況も更新する。

## テスト

プロジェクト直下で実行。テストは一時ディレクトリ内に無音の WAV、設定、SQLite DB を作成し、ローカル HTTP 経由で API を検証する。MariaDB では空の使い捨て DB phpsonic_test を別途用意する。テスト後も MariaDB のデータは残るため再実行には新しい空 DB を用意すること。

```bash
for f in bin/console src/*.php public/*.php config/example.php; do php -l "$f" || exit 1; done
python3 tests/smoke.py
export TEST_MYSQL_DSN='mysql:host=127.0.0.1;port=3306;dbname=phpsonic_test;charset=utf8mb4'
export TEST_MYSQL_USER=phpsonic_test
read -rsp 'Test DB password: ' TEST_MYSQL_PASSWORD; echo
export TEST_MYSQL_PASSWORD
python3 tests/smoke.py
unset TEST_MYSQL_PASSWORD TEST_MYSQL_USER TEST_MYSQL_DSN
```
