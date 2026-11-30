#!/usr/bin/env python3
"""Merge reviewed shipping labels and detailed setting purposes without reading merchant settings."""
from pathlib import Path
import json,hashlib,subprocess
ROOT=Path(__file__).resolve().parents[1]
def read(n):return json.loads((ROOT/n).read_text())
def write(n,d):(ROOT/n).write_text(json.dumps(d,ensure_ascii=False,indent=2)+'\n')
en=read('tools/shipping-locales/en.json')
langs='en fr de pl cs sk es it pt nl lb da sv nb fi uk bg hr et el hu ga lv lt mt ro sl is'.split()
data={lang:read('tools/shipping-locales/'+lang+'.json') for lang in langs}
sources=read('tools/translation-sources.json');reuse=read('tools/translation-reuse.json');m=read('tools/manual/settings.json')
for lang,d in data.items():
 for group in ['labels','messages']:
  assert set(d[group])==set(en[group]),(lang,group)
  assert all(isinstance(v,str) and v.strip() for v in d[group].values()),lang
 m['translations'][lang].update(d['messages']);m['manual_labels'].setdefault(lang,{}).update(d['labels'])
 for k,v in en['messages'].items():m['translation_revisions'].setdefault(lang,{})[k]=hashlib.sha256(v.encode()).hexdigest()
combined=en['messages']['shipping:enabled']+'\n\n'+en['messages']['shipping:rules']
for lang,d in data.items():
 m['translations'][lang]['shipping:enabled']=d['messages']['shipping:enabled']+'\n\n'+d['messages']['shipping:rules']
 m['translation_revisions'][lang]['shipping:enabled']=hashlib.sha256(combined.encode()).hexdigest()
for source in en['labels']:
 if source not in sources:sources.append(source)
 reuse.setdefault(source,{})
 for lang,d in data.items():reuse[source][lang]=d['labels'][source]
 reuse[source]['no']=reuse[source]['nb']
fields=m['modules']['jooim_heureka_xmlfeed']['products'];fields[:]=[f for f in fields if not f.get('shipping_extension')]
for prefix in ['SK','CZ']:
 for key,label,kind,default,meaning in [('enabled','Export shipping prices','switch',False,'enabled'),('carriers][reference][code','Heureka carrier code','select','','mapping'),('carriers][reference][cod','COD surcharge including tax','text','','cod')]:
  f={'name':prefix+'_SHIPPING['+key+']','label':label,'type':kind,'default':default,'meaning':'shipping:'+meaning,'shipping_extension':True}
  if kind=='select':f['options']=[{'value':'','label':'Do not export this carrier','meaning':'shipping:mapping'}]
  fields.append(f)
write('tools/translation-sources.json',sources);write('tools/translation-reuse.json',reuse);write('tools/manual/settings.json',m)
subprocess.run(['python3',str(ROOT/'tools/build-translations.py')],check=True)
print('PASS shipping translations and Manual merged; review and refresh source contract, then build Manual')
