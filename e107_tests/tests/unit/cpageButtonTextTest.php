<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A custom menu's button text, as {CPAGEBUTTON} and {CMENU_BUTTON_TEXT} print it.
 */
class cpageButtonTextTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	const STORED = '<b title=&quot;x tabindex=1 autofocus onfocus=cpagebutton y&quot;>Go</b>';

	const PLAIN = 'Tom&#039;s &amp; more';

	public function testTheButtonTextIsPrintedAsText()
	{
		$button = $this->shortcodes(self::STORED)->sc_cpagebutton();
		self::assertSame(array(), $this->handlerAttributes($button), '{CPAGEBUTTON} printed the button text as markup: '.$button);
		self::assertSame(array('a'), $this->elementNames($button), '{CPAGEBUTTON} must print one link and nothing inside it: '.$button);

		$text = $this->shortcodes(self::STORED)->sc_cmenu_button_text();
		self::assertSame(array(), $this->elementNames($text), '{CMENU_BUTTON_TEXT} printed the button text as markup: '.$text);

		$plain = $this->shortcodes(self::PLAIN)->sc_cpagebutton();
		self::assertStringContainsString('title="'.self::PLAIN.'">'.self::PLAIN.'</a>', $plain, 'a plain button text must print as before');
		self::assertSame(self::PLAIN, $this->shortcodes(self::PLAIN)->sc_cmenu_button_text(), 'a plain button text must print as before');
	}

	/**
	 * @param string $buttonText menu_button_text as stored
	 * @return cpage_shortcodes for a custom menu whose button links to a set address
	 */
	private function shortcodes($buttonText)
	{
		$sc = e107::getScBatch('page', null, 'cpage');
		$sc->setVars(\Test\Rows::page(array(
			'page_id'          => 1,
			'page_sef'         => 'cpage-button',
			'page_title'       => 'cpage button',
			'menu_name'        => 'cpage-button',
			'menu_button_url'  => 'https://example.test/',
			'menu_button_text' => $buttonText,
		)));

		return $sc;
	}

	/**
	 * @param string $html
	 * @return string[] the name of every element in $html, in document order
	 */
	private function elementNames($html)
	{
		$dom = new DOMDocument();
		$errors = libxml_use_internal_errors(true);
		$dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>');
		libxml_clear_errors();
		libxml_use_internal_errors($errors);

		$names = array();

		foreach((new DOMXPath($dom))->query('//div/descendant::*') as $element)
		{
			$names[] = $element->nodeName;
		}

		return $names;
	}
}
