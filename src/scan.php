<?php
declare(strict_types=1);

function probe(string $file): array {
    $proc = proc_open(['ffprobe','-v','error','-show_entries',
        'format=duration:format_tags=title,artist,album,genre:stream=codec_type','-of','json',$file],
        [1 => ['pipe','w']], $pipes);
    if (!$proc) throw new RuntimeException('Cannot launch ffprobe');
    $raw = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($proc)) throw new RuntimeException("ffprobe failed: $file");
    $data = json_decode($raw,true,flags:JSON_THROW_ON_ERROR);
    if (!in_array('audio', array_column($data['streams'] ?? [],'codec_type'),true)) {
        throw new RuntimeException("No audio stream: $file");
    }
    $fmt = $data['format'];
    return [array_change_key_case($fmt['tags'] ?? []), (int)round((float)($fmt['duration'] ?? 0))];
}

function scan(bool $full): void {
    global $db;
    $root = musicRoot();
    $lock = fopen(__DIR__.'/../var/scan.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Scanner busy');
    $db->exec('CREATE TEMPORARY TABLE seen (mid BIGINT PRIMARY KEY)');
    $songs = $parsed = 0;
    $walk = function(string $dir, int $parent) use (&$walk,$root,$full,$db,&$songs,&$parsed) {
        foreach (new FilesystemIterator($root.'/'.$dir) as $item) {
            if ($item->isLink() || str_starts_with($item->getFilename(),'.')) continue;
            $isdir = $item->isDir();
            if (!$isdir && (!$item->isFile() || !in_array(strtolower($item->getExtension()),
                ['mp3','flac','m4a','ogg','opus','wav','aif','aiff','wv','aac'],true))) continue;
            $path = $dir.$item->getFilename();
            if (!mb_check_encoding($path,'UTF-8')) throw new RuntimeException('Non-UTF8 path');
            $key = hash('sha256',$path);
            $old = query('SELECT id,mtime,bytes,isdir,present FROM media WHERE pathkey=?',[$key])->fetch();
            $time = $item->getMTime();
            $size = $isdir ? 0 : $item->getSize();
            if (!$old || $full || $old['mtime'] != $time || $old['bytes'] != $size || $old['isdir'] != (int)$isdir) {
                [$tags,$duration] = $isdir ? [[],0] : probe($item->getPathname());
                if (!$isdir) $parsed++;
                $title = $tags['title'] ?? ($isdir ? $item->getFilename() : pathinfo($path,PATHINFO_FILENAME));
                $artist = $tags['artist'] ?? '';
                $album = $tags['album'] ?? '';
                $genre = $tags['genre'] ?? '';
                $values = [$path,$parent,(int)$isdir,$title,$artist,$album,$genre,$duration,$size,$time,
                    mb_strtolower("$title $artist $album $genre"),$key];
                if ($old) {
                    query('UPDATE media SET path=?,parent=?,isdir=?,title=?,artist=?,album=?,genre=?,
                        seconds=?,bytes=?,mtime=?,needle=?,present=1 WHERE pathkey=?',$values);
                } else {
                    query('INSERT INTO media(path,parent,isdir,title,artist,album,genre,seconds,bytes,mtime,needle,pathkey,present)
                        VALUES(?,?,?,?,?,?,?,?,?,?,?,?,1)',$values);
                }
            } elseif (!$old['present']) {
                query('UPDATE media SET present=1 WHERE id=?',[$old['id']]);
            }
            $id = (int)($old['id'] ?? $db->lastInsertId());
            query('INSERT INTO seen VALUES(?)',[$id]);
            if ($isdir) $walk($path.'/',$id);
            else $songs++;
        }
    };
    $walk('',0);
    if (!$songs && query('SELECT 1 FROM media WHERE isdir=0 AND present=1 LIMIT 1')->fetchColumn()) {
        throw new RuntimeException('Empty scan: check mount before removing entries');
    }
    query('UPDATE media SET present=0 WHERE present=1 AND NOT EXISTS (SELECT 1 FROM seen WHERE mid=media.id)');
    echo "songs=$songs parsed=$parsed\n";
}
