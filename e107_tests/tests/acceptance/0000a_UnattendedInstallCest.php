<?php

class UnattendedInstallCest
{
	const ADMIN_USER     = \Helper\AdminLogin::ADMIN_USER;
	const ADMIN_PASSWORD = \Helper\AdminLogin::ADMIN_PASS;
	const ADMIN_DISPLAY  = \Helper\Acceptance::INSTALL_ADMIN_DISPLAY;
	const ADMIN_EMAIL    = \Helper\Acceptance::INSTALL_ADMIN_EMAIL;
	const SITENAME       = \Helper\Acceptance::INSTALL_SITENAME;
	const SITETHEME      = \Helper\Acceptance::INSTALL_SITETHEME;
	const SITE_PATH      = \Helper\Acceptance::INSTALL_SITE_PATH;
	const MYSQL_PREFIX   = \Helper\E107Base::E107_MYSQL_PREFIX;

	/** What the unattended installer writes to the install log when it refuses a privacy tier. */
	const PRIVACY_TIER_REFUSED = "\terror\tUnattended install refused: privacy_tier has to be one of functional,dark\n";

	public function _before(AcceptanceTester $I)
	{
		$I->unlinkE107ConfigFromTestEnvironment();
		$I->dropAllAppTables();
	}

	public function _after(AcceptanceTester $I)
	{
	}

	// The "rejects" cases leave the database empty, so they run first.

	public function unattendedInstallRejectsMissingConfig(AcceptanceTester $I)
	{
		$I->wantTo("Reject create_tables_unattended when no e107_config.php is present");

		$I->amOnPage('/install.php?create_tables=1&username=any&password=any');
		$this->assertUnattendedAdminAbsent($I);
	}

	public function unattendedInstallRejectsWrongCredentials(AcceptanceTester $I)
	{
		$I->wantTo("Reject create_tables_unattended when the URL credentials don't match the config");

		$I->haveE107ArrayConfig();
		$I->amOnPage('/install.php?create_tables=1&username=wrong&password=wrong');
		$this->assertUnattendedAdminAbsent($I);
	}

	public function unattendedInstallRejectsAPrivacyTierItDoesNotOffer(AcceptanceTester $I)
	{
		$I->wantTo("Refuse create_tables_unattended, before it creates anything, when privacy_tier names no tier the installer offers, and say so in the install log");

		$I->haveE107ArrayConfig();
		$refusals = $this->privacyTierRefusalsLogged();

		foreach(array('everything', 'survey', 'Dark', '') as $tier)
		{
			$I->visitUnattendedInstall(array('privacy_tier' => $tier));

			$tables = $I->getDbModule()->_getDbh()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
			$I->assertSame(array(), $tables, "privacy_tier='".$tier."' has to stop the install before a table is created.");
			$I->assertSame(++$refusals, $this->privacyTierRefusalsLogged(), "privacy_tier='".$tier."' has to be refused with one line in the install log.");
		}
	}

	public function unattendedSecondAttemptIsRefused(AcceptanceTester $I)
	{
		$I->wantTo("Refuse a repeat create_tables_unattended once the database already holds an e107 install");

		// First unattended install succeeds and populates the database.
		$I->haveE107ArrayConfig();
		$I->visitUnattendedInstall();
		$this->assertInstallSucceeded($I);

		// Drop the admin user table, then replay the exact same install URL.
		$dbh = $I->getDbModule()->_getDbh();
		$dbh->exec('SET FOREIGN_KEY_CHECKS=0;');
		$dbh->exec('DROP TABLE `'.self::MYSQL_PREFIX.'user`');
		$dbh->exec('SET FOREIGN_KEY_CHECKS=1;');

		$I->visitUnattendedInstall();

		// The remaining schema must make the replay a no-op: the credential check
		// is never reached, so the user table is not recreated and the site cannot
		// be silently re-provisioned/taken over.
		$this->assertUnattendedAdminAbsent($I);
	}

	public function unattendedInstallWithLegacyGlobalsConfig(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended with a legacy globals-format e107_config.php");

		$this->writeLegacyConfig($I);
		$I->visitUnattendedInstall();
		$this->assertInstallSucceeded($I);
	}

	public function unattendedInstallUsesEnglishForALanguageItDoesNotOffer(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended in English when asked for a language the installer does not offer");

		$I->haveE107ArrayConfig();
		$I->visitUnattendedInstall(['language' => '../e107_languages/English']);
		$this->assertInstallSucceeded($I);

		$prefs = $I->getDbModule()->grabFromDatabase(self::MYSQL_PREFIX.'core', 'e107_value', ['e107_name' => 'SitePrefs']);
		$I->assertStringContainsString("'sitelanguage' => 'English'", $prefs);
	}

