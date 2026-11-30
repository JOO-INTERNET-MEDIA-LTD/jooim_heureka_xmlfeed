#!/usr/bin/env python3
"""Merge reviewed content UI translations and full setting explanations; no runtime configuration reads."""
from pathlib import Path
import json,hashlib,subprocess
ROOT=Path(__file__).resolve().parents[1]
def read(p):return json.loads((ROOT/p).read_text())
def write(p,d):(ROOT/p).write_text(json.dumps(d,ensure_ascii=False,indent=2)+'\n')
en=read('tools/content-locales/en.json');languages=set('en fr de pl cs sk es it pt nl lb da sv nb fi uk bg hr et el hu ga lv lt mt ro sl is'.split())
data={lang:read('tools/content-locales/'+lang+'.json') for lang in languages}
for lang,d in data.items():
 for group in ['labels','messages']:
  assert set(d[group])==set(en[group]),(lang,group,'keys')
  assert all(isinstance(x,str) and x.strip() for x in d[group].values()),(lang,'empty')
sources=read('tools/translation-sources.json');reuse=read('tools/translation-reuse.json')
for source in en['labels']:
 if source not in sources:sources.append(source)
 reuse.setdefault(source,{})
 for lang,d in data.items():reuse[source][lang]=d['labels'][source]
 reuse[source]['no']=reuse[source]['nb']
write('tools/translation-sources.json',sources);write('tools/translation-reuse.json',reuse)
m=read('tools/manual/settings.json')
for lang,d in data.items():
 m['translations'][lang].update(d['messages']);m['manual_labels'].setdefault(lang,{}).update(d['labels'])
 for key in en['messages']:m['translation_revisions'].setdefault(lang,{})[key]=hashlib.sha256(en['messages'][key].encode()).hexdigest()
fields=m['modules']['jooim_heureka_xmlfeed']
for group in fields:fields[group]=[f for f in fields[group] if not f.get('content_extension')]
def add(group,name,label,kind,default,meaning,choices=None):
 f={'name':name,'label':label,'type':kind,'default':default,'meaning':'content:'+meaning,'content_extension':True}
 if choices:f['options']=[{'value':v,'label':l,'meaning':'content:'+meaning} for v,l in choices]
 fields[group].append(f)
for p in ['SK','CZ']:
 add('products',p+'_CONTENT[fallback_brand]','Brand when missing in catalog','text','OEM','brand')
 add('products',p+'_CONTENT[include_without_ean]','Export products without a valid EAN','switch',True,'ean')
 add('products',p+'_CONTENT[description_source]','Description source','select','smart','description',[('short','Short description first'),('full','Full description first'),('smart','Use full description when short text is insufficient')])
 add('products',p+'_CONTENT[description_min]','Minimum description length for diagnostics','number',40,'minimum')
 add('products',p+'_CONTENT[category_mode]','Category source','select','legacy','category',[('legacy','Shop category path'),('mapped','Heureka category mapping')])
 for name,label in [('exclude_missing_category','Exclude products without a category'),('exclude_bad_description','Exclude products with an insufficient description'),('exclude_missing_brand','Exclude products without a brand')]:add('products',p+'_CONTENT['+name+']',label,'switch',False,'exclusions')
 market=p.lower()
 for name,label in [('content_category_'+market,'Shop category'),('content_path_'+market,'Heureka category path')]:add('export',name,label,'text','','mapping')
 for action,label in [('category_save','Save category mapping'),('category_remove','Remove category mapping')]:add('export','qualityAction:content:'+market+':'+action,label,'action',None,'mapping')
 add('export','qualityAction:excluded:'+market,'Download excluded products CSV','action',None,'download')
for name,label,kind,default,meaning in [('content_market','Market','select','sk','value'),('content_product','Product ID','text','','value'),('content_attribute','Combination ID (zero for a simple product)','text','0','value'),('content_field','Feed field','select','category','value'),('content_value','Verified value','textarea','','value'),('content_csv','Preview content CSV import','file','','csv')]:
 choices=[('sk','Heureka.sk'),('cz','Heureka.cz')] if name=='content_market' else ([('category','CATEGORYTEXT'),('description','DESCRIPTION'),('ean','EAN'),('brand','MANUFACTURER')] if name=='content_field' else None)
 add('export',name,label,kind,default,meaning,choices)
for action,label,meaning in [('product_save','Save verified value','value'),('product_remove','Remove verified value','value'),('list','Show verified values','value'),('export','Export content mappings CSV','limits'),('import_preview','Preview content CSV import','csv'),('import_commit','Import verified values','csv')]:add('export','qualityAction:content:chosen:'+action,label,'action',None,meaning)
for f in fields['export']:
 aliases={'Approved product name':'Name used only in the feed','Save proposed name':'Save name draft','Manage mappings':'Show saved feed names'}
 f['label']=aliases.get(f['label'],f['label'])
 if f.get('name')=='quality_name':f['meaning']='content:names'
for f in fields['products']:
 for option in f.get('options',[]):
  if option.get('value')=='approved':option['label']='Use my approved feed names'
write('tools/manual/settings.json',m)
subprocess.run(['python3',str(ROOT/'tools/build-translations.py')],check=True)
print('PASS content labels and detailed purposes merged in 28 languages; refresh reviewed source contract then run manual builder')
