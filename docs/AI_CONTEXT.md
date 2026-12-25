# 開発環境と目的

Ubuntu 24.04、nginx、PHP 8.5 FPM/CLI、SQLite または MariaDB。OpenJDK 21 + Tomcat 11 の Airsonic-Advanced 11.1.4 と並行稼働して比較する。移植の参照元は maghiel/airsonic-ce の ee2f94b。クライアントは tknr/Jamstash の Firefox・iOS Safari 版。

API は public/index.php、PDO と初期 DDL は src/bootstrap.php、差分スキャンは src/scan.php、配信は src/media.php。DJ 状態のキーは origin、pathname、ユーザー名、楽曲 ID に依存し、M3U8 は track.path に依存する。既存 ID の移行検証前に本番 URL を変更しない。
