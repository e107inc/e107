<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * What {@see e_form::bbarea()} does with what a plugin's e_parse addon hands back from its editor hook, played here by {@see form_handlerToWysiwygHookTest_parse::toWYSIWYG()}.
 */
class form_handlerToWysiwygHookTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;
	use \Test\HtmlAttributes;

	/**
	 * @param mixed $returned what {@see form_handlerToWysiwygHookTest_parse::toWYSIWYG()} hands back
	 * @return string what the textarea {@see e_form::bbarea()} draws for the stored value '[html][/html]' holds
	 */
	private function textareaWhenTheHookReturns($returned)
	{
		form_handlerToWysiwygHookTest_parse::$returns = $returned;

		$restore = $this->withRichTextEditor(array(
			'e_parse_list' => array('form_handlerToWysiwygHookTest' => 'form_handlerToWysiwygHookTest'),
		));

		try
		{
			$html = e107::getForm()->bbarea('body', '[html][/html]');
		}
		finally
		{
			$restore();
		}

		$textarea = $this->attributesOf($html, '//textarea');
		$this->assertCount(1, $textarea, $html);

		return $textarea[0];
	}

	public function testAnEmptyStringReplacesTheValue()
	{
		$this->assertSame('', $this->textareaWhenTheHookReturns(''));
	}

	public function testAStringReplacesTheValue()
	{
		$this->assertSame('converted', $this->textareaWhenTheHookReturns('converted'));
	}

	/**
	 * @return array
	 */
	public function returnsThatAreNotText()
	{
		return array(
			'false'   => array(false),
			'nothing' => array(null),
			'a list'  => array(array('converted')),
		);
	}

	/**
	 * @dataProvider returnsThatAreNotText
	 * @param mixed $returned
	 */
	public function testAReturnThatIsNotAStringKeepsTheValue($returned)
	{
		$this->assertSame('[html][/html]', $this->textareaWhenTheHookReturns($returned));
	}
}

/**
 * Stands in for a plugin's e_parse addon, as {@see e107::getAddon()} builds it for the plugin named form_handlerToWysiwygHookTest.
 */
class form_handlerToWysiwygHookTest_parse
{
	/** @var mixed what {@see form_handlerToWysiwygHookTest_parse::toWYSIWYG()} hands back */
	public static $returns;

	/**
	 * @param string $text
	 * @param array $opts
	 * @return mixed
	 */
	public function toWYSIWYG($text, $opts)
	{
		return self::$returns;
	}
}
