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
 * Parses a page as a browser builds it, for a trait or helper that reads markup; a test class uses {@see PageXPath}.
 */
final class PageParser
{
	/**
	 * @param string $page
	 * @return \DOMXPath over the page as a browser builds it
	 */
	public static function pageXPath($page)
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
	public static function bodyXPath($html)
	{
		return self::pageXPath('<body>'.$html.'</body>');
	}
}
