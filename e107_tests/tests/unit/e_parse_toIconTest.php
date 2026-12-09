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
	use \Test\PageXPath;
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
			'hidden from screen readers'  => array('<i class="fa fa-home" aria-hidden="true"></i>'),
			'titled and labelled'         => array("<i class='fa fa-user' title='Profile' aria-label='Your profile'></i>"),
			'an encoded title'            => array('<i class="fa fa-info" title="Terms &amp; conditions"></i>'),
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
			'an event beside a title'             => array('<i class="fa fa-home" title="Home" onmouseover="alert(1)"></i>'),
			'an event beside an aria attribute'   => array('<i class="fa fa-home" aria-hidden="true" onfocus="alert(1)" autofocus="autofocus"></i>'),
			'a style beside the class'            => array('<i class="fa fa-home" style="position:fixed;inset:0"></i>'),
			'a title with no class'               => array('<i title="Home"></i>'),
			'a title running into an attribute'   => array('<i class="fa" title="x"onmouseover="alert(1)"></i>'),
		);
	}

	/**
	 * @return array
	 */
	public function unencodedIconMarkup()
	{
		return array(
			'markup in a title'          => array('<i class="fa fa-info" title="x></i><img src=x onerror=alert(1)>"></i>', '<i class="fa fa-info" title="x&gt;&lt;/i&gt;&lt;img src=x onerror=alert(1)&gt;"></i>'),
			'a quote in an aria label'   => array("<i class='fa fa-user' aria-label=\"Tom's\"></i>", '<i class="fa fa-user" aria-label="Tom&#039;s"></i>'),
			'a bare ampersand in a title' => array("<i class='fa fa-info' title='A & B'></i>", '<i class="fa fa-info" title="A &amp; B"></i>'),
		);
	}

	/**
	 * @dataProvider unencodedIconMarkup
	 * @param string $markup
	 * @param string $expected
	 */
	public function testIconMarkupIsReturnedWithEveryValueEncoded($markup, $expected)
	{
		$this->assertSame($expected, $this->tp->toIcon($markup));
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
