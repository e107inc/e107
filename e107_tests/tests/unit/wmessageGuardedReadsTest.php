<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {WMESSAGE} renders on any theme that carries it, whatever shape a hand-edited frontpage pref row holds.
 */
class wmessageGuardedReadsTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	public function testRendersOnAFrontpagePrefThatIsNotAnArray()
	{
		$this->answersFromQuietBootedCli(array(
			"e107::getConfig()->setPref('frontpage', 'page.php?wmessage'); \$answer = e107::getParser()->parseTemplate('{WMESSAGE}', true);",
		));
	}
}
