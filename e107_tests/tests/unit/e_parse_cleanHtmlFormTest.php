<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class e_parse_cleanHtmlFormTest extends \Codeception\Test\Unit
{
	use \Test\PostClasses;

	protected function _before()
	{
		\Test\CommandLineClasses::judge();
	}

	protected function _after()
	{
		\Test\CommandLineClasses::restore();
	}

	/**
	 * @param int $scriptAccess the class that may post script
	 * @return e_parse
	 */
	private function parser($scriptAccess)
	{
		$tp = new e_parse();
		$tp->setScriptAccess($scriptAccess);

		return $tp;
	}

	public static function controls()
	{
		return array(
			'a text box'       => array('<input type="text" name="who" value="a" placeholder="you" required="required" minlength="2" maxlength="40" pattern="[a-z]{2,}" size="20" autocomplete="name">'),
			'a number box'     => array('<input type="number" name="age" min="18" max="99" step="1">'),
			'a ticked box'     => array('<input type="checkbox" name="ok" value="1" checked>'),
			'a locked box'     => array('<input type="text" name="ref" value="7" readonly>'),
			'a switched off'   => array('<input type="text" name="old" disabled>'),
			'a message box'    => array('<textarea name="message" rows="5" cols="40" placeholder="text" required="required" minlength="2" maxlength="400">a</textarea>'),
			'a list'           => array('<select name="topic" required="required"><option value="1">One</option><option value="2" selected>Two</option></select>'),
			'a grouped list'   => array('<select name="topic[]" multiple size="4"><optgroup label="More"><option value="3" label="3rd" disabled>Three</option></optgroup></select>'),
			'a list to pick'   => array('<input type="text" name="city" list="cities"><datalist id="cities"><option value="Paris"></option></datalist>'),
			'a file box'       => array('<input type="file" name="cv" accept=".txt">'),
			'a button'         => array('<button type="submit" name="send" value="1">Send</button>'),
		);
	}

	/**
	 * @dataProvider controls
	 */
	public function testAFormOfAnAuthorWithScriptAccessKeepsItsControls($control)
	{
		$form = '<form action="/contact" method="post" enctype="multipart/form-data"><p>'.$control.'</p></form>';

		$this->assertSame($form, $this->parser(e_UC_PUBLIC)->cleanHtml($form));
	}

	/**
	 * @dataProvider controls
	 */
	public function testAFormOfAnyOtherAuthorIsLeftOut($control)
	{
		$form = '<p>a</p><form action="/contact" method="post"><p>'.$control.'</p></form>';

		$this->assertSame('<p>a</p>', $this->parser(e_UC_NOBODY)->cleanHtml($form));
	}

	/**
	 * @dataProvider controls
	 */
	public function testAFormOfAnAuthorWithScriptAccessReachesTheBrowserAsItWasWritten($control)
	{
		$form = '<form action="/contact" method="post"><p>'.$control.'</p></form>';

		$shown = $this->withPostClasses(e_UC_PUBLIC, e_UC_PUBLIC, function () use ($form)
		{
			$tp = e107::getParser();

			return $tp->toHTML($tp->toDB('[html]'.$form.'[/html]'), true, 'BODY');
		});

		$this->assertSame('<!-- bbcode-html-start -->'.$form.'<!-- bbcode-html-end -->', html_entity_decode($shown, ENT_QUOTES, 'UTF-8'));
	}

	public function testAnOptionOfAnyOtherAuthorLeavesItsWords()
	{
		$this->assertSame('<p>One</p>', $this->parser(e_UC_NOBODY)->cleanHtml('<p><option value="1">One</option></p>'));
	}

	public function testAButtonCannotSendAFormElsewhere()
	{
		$clean = $this->parser(e_UC_PUBLIC)->cleanHtml('<form action="/a"><button name="b" formaction="/c">d</button><input type="submit" name="e" formaction="/f"></form>');

		$this->assertSame('<form action="/a"><button name="b">d</button><input type="submit" name="e"></form>', $clean);
	}

	public function testAParserThatLeavesOutScriptAfterItWasGrantedLeavesOutTheListToo()
	{
		$tp = $this->parser(e_UC_PUBLIC);
		$tp->cleanHtml('<p>a</p>');

		$this->assertSame('<p>One</p>', $tp->cleanHtmlWithoutScript('<p><option value="1">One</option></p>'));
	}
}
