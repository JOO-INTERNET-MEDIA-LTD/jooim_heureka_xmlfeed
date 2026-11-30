#!/usr/bin/env python3
"""Render actual module forms; verify early/deferred assets and AJAX insertion."""
from pathlib import Path
import subprocess,tempfile,re,json,html
root=Path(__file__).resolve().parents[1]
subprocess.run(['php','tests/module.php','--preview'],cwd=root,check=True)
markup=(root/'docs/admin-preview.html').read_text()
markup=re.sub(r'<script\b[^>]*\bsrc="[^"]*admin-feed\.js[^"]*"[^>]*>\s*</script>','',markup)
source=(root/'views/js/admin-feed.js').read_text()
checks='''
window.addEventListener('load',async function(){try{
let checks=0;function check(ok,label){checks++;if(!ok)throw Error(label);}
// Headless Chrome may suspend the second frame; still assert the real DOM/observer behavior.
const settle=()=>new Promise(resolve=>{requestAnimationFrame(()=>requestAnimationFrame(resolve));setTimeout(resolve,100);});
if(MODE==='ajax') { document.getElementById('ajax-content').innerHTML=MARKUP; await settle(); }
const root=document.querySelector('[data-jh-settings]');
let tabs=[...root.querySelectorAll('[role=tab]')],panels=[...root.querySelectorAll('[role=tabpanel]')];
check(tabs.length===4 && tabs.every(t=>t.tagName==='A'),'Four actual tab links');
check(panels.length===4 && panels.filter(p=>!p.hidden).length===1,'One selected panel');
check(root.dataset.jhBound==='1','Initialized with correct loading order');
tabs[2].click();check(!document.getElementById('jh-panel-export').hidden,'Export opens');
const settingsForm=document.getElementById('jh-settings-form'),qualityForm=document.getElementById('jh-quality-form');
check(settingsForm && qualityForm && !settingsForm.contains(qualityForm),'Separate quality form ownership');
const settingsData=new FormData(settingsForm),qualityData=new FormData(qualityForm);
check(settingsData.get('SK_QUALITY[policy]')==='legacy','Compatibility name policy submitted');
check(settingsData.get('SK_QUALITY[normalize]')==='0','Disabled normalization submits zero');
check(settingsData.has('QUALITY_CSV_MAX_ROWS') && !qualityData.has('QUALITY_CSV_MAX_ROWS'),'CSV limits belong to settings save');
check(qualityData.has('quality_product') && qualityData.has('quality_csv') && !qualityData.has('ENABLED'),'Mapping/upload fields belong only to quality actions');
check(qualityForm.enctype==='multipart/form-data','CSV upload form encoding');

const contentForm=document.getElementById('jh-content-form');
check(contentForm && contentForm.enctype==='multipart/form-data' && !settingsForm.contains(contentForm),'Separate content upload form');
check(settingsData.get('SK_CONTENT[fallback_brand]')==='OEM','OEM default submitted');
check(settingsData.getAll('SK_CONTENT[include_without_ean]').pop()==='1','EAN optional default submitted');
const field=root.querySelector('[name=content_field]'),short=root.querySelector('[data-content-short]'),long=root.querySelector('[data-content-long]');
check(short.form===contentForm && !short.disabled && long.disabled,'Compact field belongs to content actions');
short.value='verified';field.value='description';field.dispatchEvent(new Event('change',{bubbles:true}));
check(short.disabled && !long.disabled && long.value==='verified','Description uses textarea without losing value');
check(new FormData(contentForm).getAll('content_value').length===1,'Only one content value submitted');
field.value='brand';field.dispatchEvent(new Event('change',{bubbles:true}));check(!short.disabled && long.disabled,'Brand returns to compact input');

const shippingCode=root.querySelector('[name="SK_SHIPPING[carriers][101][code]"]');
check(shippingCode && shippingCode.form===settingsForm && shippingCode.closest('[role=tabpanel]').id==='jh-panel-products','Shipping mapping grouped with products and saved with settings');
check(settingsData.getAll('SK_SHIPPING[enabled]').pop()==='0','Shipping requires explicit enablement');
check(!root.querySelector('[name="SK_SHIPPING[carriers][101][cod]"]').value,'COD starts unavailable');
check(shippingCode.previousElementSibling.textContent.length>0 && !shippingCode.closest('details').open,'Carrier mapping has a label and starts collapsed');

const sk=root.querySelector('input[type=checkbox][name=SK_ENABLED]'),cz=root.querySelector('input[type=checkbox][name=CZ_ENABLED]');
function toggle(field,value){field.checked=value;field.dispatchEvent(new Event('change',{bubbles:true}));}
for(const values of [[true,false],[false,true],[false,false],[true,true]]){
 toggle(sk,values[0]);toggle(cz,values[1]);
 for(const [i,market] of ['sk','cz'].entries()) check([...root.querySelectorAll('[data-jh-market="'+market+'"]')].every(b=>b.hidden===!values[i]),'Market visibility across tabs '+market+values);
 check(root.querySelector('[data-jh-legacy]').hidden===!(values[0]&&values[1]),'Alias selector only for two enabled markets');
}
const results=[...root.querySelectorAll('.jh-market-results > [data-jh-market]')];
check(results[1].getBoundingClientRect().top>=results[0].getBoundingClientRect().bottom,'SK above CZ on every viewport');
let copied='';Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async value=>{copied=value;}}});
for(const market of ['sk','cz']){const field=root.querySelector('#jh-feed-'+market);root.querySelector('[data-jh-copy="jh-feed-'+market+'"]').click();await Promise.resolve();check(copied===field.value&&copied.startsWith('https://'),'Copy complete public '+market+' URL');}

check(document.querySelector('[name=EXPORT_DIR]').closest('[role=tabpanel]').id==='jh-panel-export','Directory grouped with export');
check(document.querySelector('[name=CRON_ENABLED]').closest('[role=tabpanel]').id==='jh-panel-cron','Scheduling grouped with cron');
check([...document.querySelectorAll('[name=generateHeureka]')].every(b=>b.form.id==='jh-generate-form'),'Independent generation form');
check(document.querySelector('[name=rotateHeureka]').form.id==='jh-rotate-form','Independent rotation form');
check(!document.querySelector('form form'),'No nested forms');
tabs[2].dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true}));
check(tabs[3].getAttribute('aria-selected')==='true','Keyboard navigation');
check([...document.querySelectorAll('[name=active_tab]')].every(f=>f.value==='cron'),'POST tab state');
check(tabs.every(t=>new URL(t.href).searchParams.get('active_tab')===t.dataset.jhTab),'Server fallback navigation');
check(getComputedStyle(tabs[0]).borderRadius==='0px','Tabs styled without button boxes');
check(document.documentElement.scrollWidth<=window.innerWidth,'No horizontal overflow');
new Function(SOURCE)();tabs[1].click();check(!panels[1].hidden,'Repeated asset initialization safe');
const invalid=document.querySelector('[name=IN_STOCK_DAYS]');invalid.value='366';
tabs[3].click();invalid.form.checkValidity();check(!panels[1].hidden,'Invalid input opens its hidden panel');invalid.value='0';
const clone=root.cloneNode(true);root.replaceWith(clone);await settle();
clone.querySelector('[data-jh-tab=export]').click();
check(!clone.querySelector('[data-jh-panel=export]').hidden,'Replaced AJAX content initialized even with copied marker');
clone.querySelector('[data-jh-tab=general]').click();
document.getElementById('browser-results').textContent=JSON.stringify({pass:true,mode:MODE,checks:checks});
}catch(e){document.getElementById('browser-results').textContent=JSON.stringify({pass:false,error:e.message});}});
'''
for mode in ['early','ajax']:
 for width in [1440,390]:
  body=markup if mode=='early' else '<main id="ajax-content"></main>'
  test=checks.replace('MARKUP',json.dumps(markup).replace('</', '<\\/')).replace('SOURCE',json.dumps(source)).replace('MODE',json.dumps(mode))
  path=root/'docs'/f'admin-tabs-{mode}-{width}.html'
  path.write_text('<!doctype html><meta charset="utf-8"><script>'+source+'</script>'+body+'<pre id="browser-results"></pre><script>'+test+'</script>')
  for startup_attempt in range(3):
   with tempfile.TemporaryDirectory(prefix='heureka-admin-browser-') as profile:
    result=subprocess.run(['/Applications/Google Chrome.app/Contents/MacOS/Google Chrome','--headless','--disable-gpu','--run-all-compositor-stages-before-draw','--disable-renderer-backgrounding','--disable-background-timer-throttling','--disable-backgrounding-occluded-windows','--window-size='+str(width)+',1700','--no-sandbox','--no-first-run','--disable-background-networking','--user-data-dir='+profile,'--virtual-time-budget=5000','--dump-dom',path.as_uri()],capture_output=True,text=True,timeout=50)
    match=re.search(r'<pre id="browser-results">(.*?)</pre>',result.stdout)
    data=json.loads(html.unescape(match.group(1))) if match and match.group(1).strip() else {'pass':False,'error':'No browser results'}
   if match and match.group(1).strip(): break
  print(width,json.dumps(data));assert data['pass']
