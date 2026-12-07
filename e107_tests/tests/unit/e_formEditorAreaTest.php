<?php

class e_formEditorAreaTest extends \Test\Unit
{
	use \Test\EditorAreas;

	const WRAPPER = "<div class='bbarea large input-block-level'>\n\t\t<div class='field-spacer'><!-- --></div>\n";

	/**
	 * @return array[] the wysiwyg option of the call, whether the viewer may post HTML, whether the bbcode buttons are drawn
	 */
	public function viewers()
	{
		return array(
			'no editor' => array(false, true, true),
			'the editor, for a viewer who may post HTML' => array(true, true, false),
			'the editor, for a viewer who may not' => array(true, false, true),
		);
	}

	/**
	 * @dataProvider viewers
	 * @param bool $editor
	 * @param bool $mayPostHtml
	 * @param bool $buttons
	 */
	public function testAnEditorAreaHasItsBbcodeButtonsUnlessTheEditorIsOnForAViewerWhoMayPostHtml($editor, $mayPostHtml, $buttons)
	{
		$html = $this->withEditorPreference(function () use ($editor, $mayPostHtml)
		{
			return $this->withPostClasses($mayPostHtml ? e_UC_PUBLIC : e_UC_NOBODY, e_UC_NOBODY, function () use ($editor)
			{
				return e107::getForm()->bbarea('k4w2_body', 'text', '', '_common', 'large', array('wysiwyg' => $editor));
			});
		});

		$beforeTheBox = (string) substr($html, 0, strpos($html, '<textarea'));

		$this->assertStringStartsWith(self::WRAPPER, $beforeTheBox);
		$this->assertSame($buttons, $beforeTheBox !== self::WRAPPER);
	}
}
