#!/usr/bin/env python3
"""Audit CLI contracts: normalization evidence, unchanged PRODUCTNAME, local XML safety."""
from pathlib import Path
import tempfile,subprocess,csv,json
root=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='heureka-name-audit-') as directory:
 p=Path(directory);source=p/'input.xml';output=p/'audit.csv'
 source.write_text('''<SHOP><SHOPITEM><ITEM_ID>10-3</ITEM_ID><PRODUCT><![CDATA[*** Náradie !!!]]></PRODUCT><PRODUCTNAME><![CDATA[*** Náradie !!!]]></PRODUCTNAME><PARAM><PARAM_NAME>Material</PARAM_NAME><VAL>Steel</VAL></PARAM></SHOPITEM><SHOPITEM><ITEM_ID>20</ITEM_ID><PRODUCT>Sada 4*4</PRODUCT><PRODUCTNAME>Sada 4*4</PRODUCTNAME></SHOPITEM></SHOP>''')
 result=subprocess.run(['php','tools/audit-product-names.php','--input='+str(source),'--output='+str(output)],cwd=root,capture_output=True,text=True,check=True)
 summary=json.loads(result.stdout);rows=list(csv.DictReader(output.open()))
 assert summary['items']==2 and summary['missing_param']==1 and summary['changed_product']==1 and summary['manual_review']==2
 assert rows[0]['original_product']=='*** Náradie !!!' and rows[0]['normalized_product']=='Náradie' and rows[0]['productname']=='*** Náradie !!!'
 assert rows[1]['normalized_product']=='Sada 4*4' and rows[1]['manual_review']=='1'
 before=output.read_bytes();result=subprocess.run(['php','tools/audit-product-names.php','--input='+str(source),'--output='+str(output)],cwd=root,capture_output=True,text=True)
 assert result.returncode!=0 and output.read_bytes()==before
 # No local or network DTD expansion; rejected input cannot leave a partial result.
 unsafe=p/'unsafe.xml';bad=p/'unsafe.csv';unsafe.write_text('<!DOCTYPE SHOP [<!ENTITY data SYSTEM "file:///not-a-real-file">]><SHOP><SHOPITEM><PRODUCT>&data;</PRODUCT></SHOPITEM></SHOP>')
 result=subprocess.run(['php','tools/audit-product-names.php','--input='+str(unsafe),'--output='+str(bad)],cwd=root,capture_output=True,text=True)
 assert result.returncode!=0 and not bad.exists() and 'DTD is not allowed' in result.stderr
 unsafe.write_text('<SHOP><SHOPITEM>broken');result=subprocess.run(['php','tools/audit-product-names.php','--input='+str(unsafe),'--output='+str(bad)],cwd=root,capture_output=True,text=True)
 assert result.returncode!=0 and not bad.exists()
print('PASS audit CSV evidence, containment review, unchanged PRODUCTNAME, no-overwrite and DTD/malformed XML rejection')
