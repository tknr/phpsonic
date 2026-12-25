<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

function fail(int $code): never {
    throw new DomainException([10=>'Invalid parameter',40=>'Wrong username or password',50=>'Access denied',
        70=>'Not found',0=>'Unsupported method'][$code],$code);
}

function param(string $name, ?string $default=null): string {
    $p = $_REQUEST[$name] ?? $default;
    if (!is_string($p)) fail(10);
    return $p;
}

function number(string $key, ?int $default=null): int {
    $p = param($key,$default===null ? null : (string)$default);
    if (!ctype_digit($p)) fail(10);
    return (int)$p;
}

// PHP normally discards all but the last repeated key in form/query data.
function ids(string $key): array {
    $result = [];
    foreach (explode('&',($_SERVER['QUERY_STRING'] ?? '').'&'.file_get_contents('php://input')) as $pair) {
        [$k,$v] = array_pad(explode('=',$pair,2),2,'');
        if (!in_array(urldecode($k),[$key,$key.'[]'],true)) continue;
        $v = urldecode($v);
        if (!ctype_digit($v)) fail(10);
        $result[] = (int)$v;
    }
    return $result;
}

function handle(string $method): array {
    global $uid,$sqlite;
    switch ($method) {
        case 'ping': return [];
        case 'getAlbumList': return albums();
        case 'getAlbum': return album();
        case 'getMusicFolders': return ['musicFolders'=>['musicFolder'=>[['id'=>1,'name'=>'Music']]]];
        case 'getIndexes':
            $indexes = [];
            foreach (browse('m.parent=0 AND m.isdir=1') as $dir) {
                $letter = mb_strtoupper(mb_substr($dir['title'],0,1));
                $indexes[$letter]['name'] = $letter;
                $indexes[$letter]['artist'][] = ['id'=>$dir['id'],'name'=>$dir['title']];
            }
            return ['indexes'=>['lastModified'=>time()*1000,'index'=>array_values($indexes),
                'child'=>browse('m.parent=0 AND m.isdir=0')]];
        case 'getMusicDirectory':
            $id = number('id');
            $r = $id ? mediaRow($id) : ['title'=>'Music','isdir'=>1];
            if (!$r['isdir']) fail(70);
            return ['directory'=>['id'=>(string)$id,'name'=>$r['title'],
                'child'=>browse('m.parent=?',[$id],'m.isdir DESC,m.title,m.id')]];
        case 'getSong':
            $r = browse('m.id=? AND m.isdir=0',[number('id')]);
            return ['song'=>$r[0] ?? fail(70)];
        case 'search2':
            return ['searchResult2'=>['song'=>browse('m.isdir=0 AND INSTR(m.needle,?)>0',
                [mb_strtolower(param('query'))],'m.title,m.id'.page('songCount','songOffset'))]];
        case 'getRandomSongs':
            return ['randomSongs'=>['song'=>browse('m.isdir=0',[],($sqlite?'RANDOM()':'RAND()').page())]];
        case 'getStarred':
            return ['starred'=>['song'=>browse('s.created IS NOT NULL AND m.isdir=0',[],'s.created DESC,m.id')]];
        case 'star': case 'unstar':
            $songs = ids('id');
            if (!$songs) fail(10);
            foreach ($songs as $id) {
                if (mediaRow($id)['isdir']) fail(70);
                if ($method==='star') {
                    query('INSERT INTO stars(uid,song,created) VALUES(?,?,?) '.($sqlite ?
                        'ON CONFLICT(uid,song) DO NOTHING':'ON DUPLICATE KEY UPDATE song=VALUES(song)'),
                        [$uid,$id,gmdate('Y-m-d\TH:i:s\Z')]);
                } else query('DELETE FROM stars WHERE uid=? AND song=?',[$uid,$id]);
            }
            return [];
        case 'getPlaylists': case 'getPlaylist': case 'updatePlaylist': case 'createPlaylist': case 'deletePlaylist':
            return playlists($method);
        case 'stream': case 'download': case 'getCoverArt':
            $r = mediaRow(number('id'));
            if ($method==='getCoverArt') sendFile(cover($r) ?? fail(70));
            if ($r['isdir']) fail(70);
            sendFile($r['path']);
        default: fail(0);
    }
}

function xmlNode(XMLWriter $xml,string $key,array $data): void {
    $xml->startElement($key);
    foreach ($data as $k=>$v) if (!is_array($v)) {
        $xml->writeAttribute($k,is_bool($v)?($v?'true':'false'):(string)$v);
    }
    foreach ($data as $k=>$v) if (is_array($v)) {
        foreach (array_is_list($v)?$v:[$v] as $node) xmlNode($xml,$k,$node);
    }
    $xml->endElement();
}

$_REQUEST = array_replace($_GET,$_POST);
$reply = ['status'=>'ok','version'=>'1.16.1'];
try {
    require __DIR__.'/../src/bootstrap.php';
    require __DIR__.'/../src/media.php';
    require __DIR__.'/../src/lists.php';
    require __DIR__.'/../src/albums.php';
    $path = explode('?',$_SERVER['REQUEST_URI'],2)[0];
    if (!preg_match('~/rest/([a-zA-Z0-9]+)(?:\.view)?$~D',$path,$m)) fail(70);
    if (!in_array(param("f","xml"),["xml","json"],true)) fail(10);
    $username = param('u');
    $password = param('p');
    if (str_starts_with($password,'enc:')) {
        $hex = substr($password,4);
        if (strlen($hex)%2 || !ctype_xdigit($hex)) fail(40);
        $password = hex2bin($hex);
    }
    $user = query('SELECT * FROM users WHERE username=?',[$username])->fetch();
    if (!$user || !password_verify($password,$user['passhash'])) fail(40);
    $uid = (int)$user['id'];
    $reply += handle($m[1]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    $reply['status'] = 'failed';
    $reply['error'] = $e instanceof DomainException ? ['code'=>$e->getCode(),'message'=>$e->getMessage()]
        : ['code'=>0,'message'=>'Internal error'];
    if (!$e instanceof DomainException) error_log(get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
}

if (($_REQUEST['f'] ?? 'xml')==='json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['subsonic-response'=>$reply],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} else {
    header('Content-Type: application/xml; charset=utf-8');
    $xml = new XMLWriter();
    $xml->openMemory();
    $xml->startDocument('1.0','UTF-8');
    xmlNode($xml,'subsonic-response',['xmlns'=>'http://subsonic.org/restapi']+$reply);
    echo $xml->outputMemory();
}
