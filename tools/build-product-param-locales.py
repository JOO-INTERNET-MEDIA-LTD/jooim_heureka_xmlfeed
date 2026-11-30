#!/usr/bin/env python3
"""Merge reviewed PRODUCT/PARAM explanations into the existing Manual field."""
from pathlib import Path
import json,hashlib
root=Path(__file__).resolve().parents[1]
en=json.loads((root/'tools/product-param-locales/en.json').read_text())['messages']
p=root/'tools/manual/settings.json';data=json.loads(p.read_text())
for lang in 'en fr de pl cs sk es it pt nl lb da sv nb fi uk bg hr et el hu ga lv lt mt ro sl is'.split():
 values=json.loads((root/('tools/product-param-locales/'+lang+'.json')).read_text())['messages']
 assert values.keys()==en.keys(),lang
 for key,value in values.items():
  assert isinstance(value,str) and value.strip(),lang
  assert all(token in value for token in ['PRODUCT','PRODUCTNAME','PARAM']),lang
  data['translations'][lang][key]=value
  data['translation_revisions'][lang][key]=hashlib.sha256(en[key].encode()).hexdigest()
p.write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n')
print('PASS reviewed PRODUCT/PARAM Manual purpose in 28 languages; no settings added')
