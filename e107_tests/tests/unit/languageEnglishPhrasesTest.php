<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Language\PhraseFile;

/**
 * What the English phrases read as once PHP has read the files that hold them.
 */
class languageEnglishPhrasesTest extends \Test\Unit
{
	/** Phrases that hold a backslash and an n on release/v2.3.x too; theme_handler.php turns CORE_LAN1's into a line break itself. */
	const HOLD_AN_ESCAPE = array('CORE_LAN1', 'SUBNEWSLAN_1', 'SUBNEWSLAN_2');

	/**
	 * @see https://github.com/e107inc/e107/issues/7077
	 */
	public function testNoPhrasePrintsAnEscapeOrThePhpAroundAConstant()
	{
		$printed = array();
		$read = 0;

		foreach(self::englishLanguageFiles() as $file)
		{
			$source = new PhraseFile();

			foreach($source->read(file_get_contents(APP_PATH.'/'.$file))['phrases'] as $name => $value)
			{
				$text = implode('', array_filter((array) $value, 'is_scalar'));
				$read++;

				if(!in_array($name, self::HOLD_AN_ESCAPE, true) && preg_match('/\\\\[n"]|"\.\w+\."/', $text))
				{
					$printed[] = $name.': '.$text;
				}
			}
		}

		self::assertGreaterThan(5000, $read, 'precondition: the phrases have to be found and read');
		self::assertSame(array(), $printed);
	}

	public function testTheMailSentOnActivationBreaksItsLines()
	{
		$phrases = self::englishPhrases('admin/lan_users.php');

		self::assertStringStartsWith("Your account has been activated.\n\nYou can visit", $phrases['USRLAN_139']);
		self::assertStringContainsString('using the "Settings" option', $phrases['USRLAN_186']);
	}

	public function testParagraphsKeepTheBlankLineBetweenThem()
	{
		$installer = self::englishPhrases('lan_installer.php');

		self::assertStringContainsString("complete the installation.\n\nPlease click", $installer['LANINS_057']);
		self::assertStringContainsString("sql datafile\n\nPlease ensure", $installer['LANINS_060']);
		self::assertStringContainsString("to your server.\n\nPlease ensure", $installer['LANINS_070']);
		self::assertSame(2, substr_count(self::englishPhrases('admin/lan_admin.php')['ADLAN_ERR_3'], "\n\n"));
	}

	public function testHelpWithALineForEachPointHasNoBlankLinesBetweenThem()
	{
		$newsfeed = self::phrasesIn(e_PLUGIN.'newsfeed/languages/English_admin.php');

		self::assertStringNotContainsString("\n\n", $newsfeed['NFLAN_42']);
		self::assertStringContainsString('[link='.e_ADMIN.'menus.php]', $newsfeed['NFLAN_42']);
		self::assertSame(1, substr_count(self::englishPhrases('admin/lan_cron.php')['LAN_CRON_64'], "\n\n"));
	}

	public function testTheLinkwordsPreferencesAreExplainedByTheirOwnHelp()
	{
		$phrases = self::phrasesIn(e_PLUGIN.'linkwords/languages/English_admin.php');

		self::assertStringStartsWith("Many areas of text have an associated 'context'", $phrases['LAN_LW_HELP_01']);
		self::assertStringStartsWith('The tooltips can use Ajax', $phrases['LAN_LW_HELP_02']);
	}

	public function testTheSocialLoginNotesBreakTheirLines()
	{
		$phrases = self::phrasesIn(e_PLUGIN.'social/languages/English/English_admin.php');

		self::assertStringContainsString("currently configured.\nIf the master switch", $phrases['LAN_SOCIAL_ADMIN_45']);
		self::assertStringContainsString("login providers.\nIf a provider's name", $phrases['LAN_SOCIAL_ADMIN_08']);
		self::assertStringContainsString("documentation.\n\nYou may test", $phrases['LAN_SOCIAL_ADMIN_08']);
	}

	public function testAPhraseThatNamesAFolderNamesTheSitesOwn()
	{
		self::assertStringContainsString(' '.e_THEME.' folder', self::englishPhrases('admin/lan_theme.php')['TPVLAN_15']);

		$plugin = self::englishPhrases('admin/lan_plugin.php');
		self::assertStringContainsString(' '.e_PLUGIN.' folder', $plugin['EPL_ADLAN_39']);
		self::assertStringContainsString(' '.e_PLUGIN.' folder', $plugin['EPL_ADLAN_44']);
		self::assertStringContainsString("'".e_ADMIN."menus.php'", $plugin['EPL_ADLAN_45']);
	}
}
