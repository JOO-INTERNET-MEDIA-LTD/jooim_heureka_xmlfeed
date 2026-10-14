<?php
if (!defined('_PS_VERSION_')) { exit; }

abstract class JooboxHeurekaXmlWriter
{
    /** @var Module */
    protected $module;

    /** @var Context */
    protected $context;

    public function __construct(Module $module, Context $context)
    {
        $this->module = $module;
        $this->context = $context;
    }

    abstract public function generate(array $items, array $options = []);

    protected function cleanXml($value)
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '';
    }

    protected function xmlEscape($value)
    {
        return htmlspecialchars($this->cleanXml($value), ENT_XML1 | ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function xmlNode($name, $value)
    {
        if ($value === null || $value === '') {
            return '';
        }

        return '<' . $name . '>' . $this->xmlEscape($value) . '</' . $name . '>';
    }

    protected function xmlCdataNode($name, $value)
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = str_replace(']]>', ']]]]><![CDATA[>', $this->cleanXml($value));

        return '<' . $name . '><![CDATA[' . $value . ']]></' . $name . '>';
    }

    protected function line($level, $content = '')
    {
        return str_repeat('  ', (int) $level) . $content . "
";
    }

    protected function xmlNodeLn($name, $value, $level = 0)
    {
        $node = $this->xmlNode($name, $value);

        return $node === '' ? '' : $this->line($level, $node);
    }

    protected function xmlCdataNodeLn($name, $value, $level = 0)
    {
        $node = $this->xmlCdataNode($name, $value);

        return $node === '' ? '' : $this->line($level, $node);
    }

    protected function openTagLn($name, $level = 0, $attributes = '')
    {
        $suffix = $attributes ? ' ' . trim((string) $attributes) : '';

        return $this->line($level, '<' . $name . $suffix . '>');
    }

    protected function closeTagLn($name, $level = 0)
    {
        return $this->line($level, '</' . $name . '>');
    }

    protected function formatPrice($price, $currency)
    {
        return number_format((float) $price, 2, '.', '') . ' ' . $currency;
    }
}