	public function unattendedInstallKeepsTheApostrophesInTheAdministratorsDetails(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended with an apostrophe in the administrator's login name, display name and email address");

		$I->haveE107ArrayConfig();
		$I->visitUnattendedInstall(array(
			'admin_user'    => "pat.o'brien",
			'admin_display' => "Pat O'Brien",
			'admin_email'   => "o'brien@example.com",
		));

		$I->seeNumRecords(1, self::MYSQL_PREFIX.'user', array('user_id' => 1));
		$I->seeInDatabase(self::MYSQL_PREFIX.'user', array(
			'user_id'        => 1,
			'user_loginname' => "pat.o'brien",
			'user_name'      => "Pat O'Brien",
			'user_email'     => "o'brien@example.com",
			'user_admin'     => 1,
			'user_perms'     => '0',
		));
	}

	public function unattendedInstallWithoutAPrivacyTierStoresFunctional(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended without naming a privacy tier and see Functional stored");

		$this->installAndSeePrivacyTier($I, array(), 'functional');
	}

	public function unattendedInstallStoresThePrivacyTierItIsGiven(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended in the Dark privacy tier");

		$this->installAndSeePrivacyTier($I, array('privacy_tier' => 'dark'), 'dark');
	}

	/**
	 * The site every other Cest starts from: the suite runner installs it with this test once per run and clones it into each Cest's sandbox.
	 *
	 * Signing in last proves the installed admin can, and leaves its password stored as the suites' cheap hash for every Cest to inherit.
	 *
	 * @group site-template
	 */
	public function unattendedInstallWithV24ArrayConfig(AcceptanceTester $I)
	{
		$I->wantTo("Install e107 unattended with a v2.4 array-format e107_config.php");
		$I->expectOutboundRequest('e107.org');

		$I->haveE107ArrayConfig();
		$I->visitUnattendedInstall();
		$this->assertInstallSucceeded($I);
		$I->loginAsAdmin();
	}

	private function writeLegacyConfig(AcceptanceTester $I)
	{
		$db = $I->getDbModule();
		$server   = addslashes($db->_getDbHostname());
		$user     = addslashes($db->_getDbUsername());
		$password = addslashes($db->_getDbPassword());
		$database = addslashes($db->_getDbName());
		$prefix   = addslashes(self::MYSQL_PREFIX);
		$sitePath = addslashes(self::SITE_PATH);
		$contents = <<<PHP
<?php
\$mySQLserver     = '$server';
\$mySQLuser       = '$user';
\$mySQLpassword   = '$password';
\$mySQLdefaultdb  = '$database';
\$mySQLprefix     = '$prefix';
\$ADMIN_DIRECTORY     = 'e107_admin/';
\$IMAGES_DIRECTORY    = 'e107_images/';
\$THEMES_DIRECTORY    = 'e107_themes/';
\$PLUGINS_DIRECTORY   = 'e107_plugins/';
\$FILES_DIRECTORY     = 'e107_files/';
\$HANDLERS_DIRECTORY  = 'e107_handlers/';
\$LANGUAGES_DIRECTORY = 'e107_languages/';
\$HELP_DIRECTORY      = 'e107_docs/help/';
\$MEDIA_DIRECTORY     = 'e107_media/';
\$SYSTEM_DIRECTORY    = 'e107_system/';
\$E107_CONFIG = ['site_path' => '$sitePath'];
PHP;
		$I->writeE107ConfigToTestEnvironment($contents);
	}

	private function privacyTierRefusalsLogged()
	{
		$log = APP_PATH.'/e107_system/e107Install.log';

		return is_readable($log) ? substr_count(file_get_contents($log), self::PRIVACY_TIER_REFUSED) : 0;
	}

	private function installAndSeePrivacyTier(AcceptanceTester $I, array $parameters, $stored)
	{
		$I->haveE107ArrayConfig();
		$I->visitUnattendedInstall($parameters);
		$this->assertInstallSucceeded($I);
		$I->seeCorePrefInDatabase('privacy_tier', $stored);
	}

	private function assertInstallSucceeded(AcceptanceTester $I)
	{
		$db = $I->getDbModule();

		$I->seeInDatabase(self::MYSQL_PREFIX.'user', [
			'user_id'        => 1,
			'user_loginname' => self::ADMIN_USER,
			'user_admin'     => 1,
			'user_perms'     => '0',
			'user_email'     => self::ADMIN_EMAIL,
			'user_hideemail' => 0,
		]);

		$I->seeInDatabase(self::MYSQL_PREFIX.'core', [
			'e107_name' => 'SitePrefs',
		]);

		$I->seeCorePrefInDatabase('sitename', self::SITENAME);
		$I->seeCorePrefInDatabase('sitetheme', self::SITETHEME);

		$installedPlugins = $db->grabNumRecords(self::MYSQL_PREFIX.'plugin', ['plugin_installflag' => 1]);
		$I->assertGreaterThan(
			0,
			$installedPlugins,
			'Expected at least one plugin to be flagged installed after unattended install.'
		);
	}

	private function assertUnattendedAdminAbsent(AcceptanceTester $I)
	{
		$dbh = $I->getDbModule()->_getDbh();
		$tables = $dbh->query("SHOW TABLES LIKE '".self::MYSQL_PREFIX."user'")->fetchAll(PDO::FETCH_COLUMN);
		$I->assertEmpty($tables, 'e107_user table should not have been created when install was rejected.');
	}
}
