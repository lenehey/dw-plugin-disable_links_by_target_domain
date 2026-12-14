<?php
/** GPL-2.0-or-later. The upstream parser calls this for internally generated numeric references only. */
namespace DlbtdVendor\Masterminds\HTML5\Parser;
if (!defined('DOKU_INC')) die();
function mb_decode_numericentity($entity, $map, $encoding)
{
    if (function_exists('mb_decode_numericentity')) return \mb_decode_numericentity($entity, $map, $encoding);
    return html_entity_decode($entity, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
