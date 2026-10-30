<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A custom page's author prints the real name a social sign-in stored as text.
 */
class cpage_shortcodesAuthorTest extends \Codeception\Test\Unit
{
	use \Test\MemberRows;

	public function testTheAuthorPrintsAStoredRealNameAsText()
	{
		require_once(e_CORE.'shortcodes/batch/page_shortcodes.php');

		$sc = new cpage_shortcodes();
		$sc->setVars(array('page_author' => 3, 'user_id' => 3, 'user_name' => 'e107tests author', 'user_login' => self::storedName()));

		self::assertSame(self::storedNameAsText(), $sc->sc_cpageauthor('nolink'));
		self::assertStringEndsWith('>'.self::storedNameAsText().'</a>', $sc->sc_cpageauthor());
	}
}
