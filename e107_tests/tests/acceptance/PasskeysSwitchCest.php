<?php

/**
 * Admin > Preferences > Security > Passkeys: the switch is kept by the form on a site that never stored it, the core
 * update never turns it on, and the row says what stands in the way.
 */
class PasskeysSwitchCest
{
	const PROBE_FILE = 'e107_tests_passkeys_switch_probe.php';

	const TABLE_NOTE = 'The passkeys table does not exist yet. Run the database update, then come back.';

	const ALT_AUTH_NOTE = 'The Alternate Authentication plugin decides who may sign in, so passkeys stay off while it is installed.';

	public function _before(AcceptanceTester $I)
	{
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
	}

	public function _after(AcceptanceTester $I)
	{
		$I->probe('act=restore');
		$I->restoreSitePrefs();
	}

	public function theSwitchIsSavedOnASiteThatNeverStoredIt(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('passkeys', null);
		$I->assertSame('absent', $this->storedSwitch($I));
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/prefs.php');
		$I->seeElement('#core-prefs-security input[type=hidden][name=passkeys][value="0"]');
		$I->submitForm('#core-prefs form', array('passkeys' => '1'), 'updateprefs');

		$I->assertSame('1', $this->storedSwitch($I));

		$I->amOnPage('/e107_admin/prefs.php');
		$I->seeElement('#core-prefs-security input[type=hidden][name=passkeys][value="1"]');
		$I->submitForm('#core-prefs form', array('passkeys' => '0'), 'updateprefs');

		$I->assertSame('0', $this->storedSwitch($I));
	}

	public function anythingButOneIsSavedAsOff(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('passkeys', 1);
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/prefs.php');
		$I->submitForm('#core-prefs form', array('passkeys' => 'on'), 'updateprefs');

		$I->assertSame('0', $this->storedSwitch($I));
	}

	public function theCoreUpdateLeavesTheSwitchOff(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->haveSitePrefUntilAfter('passkeys', null);
		$I->loginAsAdmin();

		$I->probe('act=update');

		$I->assertSame('absent', $this->storedSwitch($I));
	}

	public function theRowSaysTheTableIsMissingUntilItExists(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/prefs.php');
		$I->dontSee(self::TABLE_NOTE);

		$I->probe('act=hide');
		$I->amOnPage('/e107_admin/prefs.php');
		$I->see(self::TABLE_NOTE, '#core-prefs-security .has-warning .text-warning');
	}

	public function theRowSaysTheAlternateAuthenticationPluginKeepsPasskeysOff(AcceptanceTester $I)
	{
		$I->expectOutboundRequest('e107.org');
		$I->loginAsAdmin();

		$I->amOnPage('/e107_admin/prefs.php');
		$I->dontSee(self::ALT_AUTH_NOTE);

		$I->probe('act=alt_auth');
		$I->amOnPage('/e107_admin/prefs.php');
		$I->see(self::ALT_AUTH_NOTE, '#core-prefs-security .has-warning .text-warning');
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the stored passkeys preference as text, or 'absent'
	 */
	private function storedSwitch(AcceptanceTester $I)
	{
		if(!preg_match('/PROBE_OK switch (.*)$/m', $I->probe('act=switch'), $matches))
		{
			throw new RuntimeException('The probe did not say what the switch holds.');
		}

		return $matches[1];
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		return <<<'PHP'
<?php
// Fixture for PasskeysSwitchCest.
$_E107['allow_guest'] = true;
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}
header('Content-Type: text/plain');

$table = MPREFIX.'passkey';
$hidden = MPREFIX.'passkey_hidden_by_test';
$db = e107::getDb();

switch(isset($_GET['act']) ? $_GET['act'] : '')
{
	case 'switch':
		$prefs = e107::getConfig('core')->getPref();
		echo "PROBE_OK switch ", array_key_exists('passkeys', $prefs) ? var_export($prefs['passkeys'], true) : 'absent', "\n";
		break;

	case 'update':
		require_once(e_ADMIN.'update_routines.php');
		update_core_prefs('do');
		echo "PROBE_OK update\n";
		break;

	case 'hide':
		$db->execute('RENAME TABLE `'.$table.'` TO `'.$hidden.'`');
		echo "PROBE_OK hide\n";
		break;

	case 'alt_auth':
		e107::getConfig('core')->setPref('plug_installed/alt_auth', '0.4')->save(false, true, false);
		echo "PROBE_OK alt_auth\n";
		break;

	case 'restore':
		if($db->isTable('passkey_hidden_by_test'))
		{
			$db->execute('RENAME TABLE `'.$hidden.'` TO `'.$table.'`');
		}
		$config = e107::getConfig('core');
		if(null !== $config->getPref('plug_installed/alt_auth'))
		{
			$config->removePref('plug_installed/alt_auth')->save(false, true, false);
		}
		echo "PROBE_OK restore\n";
		break;

	default:
		echo "unknown action\n";
}
PHP;
	}
}
