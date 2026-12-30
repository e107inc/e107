<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The Passkeys row of Admin > Preferences > Security: its switch, one note under it for each obstacle it knows, and one counting the accounts that always ask for a passkey.
 */
class prefsPasskeysRowTest extends \Test\Unit
{
	/** @var callable */
	private $restorePrefs;

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
	}

	protected function _after()
	{
		call_user_func($this->restorePrefs);
	}

	public function testEachObstacleItKnowsHasItsNoteInTheOrderGiven()
	{
		$row = $this->rowWith(array('openssl', 'alt_auth', 'table', 'address'), "'https://example.org/'");

		self::assertSame(array(
			"Passkeys need PHP's OpenSSL extension. On this server it is missing or cannot check a passkey's signature.",
			'The Alternate Authentication plugin decides who may sign in, so passkeys stay off while it is installed.',
			'The passkeys table does not exist yet. Run the database update, then come back.',
			'Passkeys need the Site URL (under Site Information) to be this site\'s full address, starting with https:// and using a domain name, not an IP address. If the site is also reached at a second domain, list that domain under Trusted Hosts on the same page before you save.',
		), $this->notesIn($row));
		self::assertStringContainsString("<td class='has-warning'>", $row);
	}

	public function testAnObstacleItDoesNotKnowPrintsNothing()
	{
		$row = $this->rowWith(array('a_token_from_a_later_release', '<b>x</b>'), "'https://example.org/'");

		self::assertSame(array(), $this->notesIn($row));
		self::assertStringNotContainsString('has-warning', $row);
		self::assertStringNotContainsString('a_token_from_a_later_release', $row);
	}

	public function testTheOtherAddressNoteNamesBothAddressesAsText()
	{
		$row = $this->rowWith(array(\e107\Passkey\Passkeys::OBSTACLE_OTHER_ADDRESS), "'https://example.org/<b>x</b>'");

		self::assertSame(array("Passkeys work only at the site's own address, https://example.org/&lt;b&gt;x&lt;/b&gt;. You are at ".SITEURLBASE.e_HTTP.'.'), $this->notesIn($row));
	}

	public function testTheAccountsThatAlwaysAskForAPasskeyAreCountedInANoteAfterTheObstacles()
	{
		$one = "1 account always asks for a passkey. Its passkeys work only at the address in Site URL (under Site Information), so moving the site to another address locks it out until an administrator removes its passkeys. If it is yours, stop always asking before you move the site.";
		$many = "3 accounts always ask for a passkey. Their passkeys work only at the address in Site URL (under Site Information), so moving the site to another address locks them out until an administrator removes their passkeys. If one of them is yours, stop always asking before you move the site.";

		self::assertSame(array($one), $this->notesIn($row = $this->rowWith(array(), "'https://example.org/'", null, 1)));
		self::assertStringContainsString("<td class='has-warning'>", $row);
		self::assertSame(array("Passkeys need PHP's OpenSSL extension. On this server it is missing or cannot check a passkey's signature.", $many), $this->notesIn($this->rowWith(array('openssl'), "'https://example.org/'", 0, 3)));
		self::assertSame(array(), $this->notesIn($this->rowWith(array(), "'https://example.org/'", 1, 0)));
	}

	public function testTheSwitchShowsTheStoredValue()
	{
		self::assertStringContainsString("<input type='hidden' name='passkeys' value='0'", $this->rowWith(array(), "'https://example.org/'"));
		self::assertStringContainsString("<input type='hidden' name='passkeys' value='1'", $this->rowWith(array(), "'https://example.org/'", 1));
	}

	/**
	 * @param string $row
	 * @return string[] the text of each note, in order
	 */
	private function notesIn($row)
	{
		preg_match_all("#<div class='text-warning'>(.*?)</div>#s", $row, $notes);

		return $notes[1];
	}

	/**
	 * @param string[] $obstacles what the passkeys service reports
	 * @param string $siteUrl PHP for the siteurl preference
	 * @param int|null $switch the passkeys preference; absent when null
	 * @param int $requiring how many accounts always ask for a passkey
	 * @return string the Passkeys row of the Security fieldset
	 */
	private function rowWith(array $obstacles, $siteUrl, $switch = null, $requiring = 0)
	{
		$seed = 'class prefsPasskeysRowTestService extends \e107\Passkey\Passkeys { public function __construct() {} public function getObstacles() { return '.var_export($obstacles, true).'; } public function countAccountsRequiringPasskeys() { return '.(int) $requiring.'; } } ';
		$seed .= "e107::setRegistry('core/e107/passkeys', new prefsPasskeysRowTestService()); ";
		$seed .= "e107::getConfig()->set('siteurl', ".$siteUrl."); ";
		$seed .= null === $switch ? "e107::getConfig()->remove('passkeys'); " : "e107::getConfig()->set('passkeys', ".(int) $switch."); ";

		$page = $this->openAdminPage('e107_admin/prefs.php', '', '0', $seed);

		self::assertSame(1, preg_match("#<label for='passkeys'>Passkeys</label>.*?</td>\\s*(<td.*?</td>)\\s*</tr>#s", $page, $row), 'the Security fieldset has no Passkeys row');

		return $row[1];
	}
}
