<?php
/** Read-only CLI audit of one local feed; never bootstrap PrestaShop or access a database. */
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
define('_PS_VERSION_','audit');
require __DIR__.'/../classes/JooboxHeurekaProductName.php';
$args=getopt('',['input:','output:']);$reader=null;$handle=null;$oldErrors=libxml_use_internal_errors(true);
try {
    if (!is_string($args['input']??null) || !is_string($args['output']??null)) { throw new RuntimeException('Usage: php tools/audit-product-names.php --input=local.xml --output=new-audit.csv'); }
    $input=realpath($args['input']);
    if ($input===false || !is_file($input) || preg_match('#^[a-z][a-z0-9+.-]*://#i',$args['output'])) { throw new RuntimeException('Use local files only.'); }
    if (file_exists($args['output']) || is_link($args['output'])) { throw new RuntimeException('Output already exists; choose a new audit filename.'); }
    $reader=new XMLReader();
    if (!$reader->open($input,null,LIBXML_NONET)) { throw new RuntimeException('Cannot read XML input.'); }
    $reader->setParserProperty(XMLReader::LOADDTD,false);$reader->setParserProperty(XMLReader::SUBST_ENTITIES,false);
    $handle=fopen($args['output'],'xb');if (!$handle) { throw new RuntimeException('Cannot create audit output.'); }
    chmod($args['output'],0600);
    $write=static function (array $cells) use ($handle) {
        if (fputcsv($handle,array_map(['JooboxHeurekaQuality','csvCell'],$cells),',','"','')===false) { throw new RuntimeException('Cannot write audit output.'); }
    };
    $write(['item_id','id_product','original_product','normalized_product','applied_rules','changed','manual_review','review_reasons','productname']);
    $summary=['items'=>0,'missing_param'=>0,'changed_product'=>0,'manual_review'=>0,'changed_without_review'=>0,'review_only'=>0];
    while ($reader->read()) {
        if ($reader->nodeType===XMLReader::DOC_TYPE) { throw new RuntimeException('DTD is not allowed in feed audits.'); }
        if ($reader->nodeType!==XMLReader::ELEMENT || $reader->localName!=='SHOPITEM') { continue; }
        $doc=new DOMDocument();
        if (!$doc->loadXML($reader->readOuterXml(),LIBXML_NONET)) { throw new RuntimeException('Invalid XML item.'); }
        $xp=new DOMXPath($doc);$id=$xp->evaluate('string(/SHOPITEM/ITEM_ID)');$name=$xp->evaluate('string(/SHOPITEM/PRODUCT)');$productName=$xp->evaluate('string(/SHOPITEM/PRODUCTNAME)');
        $r=JooboxHeurekaProductName::audit($name,$productName);
        if ($r['changed'] && strpos($r['normalized'],$productName)===false) { $r['review'][]='productname_containment'; }
        $review=(bool) $r['review'];$product=preg_match('/^([0-9]+)(?:-[0-9]+)?$/D',$id,$m)?$m[1]:'';
        $write([$id,$product,$name,$r['normalized'],implode('|',$r['rules']),(int) $r['changed'],(int) $review,implode('|',$r['review']),$productName]);
        ++$summary['items'];$summary['missing_param']+=(int) ($xp->evaluate('count(/SHOPITEM/PARAM)')===0.0);
        $summary['changed_product']+=(int) $r['changed'];$summary['manual_review']+=(int) $review;
        $summary['changed_without_review']+=(int) ($r['changed'] && !$review);$summary['review_only']+=(int) (!$r['changed'] && $review);
    }
    if (libxml_get_errors()) { throw new RuntimeException('Invalid XML input.'); }
    echo json_encode($summary,JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    // Never print parser messages, local file contents or external entity material.
    fwrite(STDERR,$e instanceof RuntimeException?$e->getMessage().PHP_EOL:"Audit failed.\n");
    if (is_resource($handle)) { fclose($handle);$handle=null;unlink($args['output']); }
    exit(1);
} finally {
    if (is_resource($handle)) { fclose($handle); }
    if ($reader) { $reader->close(); }
    libxml_clear_errors();libxml_use_internal_errors($oldErrors);
}
