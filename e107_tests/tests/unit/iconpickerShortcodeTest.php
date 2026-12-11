<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {ICONPICKER} prints its id parameter, and each icon's stored address and name, as text of the attributes and script strings they land in.
 */
class iconpickerShortcodeTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	/** @var int|null the icon a test stored */
	private $icon;

	protected function _before()
	{
		require_once(e_CORE.'shortcodes/single/iconpicker.php');
	}

	protected function _after()
	{
		if ($this->icon)
		{
			e107::getDb()->delete('core_media', 'media_id = '.(int) $this->icon);
		}
	}

	public function testAnOrdinaryIdPrintsAsBefore()
	{
		$html = $this->picker('link_button');

		$this->assertStringStartsWith('<div id="link_button-iconpicker-ajax">', $html);
		$this->assertStringContainsString(",'link_button','link_button-iconpicker'); return false; \">", $html);
	}

	/**
	 * @return array
	 */
	public function idsHoldingMarkupOrQuotes()
	{
		return array(
			'markup'                  => array('x"><img src=x onerror=alert(1)>'),
			'a quote ending a string' => array("x');alert(1);//"),
			'an entity for a quote'   => array('x&#39;);alert(1);//'),
		);
	}

	/**
	 * @dataProvider idsHoldingMarkupOrQuotes
	 * @param string $id
	 */
	public function testAnIdIsTextWhereverItIsPrinted($id)
	{
		$html = $this->picker($id);

		$this->assertSame(array(html_entity_decode($id, ENT_QUOTES, 'UTF-8').'-iconpicker-ajax'), $this->attributesOf($html, '//div[div[@class="field-spacer iconpicker"]]/@id'), $html);
		$this->assertSame(array('onclick'), array_values(array_unique($this->handlerAttributes($html))), $html);

		foreach ($this->attributesOf($html, '//a/@onclick') as $handler)
		{
			$this->assertSame(1, preg_match("/^e107Helper\\.insertText\\('[^']*','([^']*)','([^']*)'\\); return false; $/", $handler, $strings), $handler);
			$this->assertSame($id, json_decode('"'.$strings[1].'"'), $handler);
			$this->assertSame($id.'-iconpicker', json_decode('"'.$strings[2].'"'), $handler);
		}
	}

	public function testAStoredIconIsTextWhereverItIsPrinted()
	{
		$address = "{e_MEDIA_ICON}iconq5');iconq5();//.png";
		$this->storeIcon($address, "Tom's iconq5");

		$html = $this->picker('link_button');

		$this->assertSame(array('#'.$address), $this->attributesOf($html, '//a[contains(@href, "iconq5")]/@href'), $html);
		$this->assertSame(array("Tom's iconq5"), $this->attributesOf($html, '//img[contains(@alt, "iconq5")]/@alt'), $html);
		$this->assertSame(array('onclick'), array_values(array_unique($this->handlerAttributes($html))), $html);

		$handlers = $this->attributesOf($html, '//a[contains(@href, "iconq5")]/@onclick');
		$this->assertCount(1, $handlers, $html);
		$this->assertSame(1, preg_match("/^e107Helper\\.insertText\\('([^']*)','link_button','link_button-iconpicker'\\); return false; $/", $handlers[0], $strings), $handlers[0]);
		$this->assertSame($address, json_decode('"'.$strings[1].'"'), $handlers[0]);
	}

	public function testAnOrdinaryStoredIconPrintsAsBefore()
	{
		$this->storeIcon('{e_MEDIA_ICON}16/iconq5.png', 'iconq5');

		$html = $this->picker('link_button');

		$this->assertStringContainsString("<a href='#{e_MEDIA_ICON}16/iconq5.png'  onclick=\"e107Helper.insertText('{e_MEDIA_ICON}16/iconq5.png','link_button','link_button-iconpicker'); return false; \">", $html);
		$this->assertStringContainsString("/16/iconq5.png' alt='iconq5' /></a>", $html);
	}

	/**
	 * Stores an icon in the picker's first category for the test, as the Media Manager would.
	 *
	 * @param string $address
	 * @param string $name
	 */
	private function storeIcon($address, $name)
	{
		$tp = e107::getParser();
		$this->icon = (int) e107::getDb()->insert('core_media', array(
			'media_type' => 'image/png', 'media_name' => $tp->toDB($name), 'media_caption' => '', 'media_description' => '',
			'media_category' => '_icon_16', 'media_datestamp' => time(), 'media_author' => 1, 'media_url' => $tp->toDB($address),
			'media_size' => 0, 'media_dimensions' => '', 'media_userclass' => '0', 'media_usedby' => '', 'media_tags' => '',
		));
		$this->assertGreaterThan(0, $this->icon);
	}

	/**
	 * @param string $id
	 * @return string the picker for the field with that id
	 */
	private function picker($id)
	{
		$html = (string) iconpicker_shortcode('id='.rawurlencode($id));

		$this->assertStringContainsString('<a href=', $html, 'the picker offered no icon');

		return $html;
	}
}
