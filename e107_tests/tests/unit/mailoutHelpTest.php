<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The help beside the mail preferences says each thing once and shows none of its source.
 */
class mailoutHelpTest extends \Test\Unit
{
	public function testTheHelpOfTheMailPreferencesIsPlainText()
	{
		$help = $this->outputOfBootedCli("\$_GET = array('mode' => 'prefs'); require(e_LANGUAGEDIR.'English/admin/help/mailout.php'); ");

		self::assertSame(1, substr_count($help, 'Configure mailshot options'));
		self::assertSame(1, substr_count($help, 'Bulk mail controls'));
		self::assertStringNotContainsString(".= '<b>", $help);
	}
}
