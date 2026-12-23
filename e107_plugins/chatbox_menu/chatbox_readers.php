<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

if(!defined('e107_INIT')) { exit; }

require_once(__DIR__.'/chatbox_readers_class.php');

$own = (array) e107::getUser()->getPref();
$ownLayouts = array();

if(!empty($own['sitetheme']))
{
	$lookedAt = array_merge(array(varset($own['sitetheme_deflayout'])), array_keys((array) varset($own['sitetheme_custompages'])));
	$ownLayouts = array_intersect(array_keys((array) e107::getTheme($own['sitetheme'])->get('layouts')), $lookedAt);
}

return new chatbox_readers(e107::getDb(), e107::getDb('chatbox_readers'), e107::getPref(), $ownLayouts);
