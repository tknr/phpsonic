<?php
declare(strict_types=1);

// A folder with direct song children represents one album in this release.
function albums(): array {
    global $sqlite;
    $order = match(param('type','newest')) {
        'random' => $sqlite?'RANDOM()':'RAND()',
        'newest' => 'm.mtime DESC,m.id DESC',
        'alphabeticalByName' => 'm.title,m.id',
        'alphabeticalByArtist' => 'a.artist,m.title,m.id',
        default => fail(10),
    };
    $rows = query("SELECT m.id,m.path,m.title,m.parent,m.isdir,a.artist,a.n,a.duration FROM media m
        JOIN (SELECT parent,MIN(artist) AS artist,COUNT(*) AS n,SUM(seconds) AS duration
            FROM media WHERE present=1 AND isdir=0 GROUP BY parent) a ON a.parent=m.id
        WHERE m.present=1 AND m.isdir=1 ORDER BY $order".page());
    $out = [];
    foreach ($rows as $r) {
        $out[] = child($r)+['artist'=>$r['artist'],'album'=>$r['title'],
            'songCount'=>(int)$r['n'],'duration'=>(int)$r['duration']];
    }
    return ['albumList'=>['album'=>$out]];
}

function album(): array {
    $id = number('id');
    $dir = mediaRow($id);
    if (!$dir['isdir']) fail(70);
    $songs = browse('m.parent=? AND m.isdir=0',[$id]);
    if (!$songs) fail(70);
    $a = ['id'=>(string)$id,'name'=>$dir['title'],'artist'=>$songs[0]['artist'],
        'songCount'=>count($songs),'duration'=>array_sum(array_column($songs,'duration')),'song'=>$songs];
    if (cover($dir)) $a['coverArt'] = (string)$id;
    return ['album'=>$a];
}
