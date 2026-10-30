<?php

/** A social sign-in refuses a provider's display name with tags, as it creates the account and on each sign-in after; the probe plays the provider. */
class XupProviderDisplayNameCest
{
	const PROBE_FILE = 'e107_tests_xup_display_name_probe.php';

	const ROUTE = '/index.php?route=system/xup/login&provider=Steam';

	/** The identifier of the member the update case signs back in. */
	const MEMBER = 'e107tests_dn_member';

	public function _before(AcceptanceTester $I)
	{
		$I->havePluginInstalled('social');
		$I->haveProbe(self::PROBE_FILE, $this->probeSource());
		$I->probe('act=setup');
		$I->stopFollowingRedirects();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->probe('act=teardown');
		$I->dropPluginProbe();
	}

	public function aNewMembersDisplayNameWithMarkupFallsBackToTheLoginName(AcceptanceTester $I)
	{
		$I->wantTo('give a new social member whose display name has markup their login name instead');

		$row = $this->signIn($I, 'e107tests_dn_new', '<b>e107tests</b> Newcomer<img src=x onerror=alert(1)>');

		$I->assertNotSame('', $row['user_loginname']);
		$I->assertSame($row['user_loginname'], $row['user_name']);
		$I->assertSame('', $row['user_login']);
	}

	public function aNewMembersPlainDisplayNameIsKept(AcceptanceTester $I)
	{
		$I->wantTo("keep a new social member's display name without tags as sent");

		$row = $this->signIn($I, 'e107tests_dn_plain', "e107tests #1 O'Brien & Co = \$5 < 6");

		$I->assertSame("e107tests #1 O'Brien & Co = \$5 < 6", $row['user_name']);
	}

	public function aReturningMembersNewDisplayNameWithMarkupLeavesTheirNameAlone(AcceptanceTester $I)
	{
		$I->wantTo("keep a returning social member's name when the new one has markup");

		$I->probe('act=member&update=1');
		$row = $this->signIn($I, self::MEMBER, '<i>e107tests Renamed</i>');

		$I->assertSame('e107tests Member', $row['user_name']);
	}

	public function aReturningMembersPlainNewDisplayNameIsStored(AcceptanceTester $I)
	{
		$I->wantTo("store a returning social member's new display name without tags");

		$I->probe('act=member&update=1');
		$row = $this->signIn($I, self::MEMBER, 'e107tests Renamed');

		$I->assertSame('e107tests Renamed', $row['user_name']);
	}

	/** Sign in through the route as a provider profile, and read back the account's user_name, user_login and user_loginname. */
	private function signIn(AcceptanceTester $I, $identifier, $displayName)
	{
		$I->probe('act=signout');
		$I->probe('act=connect&'.http_build_query(array('id' => $identifier, 'name' => $displayName)));
		$I->amOnPage(self::ROUTE);

		preg_match('#^ROW:(.*)$#m', $I->probe('act=row&id='.urlencode($identifier)), $match);
		$row = json_decode(isset($match[1]) ? $match[1] : '', true);
		$I->assertIsArray($row, 'The sign-in has to resolve to an account');

		return $row;
	}

	/**
	 * @return string
	 */
	private function probeSource()
	{
		$member = self::MEMBER;

		return <<<PHP
<?php
require_once(__DIR__.'/class2.php');
{{E107_TEST_PROBE_GUARD}}

header('Content-Type: text/plain');

require_once(e_PLUGIN.'social/includes/social_login_config.php');

\$act = isset(\$_GET['act']) ? \$_GET['act'] : '';
\$manager = new social_login_config(e107::getConfig('core'));

switch(\$act)
{
	case 'setup':
		\$manager->setProviderConfig('Steam', array('enabled' => 1));
		\$manager->saveConfig();
		\$manager->setFlag(social_login_config::ENABLE_BIT_GLOBAL, true);
		e107::getDb()->delete('user', "user_xup LIKE 'Steam_e107tests_dn_%'");
		echo "PROBE_OK setup\\n";
		break;

	case 'signout':
		e107::getUser()->logout();
		echo "PROBE_OK signout\\n";
		break;

	case 'member':
		e107::getPlugConfig('social')->set('xup_login_update_username', (int) \$_GET['update'])->save(false, true, false);
		e107::getDb()->delete('user', "user_xup='Steam_$member'");
		e107::getDb()->insert('user', array(
			'user_name' => 'e107tests Member',
			'user_loginname' => '$member',
			'user_login' => 'e107tests Member',
			'user_password' => '',
			'user_email' => '$member@example.invalid',
			'user_hideemail' => 1,
			'user_join' => time(),
			'user_ban' => 0,
			'user_xup' => 'Steam_$member',
		));
		echo "PROBE_OK member\\n";
		break;

	case 'connect':
		\$profile = new Hybridauth\\User\\Profile();
		\$profile->identifier = (string) \$_GET['id'];
		\$profile->displayName = (string) \$_GET['name'];
		\$_SESSION['HYBRIDAUTH::STORAGE']['steam.user'] = \$profile;
		echo "PROBE_OK connect\\n";
		break;

	case 'row':
		\$row = e107::getDb()->createQueryBuilder()
			->select('user_name', 'user_login', 'user_loginname')->from('user')
			->where('user_xup', 'Steam_'.(string) \$_GET['id'])
			->fetchRow();
		echo "PROBE_OK row\\n";
		echo 'ROW:'.json_encode(\$row)."\\n";
		break;

	case 'teardown':
		\$manager->setFlag(social_login_config::ENABLE_BIT_GLOBAL, false);
		\$manager->forgetProvider('Steam');
		\$manager->saveConfig();
		e107::getPlugConfig('social')->set('xup_login_update_username', 0)->save(false, true, false);
		e107::getUser()->logout();
		e107::getDb()->delete('user', "user_xup LIKE 'Steam_e107tests_dn_%'");
		unset(\$_SESSION['HYBRIDAUTH::STORAGE']);
		echo "PROBE_OK teardown\\n";
		break;
}
PHP;
	}
}
