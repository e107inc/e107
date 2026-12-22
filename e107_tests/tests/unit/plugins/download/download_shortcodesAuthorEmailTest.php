<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The download page shows HTML and shortcodes in an author's email address as text, and turns BBCode into HTML.
 *
 * @group plugins
 */
class download_shortcodesAuthorEmailTest extends \Codeception\Test\Unit
{
	protected function _before()
	{
		require_once(e_PLUGIN.'download/download_shortcodes.php');
	}

	public function testAnAddressHoldingATagIsShownAsText()
	{
		$shown = $this->shown('"<b>jo</b>"@example.com');

		self::assertFalse(strpos($shown, '<'), $shown);
		self::assertSame('"<b>jo</b>"@example.com', html_entity_decode($shown, ENT_QUOTES, 'UTF-8'));
	}

	public function testAnAddressStoredEncodedIsShownAsTyped()
	{
		self::assertSame("o'neill@example.com", html_entity_decode($this->shown('o&#039;neill@example.com'), ENT_QUOTES, 'UTF-8'));
	}

	public function testAShortcodeInAnAddressIsShownAsText()
	{
		self::assertSame('{SITENAME}@example.com', html_entity_decode($this->shown('{SITENAME}@example.com'), ENT_QUOTES, 'UTF-8'));
	}

	public function testBBCodeAnAdministratorTypedStillWorks()
	{
		self::assertSame(1, preg_match('#^<strong[^>]*>jo</strong>@example\.com$#', $this->shown('[b]jo[/b]@example.com')));
	}

	public function testAnOrdinaryAddressIsUnchanged()
	{
		self::assertSame('jo@example.com', $this->shown('jo@example.com'));
	}

	private function shown($address)
	{
		$sc = new download_shortcodes();
		$sc->setVars(array('download_author_email' => $address));

		return $sc->sc_download_view_authoremail();
	}
}
