<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The length pattern a character counter puts on a text box.
 */
class form_handlerCounterPatternTest extends \Codeception\Test\Unit
{
	use \Test\PageXPath;
	use \Test\HtmlAttributes;

	/** @var e_form */
	private $frm;

	protected function _before()
	{
		$this->frm = new e_form();
	}

	public function testACountedTextareaAcceptsALineBreakWithinItsLimit()
	{
		$html = $this->frm->renderElement('meta_description', '', array('type' => 'textarea', 'writeParms' => array('counter' => 20)));
		$pattern = $this->attributesOf($html, '//textarea/@pattern');

		self::assertCount(1, $pattern, $html);
		self::assertTrue($this->validatorAccepts($pattern[0], "Line one\nLine two"));
		self::assertFalse($this->validatorAccepts($pattern[0], "Line one\nLine two!!!!"));
	}

	public function testACountedTextInputLimitsTheLengthAlone()
	{
		$html = $this->frm->renderElement('meta_title', '', array('type' => 'text', 'writeParms' => array('counter' => 20)));
		$pattern = $this->attributesOf($html, '//input/@pattern');

		self::assertCount(1, $pattern, $html);
		self::assertTrue($this->validatorAccepts($pattern[0], str_repeat('a', 20)));
		self::assertFalse($this->validatorAccepts($pattern[0], str_repeat('a', 21)));
	}

	public function testAPatternTheFieldDeclaresIsKept()
	{
		$html = $this->frm->renderElement('meta_description', '', array('type' => 'textarea', 'writeParms' => array('counter' => 20, 'pattern' => '[a-z]*')));

		self::assertSame(array('[a-z]*'), $this->attributesOf($html, '//textarea/@pattern'));
	}

	public function testACountedTextareaKeepsItsMarkup()
	{
		self::assertSame(
			"<textarea name='meta_description' rows='5' cols='40' id='meta-description' class='tbox e-count has-error form-control input-xxlarge' pattern='[\s\S]{0,20}' data-test='kept' data-char-count='20'>xxxxxxxxxxxxxxxxxxxxx</textarea><input type='hidden' name='__meta_descriptionautoheight_opt' value='20' id='meta-descriptionautoheight-opt-20' /><small id='meta-description-char-count' class='text-muted e-count-display' style='display:none'><span>20</span> chars. remaining</small>",
			$this->frm->renderElement('meta_description', str_repeat('x', 21), array('type' => 'textarea', 'writeParms' => array('counter' => 20, 'data-test' => 'kept')))
		);
	}

	public function testACountedTextInputKeepsItsMarkup()
	{
		self::assertSame(
			"<input type='text' name='meta_title' value='Title' maxlength='255'  id='meta-title' class='tbox e-count form-control' pattern='[\s\S]{0,20}' data-test='kept' data-char-count='20' /><small id='meta-title-char-count' class='text-muted e-count-display' style='display:none'><span>20</span> chars. remaining</small>",
			$this->frm->renderElement('meta_title', 'Title', array('type' => 'text', 'writeParms' => array('counter' => 20, 'data-test' => 'kept')))
		);
	}

	/**
	 * A stand-in for jquery.h5validate's flagless ^(?:pattern)$ check, faithful only for ASCII values whose line breaks are LF.
	 *
	 * @param string $pattern
	 * @param string $value
	 * @return bool
	 */
	private function validatorAccepts($pattern, $value)
	{
		return preg_match('/^(?:' . $pattern . ')$/D', $value) === 1;
	}
}
