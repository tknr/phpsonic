<?php
declare(strict_types=1);

function mediaRow(int $id): array {
    return query('SELECT * FROM media WHERE id=? AND present=1',[$id])->fetch() ?: fail(70);
}

function safePath(string $path): string {
    clearstatcache(true);
    $file = musicRoot().'/'.$path;
    if (realpath($file) !== $file || !is_file($file) || !is_readable($file)) fail(70);
    return $file;
}

function cover(array $row): ?string {
    $dir = $row['isdir'] ? $row['path'] : dirname($row['path']);
    foreach (['cover.jpg','folder.jpg','cover.png','folder.png'] as $name) {
        $p = ($dir==='.' ? '' : $dir.'/').$name;
        if (is_file(musicRoot().'/'.$p)) return $p;
    }
    return null;
}

function mime(string $path): string {
    return match (strtolower(pathinfo($path,PATHINFO_EXTENSION))) {
        'mp3'=>'audio/mpeg','m4a'=>'audio/mp4','flac'=>'audio/flac','ogg','opus'=>'audio/ogg',
        'wav'=>'audio/wav','aac'=>'audio/aac','aif','aiff'=>'audio/aiff','wv'=>'audio/wavpack',
        'png'=>'image/png','jpg'=>'image/jpeg', default=>'application/octet-stream'
    };
}

function sendFile(string $path): never {
    global $config;
    $file = safePath($path);
    header('Content-Type: '.mime($path));
    if ($config['accel'] ?? false) {
        header('X-Accel-Redirect: /_phpsonic/'.implode('/',array_map('rawurlencode',explode('/',$path))));
        exit;
    }
    $fp = fopen($file,'rb');
    if (!$fp) fail(70);
    $size = fstat($fp)['size'];
    $start = 0;
    $end = $size-1;
    header('Accept-Ranges: bytes');
    if (isset($_SERVER['HTTP_RANGE'])) {
        $valid = preg_match('/^bytes=(\d*)-(\d*)$/D',$_SERVER['HTTP_RANGE'],$m) && ($m[1]!=='' || $m[2]!=='');
        if ($valid) {
            $start = $m[1]==='' ? max(0,$size-(int)$m[2]) : (int)$m[1];
            if ($m[1]!=='' && $m[2]!=='') $end = min($end,(int)$m[2]);
        }
        if (!$valid || $start>$end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: '.($end-$start+1));
    if ($_SERVER['REQUEST_METHOD']!=='HEAD' && $size) {
        stream_copy_to_stream($fp,fopen('php://output','wb'),$end-$start+1,$start);
    }
    exit;
}

function child(array $r): array {
    $out = ['id'=>(string)$r['id'],'parent'=>(string)$r['parent'],'isDir'=>(bool)$r['isdir'],
        'title'=>$r['title'],'path'=>$r['path']];
    if (!$r['isdir']) {
        $out += ['artist'=>$r['artist'],'album'=>$r['album'],'genre'=>$r['genre'],
            'size'=>(int)$r['bytes'],'duration'=>(int)$r['seconds'],'type'=>'music',
            'suffix'=>strtolower(pathinfo($r['path'],PATHINFO_EXTENSION)),'contentType'=>mime($r['path'])];
    }
    if (isset($r['created'])) $out['starred'] = $r['created'];
    if (cover($r)) $out['coverArt'] = $out['id'];
    return $out;
}

function browse(string $condition, array $values=[], string $order='m.title,m.id'): array {
    global $uid;
    return array_map('child',query("SELECT m.*,s.created FROM media m LEFT JOIN stars s
        ON s.song=m.id AND s.uid=? WHERE m.present=1 AND $condition ORDER BY $order",[$uid,...$values])->fetchAll());
}

function page(string $size='size',string $offset='offset'): string {
    $n = min(500,number($size,20));
    $skip = number($offset,0);
    return " LIMIT $n OFFSET $skip";
}
