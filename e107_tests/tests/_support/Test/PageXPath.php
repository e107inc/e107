<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * A page as a browser builds it, for the tests that query its markup.
 *
 * Use it in the test class itself, never inside another trait.
 */
trait PageXPath
{
	/**
	 * @param string $page
	 * @return \DOMXPath over the page as a browser builds it
	 */
	protected static function pageXPath($page)
	{
		$document = new \DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="utf-8"?>'.$page);
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		return new \DOMXPath($document);
	}

	/**
	 * @param string $html markup a page prints inside its body
	 * @return \DOMXPath over a page whose body holds $html, as a browser builds it
	 */
	protected static function bodyXPath($html)
	{
		return self::pageXPath('<body>'.$html.'</body>');
	}
}
