<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {@see e_parse::toIcon()} hands icon markup back as it is, and reads any other text that starts as an <i> element as an icon name.
 */
class e_parse_toIconTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;

	/** @var e_parse */
	private $tp;

	protected function _before()
	{
		$this->tp = e107::getParser();
	}

	/**
	 * @return array
	 */
	public function iconMarkup()
	{
		return array(
			'single-quoted class'         => array("<i class='fa fa-home'></i>"),
			'double-quoted class'         => array('<i class="fa fa-check"></i>'),
			'sprite'                      => array("<i class='S16 e-database-16'></i>"),
			'sprite named for its image'  => array("<i class='S32 e-e107_icon-32.png'></i>"),
			'admin option'                => array("<i class='admin-ui-option fa fa-edit fa-2x fa-fw'></i>"),
			'glyph as toGlyph() draws it' => array("<i class='fas fa-star' ></i> "),
		);
	}

	/**
	 * @dataProvider iconMarkup
	 * @param string $markup
	 */
	public function testIconMarkupIsReturnedAsItIs($markup)
	{
		$this->assertSame($markup, $this->tp->toIcon($markup));
	}

	/**
	 * @return array
	 */
	public function otherMarkup()
	{
		return array(
			'attribute quotes stored as entities' => array('<i class=&quot;fa fa-home&quot; title=&quot;Home autofocus onfocus=alert(1) x&quot;></i>'),
			'a second attribute'                  => array('<i class="fa fa-home" onmouseover="alert(1)"></i>'),
			'an unquoted class'                   => array('<i class=fa-home onmouseover=alert(1)></i>'),
			'a quote ending the class'            => array("<i class='fa' onclick='alert(1)'></i>"),
			'an element inside'                   => array("<i class='fa'><img src=x onerror=alert(1)></i>"),
			'markup after the element'            => array("<i class='fa'></i><img src=x onerror=alert(1)>"),
			'an extension after the last slash'   => array('<i class="fa" title="a.png" onmouseover="alert(1)">'),
		);
	}

	/**
	 * @dataProvider otherMarkup
	 * @param string $markup
	 */
	public function testOtherMarkupDrawsNoAttributeButAClass($markup)
	{
		$icon = (string) $this->tp->toIcon($markup);

		$this->assertNotSame($markup, $icon);
		$this->assertSame(array(), $this->attributesOf($icon, '//div//@*[name() != "class" and name() != "src" and name() != "alt"]', true), $icon);
	}
}
