<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

if (!defined('e107_INIT'))
{
	exit;
}

if(empty($GLOBALS['_E107']['no_language_perm_check']) && !e107::getUser()->checkLanguageAdminPerms(e_LANGUAGE))
{
	$permittedLanguages = e107::getUser()->getAdminLanguages();
	$permittedLanguage = reset($permittedLanguages);

	e107::getRedirect()->go(deftrue('MULTILANG_SUBDOMAIN') ? e107::getLanguage()->subdomainUrl($permittedLanguage) : e_SELF.'?elan='.$permittedLanguage);
}
