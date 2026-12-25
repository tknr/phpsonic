"""Run from the project root. Only use an empty, disposable MariaDB database."""
import json, os, socket, subprocess, tempfile, time, wave, secrets
from pathlib import Path
from urllib.parse import urlencode, quote
from urllib.request import Request, urlopen
from urllib.error import HTTPError
from xml.etree import ElementTree

def test(mysql):
    with tempfile.TemporaryDirectory() as tmp:
        work = Path(tmp)
        music = work/'music'
        folder = music/'テスト #1'
        folder.mkdir(parents=True)
        song = folder/'曲 ABC & 100%.wav'
        with wave.open(str(song),'wb') as w:
            w.setparams((1,2,8000,0,'NONE',''))
            w.writeframes(bytes(16000))
        data = song.read_bytes()
        (folder/'cover.jpg').write_bytes(b'cover')
        (folder/'link.wav').symlink_to(song)
        env = os.environ.copy()
        env.update(PHPSONIC_CONFIG=str(work/'config.php'), ROOT=str(music),
                   DSN=env['TEST_MYSQL_DSN'] if mysql else 'sqlite:'+str(work/'test.db'))
        (work/'config.php').write_text("""<?php return ['music'=>getenv('ROOT'),'dsn'=>getenv('DSN'),
            'user'=>getenv('TEST_MYSQL_USER')?:null,'password'=>getenv('TEST_MYSQL_PASSWORD')?:null,
            'accel'=>file_exists(__DIR__.'/accel')];""")
        password = secrets.token_hex(14)
        def cli(*args):
            return subprocess.check_output(['php','bin/console',*args],env=env,input=password.encode()).decode()
        cli('init')
        cli('init')
        for u in ['one','two']: cli('user:add',u)
        assert 'songs=1 parsed=1' in cli('scan')
        assert 'parsed=0' in cli('scan')
        with socket.socket() as s:
            s.bind(('127.0.0.1',0))
            addr = '127.0.0.1:'+str(s.getsockname()[1])
        server = subprocess.Popen(['php','-S',addr,'-t','public','public/index.php'],env=env,stderr=subprocess.DEVNULL)
        try:
            for i in range(100):
                try:
                    with socket.create_connection(('127.0.0.1',int(addr.split(':')[1]))): break
                except OSError: time.sleep(.03)
            def req(action,headers=None,post=False,**params):
                fields = urlencode(dict({'u':'one','p':password,'f':'json'},**params),doseq=True)
                url = 'http://'+addr+'/phpsonic/rest/'+action+'.view'
                return urlopen(Request(url if post else url+'?'+fields,fields.encode() if post else None,headers or {}),timeout=8)
            def call(action,error=None,**params):
                r = json.load(req(action,**params))['subsonic-response']
                if error is None: assert r['status']=='ok',r
                else: assert r['error']['code']==error,r
                return r
            call('ping',p='wrong',error=40)
            call('ping',p='enc:xx',error=40)
            call('notImplemented',error=0)
            call('ping',p='enc:'+password.encode().hex(),post=True)
            assert ElementTree.fromstring(req('ping',f='xml').read()).get('status')=='ok'
            call('getMusicFolders')
            folder_id = call('getIndexes')['indexes']['index'][0]['artist'][0]['id']
            items = call('getMusicDirectory',id=folder_id)['directory']['child']
            assert len(items)==1
            sid = items[0]['id']
            assert ElementTree.fromstring(req('getSong',id=sid,f='xml').read())[0].attrib['path']==str(song.relative_to(music))
            assert call('getAlbumList',type='random')['albumList']['album'][0]['id']==folder_id
            assert call('getAlbum',id=folder_id)['album']['song'][0]['id']==sid
            assert call('search2',query='曲 abc')['searchResult2']['song'][0]['id']==sid
            assert call('getSong',id=sid)['song']['path']==str(song.relative_to(music))
            assert call('getRandomSongs')['randomSongs']['song'][0]['id']==sid
            assert req('download',id=sid).read()==data
            assert req('getCoverArt',id=sid).read()==b'cover'
            for hdr,expected in [('bytes=0-1',data[:2]),('bytes=-7',data[-7:]),('bytes=10-',data[10:])]:
                r = req('stream',id=sid,headers={'Range':hdr})
                assert r.status==206 and r.read()==expected
            try: req('stream',id=sid,headers={'Range':'bytes=99999-'})
            except HTTPError as e: assert e.code==416
            else: raise AssertionError('Expected 416')
            (work/'accel').touch()
            assert req('stream',id=sid).headers['X-Accel-Redirect']=='/_phpsonic/'+quote(items[0]['path'])
            (work/'accel').unlink()
            for _ in range(2): call('star',id=sid)
            assert len(call('getStarred')['starred']['song'])==1
            call('unstar',id=sid)
            assert call('getStarred')['starred']['song']==[]
            lid = call('createPlaylist',post=True,name='日本語 🎧',songId=[sid,sid])['playlist']['id']
            call('getPlaylist',id=lid,u='two',error=70)
            call('deletePlaylist',id=lid,u='two',error=70)
            assert call('getPlaylists')['playlists']['playlist'][0]['songCount']==2
            call('updatePlaylist',playlistId=lid,songIndexToRemove=0)
            call('updatePlaylist',playlistId=lid,songIdToAdd=999,error=70)
            assert len(call('getPlaylist',id=lid)['playlist']['entry'])==1
            (music/"second.wav").write_bytes(data)
            cli("scan")
            second = call("search2",query="second")["searchResult2"]["song"][0]["id"]
            call("updatePlaylist",playlistId=lid,songIdToAdd=[second,sid])
            assert [x["id"] for x in call("getPlaylist",id=lid)["playlist"]["entry"]]==[sid,second,sid]
            (music/"second.wav").unlink()
            call('deletePlaylist',id=lid)
            assert 'parsed=1' in cli('scan','--full')
            assert call('getSong',id=sid)['song']==items[0]
            other = music/'b.wav'
            song.rename(other)
            song.symlink_to(other)
            call('stream',id=sid,error=70)
            cli('scan')
            call('getSong',id=sid,error=70)
            song.unlink()
            other.rename(song)
            cli('scan')
            call('getSong',id=sid)
            print(('MariaDB' if mysql else 'SQLite')+' PASS',flush=True)
        finally:
            server.terminate()
            server.wait()

if __name__=='__main__':
    test(False)
    if os.getenv('TEST_MYSQL_DSN'):
        assert 'dbname=phpsonic_test' in os.environ['TEST_MYSQL_DSN'].split(';')
        test(True)
