#!/usr/bin/env python3
"""Exercise actual HTTP controller responses using isolated boundary doubles."""
from pathlib import Path
import subprocess,socket,time,urllib.request,urllib.error,json
root=Path(__file__).resolve().parents[1]
with socket.socket() as s: s.bind(('127.0.0.1',0));port=s.getsockname()[1]
server=subprocess.Popen(['php','-S',f'127.0.0.1:{port}',str(root/'tests/fixtures/controller-router.php')],cwd=root,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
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
    assert status==200 and headers['Content-Type']=='application/xml; charset=UTF-8' and b'<SHOP/>' in body
    assert request('/feed',headers={'If-None-Match':headers['ETag']})[0]==304
    assert request('/feed','HEAD')[2]==b''
    assert request('/feed?market=cz')[1]['Content-Disposition'].endswith('"heureka-cz.xml"')
    for path,expected in [('/feed?market=disabled',404),('/feed?market=invalid',503),('/feed?id_shop=2',503),('/cron',403),('/cron?token=bad',403),('/cron?token=overlap-fixture',409),('/cron?token=authorized-fixture&id_shop=2',403)]:
        status,headers,body=request(path)
        assert status==expected,(path,status)
        assert b'/private/' not in body and b'Secret' not in body and headers['Cache-Control']=='no-store'
    status,headers,body=request('/cron?token=authorized-fixture')
    assert status==200 and json.loads(body)['feeds']['sk']['status']=='Ready'
    print('PASS: public XML, ETag/304, HEAD, market URL, disabled/missing feed, cron status, shop rejection and generic errors.')
finally:
    server.terminate();server.wait(timeout=5)
