# 0.1.0 開発版

## 実装済み

- SQLite / MariaDB の新規初期化、ユーザー作成、Argon2id、単一音楽ルート、ffprobe による差分・全件スキャン。
- GET / フォーム POST、XML / JSON、.view 有無、次の20メソッドの基本動作。1.16.1 は応答形式の識別用で全仕様対応を意味しない。
- ping、getMusicFolders、getIndexes、getMusicDirectory、getSong、getRandomSongs、search2、getAlbumList、getAlbum、getStarred、star、unstar、getPlaylists、getPlaylist、createPlaylist、updatePlaylist、deletePlaylist、stream、download、getCoverArt。

## 制限と次の作業

- アルバムは直下に曲があるフォルダ単位。一覧は newest、random、alphabeticalByName、alphabeticalByArtist。search2 は曲のみの部分一致。カバーは同じフォルダの cover / folder の jpg、png の原寸画像。stream は原音のみ。サイズやビットレートなど一部オプションは未対応。
- プレイリストは所有者専用。お気に入りは曲単位。アクセス権の細分化、トークン認証、JSONP、再生履歴、ジャンル、Podcast、Jukebox、Web 管理画面、DB 移行、CUE、変換処理は未実装。
- 実機確認は nginx + FPM の内部配信、Jamstash のログイン、一覧、M3U8、DJ Mode、iOS Safari のシーク。次に既存 DB の読取専用移行と、ID・パス照合、実ライブラリでの速度測定を行う。
