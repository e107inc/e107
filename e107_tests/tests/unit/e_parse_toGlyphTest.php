<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {@see e_parse::toGlyph()} prints a glyph's name, and the id, style and class it is given, as text of the attributes they land in.
 */
class e_parse_toGlyphTest extends \Codeception\Test\Unit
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
	public function valuesHoldingAQuote()
	{
		return array(
			'a glyph name'     => array("fa-x' onmouseover='alert(1)", array()),
			'a core icon name' => array("e-x' onmouseover='alert(1)", array()),
			'an id'            => array('fa-camera', array('id' => "x' onmouseover='alert(1)")),
			'a style'          => array('fa-camera', array('style' => "x' onmouseover='alert(1)")),
			'a class'          => array('fa-camera', array('class' => "x' onmouseover='alert(1)")),
		);
	}

	/**
	 * @dataProvider valuesHoldingAQuote
	 * @param string $name
	 * @param array  $parm
	 */
	public function testAQuoteStaysInsideItsAttribute($name, $parm)
	{
		$glyph = (string) $this->tp->toGlyph($name, $parm);

		$this->assertSame(array(), $this->handlerAttributes($glyph), $glyph);
		$this->assertStringContainsString("x' onmouseover='alert(1)", implode('|', $this->attributesOf($glyph, '//i/@*')), $glyph);
	}

	public function testANameStoredWithAnEntityIsNotEncodedTwice()
	{
		$this->assertSame("<i class='S16 e-x&#039;s-16'></i>", $this->tp->toGlyph('e-x&#039;s-16'));
	}
}
