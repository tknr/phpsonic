<?php
declare(strict_types=1);

function playlists(string $action): array {
    global $uid,$db,$username;
    $all = $action==='getPlaylists';
    $new = $action==='createPlaylist' && !isset($_REQUEST['playlistId']);
    $write = !in_array($action,['getPlaylist','getPlaylists'],true);
    $id = $all || $new ? 0 : number($action==='getPlaylist'||$action==='deletePlaylist' ? 'id':'playlistId');
    if ($write) {
        $db->beginTransaction();
        $name = trim(param('name',''));
        if (mb_strlen($name)>255 || ($new && $name==='')) fail(10);
        if ($new) {
            query('INSERT INTO lists(owner,name) VALUES(?,?)',[$uid,$name]);
            $id = (int)$db->lastInsertId();
        } else {
            query('UPDATE lists SET name=name WHERE id=? AND owner=?',[$id,$uid]);
            if (!query('SELECT id FROM lists WHERE id=? AND owner=?',[$id,$uid])->fetch()) fail(70);
            if ($name!=='') query('UPDATE lists SET name=? WHERE id=?',[$name,$id]);
        }
        if ($action==='deletePlaylist') {
            query('DELETE FROM lists WHERE id=?',[$id]);
        } else {
            $songs = [];
            if ($action==='updatePlaylist') {
                $remove = array_flip(ids('songIndexToRemove'));
                foreach (query('SELECT e.song FROM entries e JOIN media m ON e.song=m.id WHERE e.list_id=? AND m.present=1 ORDER BY e.pos',[$id]) as $index=>$r) {
                    if (!isset($remove[$index])) $songs[] = $r['song'];
                }
            }
            foreach (ids($action==='createPlaylist'?'songId':'songIdToAdd') as $song) {
                if (mediaRow($song)['isdir']) fail(70);
                $songs[] = $song;
            }
            query('DELETE FROM entries WHERE list_id=?',[$id]);
            $insert = $db->prepare('INSERT INTO entries(list_id,pos,song) VALUES(?,?,?)');
            foreach ($songs as $i=>$song) $insert->execute([$id,$i,$song]);
        }
        $db->commit();
        if ($action!=='createPlaylist') return [];
    }
    $rows = query('SELECT l.id,l.name,COUNT(m.id) AS n,COALESCE(SUM(m.seconds),0) AS duration
        FROM lists l LEFT JOIN entries e ON e.list_id=l.id LEFT JOIN media m ON m.id=e.song AND m.present=1
        WHERE l.owner=? '.($all?'':'AND l.id=?').' GROUP BY l.id,l.name ORDER BY l.name,l.id',
        $all?[$uid]:[$uid,$id]);
    $result = [];
    foreach ($rows as $r) {
        $item = ['id'=>(string)$r['id'],'name'=>$r['name'],'owner'=>$username,'public'=>false,
            'songCount'=>(int)$r['n'],'duration'=>(int)$r['duration']];
        if (!$all) {
            $item['entry'] = array_map('child',query('SELECT m.* FROM entries e JOIN media m ON m.id=e.song
                WHERE e.list_id=? AND m.present=1 ORDER BY e.pos',[$id])->fetchAll());
            return ['playlist'=>$item];
        }
        $result[] = $item;
    }
    if (!$all) fail(70);
    return ['playlists'=>['playlist'=>$result]];
}
