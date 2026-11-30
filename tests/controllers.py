#!/usr/bin/env python3
"""Exercise actual HTTP controller responses using isolated boundary doubles."""
from pathlib import Path
import subprocess,socket,time,urllib.request,urllib.error,json,os,tempfile,email.utils
root=Path(__file__).resolve().parents[1]
with socket.socket() as s: s.bind(('127.0.0.1',0));port=s.getsockname()[1]
test_storage=tempfile.TemporaryDirectory(prefix='heureka-controller-')
env=dict(os.environ,HEUREKA_CONTROLLER_TEST_ROOT=test_storage.name)
def publish(market,xml,signature):
    # Real module publication/validation, synthetic XML and isolated filesystem only.
    code="""define('_PS_VERSION_','9.0.0');require $argv[1];$s=new JooboxHeurekaStorage(getenv('HEUREKA_CONTROLLER_TEST_ROOT'),1);$xml=$argv[3];$m=$s->publish(['EXPORT_DIR'=>'feeds'],$argv[2],$argv[4],function($h)use($xml){JooboxHeurekaStorage::write($h,$xml);return substr_count($xml,'<SHOPITEM>');});echo json_encode($m);"""
    result=subprocess.run(['php','-r',code,str(root/'classes/JooboxHeurekaStorage.php'),market,xml,signature],env=env,capture_output=True,text=True,check=True)
    return json.loads(result.stdout)
initial=publish('sk','<?xml version="1.0"?><SHOP/>','old-fingerprint')
publish('cz','<?xml version="1.0"?><SHOP/>','cz-fingerprint')
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}',str(root/'tests/fixtures/controller-router.php')],cwd=root,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
def request(path,method='GET',headers=None):
    req=urllib.request.Request(f'http://127.0.0.1:{port}'+path,method=method,headers=headers or {})
    try: response=urllib.request.urlopen(req,timeout=5)
    except urllib.error.HTTPError as e: response=e
    return response.status,response.headers,response.read()
try:
    for _ in range(50):
        try:
            status,headers,body=request('/feed');break
        except urllib.error.URLError: time.sleep(.05)
    assert status==200 and headers['Content-Type']=='application/xml; charset=UTF-8' and b'<SHOP/>' in body, (status, body[:200])
    assert int(headers['Content-Length']) == len(body)
    assert b'<html' not in body and b'Storefront' not in body
    assert request('/feed',headers={'If-None-Match':headers['ETag']})[0]==304
    assert request('/feed','HEAD')[2]==b''
    assert request('/feed?market=cz')[1]['Content-Disposition'].endswith('"heureka-cz.xml"')
    old_etag=headers['ETag']
    new_xml='<?xml version="1.0"?><SHOP><SHOPITEM><ITEM_ID>new</ITEM_ID></SHOPITEM></SHOP>'
    new=publish('sk',new_xml,'new-fingerprint')
    status,new_headers,new_body=request('/feed?market=sk',headers={'If-None-Match':old_etag})
    assert status==200 and new_body==new_xml.encode() and new_headers['ETag']=='"'+new['hash']+'"'
    assert new_headers['Last-Modified']==email.utils.formatdate(new['generated'],usegmt=True)
    assert request('/feed?market=sk',headers={'If-None-Match':new_headers['ETag']})[0]==304
    assert request('/feed?market=cz')[1]['ETag']==old_etag, 'SK publication changed CZ'
    storage=Path(test_storage.name)/'feeds';manifest=storage/'shop-1-heureka-sk.json';saved=manifest.read_bytes()
    manifest.unlink()
    assert request('/feed?market=sk')[0]==503, 'Never-published/missing snapshot must remain unavailable'
    manifest.write_bytes(saved)
    xml_path=storage/new['file'];xml_path.write_bytes(new_xml.replace('>new<','>bad<').encode())
    assert request('/feed?market=sk',headers={'If-None-Match':new_headers['ETag']})[0]==503, 'Corrupt snapshot must not return XML or304'
    xml_path.write_text(new_xml)
    for path,expected in [('/feed?market=disabled',404),('/feed?market=invalid',503),('/feed?id_shop=2',503),('/cron',403),('/cron?token=bad',403),('/cron?token=overlap-fixture',409),('/cron?token=authorized-fixture&id_shop=2',403)]:
        status,headers,body=request(path)
        assert status==expected,(path,status)
        assert b'/private/' not in body and b'Secret' not in body and headers['Cache-Control']=='no-store'
    status,headers,body=request('/cron?token=authorized-fixture')
    assert status==200 and json.loads(body)['feeds']['sk']['status']=='Ready'
    print('PASS: machine endpoints isolated from storefront rendering; exact XML length; public XML, ETag/304, HEAD, market URL, disabled/missing feed, cron status, shop rejection, generic errors, real atomic publication/new ETag/Last-Modified, missing/corrupt snapshots and market isolation.')
finally:
    server.terminate();server.wait(timeout=5);test_storage.cleanup()
