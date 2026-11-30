#!/usr/bin/env python3
"""Merge reviewed static quality translations and setting explanations into existing catalogs."""
from pathlib import Path
import hashlib, json, subprocess, sys
ROOT = Path(__file__).resolve().parents[1]
def read(path): return json.loads((ROOT/path).read_text())
def write(path,data): (ROOT/path).write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n')
english=read('tools/quality-locales/en.json')
languages=set('en fr de pl cs sk es it pt nl lb da sv nb fi uk bg hr et el hu ga lv lt mt ro sl is'.split())
catalogs={}
for lang in sorted(languages):
    data=read('tools/quality-locales/'+lang+'.json')
    for group in ['labels','messages']:
        assert set(data[group])==set(english[group]), 'Locale key mismatch: '+lang
        assert all(isinstance(v,str) and v.strip() for v in data[group].values()), 'Empty translation: '+lang
    catalogs[lang]=data
sources=read('tools/translation-sources.json'); reuse=read('tools/translation-reuse.json')
for source in english['labels']:
    if source not in sources: sources.append(source)
    reuse.setdefault(source,{})
    for lang,data in catalogs.items(): reuse[source][lang]=data['labels'][source]
    reuse[source]['no']=reuse[source]['nb']
write('tools/translation-sources.json',sources);write('tools/translation-reuse.json',reuse)
manual=read('tools/manual/settings.json')
for lang,data in catalogs.items():
    manual['translations'][lang].update(data['messages'])
    manual['manual_labels'].setdefault(lang,{}).update(data['labels'])
    manual['manual_labels'][lang].update({',':',',';':';','TAB':'TAB'})
    revisions=manual.setdefault('translation_revisions',{}).setdefault(lang,{})
    for key in english['messages']: revisions[key]=hashlib.sha256(english['messages'][key].encode()).hexdigest()
fields=manual['modules']['jooim_heureka_xmlfeed']
for group in fields: fields[group]=[f for f in fields[group] if not f.get('quality_extension')]
def add(group,name,label,kind,default,meaning,options=None):
    item={'name':name,'label':label,'type':kind,'default':default,'meaning':'hq:'+meaning,'quality_extension':True}
    if options: item['options']=[{'value':value,'label':title,'meaning':'hq:'+message} for value,title,message in options]
    fields[group].append(item)
options=[('legacy','Existing behavior','legacy'),('product','Product name only','product'),('all','Product name and all attributes','all'),('selected','Product name and selected attribute groups','selected'),('approved','Approved custom name','approved')]
for market in ['SK','CZ']:
    add('products',market+'_QUALITY[policy]','Product name optimization','select','legacy','policy',options)
    add('products',market+'_QUALITY[fallback]','Fallback name policy','select','all','fallback',options[:-1])
    add('products',market+'_QUALITY[groups]','Selected attribute groups','select',[],'groups')
    for name,label,meaning in [('normalize','Normalize product names in XML','normalize'),('ean_checksum','Validate EAN-13 check digits','ean'),('duplicates','Detect duplicate product names','duplicates'),('product_match','Use optimized name in PRODUCT','product_match')]:
        add('products',market+'_QUALITY['+name+']',label,'switch',False,meaning)
for name,label,kind,default,meaning in [
    ('quality_market','Market','select',None,'market'),('quality_product','Product ID','text','','identity'),('quality_attribute','Combination ID (zero for a simple product)','text','0','identity'),
    ('quality_name','Approved product name','text','','name'),('qualityAction:preview','Preview product names','action',None,'preview'),('qualityAction:save','Save proposed name','action',None,'save'),
    ('qualityAction:list','Manage mappings','action',None,'list'),('qualityAction:approve','Approve','action',None,'approve'),('qualityAction:disable','Disable','action',None,'disable'),('qualityAction:delete','Remove mapping','action',None,'disable'),
    ('qualityAction:export','Export mappings CSV','action',None,'export'),('qualityAction:report','Export diagnostic CSV','action',None,'report'),
    ('quality_delimiter','CSV delimiter','select',',','delimiter'),('quality_csv','Import mappings with preview','file','','import_preview'),('qualityAction:import_preview','Preview CSV import','action',None,'import_preview'),('qualityAction:import_commit','Import proposals','action',None,'import_commit'),
    ('QUALITY_CSV_MAX_ROWS','CSV maximum rows','number',500,'rows'),('QUALITY_CSV_MAX_BYTES','CSV maximum bytes','number',2097152,'bytes')]:
    choices = [('sk','Heureka.sk','market'),('cz','Heureka.cz','market')] if name=='quality_market' else ([(',',',','delimiter'),(';',';','delimiter'),('tab','TAB','delimiter')] if name=='quality_delimiter' else None)
    add('export',name,label,kind,default,meaning,choices)
write('tools/manual/settings.json',manual)
subprocess.run(['python3',str(ROOT/'tools/build-translations.py')],check=True)
subprocess.run(['python3',str(ROOT/'tools/manual/build.py'),'--write'],check=True)
print('PASS quality translations and per-setting reference merged for 28 languages')
