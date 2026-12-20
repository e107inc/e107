<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace Helper;

/**
 * The front-end search page as a visitor is served it, for the tests that read its markup.
 */
trait SearchPage
{
	/**
	 * Word boundaries stay off so that the one regular expression path runs the same on MySQL 5.7 and 8.
	 *
	 * @return string PHP for the $seed of {@see SearchPage::renderSearchPage()} that sorts the results in PHP instead of in MySQL
	 */
	private static function phpSortedSeed()
	{
		return "e107::getConfig('search')->setPref('mysql_sort', 0); e107::getConfig('search')->setPref('boundary', 0); ";
	}

	/**
	 * Renders search.php in a booted child with a search handler registered for every type asked for, failing as {@see \Test\BootedCli::outputOfBootedCli()} fails.
	 *
	 * @param array|string $requested what $_GET['t'] holds: the keys a checkbox site posts, or the one string a dropdown site posts
	 * @param string $seed PHP run before the handlers are registered, e.g. to clear or override a pref in memory
	 * @param array $get the rest of the query string, e.g. array('q' => 'word', 'r' => 0)
	 * @param array $handler search prefs that each registered handler holds in place of the defaults, e.g. array('pre_title' => 0)
	 * @return string the page as it was sent
	 */
	private function renderSearchPage($requested, $seed = '', array $get = array(), array $handler = array())
	{
		$handlerPrefs = var_export($handler, true)." + array('class' => e_UC_PUBLIC, 'chars' => '150', 'results' => '10', 'pre_title' => '1', 'pre_title_alt' => '', 'order' => '1')";
		$types = is_array($requested) ? array_keys($requested) : array($requested);

		$php = "\$pref['search_restrict'] = e_UC_PUBLIC; ";
		$php .= "\$searchConfig = e107::getConfig('search'); ";
		$php .= "\$searchConfig->setPref('user_select', 1); ";
		$php .= "\$searchConfig->setPref('selector', ".(is_array($requested) ? 1 : 2)."); ";
		$php .= $seed;

		foreach($types as $type)
		{
			if(!is_readable(e_PLUGIN.$type.'/e_search.php'))
			{
				continue;
			}

			$php .= "\$searchConfig->setPref('plug_handlers/".$type."', ".$handlerPrefs."); ";
			$php .= "e107::getConfig()->setPref('e_search_list/".$type."', ".var_export($type, true)."); ";
		}

		$php .= "\$_GET = ".var_export(array('t' => $requested) + $get, true)." + \$_GET; ";
		$php .= "chdir(".var_export(APP_PATH, true)."); ";
		$php .= "require(".var_export(APP_PATH.'/search.php', true)."); ";

		return $this->outputOfBootedCli($php);
	}

	/**
	 * @param string $html a rendered page, however malformed
	 * @return \DOMXPath
	 */
	private function searchPageXPath($html)
	{
		$previous = libxml_use_internal_errors(true);
		$dom = new \DOMDocument();
		$dom->loadHTML($html);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return new \DOMXPath($dom);
	}
}
