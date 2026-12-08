<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

class e107LegacyLanAliasesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;

	/**
	 * @return array<string, string> LANCONTACT_00 to LANCONTACT_24, each with the LAN_CONTACT_nn it should read as
	 */
	private static function contactAliases()
	{
		$aliases = array();
		foreach(range(0, 24) as $number)
		{
			$suffix = sprintf('%02d', $number);
			$aliases['LANCONTACT_'.$suffix] = 'LAN_CONTACT_'.$suffix;
		}

		return $aliases;
	}

	/**
	 * Prints, after $load has run in a booted child, how many of the old names in $aliases were defined before it and which of them are then missing or differ from their phrases.
	 *
	 * @param array<string, string> $aliases old name => the phrase it should read as
	 * @param string $load
	 * @param string $seed PHP run before anything is checked
	 * @return array the child's printed output, then its exit status
	 */
	private function legacyNamesAfter(array $aliases, $load, $seed = '')
	{
		$php = $seed.'$expectedAliases = '.var_export($aliases, true).'; $before = count(array_filter(array_keys($expectedAliases), "defined")); '.$load.<<<'PHP'

$wrong = array();
foreach($expectedAliases as $legacy => $phrase)
{
	if(!defined($legacy) || constant($legacy) !== constant($phrase))
	{
		$wrong[] = $legacy;
	}
}
echo "\n@@BEFORE=", $before, "@@";
echo "\n@@WRONG=", json_encode($wrong), "@@\n";
PHP;

		list($output, $status) = $this->runInBootedCli($php);

		return array(implode("\n", $output), $status);
	}

	/**
	 * Loading the contact language file through {@see e107::lan()} defines LANCONTACT_00 to LANCONTACT_24 as LAN_CONTACT_00 to LAN_CONTACT_24.
	 */
	public function testLoadingTheContactLanguageFileDefinesTheOldContactNames()
	{
		list($printed, $status) = $this->legacyNamesAfter(self::contactAliases(), "e107::lan('core', 'contact');");

		self::assertSame(0, $status, "the child died loading the contact language file:\n".$printed);
		self::assertStringContainsString('@@BEFORE=0@@', $printed,
			"an old contact name was defined before the contact language file loaded, so this case could not tell what loading it does:\n".$printed);
		self::assertStringContainsString('@@WRONG=[]@@', $printed,
			"each LANCONTACT_nn should be defined as its LAN_CONTACT_nn once the contact language file has loaded:\n".$printed);
	}

	/**
	 * Including the contact language file by path through {@see e107::includeLan()} defines the old contact names too.
	 */
	public function testIncludingTheContactLanguageFileByPathDefinesTheOldContactNames()
	{
		list($printed, $status) = $this->legacyNamesAfter(self::contactAliases(), "e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/lan_contact.php');");

		self::assertSame(0, $status, "the child died including the contact language file:\n".$printed);
		self::assertStringContainsString('@@BEFORE=0@@', $printed,
			"an old contact name was defined before the contact language file loaded, so this case could not tell what loading it does:\n".$printed);
		self::assertStringContainsString('@@WRONG=[]@@', $printed,
			"each LANCONTACT_nn should be defined as its LAN_CONTACT_nn once the contact language file has been included by path:\n".$printed);
	}

	/**
	 * A site or theme that gave an old name its own wording before the file loaded keeps that wording, and the other old names still arrive.
	 */
	public function testAnOldContactNameDefinedFirstKeepsItsValue()
	{
		list($printed, $status) = $this->legacyNamesAfter(
			self::contactAliases(),
			"e107::lan('core', 'contact'); echo \"\\n@@KEPT=\", LANCONTACT_03, \"@@\";",
			"error_reporting(E_ALL); define('LANCONTACT_03', 'Your name, please'); "
		);

		self::assertSame(0, $status, "the child died loading the contact language file:\n".$printed);
		self::assertStringNotContainsString('already defined', $printed,
			"the old name defined first was defined again:\n".$printed);
		self::assertStringContainsString('@@KEPT=Your name, please@@', $printed,
			"LANCONTACT_03 was defined before the language file loaded, and that value should stand:\n".$printed);
		self::assertStringContainsString('@@WRONG=["LANCONTACT_03"]@@', $printed,
			"only LANCONTACT_03, defined beforehand, should differ from its LAN_CONTACT_nn:\n".$printed);
	}

	/**
	 * A language pack without the contact language file, with noLanguageSubs on, still gets the old contact names, each reading as its phrase's name.
	 */
	public function testAMissingContactLanguageFileWithNoLanguageSubsDefinesTheOldContactNames()
	{
		list($printed, $status) = $this->legacyNamesAfter(
			self::contactAliases(),
			"e107::getConfig()->set('noLanguageSubs', 1); e107::includeLan(e_LANGUAGEDIR.'Esperanto/lan_contact.php'); echo \"\\n@@VALUE=\", defined('LANCONTACT_03') ? LANCONTACT_03 : 'undefined', \"@@\";"
		);

		self::assertSame(0, $status, "the child died including a missing contact language file:\n".$printed);
		self::assertStringContainsString('@@VALUE=LAN_CONTACT_03@@', $printed,
			"with noLanguageSubs on, the missing file's phrases read as their names, and so should the old names:\n".$printed);
		self::assertStringContainsString('@@WRONG=[]@@', $printed,
			"each LANCONTACT_nn should be defined as its LAN_CONTACT_nn when the file is missing too:\n".$printed);
	}

	/**
	 * Loading the password reset language file defines LAN_112, which old password reset templates read, as LAN_FPW22.
	 */
	public function testLoadingThePasswordResetLanguageFileDefinesTheOldEmailName()
	{
		list($printed, $status) = $this->legacyNamesAfter(array('LAN_112' => 'LAN_FPW22'), "e107::coreLan('fpw');");

		self::assertSame(0, $status, "the child died loading the password reset language file:\n".$printed);
		self::assertStringContainsString('@@BEFORE=0@@', $printed,
			"LAN_112 was defined before the password reset language file loaded, so this case could not tell what loading it does:\n".$printed);
		self::assertStringContainsString('@@WRONG=[]@@', $printed,
			"LAN_112 should be defined as LAN_FPW22 once the password reset language file has loaded:\n".$printed);
	}

	/**
	 * The reporter's path: the agency theme loads the contact language file, then its own contact template, which reads LANCONTACT_03.
	 */
	public function testThemeContactTemplateReadingTheOldNamesLoads()
	{
		$template = codecept_data_dir('legacy_contact_template/contact_template.php');

		$php = "e107::lan('core', 'contact'); ";
		$php .= '$menu = e107::_getTemplate("contact", "menu", "e107LegacyLanAliasesTest/contact", '.var_export($template, true).'); ';
		$php .= 'echo "\n@@MENU=", $menu, "@@"; ';
		$php .= 'echo "\n@@EXPECTED=", "<label for=\"contactName\">".LAN_CONTACT_03."</label><label for=\"contactEmail\">".LAN_CONTACT_04."</label>", "@@\n"; ';

		list($output, $status) = $this->runInBootedCli($php);
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the theme's contact template died on an old contact name:\n".$printed);
		self::assertSame(1, preg_match('/@@MENU=(.*)@@/', $printed, $menu), "the child printed no menu template:\n".$printed);
		self::assertSame(1, preg_match('/@@EXPECTED=(.*)@@/', $printed, $expected), "the child printed no expected text:\n".$printed);
		self::assertSame($expected[1], $menu[1], "the old names in the theme's template should read as the contact phrases:\n".$printed);
	}
}
